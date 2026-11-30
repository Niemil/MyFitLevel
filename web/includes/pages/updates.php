<?php
declare(strict_types=1);

$days = require APP_ROOT . '/includes/updates_summary.php';
// Days that only exist in the detailed changelog get a short entry automatically (one bullet per update title),
// so the page never lags behind. A hand-written summary for a day always wins.
$have = array_column($days, 0);
$auto = [];
foreach (require APP_ROOT . '/includes/changelog.php' as $c) {
    $d = substr((string)$c[1], 0, 10);
    if (in_array($d, $have, true)) {
        continue;
    }
    $auto[$d][] = (string)$c[2];
}
foreach ($auto as $d => $titles) {
    $titles = array_values(array_unique($titles));
    $days[] = [$d, $titles[0], array_slice($titles, 0, 5)];
}
usort($days, fn($a, $b) => strcmp($b[0], $a[0]));
layout_header('Updates', '', ['index' => true, 'path' => 'updates', 'desc' => 'What is new on ' . site_name() . ', day by day.']);
?>
<h1 class="pagetitle">Updates</h1>
<p class="muted">The big things, day by day, newest first. Current version <b><?= e(APP_VERSION) ?></b>.</p>
<?php foreach ($days as [$date, $head, $pts]): ?>
<div class="card" style="margin-bottom:10px">
  <div class="muted small"><?= e(date('D j M Y', strtotime($date))) ?></div>
  <h3 style="margin:6px 0 4px"><?= e($head) ?></h3>
  <ul style="margin:0;padding-left:18px">
    <?php foreach ($pts as $p): ?><li><?= e($p) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endforeach; ?>
<?php layout_footer(); ?>
