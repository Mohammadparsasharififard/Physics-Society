# کوانتوم کات (Quantum Cat) — پلتفرم انجمن علمی فیزیک

## دبیرستان استعدادهای درخشان شهید بهشتی ۲ (زنجان، ناحیه ۲)

[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4.svg?logo=php&logoColor=white)](https://www.php.net/)
[![SQLite](https://img.shields.io/badge/Database-SQLite%20(PDO)-044a64.svg)](https://www.sqlite.org/)
[![Tests](https://img.shields.io/badge/Tests-50%20Passed%20(100%25)-brightgreen.svg)](#اجرای-آزمون‌ها)
[![Fonts](https://img.shields.io/badge/Type-Dastkhat%20%C2%B7%20Mikhak%20%C2%B7%20Vazirmatn%20%C2%B7%20Avenir%20Next%20%C2%B7%20SignPainter-8b5cf6.svg)](#تایپوگرافی)
[![PhET](https://img.shields.io/badge/PhET%20Labs-28%20Offline%20Sims-0284c7.svg)](#آزمایشگاه)

سایت رسمی انجمن علمی فیزیک برای دانش‌آموزان پایه‌های هفتم، هشتم و نهم: آموزش گام‌به‌گام بر پایهٔ کتاب‌های رسمی و سمپاد، کتابخانهٔ درسنامه‌ها، آزمایشگاه شبیه‌ساز، مسابقهٔ حضوری پارادوکس، حساب دانش‌آموزی، عضویت و رسید پرداخت، و پنل مدیریت — همه در یک front controller امن با فهرست مسیرهای مجاز.

> این نسخه، یکسان‌شده و پاک‌سازی‌شدهٔ کامل پروژه است (V3، دسامبر ۲۰۲۶): رابط روشن جدید `qcat`، احراز هویت نشست‌محور، ثبت‌نام رویداد، کتابخانه و آزمایشگاه، و ابزارهای staging و آزمون.

---

## ساختار

| مسیر | توضیح |
|---|---|
| `router.php` | کنترلر اصلی: فهرست مجاز مسیرها، CSP و سرصفحه‌های امنیتی |
| `qcat/` | رابط V3: صفحات عمومی پیش‌ساخته، آموزش، کتابخانه، آزمایشگاه، حساب، رویداد، فونت‌ها |
| `backend/` | کنترلرها و سرویس‌ها: حساب، رسید پرداخت، رویداد پارادوکس، منابع آموزشی |
| `simulators/phet/` | ۲۹ برنامهٔ شبیه‌ساز آفلاین (PhET + شبیه‌ساز محلی) |
| `data/textbooks/` | شش کتاب درسی (رسمی + سمپاد) پایه‌های ۷ تا ۹ |
| `public/` | DocumentRoot پیشنهادی برای میزبان (یا مستقیم با `.htaccess`) |
| `staging/` | راه‌اندازی محلی، ساخت صفحات، آزمون حساب، ابزار مرورگر |
| `migrations/` | مهاجرت‌های احراز هویت و رویداد پارادوکس |
| `docs/` | راهنمای مدیر، دانش‌آموز، معماری و استقرار |
| `physics_platform.db` | فقط دادهٔ آموزشی پاک‌سازی‌شده برای توسعه (fixture) |

## راه‌اندازی سریع (staging)

PHP CLI 8.2+ (با pdo_sqlite، mbstring، fileinfo، openssl، session) و Python 3.10+ لازم است:

```sh
python3 staging/serve.py --php php --state "$HOME/qcat-staging"
# → http://127.0.0.1:8765/
```

راهنمای ساخت حساب مدیر آزمایشی و آزمون‌های یکپارچه در `staging/README.md` است.
پس از تغییر `qcat/views/*` یا سرصفحهٔ صفحه، صفحات عمومی را دوباره بسازید:

```sh
python3 staging/build-public.py
```

## اجرای آزمون‌ها

```sh
# آزمون‌های خودکار PHP — ۵۰ تست روی یک کپی موقت از fixture
php backend/tests/test_suite.php

# آزمون یکپارچهٔ حساب (ثبت‌نام، ورود، نقش‌ها، انقضای نشست) روی HTTP
python3 staging/check-account.py

# آزمون رویداد پارادوکس (migration، cutoff، ۱۲ ثبت هم‌زمان، CSV)
python3 migrations/paradox.py <db> apply
```

## پنل مدیریت

1. یک حساب دانش‌آموزی از صفحهٔ `/account/register` بسازید.
2. آن را به مدیر ارتقا دهید: `python3 staging/provision-admin.py --state <dir> <username>`
3. ورود در `/account` → «مدیریت کاربران و محتوا» (`/account/manage`): دانش‌آموزان، انتشار درس‌ها و منابع، رسیدهای پرداخت و تنظیم مقصد پرداخت.
4. رویداد پارادوکس: وضعیت و بستن ثبت‌نام در `/admin` و خروجی CSV با `POST /admin/export`.

## تایپوگرافی

| نقش | خانواده | مجوز |
|---|---|---|
| رابط کاربری فارسی | **دستخط (Dastkhat)** — dastyar.io/dastkhat | SIL OFL 1.1 |
| متن درس و فرم | وزیرمتن | SIL OFL 1.1 |
| تیتر فارسی | میخک | SIL OFL 1.1 |
| تیتر انگلیسی مسابقه | **Avenir Next** (Bold/Demi) | ارائه‌شده از طرف مالک انجمن |
| زیرنویس کوتاه انگلیسی | **SignPainter HouseScript** | ارائه‌شده از طرف مالک انجمن |

تیتر لاتین مسابقهٔ پارادوکس با Avenir Next Bold و زیرنویس «Physics in Cinema» با Sign Painter تنظیم می‌شود. همهٔ فایل‌های WOFF2 به‌صورت محلی از `qcat/type/` سرو می‌شوند.

## دسترسی و عضویت

- `UNPAID` → دسترسی عمومی؛ `BASIC_30` → درس‌ها و کتاب‌های پایه؛ `LAB_100` → آزمایشگاه کامل و دفتر آزمایش؛ `PRO_250` → همهٔ منابع.
- عضویت با ارسال رسید تصویری توسط دانش‌آموز (`/account/billing`) و تأیید مدیر فعال می‌شود.
- درسنامه‌های انجمن (Junior و Olympiad) و کتاب‌های درسی در `/library`؛ انتشار با `QCAT_HANDOUT_DISTRIBUTION_APPROVED` کنترل می‌شود.

## استقرار

راهنمای کامل میزبان، migrationها و بازگشت در `docs/DEPLOYMENT.md`. خلاصه:

1. DocumentRoot را روی `public/` بگذارید (یا منبع مستقیم با `.htaccess`).
2. متغیرهای `.env.example` را از محیط PHP-FPM تأمین کنید.
3. مهاجرت‌ها را روی نسخهٔ خصوصی اجرا کنید؛ هرگز دادهٔ staging را جای دادهٔ زنده نگذارید.

---

© انجمن علمی فیزیک دبیرستان استعدادهای درخشان شهید بهشتی ۲ زنجان. شبیه‌سازهای PhET با مجوز CC BY-NC 4.0 از دانشگاه کلرادو بولدر.
