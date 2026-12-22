<?php
declare(strict_types=1);

/** Page paths are kept explicit. Filesystem names are never derived from page input. */
function qcPages(): array
{
    return [
        '/' => 'خانه', '/about' => 'معرفی انجمن', '/events' => 'رویدادها',
        '/paradox' => 'مسابقه بزرگ فیزیک پارادوکس', '/register' => 'ثبت‌نام پارادوکس',
        '/admin' => 'مدیریت ثبت‌نام‌ها', '/admin/export' => 'خروجی ثبت‌نام‌ها',
        '/lab' => 'آزمایشگاه', '/library' => 'کتابخانه', '/education' => 'آموزش',
        '/account' => 'حساب کاربری', '/account/login' => 'ورود', '/account/register' => 'ایجاد حساب',
        '/account/profile' => 'مشخصات حساب', '/account/password' => 'تغییر رمز',
        '/account/teacher' => 'منابع دبیران', '/account/logout' => 'خروج', '/account/billing' => 'عضویت و پرداخت', '/account/manage' => 'مدیریت',
    ];
}

function qcEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

