<?php
declare(strict_types=1);
if (!isset($path)) { require __DIR__ . '/router.php'; return; }
require_once __DIR__ . '/qcat/routes.php';
header('Content-Type: text/html; charset=UTF-8');
$publicPages = ['/'=>'home','/events'=>'events','/paradox'=>'paradox','/about'=>'about'];
if (isset($publicPages[$path])) {
    // Public editorial documents contain no forms, cookies, or individualized content.
    header('Cache-Control: public, max-age=0, must-revalidate');
    readfile(__DIR__ . '/qcat/public-pages/' . $publicPages[$path] . '.html');
    return;
}
$title = qcPages()[$path] ?? 'صفحه پیدا نشد';
$assets = '';
if (str_starts_with($path, '/account')) {
    require __DIR__ . '/qcat/account/handle.php';
    $assets = '<link rel="stylesheet" href="/qcat/account/account.css">';
    ob_start();
    require __DIR__ . '/qcat/account/page.php';
    $content = ob_get_clean();
} elseif (in_array($path, ['/register','/admin','/admin/export'], true)) {
    require_once __DIR__ . '/qcat/event/web.php';
    $assets = '<link rel="stylesheet" href="/qcat/event/event.css">';
    $content = qcatEventPage($path);
} elseif (in_array($path, ['/education','/lab','/library'], true)) {
    $assets = '<link rel="stylesheet" href="/qcat/learning/learning.css">';
    ob_start();
    require __DIR__ . '/qcat/learning/view.php';
    $content = ob_get_clean();
} else {
    $content = '<section class="qc-editorial"><h1>صفحه پیدا نشد</h1><a class="qc-link" href="/">بازگشت به خانه</a></section>';
}
$navigation = '';
$active = $path === '/register' ? '/events' : $path;
foreach (json_decode(file_get_contents(__DIR__ . '/qcat/navigation.json'), true, 8, JSON_THROW_ON_ERROR) as $url => $label) {
    $current = $url === $active ? ' aria-current="page"' : '';
    $navigation .= '<a href="' . qcEscape($url) . '"' . $current . '>' . qcEscape($label) . '</a>';
}
echo strtr(file_get_contents(__DIR__ . '/qcat/layout.html'), [
    '{{title}}'=>qcEscape($title), '{{assets}}'=>$assets,
    '{{navigation}}'=>$navigation, '{{content}}'=>$content,
]);
