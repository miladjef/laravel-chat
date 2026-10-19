import { test, expect } from '@playwright/test';

async function register(context, displayName) {
    const page = await context.newPage();
    await page.goto('/auth');
    await page.getByLabel('نام نمایشی').fill(displayName);
    await page.waitForTimeout(1100);
    await page.getByRole('button', { name: 'ورود به تالار گفت‌وگو' }).click();
    await expect(page).toHaveURL('/');
    await expect(page.locator('#realtime-status')).toHaveText('متصل', { timeout: 15_000 });
    return page;
}

test('two temporary users exchange a message without executing HTML', async ({ browser }) => {
    const firstContext = await browser.newContext();
    const secondContext = await browser.newContext();

    const first = await register(firstContext, 'کاربر اول');
    const second = await register(secondContext, 'کاربر دوم');

    await expect(first.locator('#online-users-list')).toContainText('کاربر دوم');
    await expect(second.locator('#online-users-list')).toContainText('کاربر اول');

    const payload = '<img src=x onerror="window.__Laravel chatXss=1"> سلام';
    await first.locator('#input-message').fill(payload);
    await first.getByRole('button', { name: 'ارسال پیام' }).click();

    await expect(first.locator('#chat-list')).toContainText(payload);
    await expect(second.locator('#chat-list')).toContainText(payload);
    await expect(second.locator('#chat-list img[src="x"]')).toHaveCount(0);
    await expect.poll(() => second.evaluate(() => window.__Laravel chatXss ?? 0)).toBe(0);

    await firstContext.close();
    await secondContext.close();
});

test('recent history survives a refresh without duplicating the same message', async ({ browser }) => {
    const firstContext = await browser.newContext();
    const secondContext = await browser.newContext();

    const first = await register(firstContext, 'فرستنده تاریخچه');
    const second = await register(secondContext, 'گیرنده تاریخچه');
    const text = `history-${Date.now()}`;

    await first.locator('#input-message').fill(text);
    await first.getByRole('button', { name: 'ارسال پیام' }).click();
    await expect(second.locator('#chat-list')).toContainText(text);

    await second.reload();
    await expect(second.locator('#realtime-status')).toHaveText('متصل', { timeout: 15_000 });
    await expect(second.locator('#chat-list .message').filter({ hasText: text })).toHaveCount(1);

    await firstContext.close();
    await secondContext.close();
});

test('realtime status reports disconnect and reconnect', async ({ browser }) => {
    const context = await browser.newContext();
    const page = await register(context, 'کاربر اتصال مجدد');

    await page.evaluate(() => window.Echo?.connector?.pusher?.disconnect());
    await expect(page.locator('#realtime-status')).toHaveText('قطع شده', { timeout: 10_000 });

    await page.evaluate(() => window.Echo?.connector?.pusher?.connect());
    await expect(page.locator('#realtime-status')).toHaveText('متصل', { timeout: 15_000 });

    await context.close();
});

