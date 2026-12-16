<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
game_ensure();
$w = game_wallet($uid);
$prog = level_progress((int)$u['xp']);
$look = fito_look($uid);
$hr = (int)date('G');
$hello = $hr < 5 ? 'Late night' : ($hr < 12 ? 'Good morning' : ($hr < 18 ? 'Good afternoon' : 'Good evening'));

define('GAME_CSS', true);
layout_header('Today', 'today');
?>
<section class="card todayhero">
  <?php if (!game_off($u)): ?><div class="th-fito"><?= fito_dressed($look, 200) ?></div><?php endif; ?>
  <div class="th-txt">
    <div class="muted small"><?= e($hello) ?></div>
    <h1 class="pagetitle" style="margin:2px 0 4px"><?= e(display_name($u)) ?></h1>
    <div class="muted">Level <?= (int)$prog['level'] ?> · <?= number_format((int)$u['xp']) ?> pts<?= game_off($u) ? '' : ' · ' . number_format((int)$w['coins']) . ' coins' ?></div>
    <div class="th-links">
      <a class="btn" href="<?= e(url('log')) ?>">Track a workout</a>
      <?php if (!game_off($u)): ?><a class="btn ghost small" href="<?= e(url('wardrobe')) ?>">Wardrobe</a>
      <a class="btn ghost small" href="<?= e(url('boss')) ?>">Boss</a><?php endif; ?>
    </div>
  </div>
</section>
<?php intro_card($u); if (!game_off($u)) { game_today_card($u); } verify_banner($u); bw_reminder_card($u); onboard_card($u); today_render($u); ?>
<p class="center"><a class="btn ghost" href="<?= e(url('feed')) ?>">Open the community feed</a> <a class="btn ghost" href="<?= e(url('today/edit')) ?>">Customise this page</a></p>
<p class="center muted small"><?= game_off($u) ? 'Classic mode is on. <a href="' . e(url('settings#game')) . '">Turn the game back on</a>' : 'Not into bosses and gear? <a href="' . e(url('settings#game')) . '">Switch to Classic mode</a>' ?></p>
<?php if (($u['goal'] ?? '') !== 'fatloss'): ?><p class="center muted small">Want to track food or try fasting? The free sister site <a href="https://snakediet.org" rel="noopener">snakediet.org</a> has it, and <a href="<?= e(url('connect')) ?>">it connects to your account here</a>.</p><?php endif; ?>
<?php layout_footer(); ?>
