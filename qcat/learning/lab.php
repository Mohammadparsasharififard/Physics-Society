<?php
$sims = learnSims();
$simId = learnParam('sim');
$tool = learnParam('tool');
if ($tool === 'notebook') {
    if (!learnCan($learnUser, 'LAB_100')) { learnGate($learnUser, 'LAB_100'); return; }
    require __DIR__ . '/notebook.php';
    return;
}
if ($simId !== '') {
    $selected = null;
    foreach ($sims as $item) if ($item['id'] === $simId) $selected = $item;
    if (!$selected) { echo '<p>این آزمایش پیدا نشد.</p><a href="/lab">فهرست آزمایش‌ها</a>'; return; }
    ?>
    <a href="/lab" class="learn-back">فهرست آزمایش‌ها</a>
    <h2><?= learnText($selected['name']) ?></h2><p><?= learnText($selected['title']) ?></p>
    <?php if ($selected['path'] !== '/simulators/phet/kinematics-1d.php' && !learnDistributionApproved('phet')): ?>
    <p class="learn-note">اجرای این شبیه‌ساز پس از تأیید مجوز انتشار فعال می‌شود.</p>
    <?php elseif (learnCan($learnUser, learnSimTier($simId))): ?>
    <div class="learn-stage">
      <iframe sandbox="allow-scripts" title="<?= learnText($selected['name']) ?>" src="<?= learnText($selected['path']) ?>" allowfullscreen></iframe>
    </div>
    <div class="learn-actions"><a href="<?= learnText($selected['path']) ?>" target="_blank" rel="noopener">باز کردن در پنجرهٔ جدا</a><a href="<?= learnText('/lab?sim=' . rawurlencode($simId)) ?>">شروع دوبارهٔ آزمایش</a></div>
    <?php else: learnGate($learnUser, learnSimTier($simId)); endif; ?>
    <?php if ($selected['path'] === '/simulators/phet/kinematics-1d.php'): ?>
      <p>مدل حرکت یک‌بعدی از مجموعهٔ انجمن.</p>
    <?php else: ?>
      <p class="learn-credit" dir="ltr" lang="en">PhET Interactive Simulations, University of Colorado Boulder · <a href="https://creativecommons.org/licenses/by-nc/4.0/">CC BY-NC 4.0</a> · <a href="https://phet.colorado.edu/">PhET</a></p>
    <?php endif; return;
}
$groups = array_unique(array_column($sims, 'group'));
$q = learnParam('q'); $grade = learnParam('grade'); $group = learnParam('group');
?>
<form class="learn-filter" action="/lab" method="get">
  <label>جست‌وجوی آزمایش<input type="search" name="q" maxlength="140" value="<?= learnText($q) ?>" placeholder="مثلاً آونگ یا نور"></label>
  <label>پایه<select name="grade"><option value="">همهٔ پایه‌ها</option><?php foreach (array_unique(array_column($sims, 'grade')) as $n): ?><option value="<?= (int)$n ?>" <?= (string)$n===$grade?'selected':'' ?>><?= learnDigits((int)$n) ?></option><?php endforeach; ?></select></label>
  <label>موضوع<select name="group"><option value="">همهٔ موضوع‌ها</option><?php foreach ($groups as $g): ?><option <?= $g===$group?'selected':'' ?>><?= learnText($g) ?></option><?php endforeach; ?></select></label>
  <button>اعمال فیلتر</button>
</form>
<?php $matches = array_filter($sims, static fn($s) =>
    ($grade==='' || (string)$s['grade']===$grade) && ($group==='' || $group===$s['group']) &&
    str_contains(learnNormalize(implode(' ', [$s['name'],$s['title'],$s['category'],$s['id']])), learnNormalize($q))
); ?>
<div class="learn-list-header"><h2>فهرست آزمایش‌ها</h2><span><?= learnDigits(count($matches)) ?> آزمایش</span></div>
<?php if (!$matches): ?><p>آزمایشی با این مشخصات پیدا نشد. <a href="/lab">نمایش همهٔ آزمایش‌ها</a></p><?php endif; ?>
<ul class="learn-list"><?php foreach ($matches as $item): ?>
<li><a href="/lab?sim=<?= rawurlencode($item['id']) ?>"><strong><?= learnText($item['name']) ?></strong><small><?= learnText($item['category']) ?> · پایهٔ <?= learnDigits((int)$item['grade']) ?></small></a></li>
<?php endforeach; ?></ul>
<div class="learn-note"><h2>دفتر آزمایش</h2><p>اندازه‌گیری‌های خود را ثبت کنید، شیب خط برازش را ببینید و داده‌ها را دریافت کنید.</p><a href="/lab?tool=notebook">باز کردن دفتر آزمایش</a></div>
