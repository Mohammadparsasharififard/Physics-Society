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

function learnGradeAllowed(array $user, int $gradeId): bool
{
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
