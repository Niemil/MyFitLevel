<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
$qs = clean_text((string)($_GET['q'] ?? ''), 30);

$sorts = ['active' => 'Recently active', 'xp' => 'Points', 'level' => 'Level', 'new' => 'Newest', 'name' => 'Name'];
$sort = isset($sorts[$_GET['sort'] ?? '']) ? (string)$_GET['sort'] : 'active';
$order = match ($sort) {
    'xp' => 'u.xp DESC',
    'level' => 'u.level DESC, u.xp DESC',
    'new' => 'u.created_at DESC',
    'name' => 'COALESCE(NULLIF(u.display_name, ""), u.username) ASC',
    default => 'COALESCE(u.last_seen, u.created_at) DESC',
};
$page = max(1, (int)($_GET['p'] ?? 1));
$per = 40;
$where = 'u.is_banned = 0';
$args = [];
if ($qs !== '') {
    $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $qs) . '%';
    $where .= ' AND (u.username LIKE ? OR u.display_name LIKE ?)';
    $args = [$like, $like];
}
$list = rows('SELECT u.id, u.username, u.display_name, u.level, u.xp, u.last_seen, u.created_at,
        (SELECT COUNT(*) FROM workouts w WHERE w.user_id = u.id AND w.performed_at >= ?) AS w30
    FROM users u WHERE ' . $where . ' ORDER BY ' . $order . ', u.id DESC LIMIT ' . ($per + 1) . ' OFFSET ' . (($page - 1) * $per),
    array_merge([date('Y-m-d H:i:s', time() - 30 * 86400)], $args));
$more = count($list) > $per;
$list = array_slice($list, 0, $per);
$st = row('SELECT COUNT(*) total,
        SUM(COALESCE(last_seen, created_at) >= ?) d1, SUM(COALESCE(last_seen, created_at) >= ?) d7, SUM(COALESCE(last_seen, created_at) >= ?) d30
    FROM users WHERE is_banned = 0', [date('Y-m-d H:i:s', time() - 86400), date('Y-m-d H:i:s', time() - 7 * 86400), date('Y-m-d H:i:s', time() - 30 * 86400)]);
$following = array_map('intval', array_column(rows('SELECT followee_id FROM follows WHERE follower_id = ?', [$uid]), 'followee_id'));

layout_header('Members', 'members');
?>
<h1 class="pagetitle">Members</h1>
<form method="get" class="searchrow"><input type="search" name="q" value="<?= e($qs) ?>" placeholder="Search by name…"><button class="btn small">Search</button></form>
<p class="muted small memstats"><b><?= number_format((int)$st['total']) ?></b> members · <b><?= (int)$st['d1'] ?></b> active today · <b><?= (int)$st['d7'] ?></b> this week · <b><?= (int)$st['d30'] ?></b> this month</p>
<nav class="sortrow" aria-label="Sort members">
  <?php foreach ($sorts as $k => $lbl): ?>
    <a href="<?= e(url('members') . '?' . http_build_query(array_filter(['sort' => $k === 'active' ? '' : $k, 'q' => $qs]))) ?>"<?= $k === $sort ? ' class="on" aria-current="true"' : '' ?>><?= e($lbl) ?></a>
  <?php endforeach; ?>
</nav>
<div class="card">
  <?php if (!$list): ?><p class="muted">No members found.</p><?php endif; ?>
  <?php foreach ($list as $m): ?>
    <div class="person">
      <a href="<?= e(url('u/' . $m['username'])) ?>"><?= uavatar($m, 40) ?></a>
      <div class="grow">
        <a class="uname" href="<?= e(url('u/' . $m['username'])) ?>"><?= e(display_name($m)) ?></a> <?= level_chip((int)$m['level']) ?><?= role_badge($m) ?>
        <div class="muted small">@<?= e($m['username']) ?> · <?= number_format((int)$m['xp']) ?> pts</div>
        <div class="muted small"><?= $m['last_seen'] ? 'Active ' . e(rel_time($m['last_seen'])) : 'Not active yet' ?> · Joined <?= e(date('j M Y', strtotime((string)$m['created_at']))) ?></div>
        <?php if ((int)$m['w30']): ?><div class="muted small"><?= (int)$m['w30'] ?> workout<?= (int)$m['w30'] === 1 ? '' : 's' ?> in the last 30 days</div><?php endif; ?>
      </div>
      <?php if ((int)$m['id'] !== $uid): $f = in_array((int)$m['id'], $following, true); ?>
      <form method="post" action="<?= e(url('act/follow')) ?>" data-ajax class="inl">
        <?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
        <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>">
        <button class="btn small <?= $f ? 'ghost' : '' ?>" type="submit" data-followbtn><?= $f ? 'Following' : 'Follow' ?></button>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php if ($page > 1 || $more): $qb = array_filter(['sort' => $sort === 'active' ? '' : $sort, 'q' => $qs]); ?>
<p class="pager"><?php if ($page > 1): ?><a href="<?= e(url('members') . '?' . http_build_query($qb + ['p' => $page - 1])) ?>">Previous</a><?php endif; ?>
<?php if ($more): ?> <a href="<?= e(url('members') . '?' . http_build_query($qb + ['p' => $page + 1])) ?>">Next</a><?php endif; ?></p>
<?php endif; ?>
<?php layout_footer('members'); ?>
