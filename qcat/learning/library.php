<?php
$grade = learnParam('grade'); $type = learnParam('type'); $q = learnNormalize(learnParam('q'));
$rows = [];
$pdfIndex = json_decode(file_get_contents(__DIR__ . '/pdf-catalog.json'),true,10,JSON_THROW_ON_ERROR);
foreach (learnHandouts() as $key=>$h) {
    // The interactive Duolingo-style lesson is always offered; the PDF is a direct second link.
    $rows[] = ['type'=>'handout','grade'=>'','title'=>$h['title'],'meta'=>$h['level'].' · '.learnDigits($pdfIndex[$key.'.pdf']['pages']).' صفحه · آموزش تعاملی + PDF',
        'cover'=>$h['cover'],'href'=>'/education?handout='.$key,
        'direct'=>learnDistributionApproved('association') ? '/learn-file?handout='.$key.'&dl=1' : null];
}
foreach (DB::fetchAll('SELECT b.id,b.title_fa,b.grade_id,g.number,t.stored_path FROM books b JOIN grades g ON g.id=b.grade_id LEFT JOIN textbook_sources t ON t.book_id=b.id ORDER BY g.number,b.id') as $book) {
    $name = learnBookFile($book);
    if (!$name) continue;
    $readable = learnCan($learnUser, 'BASIC_30') && learnGradeAllowed($learnUser, (int)$book['grade_id']);
    $pages = isset($pdfIndex[$name]) ? ' · '.learnDigits($pdfIndex[$name]['pages']).' صفحه' : '';
    $rows[]=['type'=>'book','grade'=>(string)$book['number'],'title'=>$book['title_fa'],'meta'=>'پایهٔ '.learnDigits((int)$book['number']).$pages,
       'cover'=>basename($name,'.pdf').'.webp','href'=>$readable ? '/learn-file?book='.(int)$book['id'] : null];
}
if (learnCan($learnUser, 'LAB_100')) {
    foreach (DB::fetchAll('SELECT m.id,m.title_fa,m.file_url,g.number FROM supplementary_materials m LEFT JOIN grades g ON g.id=m.grade_id WHERE m.is_published=1 ORDER BY m.id') as $m) {
        // Do not promise remote demo URLs are live or publish arbitrary links supplied through metadata.
        $url = (string)$m['file_url'];
        $available = preg_match('~^/uploads/materials/[A-Za-z0-9_.-]+$~D', $url) && is_file(Config::getUploadDir() . substr($url, 8));
        $rows[]=['type'=>'supplement','grade'=>(string)$m['number'],'title'=>$m['title_fa'],'meta'=>'منبع تکمیلی','cover'=>null,'href'=>$available?$url:null];
    }
}
$types=['handout'=>'درسنامهٔ انجمن','book'=>'کتاب درسی','supplement'=>'منبع تکمیلی'];
$filtered=array_filter($rows, static fn($r)=>($type==='' || $r['type']===$type) && ($grade==='' || $grade===$r['grade']) && str_contains(learnNormalize($r['title'].' '.$r['meta']),$q));
?>
<form action="/library" method="get" class="learn-filter">
  <label>جست‌وجوی منبع<input name="q" type="search" maxlength="140" value="<?= learnText(learnParam('q')) ?>"></label>
  <label>پایه<select name="grade"><option value="">همهٔ پایه‌ها</option><?php foreach ([7,8,9] as $g): ?><option value="<?= $g ?>" <?= $grade===(string)$g?'selected':'' ?>><?= learnDigits($g) ?></option><?php endforeach; ?></select></label>
  <label>نوع منبع<select name="type"><option value="">همهٔ منابع</option><?php foreach ($types as $k=>$v): ?><option value="<?= $k ?>" <?= $type===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></label><button>اعمال فیلتر</button>
</form>
<div class="learn-list-header"><h2>فهرست منابع</h2><span><?= learnDigits(count($filtered)) ?> منبع</span></div>
<?php if (!$filtered): ?><p>منبعی با این مشخصات پیدا نشد. <a href="/library">نمایش همهٔ منابع</a></p><?php endif; ?>
<ul class="learn-shelf">
<?php foreach ($filtered as $r): ?>
<li><?php if ($r['cover']): ?><img loading="lazy" width="100" height="137" alt="" src="/qcat/learning/covers/<?= learnText($r['cover']) ?>"><?php endif; ?>
<div><small><?= learnText($r['meta']) ?></small><h3><?= learnText($r['title']) ?></h3>
<?php if ($r['type']==='handout'): ?>
  <a href="<?= learnText($r['href']) ?>">آموزش تعاملی (دولینگو)</a>
  <?php if (!empty($r['direct'])): ?> · <a href="<?= learnText($r['direct']) ?>">دریافت مستقیم PDF</a>
  <?php else: ?><span>دریافت PDF پس از تأیید مجوز انتشار فعال می‌شود.</span><?php endif; ?>
<?php elseif ($r['href']): ?><a href="<?= learnText($r['href']) ?>"><?= $r['type']==='supplement'?'دریافت فایل':'مطالعهٔ PDF' ?></a>
<?php elseif ($r['type']==='book'): ?><a href="/account"><?= $learnUser?'مشاهدهٔ دسترسی حساب':'ورود برای مطالعه' ?></a>
<?php else: ?><span>فایل تأییدشده در دسترس نیست.</span><?php endif; ?></div></li>
<?php endforeach; ?></ul>
<aside class="learn-note"><h2>یادگیری کتاب‌ها به سبک دولینگو</h2><p>فصل‌ها و درس‌های فیزیک پایه‌های هفتم تا نهم را قدم‌به‌قدم با امتیاز، قلب و روزهای پیوستهٔ تمرین دنبال کنید.</p><a href="/education">شروع مسیر یادگیری</a></aside>
