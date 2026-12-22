<h2>دانش‌آموزان</h2>
<form method="get"><label>جست‌وجوی نام یا نام کاربری<input type="search" name="search" value="<?= $aq($accountData['search']) ?>"></label><button>جست‌وجو</button></form>
<?php if (!$accountData['users']): ?><p>دانش‌آموزی پیدا نشد.</p><?php endif ?>
<?php foreach ($accountData['users'] as $row): ?>
<details><summary><?= $aq($row['full_name']) ?> · <bdi><?= $aq($row['username']) ?></bdi></summary>
<form method="post"><?= $csrfField ?><input type="hidden" name="edit" value="student"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
<label>نام کامل<input name="name" maxlength="128" value="<?= $aq($row['full_name']) ?>" required></label><label><input type="checkbox" name="active" value="1" <?= $row['is_active']?'checked':'' ?>> حساب فعال</label><button>ذخیرهٔ مشخصات</button></form>
<form method="post"><?= $csrfField ?><input type="hidden" name="edit" value="reset"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
<label>رمز موقت تازه<input type="password" autocomplete="new-password" name="temporary_password" minlength="10" required></label>
<button>بازنشانی رمز دانش‌آموز</button></form></details>
<?php endforeach ?>
<?php if ($accountData['page']>1): ?><a href="?p=<?= $accountData['page']-1 ?>&amp;search=<?= rawurlencode($accountData['search']) ?>">صفحهٔ قبل</a><?php endif ?>
<?php if ($accountData['more']): ?><a href="?p=<?= $accountData['page']+1 ?>&amp;search=<?= rawurlencode($accountData['search']) ?>">صفحهٔ بعد</a><?php endif ?>
<h2>درس‌ها و منابع</h2>
<?php foreach ($accountData['lessons'] as $lesson): ?>
<details><summary><?= $aq($lesson['title_fa']) ?></summary><form method="post"><?= $csrfField ?><input type="hidden" name="edit" value="lesson"><input type="hidden" name="id" value="<?= (int)$lesson['id'] ?>">
<label>خلاصهٔ درس<textarea name="summary" maxlength="6000"><?= $aq($lesson['summary_fa']) ?></textarea></label><label><input type="checkbox" name="active" value="1" <?= $lesson['is_published']?'checked':'' ?>> منتشرشده</label><button>ذخیرهٔ درس</button></form></details>
<?php endforeach ?>
<?php foreach ($accountData['materials'] as $row): ?>
<details><summary><?= $aq($row['title_fa']) ?></summary><form method="post"><?= $csrfField ?><input type="hidden" name="edit" value="material"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
<label><input type="checkbox" name="active" value="1" <?= $row['is_published']?'checked':'' ?>> منبع منتشرشده</label><button>ذخیرهٔ منبع</button></form></details>
<?php endforeach ?>
<h2>رسیدهای در انتظار بررسی</h2>
<?php if (!$accountData['payments']): ?><p>رسیدی در انتظار بررسی نیست.</p><?php endif ?>
<?php foreach ($accountData['payments'] as $row): ?>
<form method="post"><?= $csrfField ?><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
<a href="/api/billing/receipt/<?= (int)$row['id'] ?>">مشاهدهٔ رسید <?= (int)$row['id'] ?></a>
<p>مبلغ <?= number_format($row['amount_toman']) ?> تومان · کد پیگیری <bdi><?= $aq($row['tracking_code']) ?></bdi></p>
<label>یادداشت بررسی<input name="admin_note" maxlength="500"></label>
<button name="edit" value="approve">تأیید پرداخت</button><button name="edit" value="reject">رد پرداخت</button></form>
<?php endforeach ?>
<details><summary>تنظیمات مقصد پرداخت عضویت</summary><form method="post"><?= $csrfField ?>
<input type="hidden" name="edit" value="payment-settings">
<label>شمارهٔ کارت مقصد<input name="destination_card_number" inputmode="numeric" dir="ltr" required></label>
<label>نام صاحب کارت<input name="destination_card_owner" maxlength="128" required></label><button>ذخیرهٔ مقصد پرداخت</button></form></details>
