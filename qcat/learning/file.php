<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';

// Only a front-controller route can serve these resources. A filename is never a filesystem path.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    return;
}
$user = Auth::getCurrentUser();
$deny = static function (?array $user): void {
    http_response_code($user ? 403 : 401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'برای دسترسی به این منبع، عضویت معتبر لازم است.';
};
if (preg_match('~^/simulators/phet/([a-z0-9-]+)\.(?:html|php)$~D', (string)$path, $m)) {
    $slug = $m[1] === 'motion-1d' ? 'kinematics-1d' : $m[1];
    foreach (learnSims() as $sim) {
        if ($sim['path'] !== '/simulators/phet/' . $slug . '.php') continue;
        if (!learnCan($user, learnSimTier($sim['id']))) { $deny($user); return; }
        if ($slug !== 'kinematics-1d' && !learnDistributionApproved('phet')) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'اجرای این شبیه‌ساز پس از تأیید مجوز انتشار فعال می‌شود.';
            return;
        }
        // Self-contained offline programs retain their own inline scripts and styles.
        header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline' 'unsafe-eval' blob:; style-src 'unsafe-inline'; img-src data: blob:; font-src data:; media-src data: blob:; worker-src blob:; connect-src data: blob:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
        header('Referrer-Policy: no-referrer');
        if ($_SERVER['REQUEST_METHOD'] === 'HEAD') { header('Content-Type: text/html; charset=utf-8'); return; }
        require dirname(__DIR__, 2) . $sim['path'];
        return;
    }
}
if (preg_match('~^/uploads/materials/([A-Za-z0-9_-]+\.(?:pdf|docx?|pptx?|zip))$~iD', (string)$path, $m)) {
    if (!learnCan($user, 'LAB_100')) { $deny($user); return; }
    $published = DB::fetchColumn('SELECT id FROM supplementary_materials WHERE file_url=:url AND is_published=1', ['url'=>$path]);
    $base = realpath(Config::getUploadDir() . '/materials');
    $stored = $base ? realpath($base . '/' . $m[1]) : false;
    if (!$published || !$stored || dirname($stored) !== $base || !is_file($stored)) { http_response_code(404); return; }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($stored) . '"');
    header('Content-Length: ' . filesize($stored));
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') readfile($stored);
    return;
}
if ($path !== '/learn-file') { http_response_code(404); return; }
$file = null;
$key = learnParam('handout');
if (isset(learnHandouts()[$key])) {
    if (!learnDistributionApproved('association')) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'نسخهٔ کامل پس از تأیید مجوز انتشار در دسترس قرار می‌گیرد.';
        return;
    }
    $file = __DIR__ . '/private/' . $key . '.pdf';
} elseif (($id = filter_var(learnParam('book'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) !== false) {
    if (!learnCan($user, 'BASIC_30')) { $deny($user); return; }
    $book = DB::fetchOne('SELECT b.grade_id, t.stored_path FROM books b JOIN textbook_sources t ON b.id=t.book_id WHERE b.id=:id', ['id'=>$id]);
    if ($book && !learnGradeAllowed($user, (int)$book['grade_id'])) { $deny($user); return; }
    $name = $book ? learnBookFile($book) : null;
    if ($name) $file = dirname(__DIR__, 2) . '/data/textbooks/' . $name;
}
if (!$file || !is_file($file)) { http_response_code(404); return; }
$asAttachment = learnParam('dl') !== '';
header('Content-Type: application/pdf');
header('Content-Disposition: ' . ($asAttachment ? 'attachment' : 'inline') . '; filename="' . basename($file) . '"');
header('Content-Length: ' . filesize($file));
if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') readfile($file);
