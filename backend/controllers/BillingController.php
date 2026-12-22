<?php
/**
 * QUANTUM CUT — Card-to-Card (کارت‌به‌کارت) Billing & Tiered Subscription Controller
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/../auth.php';

class BillingController {
    public const PLANS = [
        'REGISTRATION_30' => [
            'code' => 'REGISTRATION_30',
            'tier' => 'BASIC_30',
            'title_fa' => 'عضویت پایه (یک‌بار)',
            'amount_toman' => 30000,
            'duration_days' => 0,
            'description_fa' => 'عضویت پایه و دسترسی‌های آموزشی این سطح.'
        ],
        'LAB_100' => [
            'code' => 'LAB_100',
            'tier' => 'LAB_100',
            'title_fa' => 'اشتراک آزمایشگاه کامل (ماهانه)',
            'amount_toman' => 100000,
            'duration_days' => 30,
            'description_fa' => 'دسترسی سطح آزمایشگاه طبق عضویت ثبت‌شده در حساب.'
        ],
        'PRO_250' => [
            'code' => 'PRO_250',
            'tier' => 'PRO_250',
            'title_fa' => 'اشتراک پیشرفته (ماهانه)',
            'amount_toman' => 250000,
            'duration_days' => 30,
            'description_fa' => 'دسترسی سطح پیشرفته طبق عضویت ثبت‌شده در حساب.'
        ]
    ];

    private static function normalizeDigits(string $str): string {
        $persian = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹','٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];
        $latin   = ['0','1','2','3','4','5','6','7','8','9','0','1','2','3','4','5','6','7','8','9'];
        return str_replace($persian, $latin, $str);
    }

    private static function getSettings(): array {
        $rows = DB::fetchAll("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('destination_card_number','destination_card_owner')");
        $map = ['destination_card_number'=>'','destination_card_owner'=>''];
        foreach ($rows as $r) {
            $map[$r['setting_key']] = $r['setting_value'];
        }
        return $map;
    }

    private static function getReceiptDir(): string {
        $base=realpath((string)Config::get('UPLOAD_DIR',''));
        $web=realpath(dirname(__DIR__,2));
        if (!$base || !is_dir($base) || $base===$web ||
            str_starts_with(strtolower($base),strtolower($web . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Configure private receipt storage.');
        }
        $dir=$base . '/receipts';
        if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Storage unavailable.');
        return $dir;
    }

    /**
     * GET /api/billing/info
     */
    public static function getInfo(): void {
        $user = Auth::requireAuth();
        $effectiveTier = Auth::getEffectiveTier($user);
        $settings = self::getSettings();
        $payments = DB::fetchAll(
            "SELECT id, plan_requested, amount_toman, tracking_code, card_last4, status, admin_note, created_at, reviewed_at
             FROM payments WHERE user_id = :uid ORDER BY created_at DESC LIMIT 20",
            ['uid' => (int)$user['id']]
        );
        foreach ($payments as &$p) {
            $p['id'] = (int)$p['id'];
            $p['amount_toman'] = (int)$p['amount_toman'];
            $p['receipt_url'] = '/api/billing/receipt/' . $p['id'];
        }

        echo json_encode([
            'user_tier' => $effectiveTier,
            'is_member' => !empty($user['is_member']),
            'plan_expires_at' => $user['plan_expires_at'] ?? null,
            'ai_daily_limit' => Auth::getAiDailyLimit($effectiveTier, $user['role'] ?? 'student'),
            'ai_daily_count' => (($user['ai_last_reset_date'] ?? '') === date('Y-m-d')) ? (int)($user['ai_daily_count'] ?? 0) : 0,
            'destination_card_number' => $settings['destination_card_number'],
            'destination_card_owner' => $settings['destination_card_owner'],
            'plans' => array_values(self::PLANS),
            'payments' => $payments
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * POST /api/billing/submit (multipart/form-data)
     */
    public static function submitReceipt(array $input): void {
        $user = Auth::requireAuth();
        $userId = (int)$user['id'];

        $settings=self::getSettings();
        if (!$settings['destination_card_number'] || !$settings['destination_card_owner']) {
            http_response_code(409);
            echo json_encode(['detail'=>'اطلاعات مقصد پرداخت هنوز تنظیم نشده است.']);
            return;
        }
        $planReq = strtoupper(trim((string)($input['plan_requested'] ?? $_POST['plan_requested'] ?? '')));
        if (!isset(self::PLANS[$planReq])) {
            http_response_code(400);
            echo json_encode(['detail' => 'طرح انتخاب‌شده نامعتبر است.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $trackingCode = self::normalizeDigits(trim((string)($input['tracking_code'] ?? $_POST['tracking_code'] ?? '')));
        $trackingCode = preg_replace('/\s+/', '', $trackingCode);
        if (strlen($trackingCode) < 4 || strlen($trackingCode) > 64) {
            http_response_code(400);
            echo json_encode(['detail' => 'شماره پیگیری تراکنش باید حداقل ۴ کاراکتر باشد.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $cardLast4 = self::normalizeDigits(trim((string)($input['card_last4'] ?? $_POST['card_last4'] ?? '')));
        if (!preg_match('/^\d{4}$/', $cardLast4)) {
            http_response_code(400);
            echo json_encode(['detail' => 'چهار رقم آخر کارت واریزکننده باید دقیقاً ۴ رقم باشد.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Check duplicate tracking_code before file processing
        $dup = DB::fetchOne("SELECT id FROM payments WHERE tracking_code = :tc LIMIT 1", ['tc' => $trackingCode]);
        if ($dup) {
            http_response_code(409);
            echo json_encode(['detail' => 'این کد پیگیری قبلاً در سامانه ثبت شده است و امکان ثبت مجدد وجود ندارد.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (empty($_FILES['receipt_image']) || $_FILES['receipt_image']['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);
            echo json_encode(['detail' => 'تصویر فیش واریزی ارسال نشده یا در آپلود خطا رخ داده است.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $file = $_FILES['receipt_image'];
        if ($file['size'] > 5 * 1024 * 1024) {
            http_response_code(400);
            echo json_encode(['detail' => 'حجم تصویر رسید نباید بیشتر از ۵ مگابایت باشد.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Strict MIME check using finfo
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($allowedMimes[$mime])) {
            http_response_code(400);
            echo json_encode(['detail' => 'فرمت فایل مجاز نیست. فقط تصاویر JPG، PNG یا WebP پذیرفته می‌شوند.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $ext = $allowedMimes[$mime];
        $dir = self::getReceiptDir();
        $filename = 'receipt_' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $destPath = $dir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            http_response_code(500);
            echo json_encode(['detail'=>'ذخیره فایل انجام نشد.']);
            return;
        }
        @chmod($destPath, 0600);

        $planInfo = self::PLANS[$planReq];
        try {
            $paymentId = DB::insert('payments', [
                'user_id' => $userId,
                'plan_requested' => $planReq,
                'amount_toman' => $planInfo['amount_toman'],
                'tracking_code' => $trackingCode,
                'card_last4' => $cardLast4,
                'receipt_image_path' => $filename,
                'status' => 'PENDING',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            @unlink($destPath);
            http_response_code(409);
            echo json_encode(['detail' => 'کد پیگیری تکراری است.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        echo json_encode([
            'id' => $paymentId,
            'status' => 'PENDING',
            'message_fa' => 'رسید پرداخت با موفقیت ثبت شد و در صف تایید مدیریت قرار گرفت.'
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * GET /api/billing/receipt/{id}
     */
    public static function viewReceipt(int $paymentId): void {
        $user = Auth::requireAuth();
        $payment = DB::fetchOne("SELECT * FROM payments WHERE id = :id", ['id' => $paymentId]);
        if (!$payment) {
            http_response_code(404);
            echo json_encode(['detail' => 'رسید یافت نشد.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (($user['role'] ?? '') !== 'admin' && (int)$payment['user_id'] !== (int)$user['id']) {
            http_response_code(403);
            echo json_encode(['detail' => 'دسترسی غیرمجاز به تصویر رسید.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $safeName = basename((string)$payment['receipt_image_path']);
        $fullPath = self::getReceiptDir() . '/' . $safeName;
        if (!file_exists($fullPath)) {
            http_response_code(404);
            echo json_encode(['detail' => 'فایل تصویر رسید روی دیسک موجود نیست.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($fullPath) ?: 'image/jpeg';
        header_remove('Content-Type');
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
        exit;
    }

    /**
     * GET /api/admin/payments?status=PENDING
     */
    public static function adminListPayments(): void {
        Auth::requireAdmin();
        $status = strtoupper(trim((string)($_GET['status'] ?? 'ALL')));
        $sql = "SELECT p.*, u.username, u.full_name, u.display_name, u.plan_tier AS user_plan_tier, u.is_member AS user_is_member
                FROM payments p
                JOIN users u ON u.id = p.user_id";
        $params = [];
        if (in_array($status, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
            $sql .= " WHERE p.status = :st";
            $params['st'] = $status;
        }
        $sql .= " ORDER BY CASE WHEN p.status = 'PENDING' THEN 0 ELSE 1 END, p.created_at DESC LIMIT 200";
        $rows = DB::fetchAll($sql, $params);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['user_id'] = (int)$r['user_id'];
            $r['amount_toman'] = (int)$r['amount_toman'];
            $r['receipt_url'] = '/api/billing/receipt/' . $r['id'];
        }
        $pendingCount = (int)DB::fetchValue("SELECT COUNT(*) FROM payments WHERE status = 'PENDING'");
        $settings = self::getSettings();

        echo json_encode([
            'payments' => $rows,
            'pending_count' => $pendingCount,
            'settings' => $settings
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * POST /api/admin/payments/{id}/approve
     */
    public static function adminApprovePayment(int $paymentId, array $input): void {
        $admin = Auth::requireAdmin();
        $note = trim((string)($input['admin_note'] ?? 'تایید و فعال‌سازی اشتراک'));

        DB::beginTransaction();
        try {
            $payment = DB::fetchOne("SELECT * FROM payments WHERE id = :id", ['id' => $paymentId]);
            if (!$payment) {
                DB::rollBack();
                http_response_code(404);
                echo json_encode(['detail' => 'رسید پرداخت یافت نشد.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            if ($payment['status'] !== 'PENDING') {
                DB::rollBack();
                http_response_code(400);
                echo json_encode(['detail' => 'این رسید قبلاً بررسی شده است.'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $planCode = $payment['plan_requested'];
            if (!isset(self::PLANS[$planCode])) {
                DB::rollBack();
                http_response_code(400);
                echo json_encode(['detail' => 'طرح درخواستی نامعتبر است.'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $plan = self::PLANS[$planCode];
            $targetUser = DB::fetchOne("SELECT * FROM users WHERE id = :uid", ['uid' => (int)$payment['user_id']]);
            if (!$targetUser) {
                DB::rollBack();
                http_response_code(404);
                echo json_encode(['detail' => 'کاربر مربوطه یافت نشد.'], JSON_UNESCAPED_UNICODE);
                return;
            }

            DB::update('payments', [
                'status' => 'APPROVED',
                'admin_note' => $note,
                'reviewed_at' => date('Y-m-d H:i:s'),
                'reviewed_by' => (int)$admin['id']
            ], 'id = :id', ['id' => $paymentId]);

            $userUpdate = [
                'is_member' => 1,
                'updated_at' => date('Y-m-d H:i:s')
            ];

            if ($planCode === 'REGISTRATION_30') {
                $curTier = Auth::getEffectiveTier($targetUser);
                if ($curTier === 'UNPAID') {
                    $userUpdate['plan_tier'] = 'BASIC_30';
                }
            } else {
                // LAB_100 or PRO_250: 30 days from now or extend active expiration
                $baseTime = time();
                if (!empty($targetUser['plan_expires_at'])) {
                    $expTs = strtotime((string)$targetUser['plan_expires_at']);
                    if ($expTs > $baseTime) {
                        $baseTime = $expTs;
                    }
                }
                $userUpdate['plan_tier'] = $plan['tier'];
                $userUpdate['plan_expires_at'] = date('Y-m-d H:i:s', $baseTime + (30 * 86400));
            }

            DB::update('users', $userUpdate, 'id = :uid', ['uid' => (int)$targetUser['id']]);
            DB::commit();

            echo json_encode([
                'message_fa' => 'پرداخت تایید شد و اشتراک کاربر با موفقیت فعال گردید.',
                'new_tier' => $userUpdate['plan_tier'] ?? $targetUser['plan_tier'],
                'plan_expires_at' => $userUpdate['plan_expires_at'] ?? $targetUser['plan_expires_at'] ?? null
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            DB::rollBack();
            http_response_code(500);
            echo json_encode(['detail' => 'خطا در تایید پرداخت: '], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * POST /api/admin/payments/{id}/reject
     */
    public static function adminRejectPayment(int $paymentId, array $input): void {
        $admin = Auth::requireAdmin();
        $note = trim((string)($input['admin_note'] ?? 'اطلاعات فیش واریزی با تراکنش بانکی مطابقت نداشت.'));
        if ($note === '') {
            $note = 'رسید توسط مدیریت رد شد.';
        }

        $payment = DB::fetchOne("SELECT * FROM payments WHERE id = :id", ['id' => $paymentId]);
        if (!$payment) {
            http_response_code(404);
            echo json_encode(['detail' => 'رسید یافت نشد.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ($payment['status'] !== 'PENDING') {
            http_response_code(400);
            echo json_encode(['detail' => 'این رسید قبلاً بررسی شده است.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $changed=DB::update('payments', [
            'status' => 'REJECTED',
            'admin_note' => $note,
            'reviewed_at' => date('Y-m-d H:i:s'),
            'reviewed_by' => (int)$admin['id']
        ], "id = :id AND status='PENDING'", ['id' => $paymentId]);

        if (!$changed) {
            http_response_code(409);
            echo json_encode(['detail'=>'این رسید قبلاً بررسی شده است.']);
            return;
        }

        echo json_encode(['message_fa' => 'رسید پرداخت رد شد و دلیل به کاربر نمایش داده خواهد شد.'], JSON_UNESCAPED_UNICODE);
    }

    /**
     * POST /api/admin/billing-settings
     */
    public static function adminUpdateSettings(array $input): void {
        Auth::requireAdmin();
        $cardNumber = self::normalizeDigits(trim((string)($input['destination_card_number'] ?? '')));
        $cardOwner = trim((string)($input['destination_card_owner'] ?? ''));
        if (mb_strlen($cardOwner)>128) { http_response_code(422); return; }

        $digitsOnly = preg_replace('/\D/', '', $cardNumber);
        if (strlen($digitsOnly) !== 16) {
            http_response_code(400);
            echo json_encode(['detail' => 'شماره کارت مقصد باید دقیقاً ۱۶ رقم باشد.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $formattedCard = implode('-', str_split($digitsOnly, 4));
        if ($cardOwner === '') {
            http_response_code(400);
            echo json_encode(['detail' => 'نام صاحب کارت نمی‌تواند خالی باشد.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = DB::getConnection()->prepare(
            "INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (:k, :v, CURRENT_TIMESTAMP)
             ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = CURRENT_TIMESTAMP"
        );
        $stmt->execute(['k' => 'destination_card_number', 'v' => $formattedCard]);
        $stmt->execute(['k' => 'destination_card_owner', 'v' => $cardOwner]);

        echo json_encode([
            'message_fa' => 'اطلاعات کارت مقصد با موفقیت به‌روزرسانی شد.',
            'destination_card_number' => $formattedCard,
            'destination_card_owner' => $cardOwner
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * GET /api/simulators/check/{simId}
     */
    public static function checkSimulatorAccess(string $simId): void {
        $user = Auth::requireTier('BASIC_30');
        $effective = Auth::getEffectiveTier($user);
        if (!in_array($simId, Auth::BASIC_PHET_SIMULATORS, true)) {
            if ((Auth::TIER_LEVELS[$effective] ?? 0) < Auth::TIER_LEVELS['LAB_100']) {
                http_response_code(402);
                echo json_encode([
                    'error' => 'TIER_REQUIRED',
                    'required_tier' => 'LAB_100',
                    'current_tier' => $effective,
                    'detail' => 'این شبیه‌ساز ویژه اشتراک آزمایشگاه کامل (۱۰۰,۰۰۰ تومان ماهانه) یا اشتراک پرو است.'
                ], JSON_UNESCAPED_UNICODE);
                return;
            }
        }
        echo json_encode(['allowed' => true, 'sim_id' => $simId, 'tier' => $effective], JSON_UNESCAPED_UNICODE);
    }
}
