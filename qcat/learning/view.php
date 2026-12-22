<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';
$learnPage = trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
if (!in_array($learnPage, ['education','lab','library'], true)) return;
$learnUser = Auth::getCurrentUser();
$learnTitles = ['education'=>'آموزش فیزیک', 'lab'=>'آزمایشگاه فیزیک', 'library'=>'کتابخانه'];
$learnSubs = [
    'education'=>'فصل و درس خود را انتخاب کنید و پس از مطالعه، تمرین‌های همان درس را حل کنید.',
    'lab'=>'یک پدیده را انتخاب کنید، متغیرها را تغییر دهید و نتیجه را مقایسه کنید.',
    'library'=>'درسنامه‌های انجمن و کتاب‌های علوم تجربی برای مطالعه و مراجعه.'
];
?>
<section class="learn">
  <header class="learn-head"><h1><?= $learnTitles[$learnPage] ?></h1><p><?= $learnSubs[$learnPage] ?></p></header>
  <?php require __DIR__ . '/' . $learnPage . '.php'; ?>
</section>
