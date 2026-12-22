<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/controllers/AuthController.php';
require_once __DIR__ . '/../../backend/controllers/BillingController.php';

function accountEscape(mixed $value): string
{
    return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
}

function accountRedirect(string $url): never
{
    header('Location: ' . $url,true,303);
    exit;
}

function accountBilling(callable $action): array
{
    ob_start();
    try { $action(); $body=ob_get_contents(); }
    finally { ob_end_clean(); }
    $result=json_decode($body,true);
    if (http_response_code() >= 400) throw new AccountProblem($result['detail']??'درخواست انجام نشد.',http_response_code());
    if (!is_array($result)) throw new RuntimeException('Billing unavailable.');
    return $result;
}

header('Cache-Control: private, no-store');
$accountPath=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$accountError=null;
$accountMessage=null;
$accountData=[];
$accountUser=null;
$accountToken='';
try {
    $accountUser=Auth::getCurrentUser();
    $accountToken=Auth::csrfToken();
    $routes=['/account','/account/login','/account/register','/account/profile','/account/password',
        '/account/logout','/account/billing','/account/manage','/account/teacher'];
    if (!in_array($accountPath,$routes,true)) throw new AccountProblem('صفحه پیدا نشد.',404);
    if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD','POST'],true)) throw new AccountProblem('روش درخواست معتبر نیست.',405);
    if (empty($accountUser) && !in_array($accountPath,['/account','/account/login','/account/register'],true)) {
        accountRedirect('/account/login');
    }
    if ($accountUser && !empty($accountUser['must_change_password']) && !in_array($accountPath,['/account/password','/account/logout'],true)) {
        accountRedirect('/account/password');
    }
    if ($accountPath==='/account/manage' && $accountUser['role']!=='admin') throw new AccountProblem('اجازهٔ مدیریت ندارید.',403);
    if ($accountPath==='/account/teacher' && !in_array($accountUser['role'],['teacher','admin','school_admin','super_admin'],true)) {
        throw new AccountProblem('دسترسی ویژهٔ دبیران است.',403);
    }
    if ($accountUser && in_array($accountPath,['/account/login','/account/register'],true)) accountRedirect('/account');
    if ($accountPath==='/account/register' && !Config::getBool('ACCOUNT_SIGNUP_ENABLED',true)) throw new AccountProblem('ساخت حساب اکنون بسته است.',403);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!Auth::csrfValid($_POST['csrf']??null)) throw new AccountProblem('اعتبار فرم پایان یافته است. دوباره تلاش کنید.',403);
        switch ($accountPath) {
            case '/account/login': AuthController::login($_POST); accountRedirect('/account');
            case '/account/register': AuthController::register($_POST); accountRedirect('/account');
            case '/account/password': AuthController::changePassword($_POST); break;
            case '/account/profile': AuthController::updateProfile($_POST); break;
            case '/account/logout': Auth::clearSession(); accountRedirect('/account/login');
            case '/account/billing': accountBilling(fn()=>BillingController::submitReceipt($_POST)); break;
            case '/account/manage':
                require_once __DIR__ . '/manage.php';
                accountAdminSave($_POST);
                break;
            default: throw new AccountProblem('روش درخواست معتبر نیست.',405);
        }
        $_SESSION['account_flash']='تغییرات ذخیره شد.';
        accountRedirect($accountPath);
    }
    if ($accountPath==='/account/logout') accountRedirect('/account');
    $accountMessage=$_SESSION['account_flash']??null;
    unset($_SESSION['account_flash']);
    if ($accountPath==='/account' && $accountUser) {
        require_once dirname(__DIR__) . '/event/web.php';
        $accountData['event']=qcatEventAccount((int)$accountUser['id']);
    }
    if ($accountPath==='/account/register') $accountData['grades']=DB::fetchAll('SELECT id,title_fa FROM grades ORDER BY number');
    if ($accountPath==='/account/billing') $accountData=accountBilling(fn()=>BillingController::getInfo());
    if ($accountPath==='/account/manage') {
        require_once __DIR__ . '/manage.php';
        $accountData=accountAdminData($_GET);
    }
    if ($accountPath==='/account/teacher') {
        $accountData=DB::fetchAll('SELECT c.title_fa AS chapter,e.prompt_fa FROM exercises e JOIN lessons l ON l.id=e.lesson_id JOIN chapters c ON c.id=l.chapter_id WHERE l.is_published=1 ORDER BY c.id,e.id LIMIT 20');
    }
} catch (AccountProblem $problem) {
    http_response_code($problem->getCode()); $accountError=$problem->getMessage();
} catch (Throwable) {
    http_response_code(503); $accountError='سرویس حساب در دسترس نیست. کمی بعد دوباره تلاش کنید.';
}
