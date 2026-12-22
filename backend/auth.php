<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';

final class Auth
{
    public const TIER_LEVELS = ['UNPAID'=>0, 'BASIC_30'=>1, 'LAB_100'=>2, 'PRO_250'=>3];
    public const BASIC_PHET_SIMULATORS = ['circuit-dc','pendulum-lab','projectile-motion','energy-skate','energy-skate-park','calculus-grapher'];

    private static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        $local = in_array(Config::get('APP_ENV'), ['staging','test'], true)
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_name('qcat_session');
        session_set_cookie_params(['lifetime'=>0, 'path'=>'/', 'secure'=>!$local, 'httponly'=>true, 'samesite'=>'Lax']);
        session_cache_limiter('');
        if (!session_start()) throw new RuntimeException('Session unavailable.');
    }

    public static function csrfToken(): string
    {
        self::start();
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function csrfValid(mixed $token): bool
    {
        return is_string($token) && hash_equals(self::csrfToken(), $token);
    }

    public static function establish(array $user): void
    {
        self::start();
        if (!session_regenerate_id(true)) throw new RuntimeException('Session rotation failed.');
        $_SESSION = [
            'uid'=>(int)$user['id'], 'credential'=>hash('sha256', $user['hashed_password']),
            'revision'=>(int)($user['auth_revision']??0), 'born'=>time(), 'last'=>time(), 'csrf'=>bin2hex(random_bytes(32))
        ];
    }

    public static function clearSession(): void
    {
        self::start();
        $_SESSION = [];
        $opts = session_get_cookie_params();
        unset($opts['lifetime']);
        $opts['expires'] = time() - 86400;
        setcookie(session_name(), '', $opts);
        session_destroy();
    }

    public static function getCurrentUser(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE && empty($_COOKIE['qcat_session'])) return null;
        self::start();
        if (empty($_SESSION['uid'])) return null;
        if (time() - $_SESSION['last'] >= 1800 || time() - $_SESSION['born'] >= 43200) {
            self::clearSession();
            return null;
        }
        $user = DB::fetchOne('SELECT u.*, p.grade_id,p.student_number,p.bio,p.avatar_url,g.title_fa AS grade_title_fa
            FROM users u LEFT JOIN student_profiles p ON p.user_id=u.id LEFT JOIN grades g ON g.id=p.grade_id
            WHERE u.id=:id AND u.is_active=1', ['id'=>$_SESSION['uid']]);
        if (!$user || (int)($user['auth_revision']??0)!==($_SESSION['revision']??null) || !hash_equals($_SESSION['credential'], hash('sha256', $user['hashed_password']))) {
            self::clearSession();
            return null;
        }
        $_SESSION['last'] = time();
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (!empty($user['must_change_password']) && !in_array($path, [
            '/account','/account/password','/account/logout','/api/auth/change-password','/api/auth/me','/api/auth/logout'
        ], true)) return null;
        return $user;
    }

    public static function requireAuth(): array
    {
        return self::getCurrentUser() ?? self::deny(401, 'ابتدا وارد حساب خود شوید.');
    }

    public static function requireRole(array|string $roles): array
    {
        $user = self::requireAuth();
        if (!in_array($user['role'], [...(array)$roles,'admin'], true)) self::deny(403, 'اجازهٔ دسترسی ندارید.');
        return $user;
    }

    public static function requireAdmin(): array { return self::requireRole('admin'); }

    public static function getEffectiveTier(array $user): string
    {
        if (in_array($user['role'] ?? '', ['admin','teacher'], true)) return 'PRO_250';
        $tier = strtoupper($user['plan_tier'] ?? 'UNPAID');
        if (!isset(self::TIER_LEVELS[$tier])) $tier = 'UNPAID';
        if (in_array($tier, ['PRO_250','LAB_100'], true) && !empty($user['plan_expires_at'])
            && strtotime($user['plan_expires_at']) <= time()) $tier = 'UNPAID';
        return $tier === 'UNPAID' && !empty($user['is_member']) ? 'BASIC_30' : $tier;
    }

    public static function requireTier(string $minTier): array
    {
        $user = self::requireAuth();
        if (!isset(self::TIER_LEVELS[$minTier]) || self::TIER_LEVELS[self::getEffectiveTier($user)] < self::TIER_LEVELS[$minTier]) {
            self::deny(402, 'دسترسی این منبع در عضویت فعلی شما فعال نیست.');
        }
        return $user;
    }

    public static function getAiDailyLimit(string $tier,string $role='student'): int
    {
        if (in_array($role,['admin','teacher'],true)) return 9999;
        return ['BASIC_30'=>5,'LAB_100'=>30,'PRO_250'=>200][$tier] ?? 0;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    public static function verifyPassword(string $password,string $hash, string $username=''): bool
    {
        return password_verify($password, $hash);
    }

    public static function formatUser(array $user): array
    {
        $out = array_intersect_key($user,array_flip(['id','username','full_name','display_name','email','role','grade_id',
            'grade_title_fa','student_number','is_member','plan_expires_at','must_change_password']));
        $out['plan_tier'] = self::getEffectiveTier($user);
        return $out;
    }

    private static function deny(int $status,string $message): never
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['detail'=>$message],JSON_UNESCAPED_UNICODE);
        exit;
    }
}
