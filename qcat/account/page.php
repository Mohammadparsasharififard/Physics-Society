<?php
declare(strict_types=1);
$accountTitles=['/account'=>'حساب کاربری','/account/login'=>'ورود','/account/register'=>'ایجاد حساب',
    '/account/profile'=>'مشخصات من','/account/password'=>'تغییر رمز عبور','/account/billing'=>'عضویت و پرداخت',
    '/account/manage'=>'مدیریت کاربران و محتوا','/account/teacher'=>'تمرین‌های دبیران'];
$aq=function(mixed $s):string { return accountEscape($s); };
$csrfField='<input type="hidden" name="csrf" value="'.$aq($accountToken).'">';
?>
<section class="account-view">
<h1><?= $aq($accountTitles[$accountPath]??'حساب کاربری') ?></h1>
<?php if ($accountError): ?><p role="alert" class="account-alert"><?= $aq($accountError) ?></p><?php endif ?>
<?php if ($accountMessage): ?><p role="status"><?= $aq($accountMessage) ?></p><?php endif ?>
<?php if ($accountPath!=='/account'): ?><p><a href="/account">حساب کاربری</a></p><?php endif ?>
<?php if ($accountPath==='/account' && !$accountUser): ?>
<p>برای دیدن منابع عضویت و مدیریت مشخصات خود وارد شوید.</p>
<div class="account-links"><a href="/account/login">ورود به حساب</a>
<?php if (Config::getBool('ACCOUNT_SIGNUP_ENABLED',true)): ?><a href="/account/register">ساخت حساب دانش‌آموزی</a><?php endif ?></div>
<?php elseif ($accountPath==='/account' && $accountUser): ?>
<p><?= $aq($accountUser['full_name']) ?></p>
<dl><dt>نام کاربری</dt><dd><bdi><?= $aq($accountUser['username']) ?></bdi></dd>
<dt>دسترسی فعلی</dt><dd><?= $aq(['UNPAID'=>'بدون اشتراک','BASIC_30'=>'پایه','LAB_100'=>'آزمایشگاه','PRO_250'=>'پیشرفته'][Auth::getEffectiveTier($accountUser)]) ?></dd>
<?php if ($accountUser['grade_title_fa']): ?><dt>پایه</dt><dd><?= $aq($accountUser['grade_title_fa']) ?></dd><?php endif ?></dl>
<nav class="account-links" aria-label="خدمات حساب"><a href="/account/profile">ویرایش مشخصات</a><a href="/account/password">تغییر رمز</a><a href="/account/billing">عضویت و رسیدها</a>
<?php if ($accountUser['role']==='admin'): ?><a href="/admin">ثبت‌نام‌های پارادوکس</a><a href="/account/manage">مدیریت کاربران و محتوا</a><?php endif ?>
<?php if (in_array($accountUser['role'],['teacher','admin','school_admin','super_admin'],true)): ?><a href="/account/teacher">تمرین‌های دبیران</a><?php endif ?></nav>
<?= $accountData['event']??'' ?>
<form action="/account/logout" method="post"><?= $csrfField ?><button>خروج از حساب</button></form>
<?php elseif ($accountPath==='/account/login'): ?>
<form action="/account/login" method="post"><?= $csrfField ?>
<label>نام کاربری<input dir="auto" name="username" autocomplete="username" maxlength="64" required></label>
<label>رمز عبور<input dir="auto" name="password" type="password" autocomplete="current-password" required></label><button>ورود</button></form>
<?php if (Config::getBool('ACCOUNT_SIGNUP_ENABLED',true)): ?><p><a href="/account/register">ایجاد حساب دانش‌آموزی</a></p><?php endif ?>
<?php elseif ($accountPath==='/account/register' && Config::getBool('ACCOUNT_SIGNUP_ENABLED',true)): ?>
<form action="/account/register" method="post"><?= $csrfField ?>
<label>نام و نام خانوادگی<input name="full_name" maxlength="128" autocomplete="name" required></label>
<label>نام کاربری<input dir="auto" name="username" minlength="3" maxlength="64" autocomplete="username" required></label>
<label>پایه (اختیاری)<select name="grade_id"><option value="">انتخاب کنید</option><?php foreach ($accountData['grades']??[] as $g): ?><option value="<?= (int)$g['id'] ?>"><?= $aq($g['title_fa']) ?></option><?php endforeach ?></select></label>
<label>رمز عبور (حداقل ۱۰ نویسه)<input dir="auto" name="password" type="password" minlength="10" autocomplete="new-password" required></label>
<button>ایجاد حساب</button></form>
<?php elseif ($accountPath==='/account/password' && $accountUser): ?>
<?php if ($accountUser['must_change_password']): ?><p>برای ادامه، رمز عبور حساب را تغییر دهید.</p><?php endif ?>
<form method="post"><?= $csrfField ?><label>رمز فعلی<input dir="auto" name="current_password" type="password" autocomplete="current-password" required></label>
<label>رمز تازه (حداقل ۱۰ نویسه)<input dir="auto" name="new_password" type="password" minlength="10" autocomplete="new-password" required></label>
<label>تکرار رمز تازه<input dir="auto" name="confirm_password" type="password" autocomplete="new-password" required></label><button>ذخیرهٔ رمز</button></form>
<?php elseif ($accountPath==='/account/profile' && $accountUser): ?>
<form method="post"><?= $csrfField ?>
<label>نام و نام خانوادگی<input name="full_name" maxlength="128" autocomplete="name" value="<?= $aq($accountUser['full_name']) ?>" required></label>
<label>نام نمایشی<input name="display_name" maxlength="64" value="<?= $aq($accountUser['display_name']??$accountUser['full_name']) ?>" required></label>
<label>ایمیل (اختیاری)<input dir="ltr" type="email" maxlength="128" autocomplete="email" name="email" value="<?= $aq($accountUser['email']) ?>"></label><button>ذخیرهٔ مشخصات</button></form>
<?php elseif ($accountPath==='/account/billing' && $accountUser && !empty($accountData)): ?>
<h2>سابقهٔ پرداخت</h2>
<?php if (!$accountData['payments']): ?><p>رسیدی برای این حساب ثبت نشده است.</p><?php endif ?>
<ul><?php foreach ($accountData['payments'] as $p): ?><li><a href="<?= $aq($p['receipt_url']) ?>">رسید <?= (int)$p['id'] ?></a> · <?= number_format($p['amount_toman']) ?> تومان · <?= $aq(['APPROVED'=>'تأیید شده','PENDING'=>'در انتظار بررسی','REJECTED'=>'رد شده'][$p['status']]??$p['status']) ?></li><?php endforeach ?></ul>
<?php if ($accountData['destination_card_number'] && $accountData['destination_card_owner']): ?>
<h2>ثبت رسید عضویت</h2><p>مقصد پرداخت <bdi><?= $aq($accountData['destination_card_number']) ?></bdi> به نام <?= $aq($accountData['destination_card_owner']) ?></p>
<form method="post" enctype="multipart/form-data"><?= $csrfField ?>
<label>عضویت<select name="plan_requested"><?php foreach ($accountData['plans'] as $plan): ?><option value="<?= $aq($plan['code']) ?>"><?= $aq($plan['title_fa']) ?> · <?= number_format($plan['amount_toman']) ?> تومان</option><?php endforeach ?></select></label>
<label>کد پیگیری<input name="tracking_code" dir="ltr" minlength="4" maxlength="64" required></label><label>چهار رقم آخر کارت<input name="card_last4" inputmode="numeric" minlength="4" maxlength="4" required></label>
<label>تصویر رسید (حداکثر ۵ مگابایت)<input type="file" name="receipt_image" accept="image/jpeg,image/png,image/webp" required></label><button>ارسال رسید</button></form>
<?php else: ?><p>اطلاعات مقصد پرداخت هنوز توسط مدیر ثبت نشده است.</p><?php endif ?>
<?php elseif ($accountPath==='/account/teacher' && $accountData): ?>
<p>نمونهٔ تمرین از درس‌های منتشرشده برای استفادهٔ کلاسی</p>
<ol><?php foreach ($accountData as $exercise): ?><li><strong><?= $aq($exercise['chapter']) ?></strong><p><?= $aq($exercise['prompt_fa']) ?></p></li><?php endforeach ?></ol>
<?php elseif ($accountPath==='/account/manage' && ($accountUser['role']??null)==='admin' && !empty($accountData)): ?>
<?php include __DIR__.'/manage-view.php'; ?>
<?php endif ?>
</section>
