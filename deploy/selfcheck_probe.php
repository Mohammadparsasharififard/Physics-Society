<?php
/**
 * QUANTUM CUT — single-request self-check probe (one process per request).
 * Prints "STATUS:<code>" then the response body on stdout; diagnostics stay
 * on stderr. Called by deploy/local_setup.php only.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 2) { fwrite(STDERR, "usage: selfcheck_probe.php <uri> [method]\n"); exit(2); }

$uri = (string)$argv[1];
$_SERVER['REQUEST_URI'] = $uri;
$_SERVER['REQUEST_METHOD'] = $argv[2] ?? 'GET';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_GET = $_POST = $_COOKIE = [];
if (str_contains($uri, '?')) {
    parse_str(explode('?', $uri, 2)[1], $_GET);
}

ini_set('display_errors', 'stderr');
error_reporting(E_ALL);

$level = ob_get_level();
$emitted = false; // guards the shutdown flush against double output

// Pages that redirect call header(...); exit; — flush what we have on shutdown.
register_shutdown_function(static function () use ($level, &$emitted): void {
    if ($emitted) return;
    $body = '';
    while (ob_get_level() > $level) $body = ob_get_clean() . $body;
    $emitted = true;
    fwrite(STDOUT, 'STATUS:' . (http_response_code() ?: 200) . "\n");
    fwrite(STDOUT, $body);
});

ob_start();
try {
    require dirname(__DIR__) . '/router.php';
} catch (Throwable $e) {
    while (ob_get_level() > $level) ob_end_clean();
    fwrite(STDERR, 'THROWN ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n");
}
$body = '';
while (ob_get_level() > $level) $body = ob_get_clean() . $body;
$emitted = true;

fwrite(STDOUT, 'STATUS:' . (http_response_code() ?: 200) . "\n");
fwrite(STDOUT, $body);
