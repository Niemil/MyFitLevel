<?php
declare(strict_types=1);

/* Supporter page: what supporters get, how to earn it by inviting friends, status and the monthly package. */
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
$mine = rows('SELECT id, username, created_at FROM users WHERE referred_by = ? ORDER BY id DESC LIMIT 50', [$uid]);
layout_header('Supporter', 'today');
?>
<div class="narrowcol supbox">
<h1>Supporter</h1>
<div class="card">
  <p style="margin-top:0">MyFitLevel is free to use. Hosting, the domain and the AI helper cost money every month, and it is paid for by one person. Supporters get a few extras as a thank you, and for now you become one by helping the site grow.</p>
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
    <p class="muted">You are not a supporter right now. Invite a friend below to become one.</p>
  <?php endif; ?>
</div>
<div class="card">
  <h3>Invite friends</h3>
  <p class="muted small" style="margin-top:0">Share your link. When someone joins through it you get <?= REF_SIGNUP_DAYS ?> supporter days. When their first <?= REF_SIGNUP_DAYS ?> days are over, and then every <?= REF_EXTEND_DAYS ?> days, you get <?= REF_EXTEND_DAYS ?> more as long as they are still training with us (at least one workout in the last week and a few in the last month). Days from invites never run more than <?= REF_MAX_AHEAD_DAYS ?> days ahead.</p>
  <input readonly value="<?= e(site_url('register?ref=' . $u['username'])) ?>" onclick="this.select()">
  <?php if ($mine): ?>
  <table class="tbl" style="margin-top:.8rem"><tr><th>Invited</th><th>Joined</th><th>Right now</th></tr>
  <?php foreach ($mine as $m): ?>
    <tr><td><a href="<?= e(url('u/' . $m['username'])) ?>"><?= e($m['username']) ?></a></td><td><?= e(date('j M', strtotime((string)$m['created_at']))) ?></td><td><?= referral_member_active((int)$m['id']) ? 'Active' : 'Quiet' ?></td></tr>
  <?php endforeach; ?></table>
  <?php endif; ?>
</div>
<div class="card">
  <p class="muted small" style="margin:0">This is planned to run for a good while. If the site grows and the costs need more help, a small monthly supporter option, a couple of dollars, may be added later. It would give the same extras. Nothing is charged automatically.</p>
</div>
</div>
<?php layout_footer('today'); ?>
