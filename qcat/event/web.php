<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/Paradox.php';

function qe(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function qeText(array $values, string $key, int $max=512): string {
    $v = $values[$key] ?? '';
    return is_string($v) && strlen($v) <= $max ? trim($v) : '';
}

function qeMsg(string $title, string $message): string {
    return '<section class="qe"><h1>' . qe($title) . '</h1><p role="status">' . qe($message) . '</p></section>';
}

function qcatEventAccount(int $userId): string {
    $who = Auth::getCurrentUser();
    if (!$who || (int)$who['id'] !== $userId) return '';
    try {
        $row = (new Paradox(DB::getConnection(),null))->own($userId);
        return $row ? '<p>ثبت‌نام شما در مسابقهٔ حضوری پارادوکس ثبت شده است. <a href="/register">مشاهدهٔ رسید</a></p>' : '';
    } catch (Throwable $e) {
        return '<p>بررسی وضعیت ثبت‌نام رویداد فعلاً در دسترس نیست.</p>';
    }
}

function qcatEventPage(string $path): string {
    header('Cache-Control: private, no-store');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $adminPage = in_array($path, ['/admin','/admin/export'], true);
    $title = $adminPage ? 'مدیریت انجمن' : 'ثبت‌نام پارادوکس';
    if (!in_array($path, ['/admin','/admin/export','/register'], true)) { http_response_code(404); return ''; }
    if (!in_array($method, ['GET','POST','HEAD'], true) || ($path === '/admin/export' && $method !== 'POST')) {
        http_response_code(405); header('Allow: ' . ($path === '/admin/export' ? 'POST' : 'GET, HEAD, POST')); return qeMsg($title,'روش درخواست معتبر نیست.');
    }
    try {
        $user = Auth::getCurrentUser();
        if ($adminPage && ($user['role'] ?? '') !== 'admin') {
            http_response_code($user ? 403 : 401);
            return qeMsg($title,'این بخش فقط در دسترس مدیر انجمن است.') . '<p><a href="/account">ورود به حساب</a></p>';
        }
        if ($method === 'POST' && !Auth::csrfValid($_POST['csrf'] ?? null)) {
            http_response_code(403); return qeMsg($title,'نشست معتبر نیست. صفحه را دوباره باز کنید.');
        }
        $db = DB::getConnection();
        $policy = Paradox::readPolicy((string)Config::get('QCAT_PARADOX_POLICY',''));
        $event = new Paradox($db,$policy);
        $error = '';
        try {
            if ($path === '/admin/export') {
                $stream = $event->export($user);
                header('Content-Type: text/csv; charset=UTF-8');
                header('Content-Disposition: attachment; filename="paradox-1405.csv"');
                header('X-Content-Type-Options: nosniff');
                fpassthru($stream); fclose($stream); exit;
            }
            if ($method === 'POST') {
                if ($path === '/register') {
                    $created = $event->enroll($user,$_POST);
                    $_SESSION['qe_notice'] = $created ? 'ثبت‌نام شما با موفقیت ثبت شد.' : 'شما پیش‌تر ثبت‌نام کرده‌اید.';
                } else {
                    $event->configure($user,qeText($_POST,'action'),(int)qeText($_POST,'revision'),qeText($_POST,'time_tehran'));
                    $_SESSION['qe_notice'] = 'وضعیت ثبت‌نام به‌روز شد.';
                }
                header('Location: ' . $path,true,303); exit;
            }
        } catch (ParadoxProblem $e) {
            http_response_code($e->getCode()); $error = $e->getMessage();
        }
        $state = $event->state();
        $receipt = !$adminPage && $user ? $event->own((int)$user['id']) : null;
        $csrf = $user ? Auth::csrfToken() : '';
        $notice = $_SESSION['qe_notice'] ?? ''; unset($_SESSION['qe_notice']);
        $filters = [];
        foreach (['search','grade','class_name'] as $f) $filters[$f] = qeText($_GET,$f);
        if ($adminPage) {
            $list = $event->entries($user,$filters,(int)qeText($_GET,'page'));
        }
        $buffer = ob_get_level();
        ob_start();
        try {
            require __DIR__ . '/view.php';
            return ob_get_clean();
        } catch (Throwable $e) {
            while (ob_get_level() > $buffer) ob_end_clean();
            throw $e;
        }
    } catch (Throwable $e) {
        http_response_code(503);
        return qeMsg($title,'دسترسی به سامانه موقتاً برقرار نیست. وضعیت ثبت‌نام را پس از اتصال دوباره بررسی کنید.');
    }
}
