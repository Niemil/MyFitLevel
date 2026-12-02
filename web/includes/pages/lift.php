<?php
declare(strict_types=1);

/* One exercise, one member: tiles, a filterable graph (xchart.js), records and session history. */
define('GAME_CSS', true);
$viewer = me();
$p = row('SELECT * FROM users WHERE username = ? AND is_banned = 0', [$args[0]]);
$ex = $p ? row('SELECT * FROM exercises WHERE id = ?', [(int)$args[1]]) : null;
if (!$p || !$ex || !can_see_member($p, $viewer)) {
    http_response_code(404);
    layout_header('Not found');
    echo '<div class="card center"><h2>Not found</h2><p class="muted small">This member or exercise is not available.</p></div>';
    layout_footer();
    exit;
}
$pid = (int)$p['id'];
$isMe = $viewer && (int)$viewer['id'] === $pid;
$lb = (($viewer['unit'] ?? 'kg') === 'lb');
$k = $lb ? LB_PER_KG : 1.0; $wu = $lb ? 'lb' : 'kg'; $dk = $lb ? 0.621371 : 1.0; $du = $lb ? 'mi' : 'km';
$kind = (string)$ex['kind'];

$ses = array_reverse(rows("SELECT w.id wid, DATE(w.performed_at) d, MAX(w.performed_at) at_, MAX(s.weight_kg * (1 + s.reps / 30)) e1, MAX(s.weight_kg) mx, COALESCE(SUM(s.weight_kg * s.reps),0) vol,
    COUNT(*) sets, MAX(s.reps) mr, COALESCE(SUM(s.reps),0) tr, COALESCE(SUM(s.distance_m),0) dist, COALESCE(SUM(s.duration_sec),0) dur
    FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.user_id = ? AND s.exercise_id = ? AND s.is_warmup = 0
    GROUP BY w.id, d ORDER BY d DESC, w.id DESC LIMIT 400", [$pid, (int)$ex['id']]));
$data = [];
foreach ($ses as $r) {
    $data[] = ['d' => $r['d'], 'e1' => round((float)$r['e1'], 2), 'mx' => round((float)$r['mx'], 2), 'vol' => round((float)$r['vol'], 1), 'sets' => (int)$r['sets'], 'mr' => (int)$r['mr'], 'tr' => (int)$r['tr'], 'dist' => (int)$r['dist'], 'dur' => (int)$r['dur'], 'w' => (int)$r['wid']];
}
$n = count($ses);

// picker: every exercise this member has logged
$done = rows('SELECT e.id, e.name, COUNT(DISTINCT s.workout_id) c FROM workout_sets s JOIN exercises e ON e.id = s.exercise_id WHERE s.user_id = ? AND s.is_warmup = 0 GROUP BY e.id, e.name ORDER BY e.name', [$pid]);

// tiles and records
$tiles = []; $recs = [];
$fnum = fn(float $v, int $d = 1) => fmt_num($v, $d);
if ($n) {
    $first = $ses[0]['d']; $last = end($ses)['d'];
    if ($kind === 'weight') {
        $tiles = [['Best est. 1RM', $fnum(max(array_column($ses, 'e1')) * $k, 1) . ' ' . $wu], ['Heaviest set', $fnum(max(array_column($ses, 'mx')) * $k, 1) . ' ' . $wu], ['Total lifted', fmt_big(array_sum(array_column($ses, 'vol')) * $k) . ' ' . $wu], ['Sessions', (string)$n]];
        $sets = rows('SELECT s.weight_kg, s.reps, DATE(w.performed_at) d FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.user_id = ? AND s.exercise_id = ? AND s.is_warmup = 0 AND s.weight_kg > 0 AND s.reps > 0 ORDER BY s.weight_kg DESC LIMIT 4000', [$pid, (int)$ex['id']]);
        foreach ([1, 3, 5, 8, 10] as $rn) {
            foreach ($sets as $s) { if ((int)$s['reps'] >= $rn) { $recs[] = [$rn . ($rn === 1 ? ' rep' : ' reps') . ' max', $fnum((float)$s['weight_kg'] * $k, 1) . ' ' . $wu . ' × ' . (int)$s['reps'], $s['d']]; break; } }
        }
    } elseif ($kind === 'cardio') {
        $dsum = array_sum(array_column($ses, 'dist')); $tsum = array_sum(array_column($ses, 'dur'));
        $bestSp = 0.0; $bestSpD = '';
        foreach ($ses as $r) { if ((int)$r['dist'] > 0 && (int)$r['dur'] > 0) { $sp = ((int)$r['dist'] / 1000 * $dk) / ((int)$r['dur'] / 3600); if ($sp > $bestSp) { $bestSp = $sp; $bestSpD = $r['d']; } } }
        $tiles = [['Total distance', $fnum($dsum / 1000 * $dk, 1) . ' ' . $du], ['Total time', fmt_duration((int)$tsum)], ['Average speed', $tsum > 0 && $dsum > 0 ? $fnum(($dsum / 1000 * $dk) / ($tsum / 3600), 1) . ' ' . $du . '/h' : '-'], ['Sessions', (string)$n]];
        $ld = null; foreach ($ses as $r) { if ($ld === null || (int)$r['dist'] > (int)$ld['dist']) { $ld = $r; } }
        $lt = null; foreach ($ses as $r) { if ($lt === null || (int)$r['dur'] > (int)$lt['dur']) { $lt = $r; } }
        if ($ld && (int)$ld['dist'] > 0) { $recs[] = ['Longest distance', $fnum((int)$ld['dist'] / 1000 * $dk, 1) . ' ' . $du, $ld['d']]; }
        if ($bestSp > 0) { $recs[] = ['Fastest average speed', $fnum($bestSp, 1) . ' ' . $du . '/h', $bestSpD]; }
        if ($lt && (int)$lt['dur'] > 0) { $recs[] = ['Longest time', fmt_duration((int)$lt['dur']), $lt['d']]; }
    } elseif ($kind === 'duration') {
        $tiles = [['Total time', fmt_duration((int)array_sum(array_column($ses, 'dur')))], ['Longest', fmt_duration((int)max(array_column($ses, 'dur')))], ['Sessions', (string)$n]];
    } else {
        $tiles = [['Best set', (int)max(array_column($ses, 'mr')) . ' reps'], ['Total reps', number_format((int)array_sum(array_column($ses, 'tr')))], ['Sessions', (string)$n]];
        if ((float)max(array_column($ses, 'mx')) > 0) { $recs[] = ['Most added weight', $fnum((float)max(array_column($ses, 'mx')) * $k, 1) . ' ' . $wu, '']; }
        $bs = null; foreach ($ses as $r) { if ($bs === null || (int)$r['mr'] >= (int)$bs['mr']) { $bs = $r; } }
        $recs[] = ['Most reps in a set', (int)$bs['mr'] . ' reps', $bs['d']];
    }
}

// history with the sets of the latest sessions
$hist = array_slice(array_reverse($ses), 0, 12);
$setsBy = [];
if ($hist) {
    $in = implode(',', array_map(fn($r) => (int)$r['wid'], $hist));
    foreach (rows("SELECT workout_id, weight_kg, reps, duration_sec, distance_m, is_pr FROM workout_sets WHERE user_id = ? AND exercise_id = ? AND is_warmup = 0 AND workout_id IN ($in) ORDER BY id", [$pid, (int)$ex['id']]) as $s) { $setsBy[(int)$s['workout_id']][] = $s; }
}
$name = $p['display_name'] ?: $p['username'];
layout_header($ex['name'] . ' stats', $isMe ? 'me' : '');
?>
<div class="liftpage">
<p class="small" style="margin:0 0 .4rem"><a href="<?= e(url('u/' . $p['username'])) ?>">&larr; <?= e($name) ?></a></p>
<h1 class="pagetitle" style="margin-top:0"><?= e($ex['name']) ?></h1>
<form method="get" action="" class="liftpick" data-pick="<?= e(url('lift/' . $p['username'])) ?>">
  <select aria-label="Choose exercise"><?php foreach ($done as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)$d['id'] === (int)$ex['id'] ? ' selected' : '' ?>><?= e($d['name']) ?> (<?= (int)$d['c'] ?>)</option><?php endforeach; ?></select>
  <noscript><a class="btn small" href="<?= e(url('profile')) ?>">Back</a></noscript>
</form>

<?php if (!$n): ?>
<div class="card center"><p class="muted">No sets logged for this exercise yet.</p><a class="btn" href="<?= e(url($isMe ? 'log' : 'u/' . $p['username'])) ?>"><?= $isMe ? 'Track a workout' : 'Back to profile' ?></a></div>
<?php else: ?>
<div class="liftiles"><?php foreach ($tiles as $t): ?><div><b><?= e($t[1]) ?></b><span><?= e($t[0]) ?></span></div><?php endforeach; ?></div>

<div class="card xcard">
  <div id="xc" data-s="<?= e(json_encode($data)) ?>" data-kind="<?= e($kind) ?>" data-wu="<?= e($wu) ?>" data-du="<?= e($du) ?>">
    <noscript><?= chart_line(array_map(fn($r) => [date('j M', strtotime($r['d'])), (float)($kind === 'weight' ? $r['e1'] * $k : ($kind === 'cardio' ? $r['dist'] / 1000 * $dk : $r['tr']))], $ses)) ?></noscript>
    <div class="xc-chips" id="xc-metrics" role="tablist" aria-label="Graph"></div>
    <div class="xc-sum" id="xc-sum"></div>
    <div class="xc-plot" id="xc-plot"><div class="xc-tip" id="xc-tip" hidden></div></div>
    <div class="xc-chips xc-range" id="xc-range" role="tablist" aria-label="Time range"></div>
  </div>
</div>

<?php if ($recs): ?>
<div class="card"><h4>Records</h4>
  <?php foreach ($recs as $r): ?><div class="gb-row"><span class="grow"><?= e($r[0]) ?><?= $r[2] ? '<br><small class="muted">' . e(date('j M Y', strtotime($r[2]))) . '</small>' : '' ?></span><b><?= e($r[1]) ?></b></div><?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card"><h4>History</h4>
  <?php foreach ($hist as $r): $sl = $setsBy[(int)$r['wid']] ?? [];
    $sum = $kind === 'cardio' ? ((int)$r['dist'] > 0 ? $fnum((int)$r['dist'] / 1000 * $dk, 1) . ' ' . $du : fmt_duration((int)$r['dur'])) : ($kind === 'duration' ? fmt_duration((int)$r['dur']) : ((float)$r['mx'] > 0 ? $fnum((float)$r['mx'] * $k, 1) . ' ' . $wu . ' top' : (int)$r['tr'] . ' reps')); ?>
  <details class="rw"><summary><span class="rw-t"><?= e(date('D j M Y', strtotime($r['d']))) ?></span><span class="rw-d muted"><?= e($sum) ?></span></summary><div class="rw-b">
    <?php foreach ($sl as $i => $s):
      $line = (float)$s['weight_kg'] > 0 ? $fnum((float)$s['weight_kg'] * $k, 1) . ' ' . $wu . ' × ' . (int)$s['reps'] : ((int)$s['distance_m'] > 0 ? $fnum((int)$s['distance_m'] / 1000 * $dk, 2) . ' ' . $du . ((int)$s['duration_sec'] > 0 ? ' in ' . fmt_duration((int)$s['duration_sec']) : '') : ((int)$s['duration_sec'] > 0 ? fmt_duration((int)$s['duration_sec']) : (int)$s['reps'] . ' reps')); ?>
    <div class="rw-x"><span>Set <?= $i + 1 ?><?= (int)$s['is_pr'] ? ' <small class="prtag">PR</small>' : '' ?></span><small><?= e($line) ?></small></div>
    <?php endforeach; ?>
    <p class="small" style="margin:.4rem 0 0"><a href="<?= e(url('workout/' . (int)$r['wid'])) ?>">Open workout</a></p></div></details>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<p class="small muted">How this exercise works: <a href="<?= e(url('exercises/' . $ex['slug'])) ?>">exercise guide</a></p>
</div>
<?php layout_footer($isMe ? 'me' : '', ['xchart.js']); ?>
