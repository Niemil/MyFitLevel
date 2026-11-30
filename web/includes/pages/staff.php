<?php
declare(strict_types=1);

layout_header('Admins and moderators', '');
$staff = rows('SELECT id, username, display_name, avatar_token, level, is_admin, is_mod FROM users
               WHERE (is_admin = 1 OR is_mod = 1) AND is_banned = 0 ORDER BY is_admin DESC, id ASC');
?>
<h1 class="pagetitle">Admins and moderators</h1>
<div class="card prose">
  <p>These members look after <?= e(site_name()) ?>. If something looks wrong, use the flag button on a post, workout or comment, or send <a href="<?= e(url('feedback')) ?>">feedback</a>.</p>
  <?php foreach ([1 => 'Admins', 0 => 'Moderators'] as $isAdmin => $label):
      $list = array_values(array_filter($staff, fn($x) => (int)$x['is_admin'] === $isAdmin));
      if (!$list) { continue; } ?>
    <h3><?= e($label) ?></h3>
    <?php foreach ($list as $m): ?>
      <div class="person">
        <a href="<?= e(url('u/' . $m['username'])) ?>"><?= uavatar($m, 40) ?></a>
        <div class="grow"><a class="uname" href="<?= e(url('u/' . $m['username'])) ?>"><?= e(display_name($m)) ?></a> <?= level_chip((int)$m['level']) ?><?= role_badge($m) ?></div>
      </div>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <?php if (!$staff): ?><p class="muted">Nobody yet.</p><?php endif; ?>
</div>
<?php layout_footer(''); ?>
