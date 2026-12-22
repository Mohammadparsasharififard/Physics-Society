<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/controllers/AuthController.php';
require_once __DIR__ . '/../backend/controllers/BillingController.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
try {
    $input = $_POST;
    if (!in_array($method,['GET','HEAD'],true)) {
        if (str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json')) {
            $raw=file_get_contents('php://input',false,null,0,32769);
            if (strlen($raw)>32768) throw new AccountProblem('درخواست بیش از حد بزرگ است.',413);
            $input=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            if (!is_array($input)) throw new AccountProblem('ساختار درخواست معتبر نیست.',400);
        }
        if (!Auth::csrfValid($_SERVER['HTTP_X_CSRF_TOKEN']??$input['csrf']??null)) {
            throw new AccountProblem('صفحه را تازه کنید و دوباره تلاش کنید.',403);
        }
    }
    switch ($method . ' ' . $path) {
        case 'GET /api/auth/csrf': $result=['csrf'=>Auth::csrfToken()]; break;
        case 'POST /api/auth/login': $result=['user'=>AuthController::login($input),'csrf'=>Auth::csrfToken()]; break;
        case 'POST /api/auth/register': $result=['user'=>AuthController::register($input),'csrf'=>Auth::csrfToken()]; http_response_code(201); break;
        case 'GET /api/auth/me': $result=Auth::formatUser(Auth::requireAuth()); break;
        case 'PUT /api/auth/profile': $result=AuthController::updateProfile($input); break;
        case 'POST /api/auth/change-password': $result=AuthController::changePassword($input)+['csrf'=>Auth::csrfToken()]; break;
        case 'POST /api/auth/logout': Auth::clearSession(); http_response_code(204); return;
        case 'GET /api/billing/info': BillingController::getInfo(); return;
        case 'POST /api/billing/submit': BillingController::submitReceipt($input); return;
        case 'GET /api/admin/payments': BillingController::adminListPayments(); return;
        case 'POST /api/admin/billing-settings': BillingController::adminUpdateSettings($input); return;
        default:
            if ($method==='GET' && preg_match('~^/api/billing/receipt/([1-9][0-9]*)$~D',$path,$match)) {
                BillingController::viewReceipt((int)$match[1]); return;
            }
            if ($method==='POST' && preg_match('~^/api/admin/payments/([1-9][0-9]*)/(approve|reject)$~D',$path,$match)) {
                if ($match[2]==='approve') BillingController::adminApprovePayment((int)$match[1],$input);
                else BillingController::adminRejectPayment((int)$match[1],$input);
                return;
            }
            throw new AccountProblem('مسیر پیدا نشد.',404);
    }
    echo json_encode($result,JSON_UNESCAPED_UNICODE);
} catch (JsonException) {
    http_response_code(400); echo json_encode(['detail'=>'ساختار JSON معتبر نیست.'],JSON_UNESCAPED_UNICODE);
} catch (AccountProblem $e) {
    http_response_code($e->getCode()); echo json_encode(['detail'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(503); echo json_encode(['detail'=>'سرویس در دسترس نیست.'],JSON_UNESCAPED_UNICODE);
}
