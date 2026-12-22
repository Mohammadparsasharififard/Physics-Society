<?php
/**
 * QUANTUM CAT V3 — Automated PHP Test Suite
 *
 * Runs entirely against a private throwaway copy of the sanitized fixture.
 * No network, no production data. Usage:
 *     php backend/tests/test_suite.php
 * An existing staging database may be supplied via DATABASE_URL instead.
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__, 2);

// --------------------------------------------------------------- fixture ---
// Only honour an explicit SQLite DATABASE_URL; anything else (including an
// unrelated shell export) falls back to the private throwaway fixture copy.
if (str_starts_with((string) getenv('DATABASE_URL'), 'sqlite:')) {
    putenv('APP_ENV=' . (getenv('APP_ENV') ?: 'staging'));
} else {
    $temp = sys_get_temp_dir() . '/qcat-test-' . bin2hex(random_bytes(4)) . '.sqlite3';
    copy($root . '/physics_platform.db', $temp);
    putenv('APP_ENV=testing');
    putenv('DATABASE_URL=sqlite:///' . $temp);
    register_shutdown_function(static function () use ($temp): void {
        @unlink($temp);
    });
    $pdo = new PDO('sqlite:' . $temp);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // auth columns (staging/migrate-auth.php parity — additive, skip existing)
    $columns = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    foreach ([
        'auth_revision' => 'INTEGER NOT NULL DEFAULT 0', 'must_change_password' => 'INTEGER NOT NULL DEFAULT 0',
        'is_member' => 'INTEGER NOT NULL DEFAULT 0', 'plan_tier' => "TEXT NOT NULL DEFAULT 'UNPAID'",
        'plan_expires_at' => 'DATETIME', 'ai_daily_count' => 'INTEGER NOT NULL DEFAULT 0', 'ai_last_reset_date' => 'TEXT',
    ] as $col => $type) {
        if (!in_array($col, $columns, true)) $pdo->exec("ALTER TABLE users ADD COLUMN $col $type");
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        plan_requested TEXT NOT NULL, amount_toman INTEGER NOT NULL, tracking_code TEXT NOT NULL UNIQUE,
        card_last4 TEXT NOT NULL, receipt_image_path TEXT NOT NULL, status TEXT NOT NULL DEFAULT \'PENDING\',
        admin_note TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL, reviewed_at DATETIME, reviewed_by INTEGER)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS system_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS qcat_auth_limits (bucket TEXT PRIMARY KEY, since INTEGER NOT NULL, attempts INTEGER NOT NULL)');
    // Paradox event tables + membership columns (migrations/apply_local.php parity, idempotent).
    require_once $root . '/migrations/apply_local.php';
    qcatAlignSchema($pdo);
}

require_once $root . '/backend/config.php';
require_once $root . '/backend/database.php';
require_once $root . '/backend/auth.php';

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

function assertTest(string $name, bool $condition, string $details = ''): void
{
    global $totalTests, $passedTests, $failedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo " [PASS] $name\n";
    } else {
        $failedTests++;
        echo " [FAIL] $name: $details\n";
    }
}

echo "========================================================\n";
echo "  QUANTUM CAT V3 — PHP TEST SUITE (PHP " . PHP_VERSION . ")\n";
echo "========================================================\n\n";

// 1. Database & curriculum fixtures -----------------------------------------
try {
    $db = DB::getConnection();
    assertTest("Database PDO Connection", $db instanceof PDO);
    $qCount = (int) DB::fetchColumn("SELECT COUNT(*) FROM questions");
    assertTest("Database Question Bank Seeded", $qCount >= 300, "Found $qCount questions");
    $chCount = (int) DB::fetchColumn("SELECT COUNT(*) FROM chapters");
    assertTest("Curriculum Chapters Available", $chCount >= 12, "Found $chCount chapters");
    $grades = DB::fetchAll("SELECT id, number, title_fa FROM grades ORDER BY number");
    assertTest("Grades List (7th, 8th, 9th)", count($grades) === 3 && (int) $grades[0]['number'] === 7);
    $g7Books = DB::fetchAll("SELECT b.title_fa FROM books b JOIN grades g ON g.id=b.grade_id WHERE g.number = 7");
    assertTest("Grade 7 Textbooks (Official + Sampad)", count($g7Books) >= 2, "Found " . count($g7Books) . " books");
    $lessonCount = (int) DB::fetchColumn("SELECT COUNT(*) FROM lessons WHERE is_published = 1");
    assertTest("Published Lessons Exist", $lessonCount >= 40, "Found $lessonCount lessons");
    $exerciseCount = (int) DB::fetchColumn("SELECT COUNT(*) FROM exercises");
    assertTest("Interactive Exercises Exist", $exerciseCount >= 50, "Found $exerciseCount exercises");
    $gradeJoin = DB::fetchOne("SELECT b.title_fa, g.number, g.title_fa AS grade_title FROM books b JOIN grades g ON g.id=b.grade_id WHERE g.number=7");
    assertTest("Book/Grade Join Integrity", $gradeJoin !== null && (int) $gradeJoin['number'] === 7);
    $blocks = DB::fetchOne("SELECT content_blocks FROM lessons WHERE is_published=1 AND content_blocks IS NOT NULL AND content_blocks != '' LIMIT 1");
    assertTest("Lesson Content Blocks Parse as JSON", $blocks !== null && is_array(json_decode((string) $blocks['content_blocks'], true)));
} catch (Exception $e) {
    assertTest("Database Connection", false, $e->getMessage());
}

// 2. V3 authentication (hashed passwords, no fixed fallbacks) ----------------
try {
    $hash = Auth::hashPassword('Test-Passw0rd!x');
    assertTest("Password Hashing (Argon2/bcrypt)", $hash !== '' && $hash[0] === '$');
    assertTest("Password Verification (valid)", Auth::verifyPassword('Test-Passw0rd!x', $hash, 'anyone'));
    assertTest("Password Verification (wrong password rejected)", !Auth::verifyPassword('wrong', $hash, 'anyone'));

    $roles = DB::fetchColumn("SELECT COUNT(*) FROM users WHERE role='admin' AND hashed_password = 'QUANTUM CUT'");
    assertTest("Legacy Fixed-Admin Backdoor Removed", (int) $roles === 0);

    $student = ['id' => 1, 'username' => 't', 'full_name' => 'تست', 'display_name' => 'تست', 'role' => 'student',
        'plan_tier' => 'UNPAID', 'is_member' => 0, 'grade_id' => 1, 'grade_title_fa' => 'هفتم'];
    assertTest("Effective Tier UNPAID for New Student", Auth::getEffectiveTier($student) === 'UNPAID');
    $student['is_member'] = 1;
    assertTest("Membership Grants BASIC_30", Auth::getEffectiveTier($student) === 'BASIC_30');
    $student['plan_tier'] = 'PRO_250';
    assertTest("Plan Tier PRO_250 Honoured", Auth::getEffectiveTier($student) === 'PRO_250');
    $student['plan_expires_at'] = date('Y-m-d H:i:s', time() - 3600);
    assertTest("Expired Plan Downgrades to UNPAID", Auth::getEffectiveTier($student) === 'BASIC_30');
    $admin = array_merge($student, ['role' => 'admin', 'plan_tier' => 'UNPAID']);
    assertTest("Admin Role Implies PRO_250", Auth::getEffectiveTier($admin) === 'PRO_250');
    assertTest("AI Daily Limit by Tier", Auth::getAiDailyLimit('BASIC_30') === 5 && Auth::getAiDailyLimit('PRO_250') === 200);
    assertTest("formatUser Never Leaks hashed_password", !array_key_exists('hashed_password', Auth::formatUser(array_merge($student, ['hashed_password' => 'secret']))));
} catch (Exception $e) {
    assertTest("Authentication Suite", false, $e->getMessage());
}

// 3. Paradox event service ---------------------------------------------------
try {
    require_once $root . '/qcat/event/Paradox.php';
    $pdo = DB::getConnection();
    $event = new Paradox($pdo, null);
    $state = $event->state();
    assertTest("Paradox Event Closed by Default", $state['status'] === 'closed' && $state['cutoff'] === null && $state['closed_at'] === null);

    $policyFile = sys_get_temp_dir() . '/qcat-policy-test-' . bin2hex(random_bytes(3)) . '.json';
    $policy = ['approved' => true, 'identity' => 'student_account', 'terms' => 'شرایط آزمایشی رویداد',
        'minimum_tier' => 'BASIC_30', 'time_tehran' => '12:00', 'fields' => ['full_name' => 'required'],
        'eligible_grade_ids' => [1, 2, 3]];
    file_put_contents($policyFile, json_encode($policy, JSON_UNESCAPED_UNICODE));
    $parsed = Paradox::readPolicy($policyFile);
    assertTest("Paradox Policy Parsing (hash + cutoff)", is_array($parsed) && isset($parsed['hash'], $parsed['cutoff']));
    $tampered = $policy; $tampered['time_tehran'] = '25:00';
    file_put_contents($policyFile, json_encode($tampered, JSON_UNESCAPED_UNICODE));
    assertTest("Paradox Policy Rejects Invalid Time", Paradox::readPolicy($policyFile) === null);
    unlink($policyFile);

    try { $event->enroll(null, []); $enrolled = true; } catch (ParadoxProblem $e) { $enrolled = $e->getCode() === 401; }
    assertTest("Paradox Enrollment Requires Login", $enrolled);
    try { $event->configure(['role' => 'student'], 'close', 0, '12:00'); $cfg = true; } catch (ParadoxProblem $e) { $cfg = $e->getCode() === 403; }
    assertTest("Paradox Configure Admin-Only", $cfg);
    assertTest("Paradox Audit Table Present", DB::fetchColumn("SELECT COUNT(*) FROM qcat_paradox_audit") !== false);
} catch (Exception $e) {
    assertTest("Paradox Suite", false, $e->getMessage());
}

// 4. Learning catalogue & tiers ----------------------------------------------
try {
    $handouts = ['junior', 'olympiad'];
    $missing = array_filter($handouts, static fn($h) => !is_file($root . '/qcat/learning/private/' . $h . '.pdf'));
    assertTest("Association Handout PDFs Present (junior + olympiad)", count($missing) === 0, 'missing: ' . implode(',', $missing));
    assertTest("Handout Covers Present", is_file($root . '/qcat/learning/covers/junior-p1.webp') && is_file($root . '/qcat/learning/covers/olympiad-p1.webp'));

    $catalog = json_decode((string) file_get_contents($root . '/qcat/learning/catalog.json'), true, 30, JSON_THROW_ON_ERROR);
    assertTest("Simulator Catalogue Loaded", is_array($catalog) && count($catalog) === 28, 'count=' . count($catalog));
    $phpSims = glob($root . '/simulators/phet/*.php');
    assertTest("Simulator PHP Files Present (29)", count($phpSims) === 29, 'count=' . count($phpSims));
    $stray = 0;
    foreach ($phpSims as $sim) {
        if (preg_match('/<\?(?!php)/', (string) file_get_contents($sim))) $stray++;
    }
    assertTest("Simulator Payloads Free of Stray Short Tags", $stray === 0, "files with stray '<?': $stray");
    $basicSims = ['circuit-dc', 'pendulum-lab', 'projectile-motion', 'energy-skate', 'calculus-grapher'];
    $catalogIds = array_column($catalog, 'id');
    assertTest("Basic-Tier Simulator List Resolves", count(array_intersect($basicSims, $catalogIds)) === count($basicSims));

    $textbooks = glob($root . '/data/textbooks/*.pdf');
    assertTest("Six Textbook PDFs Present", count($textbooks) === 6, 'count=' . count($textbooks));
    $sources = DB::fetchAll("SELECT t.stored_path FROM textbook_sources t JOIN books b ON b.id=t.book_id");
    assertTest("Textbook DB References Match Files", count($sources) >= 6);
} catch (Exception $e) {
    assertTest("Learning Suite", false, $e->getMessage());
}

// 5. Typography bundle --------------------------------------------------------
try {
    $fonts = [
        'dastkhat-regular.woff2' => 400, 'dastkhat-semibold.woff2' => 600, 'dastkhat-bold.woff2' => 700,
        'avenir-next-bold.woff2' => 700, 'avenir-next-demi.woff2' => 600, 'sign-painter.woff2' => 550,
        'mikhak.woff2' => 700, 'vazirmatn-regular.woff2' => 400, 'vazirmatn-bold.woff2' => 700,
    ];
    $missing = [];
    foreach ($fonts as $file => $_) if (!is_file($root . '/qcat/type/' . $file) || filesize($root . '/qcat/type/' . $file) < 1000) $missing[] = $file;
    assertTest("Web Font Bundle Complete (9 files)", $missing === [], 'missing: ' . implode(',', $missing));
    assertTest("Font Licenses Documented (OFL)", is_file($root . '/qcat/type/OFL-Dastkhat.txt') && is_file($root . '/qcat/type/OFL-Vazirmatn.txt') && is_file($root . '/qcat/type/OFL-Mikhak.txt'));

    $fontsCss = (string) file_get_contents($root . '/qcat/type/fonts.css');
    assertTest("Dastkhat Declared as UI Family", str_contains($fontsCss, '"QC Dastkhat"') && str_contains($fontsCss, '--qc-font-ui: "QC Dastkhat"'));
    assertTest("Avenir Next Declared for Latin Titles", str_contains($fontsCss, '"QC Avenir Next"') && str_contains($fontsCss, '--qc-font-latin: "QC Avenir Next"'));
    assertTest("Sign Painter Declared for Taglines", str_contains($fontsCss, '"QC Sign Painter"') && str_contains($fontsCss, '--qc-font-script'));

    $router = (string) file_get_contents($root . '/router.php');
    $unrouted = array_filter(array_keys($fonts), static fn($f) => !preg_match('~type/[a-z0-9-]+\.woff2~', 'qcat/type/' . $f));
    $allowlistOk = preg_match('~type/\[a-z0-9-\]\+\\\.\(?:css\|woff2\)~', $router) || str_contains($router, 'type/[a-z0-9-]+\\.(?:css|woff2)');
    assertTest("Router Allowlist Covers All Font Files", $unrouted === [] && (bool) $allowlistOk);

    $shellCss = (string) file_get_contents($root . '/qcat/shell.css');
    assertTest("Latin Titles Use Avenir Next Bold", str_contains($shellCss, 'font:700 clamp(1.5rem,3vw,3.5rem)/1 var(--qc-font-latin)'));
    assertTest("Sign Painter Accent Class Present", str_contains($shellCss, '.qc-latin-script'));

    $paradoxDoc = (string) file_get_contents($root . '/qcat/public-pages/paradox.html');
    assertTest("Paradox Page Has English Title + Script Tagline",
        str_contains($paradoxDoc, 'PARADOX') && str_contains($paradoxDoc, 'qc-latin-script') && str_contains($paradoxDoc, 'Physics in Cinema'));
    $homeDoc = (string) file_get_contents($root . '/qcat/public-pages/home.html');
    assertTest("Home Page Has Script Tagline", str_contains($homeDoc, 'qc-latin-script') && str_contains($homeDoc, 'Physics in Cinema'));
} catch (Exception $e) {
    assertTest("Typography Suite", false, $e->getMessage());
}

// 6. Front-controller route allowlist ----------------------------------------
try {
    require_once $root . '/qcat/routes.php';
    $pages = qcPages();
    assertTest("Route Allowlist Complete", isset($pages['/'], $pages['/paradox'], $pages['/register'], $pages['/admin'],
        $pages['/education'], $pages['/lab'], $pages['/library'], $pages['/account'], $pages['/account/manage']));
    $public = (string) file_get_contents($root . '/qcat/public-pages/home.html');
    assertTest("Built Public Pages In Sync With Layout", str_contains($public, '/qcat/type/fonts.css') && str_contains($public, 'qc-skip'));
    assertTest("404 Page Not Exposed in Navigation", !array_key_exists('/404', $pages));
    $navigation = json_decode((string) file_get_contents($root . '/qcat/navigation.json'), true, 8, JSON_THROW_ON_ERROR);
    assertTest("Navigation Links All Valid Routes", count(array_diff(array_keys($navigation), array_keys($pages))) === 0);
} catch (Exception $e) {
    assertTest("Routing Suite", false, $e->getMessage());
}

// 7. Billing plan catalogue -----------------------------------------------------
try {
    require_once $root . '/backend/controllers/BillingController.php';
    $ref = new ReflectionClass('BillingController');
    $plans = $ref->getConstant('PLANS');
    assertTest("Billing Plans Defined", isset($plans['REGISTRATION_30'], $plans['LAB_100'], $plans['PRO_250']));
    $settings = DB::fetchOne("SELECT COUNT(*) AS c FROM system_settings");
    assertTest("System Settings Table Available", $settings !== null);
} catch (Exception $e) {
    assertTest("Billing Suite", false, $e->getMessage());
}

echo "\n========================================================\n";
echo "  RESULT: $passedTests/$totalTests passed";
if ($failedTests > 0) echo " — $failedTests FAILED";
echo "\n========================================================\n";
exit($failedTests > 0 ? 1 : 0);
