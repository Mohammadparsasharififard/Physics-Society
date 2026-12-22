<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/backend/auth.php';
require_once __DIR__ . '/rights.php';

function learnText(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function learnParam(string $key): string
{
    $input = $_GET[$key] ?? '';
    return is_string($input) ? trim(mb_substr($input, 0, 140)) : '';
}

function learnDigits(int $value): string
{
    return strtr((string)$value, array_combine(str_split('0123456789'), mb_str_split('۰۱۲۳۴۵۶۷۸۹')));
}

function learnNormalize(string $text): string
{
    return mb_strtolower(strtr($text, ['ك'=>'ک', 'ي'=>'ی', 'ى'=>'ی', '‌'=>' ', 'ۀ'=>'ه', 'ة'=>'ه']));
}

function learnCan(?array $user, string $tier): bool
{
    return $user !== null && Auth::TIER_LEVELS[Auth::getEffectiveTier($user)] >= Auth::TIER_LEVELS[$tier];
}

function learnGradeAllowed(?array $user, int $gradeId): bool
{
    if ($user === null) return true; // content pages decide separately whether login is required
    return $user['role'] !== 'student' || empty($user['grade_id']) || (int)$user['grade_id'] === $gradeId;
}

function learnSims(): array
{
    static $catalog;
    return $catalog ??= json_decode(file_get_contents(__DIR__ . '/catalog.json'), true, 30, JSON_THROW_ON_ERROR);
}

function learnSimTier(string $id): string
{
    return in_array($id, Auth::BASIC_PHET_SIMULATORS, true) ? 'BASIC_30' : 'LAB_100';
}

function learnHandouts(): array
{
    return [
        'dey7'=>['title'=>'درسنامهٔ دی‌ماه · فیزیک هفتم', 'level'=>'Grade 7', 'cover'=>'dey7.webp'],
        'dey8'=>['title'=>'درسنامهٔ دی‌ماه · فیزیک هشتم (الکتریسیته)', 'level'=>'Grade 8', 'cover'=>'dey8.webp'],
        'dey9'=>['title'=>'درسنامهٔ دی‌ماه · فیزیک نهم (حرکت‌شناسی و نیرو)', 'level'=>'Grade 9', 'cover'=>'dey9.webp'],
        'junior'=>['title'=>'درسنامهٔ پارادوکس · مقدماتی', 'level'=>'Junior', 'cover'=>'junior-p1.webp'],
        'olympiad'=>['title'=>'درسنامهٔ پارادوکس · المپیاد', 'level'=>'Olympiad', 'cover'=>'olympiad-p1.webp']
    ];
}

function learnBookFile(array $book): ?string
{
    $name = basename(str_replace('\\', '/', (string)($book['stored_path'] ?? '')));
    return preg_match('/^g[789]_b[12]\.pdf$/D', $name) === 1 ? $name : null;
}

function learnGate(?array $user, string $tier): void
{
    $level = $tier === 'LAB_100' ? 'آزمایشگاه کامل' : 'عضویت پایه';
    echo '<aside class="learn-note"><p>' . ($user ? 'این منبع به دسترسی «' . $level . '» نیاز دارد.' : 'برای مشاهدهٔ این منبع، وارد حساب انجمن شوید.') . '</p><a href="/account">حساب کاربری</a></aside>';
}

/** Interactive handout curriculum (units, cards, quizzes) extracted from the PDFs. */
function learnHandoutData(string $key): ?array
{
    static $all = null;
    $all ??= json_decode(file_get_contents(__DIR__ . '/handout-lessons.json'), true, 16, JSON_THROW_ON_ERROR);
    return $all[$key] ?? null;
}

/** The XP level a user holds for a given XP total (levels table is authoritative). */
function learnLevelFor(int $xp): array
{
    $row = DB::fetchOne('SELECT level_number, title_fa, badge_icon FROM levels WHERE min_xp <= :xp ORDER BY min_xp DESC LIMIT 1', ['xp' => $xp]);
    return $row ?: ['level_number' => 1, 'title_fa' => 'دانش‌پژوه مقدماتی', 'badge_icon' => 'seedling'];
}

/** Record one activity for today and return the current streak length in days. */
function learnTouchStreak(int $userId): int
{
    $today = date('Y-m-d');
    DB::execute('INSERT INTO learning_streaks (user_id, activity_date, activity_count) VALUES (:uid, :day, 1)
        ON CONFLICT(user_id, activity_date) DO UPDATE SET activity_count = learning_streaks.activity_count + 1',
        ['uid' => $userId, 'day' => $today]);
    $streak = 0;
    for ($i = 0; $i < 400; $i++) {
        $day = date('Y-m-d', strtotime("-$i day"));
        $has = DB::fetchOne('SELECT id FROM learning_streaks WHERE user_id=:uid AND activity_date=:day', ['uid'=>$userId,'day'=>$day]);
        if (!$has) break;
        $streak++;
    }
    if ($streak === 0) { // activity later today already? impossible path, but keep safe
        $streak = 1;
    }
    DB::execute('UPDATE student_profiles SET current_streak = MAX(current_streak, :s), max_streak = MAX(max_streak, :s), updated_at = CURRENT_TIMESTAMP WHERE user_id = :uid',
        ['s' => $streak, 'uid' => $userId]);
    return $streak;
}

/** Award XP, refresh the profile totals/level, and touch today's streak. Returns [xp, streak, level]. */
function learnAwardXp(int $userId, int $amount, string $activityType, string $referenceId, string $description): array
{
    // One XP row per user/activity/reference: repeating the same lesson on the
    // same day never stacks (the unique index keeps the higher amount).
    $before = DB::fetchColumn('SELECT amount FROM xp_transactions WHERE user_id=:u AND activity_type=:t AND reference_id=:r',
        ['u'=>$userId,'t'=>$activityType,'r'=>$referenceId]);
    $storedBefore = (int)($before === false || $before === null ? 0 : $before);
    DB::execute('INSERT INTO xp_transactions (user_id, amount, activity_type, reference_id, description_fa, created_at)
            VALUES (:uid, :amount, :type, :ref, :note, CURRENT_TIMESTAMP)
            ON CONFLICT(user_id, activity_type, reference_id)
            DO UPDATE SET amount = MAX(xp_transactions.amount, excluded.amount)',
        ['uid'=>$userId, 'amount'=>$amount, 'type'=>$activityType,
         'ref'=>$referenceId, 'note'=>mb_substr($description, 0, 180)]);
    // What this attempt actually added (0 when the day's XP was already earned or higher).
    $xp = max(0, min($amount, $amount - $storedBefore));
    $total = (int)DB::fetchColumn('SELECT COALESCE(SUM(amount),0) FROM xp_transactions WHERE user_id = :uid', ['uid' => $userId]);
    $level = learnLevelFor($total);
    $streak = learnTouchStreak($userId);
    DB::execute('UPDATE student_profiles SET total_xp = :xp, current_level = :lv, updated_at = CURRENT_TIMESTAMP WHERE user_id = :uid',
        ['xp'=>$total, 'lv'=>$level['level_number'], 'uid'=>$userId]);
    return [$xp, $streak, $level + ['xp_total' => $total]];
}
