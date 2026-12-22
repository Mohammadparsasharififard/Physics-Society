# معماری کوانتوم کات V3 (Architecture)
## Quantum Cat — PHP 8.2+ · SQLite (PDO) · بدون وابستگی زمان اجرا

---

## ۱. نمای کلی

```
مرورگر
  │  (HTTPS)
  ▼
public/index.php  ←──── DocumentRoot پیشنهادی
  └─ require router.php          (front controller)
       ├─ CSP و سرصفحه‌های امنیتی
       ├─ فهرست مجاز مسیرها (qcat/routes.php)
       ├─ /api/*            → api/index.php        (API قدیمی JSON)
       ├─ /simulators/*     → qcat/learning/file.php (عضویت + مجوز توزیع)
       ├─ /learn-file       → qcat/learning/file.php (PDF درسنامه/کتاب)
       ├─ /qcat/type|art/*  → فایل‌های استاتیک مجاز (فونت/تصویر/CSS/JS)
       └─ صفحات             → index.php
            ├─ عمومی        → qcat/public-pages/*.html (پیش‌ساخته، کش‌پذیر)
            ├─ حساب         → qcat/account/… (نشست سرور، CSRF)
            ├─ رویداد       → qcat/event/… (پارادوکس: ثبت‌نام، رسید، مدیر)
            └─ آموزش/آزمایشگاه/کتابخانه → qcat/learning/…
```

## ۲. لایه‌ها

| لایه | فایل‌ها | مسئولیت |
|---|---|---|
| Front controller | `router.php`، `qcat/routes.php` | مسیریابی allowlist، CSP، 404/405 واقعی |
| قالب | `qcat/layout.html`، `qcat/views/*.html`، `staging/build-public.py` | پوستهٔ مشترک؛ صفحات عمومی پیش‌ساخته |
| رابط V3 | `qcat/account`، `qcat/event`، `qcat/learning`، `qcat/art` | حساب، رویداد، آموزش، گرافیک |
| دامنه | `qcat/event/Paradox.php`، `backend/controllers/BillingController.php` | منطق کسب‌وکار خالص (قابل آزمون) |
| زیرساخت | `backend/auth.php` (Auth)، `backend/database.php` (DB)، `backend/config.php` (Config) | نشست، پرس‌وجو، محیط |
| API قدیمی | `api/index.php`، `backend/controllers/*` | سرویس‌های JSON نسل قبل (خارج از ناوبری جدید) |
| شبیه‌ساز | `simulators/phet/*.php` | بسته‌های خودکفای آفلاین؛ فقط از `file.php` سرو می‌شوند |

## ۳. امنیت

- **احراز هویت:** نشست بومی PHP با کوکی HttpOnly/SameSite، چرخش شناسه هنگام ورود، شمارندهٔ ابطال (`auth_revision`)، بدون هیچ رمز ثابت.
- **CSRF:** همهٔ فرم‌های تغییر وضعیت توکن دارند (`Auth::csrfToken`).
- **مسیریابی:** نام فایل‌ها هرگز از ورودی کاربر ساخته نمی‌شوند؛ فقط فهرست مجاز.
- **CSP:** `default-src 'self'` روی کل سایت؛ شبیه‌سازها در iframe خودشان با CSP جدا اجرا می‌شوند.
- **داده:** SQLite با پرس‌وجوی پارامتری؛ رسیدها و آپلودها خارج از DocumentRoot.
- **کاهش ریسک میزبان:** حتی با `short_open_tag=On` همهٔ فایل‌های PHP سالم parse می‌شوند (payload شبیه‌سازها پاک‌سازی شده است).

## ۴. مدل دسترسی

```
UNPAID(0) < BASIC_30(1) < LAB_100(2) < PRO_250(3)
```

- منبع یا درس با `learnCan($user, tier)` و پایهٔ تحصیلی (`learnGradeAllowed`) کنترل می‌شود.
- نقش `admin`/`teacher` همیشه `PRO_250` مؤثر دارد.
- عضویت: رسید پرداخت → تأیید مدیر → `is_member=1` یا `plan_tier`.

## ۵. رویداد پارادوکس

- جدول‌های `qcat_paradox_event/entries/limits/audit` با قید یکتایی `user_id`.
- سیاست رسمی (فایل JSON تأییدشده) ← `hash` + `cutoff`؛ تغییر فقط با تطبیق hash.
- ثبت‌نام تراکنشی با `BEGIN IMMEDIATE` و نرخ محدود روی هر کاربر؛ خروجی CSV فقط پس از پایان.

## ۶. تایپوگرافی

| متغیر CSS | خانواده | کاربرد |
|---|---|---|
| `--qc-font-ui` | Dastkhat | رابط کاربری |
| `--qc-font-display` | Mikhak | تیترهای فارسی |
| متن درس | Vazirmatn | خوانایی متن بلند |
| `--qc-font-latin` | Avenir Next (Bold/Demi) | تیترهای انگلیسی |
| `--qc-font-script` | SignPainter | زیرنویس کوتاه انگلیسی |

فایل‌ها از `qcat/type/` با کش عمومی سرو می‌شوند و نامشان در allowlist روتر است.

## ۷. آزمون‌ها

- `backend/tests/test_suite.php` — ۵۰ آزمون (fixture موقت، بدون شبکه)
- `staging/check-account.py` — چرخهٔ کامل HTTP حساب
- `migrations/paradox.py` + `Reports/V3/event/verify.py` — مهاجرت و رویداد
- `staging/browser-check.cjs` — شواهد رندر ۸ مسیر در ۶ عرض (نیازمند Playwright/Chromium)
