<?php if ($pages > 1): ?>
<nav class="qe-tabs" aria-label="صفحات فهرست">
<?php if ($page > 1): ?><a href="/admin?<?= qe(http_build_query($pageArgs + ['page'=>$page-1])) ?>">صفحهٔ قبلی</a><?php endif ?>
<span>صفحهٔ <?= (int)$page ?> از <?= (int)$pages ?></span>
<?php if ($page < $pages): ?><a href="/admin?<?= qe(http_build_query($pageArgs + ['page'=>$page+1])) ?>">صفحهٔ بعدی</a><?php endif ?>
</nav><?php endif ?>
