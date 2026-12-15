<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    notif_off_types($uid); // makes sure the column exists
    $on = (array)($_POST['on'] ?? []);
    $off = [];
    foreach (notif_groups() as $k => $g) { if (!in_array($k, $on, true)) { $off[] = $k; } }
    q('UPDATE users SET notif_off = ? WHERE id = ?', [implode(',', $off), $uid]);
    flash('Notification settings saved.');
    redirect('notifications');
}
$offTypes = notif_off_types($uid);
[$nf, $nfp] = notif_filter($uid);
$list = rows('SELECT n.*, us.username, us.display_name, us.avatar_token FROM notifications n
              LEFT JOIN users us ON us.id = n.actor_id
              WHERE n.user_id = ?' . str_replace('type NOT IN', 'n.type NOT IN', $nf) . ' ORDER BY n.id DESC LIMIT 60', array_merge([$uid], $nfp));
q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$uid]);

layout_header('Notifications');
?>
<h1 class="pagetitle">Notifications</h1>
<details class="card notifset"<?= $offTypes ? ' open' : '' ?>>
  <summary><?= icon('cog') ?> Notification settings</summary>
  <form method="post" action="<?= e(url('notifications')) ?>">
    <?= csrf_field() ?>
    <p class="muted small">Choose what shows up here. Everything is on by default.</p>
    <?php foreach (notif_groups() as $k => $g): ?>
      <label class="nsrow"><input type="checkbox" name="on[]" value="<?= e($k) ?>"<?= in_array($g[2][0], $offTypes, true) ? '' : ' checked' ?>>
        <span><b><?= e($g[0]) ?></b><small class="muted"><?= e($g[1]) ?></small></span></label>
    <?php endforeach; ?>
    <button class="btn" type="submit">Save</button>
  </form>
</details>
<div class="card">
  <?php if (!$list): ?><p class="muted center">Nothing yet. Props, comments and new followers show up here.</p><?php endif; ?>
  <?php foreach ($list as $n):
      $who = $n['username'] ? '<a href="' . e(url('u/' . $n['username'])) . '">' . e(display_name($n)) . '</a>' : '';
      $isPost = in_array($n['type'], ['post_props', 'post_comment'], true);
      $wlink = $n['workout_id'] ? url(($isPost ? 'post/' : 'workout/') . $n['workout_id']) : '';
      switch ($n['type']) {
          case 'props':   $msg = "$who gave props to your workout"; break;
          case 'comment': $msg = "$who commented on your workout"; break;
          case 'post_props':   $msg = "$who gave props to your post"; break;
          case 'post_comment': $msg = "$who commented on your post"; break;
          case 'event_props':   $msg = '<a href="' . e(url('event?k=' . rawurlencode((string)$n['text']))) . '">' . $who . ' gave props to your update</a>'; break;
          case 'event_comment': $msg = '<a href="' . e(url('event?k=' . rawurlencode((string)$n['text']))) . '#comments">' . $who . ' commented on your update</a>'; break;
          case 'dm':      $msg = '<a href="' . e(url('messages/' . $n['username'])) . '">' . $who . ' sent you a message</a>'; break;
          case 'follow':  $msg = "$who started following you"; break;
          case 'supporter': $msg = '<a href="' . e(url('supporter')) . '">' . e((string)$n['text']) . '</a>'; break;
          case 'boss': $msg = '<a href="' . e(url('boss')) . '">' . e((string)$n['text']) . '</a>'; break;
          case 'team': $msg = '<a href="' . e(url('teams')) . '">' . e((string)$n['text']) . '</a>'; break;
          case 'feedback': $msg = '<a href="' . e(url('admin?tab=feedback')) . '">' . e((string)$n['text']) . '</a>'; break;
          default:        $msg = e((string)$n['text']);
      }
  ?>
    <div class="notif <?= $n['is_read'] ? '' : 'unread' ?>">
      <div class="grow"><?= $wlink ? '<a href="' . e($wlink) . '">' . $msg . '</a>' : $msg ?></div>
      <span class="muted small"><?= e(rel_time($n['created_at'])) ?></span>
    </div>
  <?php endforeach; ?>
</div>
<?php layout_footer(); ?>
