<?php declare(strict_types=1); ?>
<section class="qe">
<?php if (!$adminPage): ?>
    <a class="qe-back" href="/paradox">جزئیات مسابقهٔ پارادوکس</a>
    <h1>ثبت‌نام پارادوکس</h1>
    <div class="qe-columns">
    <div class="qe-main">
<?php else: ?>
    <h1>مدیریت انجمن</h1>
    <nav class="qe-tabs" aria-label="بخش‌های مدیریت">
        <a href="/admin" aria-current="page">ثبت‌نام‌ها</a>
        <a href="/account/manage">کاربران، منابع و پرداخت‌ها</a>
    </nav>
<?php endif ?>
<?php if ($error): ?><p class="qe-error" role="alert"><?= qe($error) ?></p><?php endif ?>
<?php if ($notice): ?><p class="qe-status" role="status"><?= qe($notice) ?></p><?php endif ?>
<?php if (!$adminPage): ?>
    <?php if ($receipt): ?>
        <h2>رسید ثبت‌نام</h2>
        <p>ثبت‌نام شما در مسابقهٔ حضوری پارادوکس ثبت شده است.</p>
        <dl class="qe-details">
        <?php foreach (Paradox::FIELDS as $field=>$label): if ($receipt[$field] !== null): ?>
            <dt><?= qe($label) ?></dt><dd><?= qe($receipt[$field]) ?></dd>
        <?php endif; endforeach ?>
        <dt>زمان ثبت به وقت تهران</dt><dd><bdi><?= qe(Paradox::tehran((int)$receipt['registered_at'])) ?></bdi></dd></dl>
    <?php elseif ($state['status'] === 'pending'): ?>
        <h2>ثبت‌نام هنوز باز نشده است</h2>
        <p>پس از تأیید ساعت پایان، اطلاعات موردنیاز و شرایط شرکت از سوی مدرسه، فرم در همین صفحه فعال می‌شود.</p>
    <?php elseif ($state['status'] === 'closed'): ?>
        <h2>ثبت‌نام پایان یافته است</h2><p>آزمون روز ۲۲ آذر ۱۴۰۵ به‌صورت حضوری برگزار می‌شود.</p>
        <?php if (!$user): ?><a href="/account">ورود برای مشاهدهٔ ثبت‌نام قبلی</a><?php endif ?>
    <?php else: ?>
        <h2>شرایط شرکت</h2><p class="qe-terms"><?= qe($policy['terms']) ?></p>
        <p>پایان ثبت‌نام ۱۸ آذر ۱۴۰۵، ساعت <bdi><?= qe($policy['time_tehran']) ?></bdi> به وقت تهران است.</p>
        <?php if (!$user): ?><a class="qe-button" href="/account">ورود به حساب دانش‌آموزی</a>
        <?php elseif ($user['role'] !== 'student'): ?><p>طبق شرایط تأییدشده، ثبت‌نام با حساب دانش‌آموزی انجام می‌شود.</p>
        <?php else: ?>
        <form method="post" action="/register" class="qe-form">
            <input type="hidden" name="csrf" value="<?= qe($csrf) ?>"><input type="hidden" name="policy" value="<?= qe($policy['hash']) ?>">
            <?php foreach ($policy['fields'] as $field=>$mode): ?>
                <?php if ($field === 'class_name'): ?>
                <label>کلاس<?= $mode === 'optional' ? ' (اختیاری)' : '' ?><input name="class_name" maxlength="128" value="<?= qe(qeText($_POST,'class_name')) ?>" <?= $mode === 'required' ? 'required' : '' ?>></label>
                <?php else: ?>
                <p><?= qe(Paradox::FIELDS[$field]) ?> در حساب شما <strong><?= qe(($field === 'full_name' ? $user['full_name'] : $user['grade_title_fa']) ?: 'تکمیل نشده') ?></strong></p>
                <?php endif ?>
            <?php endforeach ?>
            <a href="/account">ویرایش مشخصات حساب</a>
            <label class="qe-check"><input type="checkbox" name="accept" value="yes" required>شرایط شرکت و مشخصات بالا را تأیید می‌کنم.</label>
            <button type="submit">تأیید و ثبت‌نام</button>
        </form>
        <?php endif ?>
    <?php endif ?>
    </div><aside class="qe-facts" aria-label="زمان و شیوهٔ برگزاری">
        <h2>مسابقهٔ حضوری</h2><p>فصل اول · تحلیل فیزیک در سینما</p><dl class="qe-details"><dt>مهلت ثبت‌نام</dt><dd>۱۸ آذر ۱۴۰۵</dd><dt>برگزاری آزمون</dt><dd>۲۲ آذر ۱۴۰۵</dd></dl>
        <p>لینک سایت در گروه اطلاع‌رسانی شاد است</p>
    </aside></div>
<?php else: ?>
    <h2>ثبت‌نام‌های پارادوکس</h2>
    <p>وضعیت فعلی <strong><?= ['pending'=>'در انتظار تأیید','open'=>'باز','closed'=>'بسته'][$state['status']] ?></strong></p>
    <?php if ($state['cutoff'] !== null): ?><p>مهلت تنظیم‌شده به وقت تهران <bdi><?= qe(Paradox::tehran((int)$state['cutoff'])) ?></bdi></p><?php endif ?>
    <div class="qe-tools">
    <?php if ($state['status'] !== 'closed' && $policy): ?>
        <details><summary>تنظیم مهلت ثبت‌نام</summary>
        <form method="post" action="/admin" class="qe-form"><input type="hidden" name="csrf" value="<?= qe($csrf) ?>"><input type="hidden" name="revision" value="<?= (int)$state['revision'] ?>"><input type="hidden" name="action" value="configure">
        <p>ساعت تأییدشدهٔ مدرسه برای ۱۸ آذر <bdi><?= qe($policy['time_tehran']) ?></bdi> است. با ذخیرهٔ مهلت، فرم ثبت‌نام فعال می‌شود.</p>
        <label>ساعت پایان به وقت تهران<input type="time" name="time_tehran" required value="<?= qe($policy['time_tehran']) ?>"></label><button>ثبت مهلت تأییدشده</button></form></details>
    <?php elseif ($state['status'] === 'pending'): ?><p>تأییدیهٔ رسمی ساعت، فیلدها و شرایط شرکت هنوز تنظیم نشده است.</p><?php endif ?>
    <?php if ($state['status'] !== 'closed' && $state['cutoff'] !== null): ?>
        <details><summary>بستن ثبت‌نام</summary><p>پس از بستن، ثبت درخواست جدید متوقف و خروجی کامل فعال می‌شود.</p><form method="post" action="/admin"><input type="hidden" name="csrf" value="<?= qe($csrf) ?>"><input type="hidden" name="revision" value="<?= (int)$state['revision'] ?>"><button name="action" value="close">تأیید بستن ثبت‌نام</button></form></details>
    <?php endif ?>
    <?php if ($state['status'] === 'closed'): ?><form method="post" action="/admin/export"><input type="hidden" name="csrf" value="<?= qe($csrf) ?>"><button>دریافت فهرست کامل CSV</button></form><?php endif ?>
    </div><h2>فهرست شرکت‌کنندگان</h2>
    <form method="get" action="/admin" class="qe-filter">
        <label>نام یا شناسهٔ حساب<input name="search" value="<?= qe($filters['search']) ?>"></label>
        <label>پایه<input name="grade" value="<?= qe($filters['grade']) ?>"></label>
        <label>کلاس<input name="class_name" value="<?= qe($filters['class_name']) ?>"></label>
        <button>اعمال فیلتر</button><a href="/admin">پاک کردن فیلترها</a>
    </form>
    <p><?= (int)$list['total'] ?> رکورد در این فهرست</p>
    <?php foreach ($list['rows'] as $row): ?>
    <details class="qe-entry"><summary><?= qe($row['full_name'] ?? ('حساب ' . $row['user_id'])) ?> <small><?= qe($row['grade']) ?> <?= qe($row['class_name']) ?></small></summary>
    <dl class="qe-details"><dt>شناسهٔ حساب</dt><dd><?= (int)$row['user_id'] ?></dd><dt>زمان ثبت به وقت تهران</dt><dd><bdi><?= qe(Paradox::tehran((int)$row['registered_at'])) ?></bdi></dd></dl></details>
    <?php endforeach; if (!$list['rows']): ?><p>ثبت‌نامی برای نمایش وجود ندارد.</p><?php endif ?>
    <?php $pageArgs = $filters; $page=$list['page']; $pages=$list['pages']; require __DIR__ . '/pages.php'; ?>
<?php endif ?>
</section>
