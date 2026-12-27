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

    const payload = '<img src=x onerror="window.__okkioXss=1"> سلام';
    await first.locator('#input-message').fill(payload);
    await first.getByRole('button', { name: 'ارسال پیام' }).click();

    await expect(first.locator('#chat-list')).toContainText(payload);
    await expect(second.locator('#chat-list')).toContainText(payload);
    await expect(second.locator('#chat-list img[src="x"]')).toHaveCount(0);
    await expect.poll(() => second.evaluate(() => window.__okkioXss ?? 0)).toBe(0);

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

test('a disconnected user recovers missed messages once after rejoining', async ({ browser }) => {
    const sender = await browser.newContext();
    const receiver = await browser.newContext();
    const first = await register(sender, 'ارسال مجدد');
    const second = await register(receiver, 'دریافت مجدد');
    await second.evaluate(() => window.Echo.connector.pusher.disconnect());
    await expect(second.locator('#online-users-count')).toHaveText('0');
    await expect(second.locator('#btn-message')).toBeDisabled();
    const message = 'offline-' + Date.now();
    await first.locator('#input-message').fill(message);
    await first.locator('#btn-message').click();
    await expect(first.locator('#input-message')).toHaveValue('');
    await second.evaluate(() => window.Echo.connector.pusher.connect());
    await expect(second.locator('#realtime-status')).toHaveText('متصل');
    await expect(second.locator('.message').filter({ hasText: message })).toHaveCount(1);
    await sender.close();
    await receiver.close();
});

test('a slow reply preserves the next draft and blocks repeated submits', async ({ browser }) => {
    const context = await browser.newContext();
    const page = await register(context, 'آزمون ارسال');
    const input = page.locator('#input-message');
    let release;
    const gate = new Promise((resolve) => { release = resolve; });
    let requests = 0;
    await page.route('**/livewire/update', async (route) => {
        if (route.request().postData()?.includes('sendFromForm')) {
            requests++;
            await gate;
        }
        await route.continue();
    });

    const message = 'draft-' + Date.now();
    await input.fill(message);
    await page.locator('#btn-message').click();
    await expect.poll(() => requests).toBe(1);
    await page.locator('#form-message').evaluate((form) => form.requestSubmit());
    await input.fill('پیام بعدی');
    release();
    await expect(page.locator('#btn-message')).toBeEnabled();
    await expect(page.locator('.message').filter({ hasText: message })).toHaveCount(1);
    await expect(input).toHaveValue('پیام بعدی');
    expect(requests).toBe(1);
    await context.close();
});

test('a validation error keeps the draft and the next valid message works', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 375, height: 812 } });
    const page = await register(context, 'کاربر موبایل');
    const input = page.locator('#input-message');
    const invalid = '\u200c\u200d';
    await input.fill(invalid);
    await page.locator('#btn-message').click();
    await expect(page.locator('#message-error')).toContainText('پیام خالی است');
    await expect(input).toHaveValue(invalid);
    const valid = '🙂'.repeat(500);
    await input.fill(valid);
    await page.locator('#btn-message').click();
    await expect(page.locator('.message').filter({ hasText: valid })).toHaveCount(1);
    await expect(input).toHaveValue('');
    await expect(page.locator('#message-error')).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await context.close();
});
