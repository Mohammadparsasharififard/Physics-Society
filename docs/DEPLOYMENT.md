# راه‌اندازی و استقرار کوانتوم کات V3 (Deployment)

این نسخه برای استقرار روی میزبان PHP 8.2+ آماده است. دادهٔ `physics_platform.db` داخل ریپو فقط fixture آموزشی است و هرگز جای دادهٔ زنده را نمی‌گیرد.

---

## ۱. پیش‌نیازها

- PHP 8.2+ با افزونه‌های `pdo_sqlite`، `mbstring`، `fileinfo`، `openssl`، `session`
- دیتابیس SQLite خصوصی (خارج از ریشهٔ وب) و پشتیبان معتبر
- TLS (HTTPS) روی میزبان

## ۲. اجرای آزمایشی محلی (staging)

```sh
python3 staging/serve.py --php php --state "$HOME/qcat-staging"
# http://127.0.0.1:8765/
python3 staging/build-public.py     # پس از تغییر qcat/views یا سرصفحه
```

ساخت مدیر آزمایشی: `staging/README.md`.

## ۳. مهاجرت‌ها (روی کپی تأییدشده، در پنجرهٔ نگهداری)

```sh
php staging/migrate-auth.php          # ستون‌های احراز هویت + جدول‌های پرداخت
python3 migrations/paradox.py <db> apply --backup-dir <dir>   # جدول‌های رویداد پارادوکس
```

هر دو مهاجرت نسخهٔ بازگشت خودکار می‌سازند. برای بازگشت: `python3 migrations/paradox.py <db> rollback --backup-dir <dir>` و بازگرداندن snapshot احراز هویت.

## ۴. پیکربندی

مقادیر `.env.example` را از محیط PHP-FPM یا فایل خصوصی خارج از وب تأمین کنید:

| کلید | توضیح |
|---|---|
| `DATABASE_URL` | مسیر SQLite خصوصی، مثلاً `sqlite:////srv/qcat/physics.sqlite3` |
| `UPLOAD_DIR` | پوشهٔ آپلود/رسیدها خارج از ریشهٔ وب |
| `QCAT_PARADOX_POLICY` | مسیر فایل JSON سیاست رسمی ثبت‌نام (خالی = در انتظار) |
| `QCAT_HANDOUT_DISTRIBUTION_APPROVED` | انتشار درسنامه‌های انجمن (پیش‌فرض: تأییدشده) |
| `QCAT_PHET_DISTRIBUTION_APPROVED` | اجرای شبیه‌سازهای PhET (پیش‌فرض: تأییدشده) |

## ۵. ریشهٔ وب

**گزینهٔ پیشنهادی (امن‌ترین):** DocumentRoot را روی `public/` بگذارید. فقط `index.php` در آن است که `router.php` را صدا می‌زند؛ در Apache از همان `.htaccess` داخل `public/` استفاده می‌شود.

**گزینهٔ مستقیم:** اگر میزبان فقط خود پوشهٔ پروژه را می‌پذیرد، `.htaccess` ریشه همهٔ درخواست‌ها را به `router.php` می‌فرستد؛ قواعد مسیر همچنان اجباری است.

برای Nginx + PHP-FPM الگوی `staging/nginx-location.conf.example` را با مسیرها و socket واقعی تطبیق دهید.

تأیید کنید: `display_errors` خاموش، فشرده‌سازی HTML/CSS/JS روشن، پاسخ‌های خصوصی (رسید/CSV/حساب) از کش عمومی مستثنا.

## ۶. پس از انتشار

1. سلامت مسیرهای عمومی: `/`، `/events`، `/paradox`، `/about`، `/library`، `/education`، `/lab`، `/account`
2. ورود و خروج حساب آزمایشی؛ رد دسترسی دانش‌آموز به `/admin`
3. دسترسی مستقیم به `physics_platform.db`، `backend/`، `.env` باید 404/ممنوع بدهد
4. خروجی CSV مدیر و دریافت PDF درسنامه
5. بررسی `staging/README.md` برای آزمون‌های یکپارچهٔ بیشتر

## ۷. بازگشت (Rollback)

1. سرویس را به نگهداری ببرید و نویسنده‌ها را متوقف کنید.
2. snapshot خصوصی از وضعیت خطادار تهیه کنید.
3. نسخهٔ برنامه، دیتابیس و فایل‌های خصوصی را هماهنگ بازگردانید؛ نشست‌های نسخهٔ قبل را باطل کنید.
4. پس از `PRAGMA integrity_check`، `foreign_key_check` و مقایسهٔ شمار رکوردها، سرویس را باز کنید.

## ۸. دسترسی به منابع با حق نشر

- انتشار درسنامه‌های انجمن و اجرای PhET با متغیرهای محیطی کنترل می‌شود و می‌توان آن‌ها را بدون استقرار مجدد خاموش کرد.
- PhET با مجوز CC BY-NC 4.0 و درج اعتبار در صفحهٔ آزمایش استفاده می‌شود؛ بازنشر مستقل بسته‌ها مجوز خاص خودش را می‌خواهد.
