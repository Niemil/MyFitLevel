<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
act_recompute();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($u['is_admin']) && ($_POST['do'] ?? '') === 'actmin') {
    csrf_check();
    set_setting('act_regular_min', (string)max(10, min(1000, (int)($_POST['min'] ?? 100))));
    act_recompute(true);
    flash('Regular threshold saved.');
    redirect('leaderboard?board=active');
}
$boards = ['points' => 'Points', 'active' => 'Most active', 'workouts' => 'Workouts', 'lifted' => 'Weight lifted', 'cardio' => 'Cardio minutes', 'level' => 'Level', 'streak' => 'Streak', 'new' => 'Newcomers'];
$board = (string)($_GET['board'] ?? 'points');
if (!isset($boards[$board])) { $board = 'points'; }
$range = $_GET['range'] ?? 'week';
if (!in_array($range, ['week', 'month', 'all'], true)) {
    $range = 'week';
}
$since30 = date('Y-m-d 00:00:00', strtotime('-30 days'));
$note = '';
$fmt = fn($r) => number_format((int)$r['pts']) . ' <small class="muted">pts</small>';
$ucols = 'us.id, us.username, us.display_name, us.avatar_token, us.level';
$list = [];
$mine = null; // your own position when it is hidden-number board

if ($board === 'points') {
    if ($range === 'all') {
        $list = rows('SELECT id, username, display_name, avatar_token, level, xp AS pts FROM users WHERE is_banned = 0 AND xp > 0 ORDER BY xp DESC LIMIT 50');
    } else {
        $since = $range === 'week' ? date('Y-m-d 00:00:00', strtotime('monday this week')) : date('Y-m-01 00:00:00');
        $list = rows("SELECT $ucols, SUM(w.points) pts
                      FROM workouts w JOIN users us ON us.id = w.user_id
                      WHERE us.is_banned = 0 AND w.performed_at >= ?
                      GROUP BY us.id, us.username, us.display_name, us.avatar_token, us.level
                      ORDER BY pts DESC LIMIT 50", [$since]);
    }
} elseif ($board === 'level') {
    $list = rows('SELECT id, username, display_name, avatar_token, level, xp AS pts FROM users WHERE is_banned = 0 AND xp > 0 ORDER BY level DESC, xp DESC LIMIT 50');
    $fmt = fn($r) => 'Lv ' . (int)$r['level'];
} elseif ($board === 'workouts') {
    $note = 'Workouts logged in the last 30 days.';
    $list = rows("SELECT $ucols, COUNT(*) pts FROM workouts w JOIN users us ON us.id = w.user_id WHERE us.is_banned = 0 AND w.performed_at >= ? GROUP BY us.id, us.username, us.display_name, us.avatar_token, us.level ORDER BY pts DESC, us.id LIMIT 50", [$since30]);
    $fmt = fn($r) => (int)$r['pts'] . ' <small class="muted">workouts</small>';
} elseif ($board === 'lifted') {
    $note = 'Total weight moved in the last 30 days.';
    $list = rows("SELECT $ucols, SUM(w.volume_kg) pts FROM workouts w JOIN users us ON us.id = w.user_id WHERE us.is_banned = 0 AND w.performed_at >= ? GROUP BY us.id, us.username, us.display_name, us.avatar_token, us.level HAVING pts > 0 ORDER BY pts DESC, us.id LIMIT 50", [$since30]);
    $unit = ($u['unit'] ?? 'kg') === 'lb' ? 'lb' : 'kg';
    $fmt = fn($r) => e(fmt_weight((float)$r['pts'], $unit));
} elseif ($board === 'cardio') {
    $note = 'Minutes of cardio in the last 30 days.';
    $list = rows("SELECT $ucols, ROUND(SUM(s.duration_sec) / 60) pts FROM workout_sets s JOIN workouts w ON w.id = s.workout_id JOIN exercises e ON e.id = s.exercise_id JOIN users us ON us.id = w.user_id
                  WHERE us.is_banned = 0 AND e.kind = 'cardio' AND s.is_warmup = 0 AND w.performed_at >= ? AND s.duration_sec > 0
                  GROUP BY us.id, us.username, us.display_name, us.avatar_token, us.level HAVING pts > 0 ORDER BY pts DESC, us.id LIMIT 50", [$since30]);
    $fmt = fn($r) => number_format((int)$r['pts']) . ' <small class="muted">min</small>';
} elseif ($board === 'active') {
    $note = 'Who is most part of the community lately. Only the order is shown.';
    $list = act_top(30, 50);
    foreach ($list as $i => $r) { if ((int)$r['id'] === $uid) { $mine = $i + 1; } }
    $fmt = fn($r) => '';
} elseif ($board === 'streak') {
    $note = 'Days in a row of being active on the site.';
    $st = act_streaks();
    $ids = array_slice(array_keys($st), 0, 50);
    $byId = [];
    if ($ids) { foreach (rows("SELECT $ucols FROM users us WHERE us.is_banned = 0 AND us.is_admin = 0 AND us.id IN (" . in_clause($ids) . ')', $ids) as $r) { $byId[(int)$r['id']] = $r; } }
    foreach ($ids as $id) { if (isset($byId[$id])) { $list[] = $byId[$id] + ['pts' => $st[$id]]; } }
    $fmt = fn($r) => (int)$r['pts'] . ' <small class="muted">days</small>';
} else {
    $note = 'Members who joined in the last 14 days, by points.';
    $list = rows("SELECT id, username, display_name, avatar_token, level, xp AS pts FROM users WHERE is_banned = 0 AND created_at >= ? ORDER BY xp DESC, id LIMIT 50", [date('Y-m-d H:i:s', strtotime('-14 days'))]);
}

layout_header('Leaderboard', 'rank');
?>
<h1 class="pagetitle">Leaderboard</h1>
<div class="lbboards" role="tablist">
  <?php foreach ($boards as $k => $lab): ?><a class="<?= $board === $k ? 'on' : '' ?>" href="<?= e(url('leaderboard?board=' . $k)) ?>"><?= e($lab) ?></a><?php endforeach; ?>
</div>
<?php if ($board === 'points'): ?>
<div class="tabs">
  <a class="<?= $range === 'week' ? 'on' : '' ?>" href="<?= e(url('leaderboard?range=week')) ?>">This week</a>
  <a class="<?= $range === 'month' ? 'on' : '' ?>" href="<?= e(url('leaderboard?range=month')) ?>">This month</a>
  <a class="<?= $range === 'all' ? 'on' : '' ?>" href="<?= e(url('leaderboard?range=all')) ?>">All time</a>
</div>
<?php endif; ?>
<?php if ($note): ?><p class="muted lbnote"><?= e($note) ?><?= $mine ? ' You are <b>#' . (int)$mine . '</b>.' : '' ?></p><?php endif; ?>
<?php if (count($list) >= 3 && $board !== 'streak'): ?>
<div class="card podium">
  <?php foreach ([1, 0, 2] as $pi): $r = $list[$pi]; ?>
    <a class="pod pod<?= $pi + 1 ?>" href="<?= e(url('u/' . $r['username'])) ?>">
      <span class="ah-fig"><?= game_hero_svg((int)$r['id'], $pi === 0 ? 150 : 120) ?></span>
      <b><?= ['🥇', '🥈', '🥉'][$pi] ?> <?= e(display_name($r)) ?></b>
      <small class="muted"><?= $board === 'active' ? '' : $fmt($r) ?></small>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="card">
  <?php if (!$list): ?><p class="muted center">Nobody here yet. Be the first!</p><?php endif; ?>
  <?php foreach ($list as $i => $r): ?>
    <div class="person rankrow <?= (int)$r['id'] === $uid ? 'meRow' : '' ?>">
      <div class="rank"><?= $i < 3 ? ['🥇', '🥈', '🥉'][$i] : ($i + 1) ?></div>
      <a href="<?= e(url('u/' . $r['username'])) ?>"><?= uavatar($r, 36) ?></a>
      <div class="grow"><a class="uname" href="<?= e(url('u/' . $r['username'])) ?>"><?= e(display_name($r)) ?></a> <?= level_chip((int)$r['level']) ?><?= role_badge($r) ?></div>
      <?php if ($board !== 'active'): ?><b><?= $fmt($r) ?></b><?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php if (!empty($u['is_admin'])): ?>
<?php
$adm = rows('SELECT us.username, us.display_name, s.score, s.regular FROM activity_status s JOIN users us ON us.id = s.user_id WHERE s.score > 0 ORDER BY s.score DESC LIMIT 30');
?>
<details class="card admact"><summary>Activity score (admins only)</summary>
  <p class="muted small">Score = last 30 days of actions plus a bonus for steady weeks. Regular starts at the threshold and ends below 70% of it. Members never see these numbers.</p>
  <form method="post" action="<?= e(url('leaderboard?board=active')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="actmin">
    <label>Threshold <input type="number" name="min" value="<?= act_min() ?>" min="10" max="1000" style="width:90px"></label> <button class="btn small" type="submit">Save</button></form>
  <table><?php foreach ($adm as $r): ?><tr><td><?= e(display_name($r)) ?></td><td><?= (int)$r['score'] ?></td><td><?= $r['regular'] ? 'Regular' : '' ?></td></tr><?php endforeach; ?></table>
</details>
<?php endif; ?>
<?php layout_footer('rank'); ?>
