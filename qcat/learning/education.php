<?php
/**
 * education.php — Duolingo-style learning path for the physics books,
 * the interactive lesson player, and the interactive handout units.
 */
declare(strict_types=1);
require_once __DIR__ . '/common.php';

/** Sections used by both the reader and the player, keyed like content_blocks. */
function learnSectionLabels(): array
{
    return ['intro'=>'آغاز بحث','definition'=>'تعریف','explanation'=>'شرح درس','formula'=>'رابطهٔ فیزیکی','experiment'=>'فعالیت','misconception'=>'خطای رایج'];
}

/** Exercises converted from the curriculum tables into player-native steps. */
function learnPlayerExercises(array $rows): array
{
    $steps = [];
    foreach ($rows as $ex) {
        $options = json_decode((string)$ex['options_json'], true);
        $answer = json_decode((string)$ex['correct_answer_json'], true);
        $isChoice = in_array($ex['exercise_type'], ['mcq','true_false'], true);
        if ($isChoice && (!is_array($options) || !is_int($answer))) continue;
        $solution = $isChoice ? ($options[$answer] ?? null) : $answer;
        // This legacy item equates temperature with mean speed. Keep it for teacher review
        // until its wording or keyed answer is revised in the source curriculum.
        if ($ex['prompt_fa'] === 'کدام گزینه تعریف دقیق علمی دما را بیان می‌کند؟'
            && $solution === 'معیاری از میانگین تندی و جنبش ذرات ماده') continue;
        if (!is_scalar($solution) || $ex['prompt_fa']==='') continue;
        $steps[] = $isChoice
            ? ['kind'=>'choice','prompt'=>(string)$ex['prompt_fa'],'options'=>array_values(array_map('strval',$options)),
               'answerIndex'=>$answer,'explanation'=>(string)($ex['explanation_fa'] ?? '')]
            : ['kind'=>'text','prompt'=>(string)$ex['prompt_fa'],'answer'=>(string)$solution,
               'explanation'=>(string)($ex['explanation_fa'] ?? '')];
    }
    return $steps;
}

/** Shared player shell; $payload is embedded as a JSON data block for player.js. */
function learnPlayerShell(array $payload): void
{
    ?>
<div class="dlx" id="dlx" hidden>
  <div class="dlx-top">
    <a class="dlx-close" href="<?= learnText($payload['backHref']) ?>" aria-label="بازگشت به مسیر یادگیری"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></a>
    <div class="dlx-progress" role="progressbar" aria-label="پیشرفت درس" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></div>
    <p class="dlx-hearts" aria-label="قلب‌های باقی‌مانده"></p>
  </div>
  <div class="dlx-stage learn-math" id="dlx-stage"></div>
  <div class="dlx-foot" id="dlx-foot"></div>
</div>
<script type="application/json" id="dlx-data"><?= json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script defer src="/assets/katex/katex.min.js.php"></script>
<script defer src="/qcat/learning/player.js?v=2"></script>
<?php
}

// ---------------------------------------------------------------------------
// POST actions from the player (JSON).
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // view.php has already started the page shell — discard it so the
    // response is pure JSON for the player's fetch().
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $respond = static function (array $payload, int $status = 200): never {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    };
    if (!Auth::csrfValid($_POST['csrf'] ?? null)) $respond(['ok'=>false,'detail'=>'نشست شما تغییر کرده است. صفحه را تازه کنید.'], 403);
    $user = Auth::getCurrentUser();
    if (!$user) $respond(['ok'=>false,'detail'=>'برای ثبت پیشرفت، وارد حساب انجمن شوید.'], 401);
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'finish') {
        $lesson = DB::fetchOne('SELECT l.id,l.title_fa,l.chapter_id,b.grade_id FROM lessons l
            JOIN chapters c ON c.id=l.chapter_id JOIN books b ON b.id=c.book_id
            WHERE l.id=:id AND l.is_published=1 AND c.is_published=1', ['id'=>(int)($_POST['lesson'] ?? 0)]);
        if (!$lesson || !learnGradeAllowed($user, (int)$lesson['grade_id'])) {
            $respond(['ok'=>false,'detail'=>'این درس در دسترس حساب شما نیست.'], 403);
        }
        $total = max(1, (int)($_POST['total'] ?? 1));
        $correct = max(0, min($total, (int)($_POST['correct'] ?? 0)));
        $score = (int)round($correct * 100 / $total);
        $existing = DB::fetchOne('SELECT id,is_completed,score_percent FROM student_progress WHERE user_id=:u AND lesson_id=:l',
            ['u'=>(int)$user['id'],'l'=>(int)$lesson['id']]);
        if ($existing) {
            DB::execute('UPDATE student_progress SET is_completed=1, score_percent=MAX(score_percent,:score), attempts_count=attempts_count+1,
                completed_at=COALESCE(completed_at,CURRENT_TIMESTAMP), updated_at=CURRENT_TIMESTAMP WHERE id=:id',
                ['score'=>$score,'id'=>$existing['id']]);
        } else {
            DB::execute('INSERT INTO student_progress (user_id,lesson_id,chapter_id,is_completed,score_percent,attempts_count,completed_at,updated_at)
                VALUES (:u,:l,:c,1,:score,1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)',
                ['u'=>(int)$user['id'],'l'=>(int)$lesson['id'],'c'=>(int)$lesson['chapter_id'],'score'=>$score]);
        }
        $xpAmount = 15 + ($score === 100 ? 5 : 0);
        [$xp, $streak, $level] = learnAwardXp((int)$user['id'], $xpAmount, 'lesson',
            (int)$lesson['id'] . '|' . date('Y-m-d'), 'اتمام درس: ' . $lesson['title_fa']);
        $respond(['ok'=>true,'score'=>$score,'xp'=>$xp,'streak'=>$streak,'level'=>$level,'first'=>!$existing]);
    }

    if ($action === 'handout_finish') {
        $handoutKey = (string)($_POST['handout'] ?? '');
        $unitId = (string)($_POST['unit'] ?? '');
        $data = learnHandoutData($handoutKey);
        $unit = null;
        foreach ($data['units'] ?? [] as $candidate) if ($candidate['id'] === $unitId) $unit = $candidate;
        if (!$unit) $respond(['ok'=>false,'detail'=>'این بخش جزوه پیدا نشد.'], 404);
        $total = max(1, (int)($_POST['total'] ?? 1));
        $correct = max(0, min($total, (int)($_POST['correct'] ?? 0)));
        $score = (int)round($correct * 100 / $total);
        DB::execute('INSERT INTO handout_progress (user_id, handout, unit_id, best_score, completed_at, updated_at)
            VALUES (:u,:h,:n,:s,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)
            ON CONFLICT(user_id,handout,unit_id) DO UPDATE SET
            best_score=MAX(handout_progress.best_score,excluded.best_score), updated_at=CURRENT_TIMESTAMP',
            ['u'=>(int)$user['id'],'h'=>$handoutKey,'n'=>$unitId,'s'=>$score]);
        $xpAmount = 20 + ($score === 100 ? 5 : 0);
        [$xp, $streak, $level] = learnAwardXp((int)$user['id'], $xpAmount, 'handout',
            $handoutKey . ':' . $unitId . '|' . date('Y-m-d'), 'اتمام بخش جزوه: ' . $unit['title']);
        $respond(['ok'=>true,'score'=>$score,'xp'=>$xp,'streak'=>$streak,'level'=>$level]);
    }

    $respond(['ok'=>false,'detail'=>'درخواست معتبر نیست.'], 400);
}

// ---------------------------------------------------------------------------
// Interactive handouts (درسنامه‌های پارادوکس) — Duolingo-style units + PDF.
// ---------------------------------------------------------------------------
$handoutKey = learnParam('handout');
if ($handoutKey !== '') {
    $meta = learnHandouts()[$handoutKey] ?? null;
    $data = learnHandoutData($handoutKey);
    if (!$meta || !$data) {
        echo '<p>این جزوه پیدا نشد.</p><a class="learn-back" href="/library">بازگشت به کتابخانه</a>';
        return;
    }
    $unitId = learnParam('unit');
    if ($unitId === '') {
        $done = [];
        if ($learnUser) {
            foreach (DB::fetchAll('SELECT unit_id FROM handout_progress WHERE user_id=:u AND handout=:h', ['u'=>(int)$learnUser['id'],'h'=>$handoutKey]) as $r) {
                $done[$r['unit_id']] = true;
            }
        }
        ?>
<header class="dlx-handout-head">
  <h2><?= learnText($data['title']) ?></h2>
  <p><?= learnText($data['hero']) ?></p>
  <div class="dlx-handout-tools">
    <a class="dlx-ghost-btn" href="/learn-file?handout=<?= learnText($handoutKey) ?>&amp;dl=1">دریافت مستقیم PDF</a>
    <a class="dlx-ghost-btn" href="/library">بازگشت به کتابخانه</a>
  </div>
</header>
<ol class="dlx-units">
<?php foreach ($data['units'] as $i => $unit): $isDone = isset($done[$unit['id']]); ?>
  <li class="dlx-unit <?= $isDone ? 'is-done' : '' ?>">
    <div>
      <small>بخش <?= learnDigits($i + 1) ?><?= isset($unit['grade']) ? ' · ' . learnText($unit['grade']) : '' ?></small>
      <h3><?= learnText($unit['title']) ?></h3>
      <p><?= learnText($unit['subtitle']) ?></p>
    </div>
    <a class="dlx-node-btn <?= $isDone ? 'is-done' : '' ?>" href="/education?handout=<?= learnText($handoutKey) ?>&amp;unit=<?= learnText($unit['id']) ?>">
      <?= $isDone ? 'مرور دوباره' : 'شروع یادگیری' ?>
    </a>
  </li>
<?php endforeach; ?>
</ol>
<?php if (!$learnUser): ?><p class="learn-note">برای ثبت پیشرفت و گرفتن امتیاز، <a href="/account">وارد حساب انجمن شوید</a>؛ مطالعهٔ خودِ جزوه بدون حساب هم امکان‌پذیر است.</p><?php endif; ?>
<?php
        return;
    }
    // ---- handout unit player ----
    $unit = null;
    foreach ($data['units'] as $candidate) if ($candidate['id'] === $unitId) $unit = $candidate;
    if (!$unit) {
        echo '<p>این بخش جزوه پیدا نشد.</p><a class="learn-back" href="/education?handout=' . learnText($handoutKey) . '">بازگشت به جزوه</a>';
        return;
    }
    $sections = [];
    foreach ($unit['sections'] as $section) {
        $sections[] = ['label'=>$section['label'], 'html'=>$section['html']];
    }
    $payload = [
        'kind'=>'handout', 'title'=>$unit['title'],
        'backHref'=>'/education?handout=' . $handoutKey,
        'csrf'=>Auth::csrfToken(),
        'completed'=>$learnUser && DB::fetchOne('SELECT id FROM handout_progress WHERE user_id=:u AND handout=:h AND unit_id=:n',
            ['u'=>(int)$learnUser['id'],'h'=>$handoutKey,'n'=>$unitId]) !== null,
        'sections'=>$sections,
        'exercises'=>array_values($unit['quiz'] ?? []),
        'finish'=>['action'=>'handout_finish','handout'=>$handoutKey,'unit'=>$unitId],
    ];
    $noscript = '<article class="learn-reader"><h2>' . learnText($unit['title']) . '</h2>';
    foreach ($sections as $section) $noscript .= '<section><h3>' . learnText($section['label']) . '</h3><p>' . $section['html'] . '</p></section>';
    $noscript .= '<p><a href="/learn-file?handout=' . learnText($handoutKey) . '&amp;dl=1">دریافت PDF</a></p></article>';
    learnPlayerShell($payload);
    echo $noscript; // progressive enhancement: reader for everyone, player replaces it when JS runs
    return;
}

// ---------------------------------------------------------------------------
// Lesson player (books).
// ---------------------------------------------------------------------------
$lessonId = learnParam('lesson');
if ($lessonId !== '') {
    $lesson = DB::fetchOne('SELECT l.*,c.title_fa AS chapter_title,b.grade_id FROM lessons l JOIN chapters c ON c.id=l.chapter_id JOIN books b ON b.id=c.book_id WHERE l.id=:id AND l.is_published=1 AND c.is_published=1', ['id'=>(int)$lessonId]);
    if (!$lesson || !learnGradeAllowed($learnUser, (int)$lesson['grade_id'])) {
        echo '<p>این درس در دسترس حساب شما نیست.</p><a class="learn-back" href="/education">بازگشت به آموزش</a>';
        return;
    }
    if (!$learnUser) { learnGate(null, 'BASIC_30'); return; }
    $existing = DB::fetchOne('SELECT id,is_completed,score_percent FROM student_progress WHERE user_id=:u AND lesson_id=:l',
        ['u'=>(int)$learnUser['id'],'l'=>(int)$lesson['id']]);
    $blocks = json_decode((string)$lesson['content_blocks'], true);
    $exercises = DB::fetchAll('SELECT id,exercise_type,prompt_fa,options_json,correct_answer_json,explanation_fa FROM exercises WHERE lesson_id=:id ORDER BY order_index,id', ['id'=>(int)$lesson['id']]);
    $playerExercises = learnPlayerExercises($exercises);

    $sections = [];
    foreach (learnSectionLabels() as $k => $label) {
        if (!is_string($blocks[$k] ?? null) || trim($blocks[$k]) === '') continue;
        $sections[] = ['label'=>$label, 'html'=>nl2br(learnText($blocks[$k]))];
    }
    if (!empty($lesson['summary_fa'])) $sections[] = ['label'=>'جمع‌بندی', 'html'=>nl2br(learnText($lesson['summary_fa']))];

    $payload = [
        'kind'=>'lesson', 'title'=>(string)$lesson['title_fa'], 'chapterTitle'=>(string)$lesson['chapter_title'],
        'backHref'=>'/education?chapter=' . (int)$lesson['chapter_id'],
        'csrf'=>Auth::csrfToken(),
        'completed'=>(bool)($existing['is_completed'] ?? false),
        'sections'=>$sections, 'exercises'=>$playerExercises,
        'finish'=>['action'=>'finish','lesson'=>(int)$lesson['id']],
    ];

    // No-JS fallback keeps the classic reader with its answer reveals.
    ob_start(); ?>
<article class="learn-reader"><a class="learn-back" href="/education?chapter=<?= (int)$lesson['chapter_id'] ?>"><?= learnText($lesson['chapter_title']) ?></a>
  <h2><?= learnText($lesson['title_fa']) ?></h2>
  <div class="learn-math"><?php foreach ($sections as $section): ?>
      <section><h3><?= learnText($section['label']) ?></h3><p><?= $section['html'] ?></p></section>
    <?php endforeach; ?></div>
  <?php if ($exercises): ?><section><h3>تمرین و خودسنجی</h3>
    <?php foreach (learnPlayerExercises($exercises) as $ex): ?>
      <div class="learn-exercise"><p><?= learnText($ex['prompt']) ?></p>
        <?php if ($ex['kind'] === 'choice'): ?><ol><?php foreach ($ex['options'] as $option): ?><li><?= learnText($option) ?></li><?php endforeach; ?></ol><?php endif; ?>
        <details><summary>مشاهدهٔ پاسخ</summary><p><strong><?= learnText($ex['kind'] === 'choice' ? $ex['options'][$ex['answerIndex']] : $ex['answer']) ?></strong></p><p><?= learnText($ex['explanation']) ?></p></details>
      </div>
    <?php endforeach; ?></section><?php endif; ?>
  <?php if ($existing['is_completed'] ?? false): ?><p class="learn-note">مطالعهٔ این درس در حساب شما ثبت شده است.</p><?php endif; ?>
</article>
<script defer src="/assets/katex/katex.min.js.php"></script><script defer src="/qcat/learning/math.js"></script>
<?php
    $noscriptHtml = ob_get_clean();
    learnPlayerShell($payload);
    echo $noscriptHtml; // progressive enhancement: reader for everyone, player replaces it when JS runs
    return;
}

// ---------------------------------------------------------------------------
// The learning path (books → chapters → lesson nodes).
// ---------------------------------------------------------------------------
if (!$learnUser) {
    learnGate(null, 'BASIC_30');
    echo '<h2>مسیر یادگیری فیزیک</h2><p>پس از ورود، مسیر درس‌های فیزیک پایه‌های هفتم تا نهم با امتیاز، سطح و روزهای پیوستهٔ تمرین برای شما فعال می‌شود.</p>';
    echo '<p><a class="dlx-cta" href="/account">ورود یا ساخت حساب</a></p>';
    $rows = DB::fetchAll('SELECT c.id,c.chapter_number,c.title_fa,g.number FROM chapters c JOIN books b ON b.id=c.book_id JOIN grades g ON g.id=b.grade_id WHERE c.is_published=1 ORDER BY g.number,c.order_index,c.id');
    echo '<ol class="dlx-units dlx-units-plain">';
    foreach ($rows as $c) {
        echo '<li class="dlx-unit"><div><small>پایهٔ ' . learnDigits((int)$c['number']) . ' · فصل ' . learnDigits((int)$c['chapter_number']) . '</small><h3>' . learnText($c['title_fa']) . '</h3></div></li>';
    }
    echo '</ol>';
    return;
}

$profile = DB::fetchOne('SELECT p.total_xp, p.current_streak FROM student_profiles p WHERE p.user_id=:u', ['u'=>(int)$learnUser['id']]);
$totalXp = (int)($profile['total_xp'] ?? 0);
$streakDays = (int)($profile['current_streak'] ?? 0);
$level = learnLevelFor($totalXp);

$grade = learnParam('grade');
$chapterId = learnParam('chapter');
$rows = DB::fetchAll('SELECT c.id,c.chapter_number,c.title_fa,c.description_fa,b.grade_id,g.number FROM chapters c JOIN books b ON b.id=c.book_id JOIN grades g ON g.id=b.grade_id WHERE c.is_published=1 ORDER BY g.number,c.order_index,c.id');
$available = array_values(array_filter($rows, static fn($row) => learnGradeAllowed($learnUser, (int)$row['grade_id'])
    && ($grade === '' || $grade === (string)$row['number'])
    && ($chapterId === '' || $chapterId === (string)$row['id'])));

$progressRows = DB::fetchAll('SELECT lesson_id,is_completed FROM student_progress WHERE user_id=:u', ['u'=>(int)$learnUser['id']]);
$doneMap = [];
foreach ($progressRows as $p) if ($p['is_completed']) $doneMap[(int)$p['lesson_id']] = true;
$lessonsByChapter = [];
foreach (DB::fetchAll('SELECT l.id,l.chapter_id,l.title_fa FROM lessons l WHERE l.is_published=1 ORDER BY l.order_index,l.id') as $l) {
    $lessonsByChapter[(int)$l['chapter_id']][] = $l;
}
?>
<header class="dlx-stats">
  <p class="dlx-stat"><strong><?= learnDigits($totalXp) ?></strong><small>امتیاز کل</small></p>
  <p class="dlx-stat"><strong><?= learnDigits($streakDays) ?></strong><small>روز پیوستهٔ تمرین</small></p>
  <p class="dlx-stat dlx-stat-level"><strong><?= learnText($level['title_fa']) ?></strong><small>سطح فعلی</small></p>
</header>
<form method="get" action="/education" class="learn-filter"><label>پایه<select name="grade"><option value="">همهٔ پایه‌های در دسترس</option><?php foreach ([7,8,9] as $n): ?><option value="<?= $n ?>" <?= $grade === (string)$n ? 'selected' : '' ?>><?= learnDigits($n) ?></option><?php endforeach; ?></select></label><button>نمایش فصل‌ها</button></form>
<?php if ($chapterId !== ''): ?><a class="learn-back" href="/education">فهرست فصل‌ها</a><?php endif; ?>
<?php if (!$available): ?><p>فصلی با این مشخصات در دسترس نیست.</p><?php endif; ?>
<div class="dlx-path">
<?php foreach ($available as $c):
    $unitLessons = $lessonsByChapter[(int)$c['id']] ?? [];
    $doneCount = 0;
    foreach ($unitLessons as $l) if (isset($doneMap[(int)$l['id']])) $doneCount++;
    $pct = $unitLessons ? (int)round($doneCount * 100 / count($unitLessons)) : 0;
    $currentAssigned = false; ?>
  <section class="dlx-unit-book">
    <header class="dlx-unit-head">
      <small>پایهٔ <?= learnDigits((int)$c['number']) ?> · فصل <?= learnDigits((int)$c['chapter_number']) ?></small>
      <h2><?= learnText($c['title_fa']) ?></h2>
      <span class="dlx-unit-progress"><i class="dlx-p<?= min(100, (int)round($pct / 25) * 25) ?>"></i><?= $unitLessons ? '<em>' . learnDigits($doneCount) . ' از ' . learnDigits(count($unitLessons)) . '</em>' : '<em>به‌زودی</em>' ?></span>
    </header>
    <ol class="dlx-nodes">
      <?php foreach ($unitLessons as $l):
        $isDone = isset($doneMap[(int)$l['id']]);
        $isCurrent = !$isDone && !$currentAssigned;
        if ($isCurrent) $currentAssigned = true; ?>
      <li>
        <a class="dlx-node <?= $isDone ? 'is-done' : ($isCurrent ? 'is-current' : '') ?>" href="/education?lesson=<?= (int)$l['id'] ?>">
          <span class="dlx-node-circle" aria-hidden="true"><?= $isDone ? '✔' : ($isCurrent ? '★' : '•') ?></span>
          <strong><?= learnText($l['title_fa']) ?></strong>
        </a>
      </li>
      <?php endforeach; ?>
      <?php if (!$unitLessons): ?><li><p class="dlx-empty">درس‌های این فصل به‌زودی فعال می‌شود.</p></li><?php endif; ?>
    </ol>
  </section>
<?php endforeach; ?>
</div>
