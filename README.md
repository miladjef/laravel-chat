# Laravel chat

Laravel chat یک تالار گفت‌وگوی بلادرنگ با شناسه موقت بر پایه Laravel 13، Livewire 3، Reverb، Redis و Vite است.

Programmer: Milad Jafari Gavzan

## ارتقای نسخهٔ ۲۰۲۶۱۲۲۷

این اصلاحیه ساختار پایگاه داده را تغییر نمی‌دهد. هنگام ارتقا، فایل .env، کلید برنامه، پایگاه داده و پوشهٔ storage سرور را حفظ کنید. بسته شامل دادهٔ آزمایشی یا پایگاه داده نیست. وابستگی‌ها را با دستورهای بخش استقرار نصب کنید و پس از ساخت رابط، کش تنظیمات، مسیرها و نماها را به‌روز کنید.

~~~bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
php artisan reverb:restart
~~~

اگر پردازش‌ها زیر نظر مدیر سرویس نیستند، پس از توقف آن‌ها را دوباره اجرا کنید. پس از ارتقا، صفحهٔ تالار را تازه‌سازی کنید تا همهٔ کاربران با شناسهٔ UUID در فهرست افراد حاضر دیده شوند. در نسخهٔ قبل شمارهٔ داخلی حساب نیز در اطلاعات عضویت شبکه ارسال می‌شد.

مرورگر پس از تأیید عضویت در تالار، دکمهٔ ارسال را فعال می‌کند و پیام‌های اخیر را دوباره می‌خواند. اگر قطعی بیشتر از زمان نگهداری تاریخچه طول بکشد یا تعداد پیام‌ها از سقف تاریخچه بگذرد، همهٔ پیام‌ها بازیابی نمی‌شوند. اگر قفل کش در دو ثانیه به دست نیاید، برنامه پیام زنده را پخش می‌کند و از نوشتن آن در تاریخچه صرف‌نظر می‌کند.

## وضعیت فعلی

این نسخه پس از بازبینی امنیت، معماری Realtime، Queue، Docker، Health Check و تست اصلاح شده است.

### امنیت پیام و هویت

- پیام ابتدا در Laravel اعتبارسنجی می‌شود و هویت فرستنده از Session سرور گرفته می‌شود.
- HTML پیام با `textContent` وارد DOM می‌شود و مسیر قدیمی `innerHTML` وجود ندارد.
- پیام‌ها `message_id` و `sent_at` سروری دارند.
- Rate Limit اصلی برای شناسه کاربر و Session اعمال می‌شود و یک سقف شبکه‌ای بالاتر برای مقابله با Abuse وجود دارد تا کاربران پشت NAT و CGNAT کمتر روی هم اثر بگذارند.
- ثبت شناسه موقت Rate Limit و Honeypot دارد.
- نام نمایشی پیش از ذخیره Normalize می‌شود. تفاوت‌های رایج حروف فارسی و عربی، Tatweel، حرکات عربی، فاصله، نیم‌فاصله و بخشی از کاراکترهای هم‌شکل کنترل می‌شوند.
- نام نمایشی به اسکریپت‌های Latin و Arabic و عدد محدود شده است تا جعل نام با حروف Cyrillic کاهش یابد.
- Presence Channel تنها `uuid` و `display_name` را منتشر می‌کند.
- Client Event و Whisper در Reverb غیرفعال است. پیام چت از مسیر سرور Broadcast می‌شود.
- آواتار از دیتابیس و payload حذف شده و نشان کاربر در مرورگر از UUID و حرف اول نام تولید می‌شود.

### حریم خصوصی و عمر داده

- حساب‌ها موقت هستند و خروج کاربر رکورد حساب را حذف می‌کند.
- `last_seen_at` و Heartbeat دوره‌ای از حذف کاربر فعال جلوگیری می‌کنند.
- Cleanup ساعتی حساب‌های غیرفعال قدیمی را حذف می‌کند.
- ۵۰ پیام آخر به شکل موقت در Cache نگهداری می‌شوند.
- TTL هر پیام مستقل است. پیام جدید عمر پیام قدیمی را تمدید نمی‌کند.
- TTL پیش‌فرض پیام‌ها ۳۰ دقیقه است.
- صفحه‌ها `noindex` هستند و `robots.txt` خزیدن را مسدود می‌کند.

### پایداری Realtime

- Broadcast از `ShouldBroadcast` عبور می‌کند و در Production روی Queue قرار می‌گیرد.
- پاسخ Livewire همان payload پیام را به فرستنده برمی‌گرداند تا نمایش پیام خودش به WebSocket وابسته نباشد.
- `message_id` جلوی نمایش تکراری پیام را می‌گیرد.
- وضعیت اتصال Reverb در رابط نمایش داده می‌شود.
- هنگام قطع Realtime، دکمه ارسال غیرفعال می‌شود.
- Heartbeat پیش‌فرض هر ۱۸۰ ثانیه اجرا می‌شود.
- DOM حداکثر ۳۰۰ پیام پویا را نگه می‌دارد.
- ساعت هر پیام از `sent_at` سرور نمایش داده می‌شود.
- Reverb دارای Rate Limit داخلی اتصال است.

### تفکیک آدرس عمومی و داخلی Reverb

آدرس WebSocket مرورگر و آدرس Backend Laravel از هم جدا هستند.

مرورگر از این متغیرها بهره می‌برد:

```env
REVERB_HOST=chat.example.com
REVERB_PORT=443
REVERB_SCHEME=https
```

Queue Worker و Laravel برای ارسال Broadcast به Reverb داخلی از این متغیرها بهره می‌برند:

```env
REVERB_BACKEND_HOST=127.0.0.1
REVERB_BACKEND_PORT=8080
REVERB_BACKEND_SCHEME=http
```

در Docker مقدار `REVERB_BACKEND_HOST` برابر نام سرویس `reverb` است. این تفکیک مانع ارسال Broadcast از Worker به Loopback خود کانتینر Worker می‌شود.

### Origin در Reverb

`REVERB_ALLOWED_ORIGINS` باید hostname باشد، نه URL کامل.

درست:

```env
REVERB_ALLOWED_ORIGINS=chat.example.com
```

نادرست:

```env
REVERB_ALLOWED_ORIGINS=https://chat.example.com
```

پیکربندی پروژه ورودی URL کامل را نیز Normalize می‌کند، ولی قالب‌های env با hostname تنظیم شده‌اند.

### مرز شبکه و Headerهای امنیتی

- Trusted Hosts فعال است.
- Trusted Proxies از `TRUSTED_PROXIES` خوانده می‌شود.
- HSTS در Production روی HTTPS فعال است.
- CSP سازگار با Livewire 3 در Production فعال است.
- `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `COOP` و `X-Robots-Tag` تنظیم شده‌اند.
- Cache در Laravel 13 با `serializable_classes=false` سخت‌گیری شده است.

Livewire 3 برای evaluator سمت کلاینت به سیاست CSP سازگار با `unsafe-eval` نیاز دارد. حذف `unsafe-eval` بهتر است در یک ارتقای مستقل Livewire همراه تست مرورگر انجام شود.

## پیش‌نیازها

- PHP 8.3 یا بالاتر با افزونه‌های intl و mbstring و درایور PDO متناسب با پایگاه داده. برای اتصال پیش‌فرض به Redis افزونهٔ phpredis را نصب کنید.
- Composer 2
- Node.js 22.12 یا بالاتر
- npm
- SQLite برای توسعه سبک
- MySQL 8.4 و Redis برای Production و Docker

## نصب توسعه

```bash
cp .env.example .env
touch database/database.sqlite
composer install
php artisan key:generate
php artisan migrate
npm ci
npm run build
php artisan test
```

برای اجرای محلی:

```bash
php artisan serve
php artisan reverb:start
npm run dev
```

در تنظیم توسعه `QUEUE_CONNECTION=sync` است تا Broadcast بدون Worker جدا اجرا شود.

## استقرار

بسته نسخهٔ وابستگی‌ها را در فایل‌های composer.lock و package-lock.json ثبت می‌کند. در سرور مقصد ابتدا تنظیمات دامنه و Reverb را آماده کنید تا Vite مقادیر درست را در فایل‌های مرورگر قرار دهد.

```bash
composer install --no-dev --classmap-authoritative
npm ci
npm run build
```

## Production

`.env.production.example` را مبنا قرار دهید و Secretها را با مقادیر واقعی جایگزین کنید.

نمونه اصلی:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://chat.example.com
TRUSTED_HOSTS=chat.example.com
TRUSTED_PROXIES=REMOTE_ADDR

SESSION_DRIVER=redis
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis

BROADCAST_CONNECTION=reverb

REVERB_HOST=chat.example.com
REVERB_PORT=443
REVERB_SCHEME=https
REVERB_ALLOWED_ORIGINS=chat.example.com
REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM=none

REVERB_BACKEND_HOST=127.0.0.1
REVERB_BACKEND_PORT=8080
REVERB_BACKEND_SCHEME=http

HEALTH_CHECK_REVERB=true
HEALTH_REVERB_HOST=127.0.0.1
HEALTH_REVERB_PORT=8080
HEALTH_REVERB_ORIGIN=https://chat.example.com
HEALTH_CHECK_WORKER=true
HEALTH_CHECK_SCHEDULER=true
HEALTH_CHECK_BROADCAST_QUEUE=true
HEALTH_BROADCAST_FAILURE_WINDOW=300
HEALTH_DETAILS_TOKEN=replace-with-a-long-random-token
```

`TRUSTED_PROXIES=REMOTE_ADDR` زمانی مناسب است که PHP درخواست را از Reverse Proxy داخلی دریافت کند. برای Cloudflare یا Load Balancer، CIDRهای Proxy مورد اعتماد را صریح در `TRUSTED_PROXIES` قرار دهید. مقدار `*` برای سرویس عمومی توصیه نمی‌شود.

پس از Deployment:

```bash
php artisan migrate --force
php artisan optimize
php artisan reverb:restart
```

Reverb، Queue Worker و Scheduler باید Process مستقل داشته باشند.

نمونه Worker:

```bash
php artisan queue:work redis --queue=broadcasts,default --sleep=1 --tries=3 --backoff=2,5,15 --timeout=60
```

Scheduler:

```bash
php artisan schedule:work
```

برای مشاهده Jobهای ناموفق:

```bash
php artisan queue:failed
```

## Docker

Docker Compose شامل این سرویس‌هاست:

- `laravel.test`
- `reverb`
- `worker`
- `scheduler`
- `mysql` با شاخه 8.4
- `redis`

پس از نصب Composer و ایجاد `.env`:

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
./vendor/bin/sail artisan test
```

Worker پس از سالم شدن سرویس Reverb شروع می‌شود. Backend Broadcast داخل Docker به `reverb:8080` وصل می‌شود.

## Health checks

`/up` سلامت Boot لاراول را نشان می‌دهد.

`/ready` پاسخ عمومی کم‌جزئیات دارد:

```json
{"ok":true}
```

با فعال بودن Health Checkها، وضعیت Database، Cache، Reverb، Worker، Scheduler و آخرین نتیجه Queue مربوط به Broadcast روی مقدار `ok` اثر دارد. Reverb پس از تأیید پاسخ WebSocket و دریافت رویداد pusher:connection_established با شناسه اتصال معتبر، وضعیت سالم می‌گیرد.

جزئیات سرویس‌ها از مسیر `/ready/details` دریافت می‌شود و Bearer Token لازم دارد:

```bash
curl -H "Authorization: Bearer YOUR_HEALTH_DETAILS_TOKEN" https://chat.example.com/ready/details
```

اگر `HEALTH_DETAILS_TOKEN` خالی باشد، مسیر جزئیات پاسخ 404 می‌دهد.

Worker حین حلقه واقعی Queue تقریباً هر ۳۰ ثانیه Heartbeat ثبت می‌کند و Scheduler هر دقیقه Heartbeat خود را ثبت می‌کند. شکست Job روی Queue با نام `broadcasts` نیز ثبت می‌شود. تا زمان یک Broadcast موفق بعدی، شکست تازه در بازه `HEALTH_BROADCAST_FAILURE_WINDOW` وضعیت Readiness را ناسالم می‌کند. بازه پیش‌فرض سلامت Heartbeat برابر ۱۸۰ ثانیه است.

## تست و کیفیت کد

تست PHP:

```bash
php artisan test
```

فرمت کد:

```bash
vendor/bin/pint --test
```

تحلیل ایستا:

```bash
vendor/bin/phpstan analyse --memory-limit=1G
```

تست E2E با Playwright:

```bash
npx playwright install chromium
npm run test:e2e
```

تست E2E دو Session مستقل ایجاد می‌کند، Presence را بررسی می‌کند، مسیر Queue و Reverb را طی می‌کند، پیام را میان دو کاربر ردوبدل می‌کند، XSS را بررسی می‌کند، بازیابی تاریخچه پس از Refresh را بدون پیام تکراری کنترل می‌کند و قطع و اتصال دوباره Realtime را می‌آزماید.

Workflow موجود در `.github/workflows/ci.yml` مراحل Composer، npm، Pint، Larastan، PHPUnit، build فرانت، audit، Reverb، Queue Worker، Scheduler، Readiness و Playwright را اجرا می‌کند.

## تنظیمات Chat

```env
CHAT_HISTORY_LIMIT=50
CHAT_HISTORY_TTL_MINUTES=30
CHAT_DOM_MESSAGE_LIMIT=300
CHAT_HEARTBEAT_SECONDS=180
CHAT_GUEST_STALE_HOURS=24
CHAT_MESSAGE_USER_ATTEMPTS=8
CHAT_MESSAGE_NETWORK_ATTEMPTS=100
CHAT_MESSAGE_DECAY_SECONDS=10
CHAT_REGISTER_SESSION_ATTEMPTS=3
CHAT_REGISTER_NETWORK_ATTEMPTS=30
CHAT_REGISTER_DECAY_SECONDS=600
```

## تنظیمات Reverb

```env
REVERB_APP_RATE_LIMITING_ENABLED=true
REVERB_APP_RATE_LIMIT_MAX_ATTEMPTS=120
REVERB_APP_RATE_LIMIT_DECAY_SECONDS=60
REVERB_APP_RATE_LIMIT_TERMINATE=false
REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM=none
```

در صورت قراردادن Reverb پشت یک path سفارشی، مقدار `REVERB_SERVER_PATH` و `VITE_REVERB_PATH` را هماهنگ نگه دارید.

## نکته Migration

Migration مربوط به حذف ستون قدیمی `avatar` عمداً در تاریخچه نگه داشته شده است تا پایگاه‌های داده‌ای که نسخه‌های قبلی را اجرا کرده‌اند مسیر ارتقای امن داشته باشند. پس از تثبیت نسخه جدید روی همه محیط‌ها، می‌توان Schema را در یک کار مستقل Squash کرد.

## نکات عملیاتی

- Secretهای Reverb و `APP_KEY` را در مخزن ثبت نکنید.
- `APP_DEBUG` در Production روی `false` باشد.
- `REVERB_ALLOWED_ORIGINS` را با hostname واقعی تنظیم کنید.
- دسترسی مستقیم به پورت داخلی Reverb را در Firewall محدود کنید و WebSocket عمومی را از Reverse Proxy عبور دهید.
- Queue Worker و Reverb را زیر Supervisor، systemd یا Container orchestrator نگه دارید.
- در استقرار چند سروری، Redis مشترک برای Cache، Queue و Reverb Scaling لازم است.
- بعد از تغییر کد یا تنظیمات Reverb، Process آن را Restart کنید.
