<?php
declare(strict_types=1);

require_once __DIR__ . '/qcat/routes.php';
ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: camera=(), geolocation=(), microphone=()');
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; frame-src 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'; base-uri 'none'");

set_exception_handler(static function (Throwable $error): void {
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code(503);
    header('Cache-Control: private, no-store');
    header('Content-Type: text/html; charset=UTF-8');
    error_log('Quantum Cat request failed: ' . get_class($error));
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>خطای سرویس</title><h1>این بخش موقتاً در دسترس نیست.</h1><p>اگر فرمی فرستادید، پیش از ارسال دوباره وضعیت آن را بررسی کنید.</p><a href="/">خانه</a></html>';
});

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = is_string($path) ? rawurldecode($path) : '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($path === '/index.php') $path = '/';
if ($path === '/sw.js' || $path === '/sw.js.php') {
    header('Content-Type: application/javascript; charset=utf-8');
    header('Service-Worker-Allowed: /');
    readfile(__DIR__ . '/qcat/sw-retire.js');
    return;
}
if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/api/index.php';
    return;
}
if ($path === '/learn-file' || preg_match('~^/simulators/phet/[a-z0-9-]+\.(?:php|html)$~D', $path)
    || preg_match('~^/uploads/materials/[^/\\\\\x00]+$~Du', $path)) {
    require __DIR__ . '/qcat/learning/file.php';
    return;
}
if ($path === '/assets/katex/katex.min.js.php') {
    require __DIR__ . '/assets/katex/katex.min.js.php';
    return;
}

$asset = preg_match('~^/qcat/(?:(?:shell\.(?:css|js)|no-script\.css)|(?:type/[a-z0-9-]+\.(?:css|woff2))|(?:art/[a-z0-9-]+\.(?:webp|css|js))|(?:learning/(?:covers/)?[a-z0-9_-]+\.(?:css|js|webp))|(?:event/event\.css)|(?:account/account\.css))$~D',$path);
if ($asset && is_file(__DIR__ . $path) && in_array($method,['GET','HEAD'],true)) {
    $mime = ['css'=>'text/css; charset=utf-8','js'=>'application/javascript; charset=utf-8','webp'=>'image/webp','woff2'=>'font/woff2'];
    header('Content-Type: ' . $mime[pathinfo($path, PATHINFO_EXTENSION)]);
    header('Cache-Control: public, max-age=3600');
    if ($method !== 'HEAD') readfile(__DIR__ . $path);
    return;
}
if (!isset(qcPages()[$path])) {
    http_response_code(404);
    $path = '/404';
} elseif ($method !== 'GET' && $method !== 'HEAD'
    && !($method === 'POST' && (in_array($path,['/register','/admin','/admin/export','/education'],true) || str_starts_with($path,'/account')))) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    return;
}
ob_start();
require __DIR__ . '/index.php';

