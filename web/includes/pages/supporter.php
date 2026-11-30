<?php
declare(strict_types=1);

/* Supporter page: what supporters get, their status and the monthly package. */
$u = require_login();
$uid = (int)$u['id'];
supporter_ensure();
if (is_post()) {
    csrf_check();
    $got = supporter_pkg_claim($uid);
    flash($got !== '' ? 'Package collected: ' . $got . '.' : 'Nothing to collect right now.', $got !== '' ? 'ok' : 'err');
    redirect('supporter');
}
$until = supporter_until($uid);
$active = $until > time();
layout_header('Supporter', 'today');
?>
<div class="narrowcol supbox">
<h1>Supporter</h1>
<div class="card">
  <p style="margin-top:0">MyFitLevel is free and stays free. Hosting, the domain and the AI helper cost money every month. Supporters help pay for that, and get a few extras as a thank you.</p>
  <ul>
    <li>A small heart next to your name</li>
    <li>A monthly package: 500 coins and a 7-day Fortune Tonic</li>
    <li>More AI help: <?= e((string)(ai_conf()['sup_mult'] ?? 3)) ?> times the daily, weekly and monthly allowance</li>
  </ul>
  <?php if ($active): ?>
    <p class="ok">You are a supporter until <?= e(date('j M Y', $until)) ?>. Thank you.</p>
    <?php if (supporter_pkg_ready($uid)): ?>
    <form method="post"><?= csrf_field() ?><button class="btn" type="submit">Collect this month's package</button></form>
    <?php else: ?><p class="muted small">Your package for this month is collected.</p><?php endif; ?>
  <?php else: ?>
    <p class="muted">Supporter packs are not open yet.</p>
  <?php endif; ?>
</div>
</div>
<?php layout_footer('today'); ?>
