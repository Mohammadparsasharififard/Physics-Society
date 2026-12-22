<?php
if (!learnCan($learnUser, 'BASIC_30')) {
    learnGate($learnUser, 'BASIC_30');
    echo '<h2>منابع مسابقهٔ پارادوکس</h2><p><a href="/library?type=handout">درسنامه‌های مقدماتی و المپیاد</a></p>';
    return;
}
$lessonId = learnParam('lesson');
if ($lessonId !== '') {
    $lesson = DB::fetchOne('SELECT l.*,c.title_fa AS chapter_title,b.grade_id FROM lessons l JOIN chapters c ON c.id=l.chapter_id JOIN books b ON b.id=c.book_id WHERE l.id=:id AND l.is_published=1 AND c.is_published=1', ['id'=>(int)$lessonId]);
    if (!$lesson || !learnGradeAllowed($learnUser, (int)$lesson['grade_id'])) { echo '<p>این درس در دسترس حساب شما نیست.</p><a href="/education">بازگشت به آموزش</a>'; return; }
    $params = ['uid'=>(int)$learnUser['id'], 'lid'=>(int)$lesson['id']];
    $complete = (bool)DB::fetchColumn('SELECT is_completed FROM student_progress WHERE user_id=:uid AND lesson_id=:lid', $params);
    $notice = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!Auth::csrfValid($_POST['csrf'] ?? null)) { $notice = 'نشست شما تغییر کرده است. صفحه را تازه کنید.'; }
        elseif (($_POST['action'] ?? '') === 'complete' && !$complete) {
            $db=DB::getConnection();
            $changes=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
              ? 'ON DUPLICATE KEY UPDATE is_completed=1,completed_at=COALESCE(completed_at,CURRENT_TIMESTAMP),updated_at=CURRENT_TIMESTAMP'
              : 'ON CONFLICT(user_id,lesson_id) DO UPDATE SET is_completed=1,completed_at=COALESCE(student_progress.completed_at,CURRENT_TIMESTAMP),updated_at=CURRENT_TIMESTAMP';
            DB::execute('INSERT INTO student_progress (user_id,lesson_id,chapter_id,is_completed,attempts_count,completed_at,updated_at) VALUES (:uid,:lid,:cid,1,0,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ' . $changes,$params+['cid'=>(int)$lesson['chapter_id']]);
            $complete=true;
        }
    }
    $blocks=json_decode((string)$lesson['content_blocks'],true);
    $sections=['intro'=>'آغاز بحث','definition'=>'تعریف','explanation'=>'شرح درس','formula'=>'رابطهٔ فیزیکی','experiment'=>'فعالیت','misconception'=>'خطای رایج'];
    $exercises=DB::fetchAll('SELECT id,exercise_type,prompt_fa,options_json,correct_answer_json,explanation_fa FROM exercises WHERE lesson_id=:id ORDER BY order_index,id', ['id'=>(int)$lesson['id']]);
    ?>
    <article class="learn-reader"><a class="learn-back" href="/education?chapter=<?= (int)$lesson['chapter_id'] ?>"><?= learnText($lesson['chapter_title']) ?></a>
    <h2><?= learnText($lesson['title_fa']) ?></h2>
    <div class="learn-math"><?php foreach ($sections as $k=>$label):
      if (!is_string($blocks[$k] ?? null) || trim($blocks[$k])==='') continue; ?>
      <section><h3><?= $label ?></h3><p><?= nl2br(learnText($blocks[$k])) ?></p></section>
    <?php endforeach; ?>
    <?php if (!empty($lesson['summary_fa'])): ?><section><h3>جمع‌بندی</h3><p><?= learnText($lesson['summary_fa']) ?></p></section><?php endif; ?>
    <?php if ($exercises): ?><section><h3>تمرین و خودسنجی</h3>
      <?php foreach ($exercises as $ex):
        $options=json_decode((string)$ex['options_json'],true);
        $answer=json_decode((string)$ex['correct_answer_json'],true);
        $isChoice=in_array($ex['exercise_type'],['mcq','true_false'],true);
        if ($isChoice && (!is_array($options) || !is_int($answer))) continue;
        $solution=$isChoice ? ($options[$answer] ?? null) : $answer;
        // This legacy item equates temperature with mean speed. Keep it for teacher review
        // until its wording or keyed answer is revised in the source curriculum.
        if ($ex['prompt_fa'] === 'کدام گزینه تعریف دقیق علمی دما را بیان می‌کند؟'
            && $solution === 'معیاری از میانگین تندی و جنبش ذرات ماده') continue;
        if (!is_scalar($solution) || $ex['prompt_fa']==='') continue; ?>
        <div class="learn-exercise"><p><?= learnText($ex['prompt_fa']) ?></p>
          <?php if ($isChoice && is_array($options)): ?><ol><?php foreach ($options as $answerOption): ?><li><?= learnText($answerOption) ?></li><?php endforeach; ?></ol><?php endif; ?>
          <details><summary>مشاهدهٔ پاسخ</summary><p><strong><?= learnText($solution) ?></strong></p><p><?= learnText($ex['explanation_fa']) ?></p></details>
        </div>
      <?php endforeach; ?></section><?php endif; ?></div>
      <?php if ($notice): ?><p role="alert"><?= learnText($notice) ?></p><?php endif; ?>
      <?php if ($complete): ?><p class="learn-note">مطالعهٔ این درس در حساب شما ثبت شده است.</p><?php else: ?>
        <form method="post"><input type="hidden" name="csrf" value="<?= learnText(Auth::csrfToken()) ?>"><button name="action" value="complete">ثبت پایان مطالعه</button></form>
      <?php endif; ?>
    </article>
    <script defer src="/assets/katex/katex.min.js.php"></script><script defer src="/qcat/learning/math.js"></script>
    <?php return;
}
$grade=learnParam('grade'); $chapterId=learnParam('chapter');
$rows=DB::fetchAll('SELECT c.id,c.chapter_number,c.title_fa,c.description_fa,b.grade_id,g.number FROM chapters c JOIN books b ON b.id=c.book_id JOIN grades g ON g.id=b.grade_id WHERE c.is_published=1 ORDER BY g.number,c.order_index,c.id');
$available=array_filter($rows,static fn($row)=>learnGradeAllowed($learnUser,(int)$row['grade_id']));
?>
<?php if ($chapterId===''): ?>
<form method="get" action="/education" class="learn-filter"><label>پایه<select name="grade"><option value="">همهٔ پایه‌های در دسترس</option><?php foreach (array_unique(array_column($available,'number')) as $n): ?><option value="<?= (int)$n ?>" <?= $grade===(string)$n?'selected':'' ?>><?= learnDigits((int)$n) ?></option><?php endforeach; ?></select></label><button>نمایش فصل‌ها</button></form>
<?php else: ?><a class="learn-back" href="/education">فهرست فصل‌ها</a><?php endif; ?>
<?php $count=0; foreach ($available as $c):
if (($grade!=='' && $grade!==(string)$c['number']) || ($chapterId!=='' && $chapterId!==(string)$c['id'])) continue;
$count++; ?>
<section class="learn-chapter"><small>پایهٔ <?= learnDigits((int)$c['number']) ?> · فصل <?= learnDigits((int)$c['chapter_number']) ?></small>
<?php if ($chapterId===''): ?><h2><a href="/education?chapter=<?= (int)$c['id'] ?>"><?= learnText($c['title_fa']) ?></a></h2>
<?php else: ?><h2><?= learnText($c['title_fa']) ?></h2><p><?= learnText($c['description_fa']) ?></p>
<ul class="learn-list"><?php foreach (DB::fetchAll('SELECT l.id,l.title_fa,s.is_completed FROM lessons l LEFT JOIN student_progress s ON s.lesson_id=l.id AND s.user_id=:uid WHERE l.chapter_id=:id AND l.is_published=1 ORDER BY l.order_index,l.id',['uid'=>$learnUser['id'],'id'=>$c['id']]) as $l): ?><li><a href="/education?lesson=<?= (int)$l['id'] ?>"><strong><?= learnText($l['title_fa']) ?></strong><small><?= $l['is_completed']?'مطالعه‌شده':'مطالعهٔ درس' ?></small></a></li><?php endforeach; ?></ul>
<?php endif; ?></section>
<?php endforeach; if (!$count): ?><p>فصلی با این مشخصات در دسترس نیست.</p><?php endif; ?>
