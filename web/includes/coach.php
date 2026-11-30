<?php
declare(strict_types=1);

/* Optional coach: looks at what the member really lifted lately and says what to aim for next time. Rule-based (free), with one short AI line per week. */

function coach_ensure(): void
{
    static $done = false;
    if ($done || setting('coach_ok2') === '1') { $done = true; return; }
    $done = true;
    if (!row("SHOW COLUMNS FROM users LIKE 'coach_on'")) {
        q('ALTER TABLE users ADD COLUMN coach_on TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!row("SHOW COLUMNS FROM users LIKE 'goal_kg'")) {
        q('ALTER TABLE users ADD COLUMN goal_kg DECIMAL(5,1) NULL');
    }
    set_setting('coach_ok2', '1');
}

function coach_on(array $u): bool
{
    coach_ensure();
    return (bool)val('SELECT coach_on FROM users WHERE id = ?', [(int)$u['id']]);
}

/** Weight lifts trained in the last 6 weeks: best working set of the latest session, plus how many sessions. */
function coach_recent_lifts(int $uid, int $limit = 10): array
{
    $rs = rows("SELECT e.id, e.name, w.id wid, w.performed_at, s.weight_kg, s.reps
        FROM workout_sets s JOIN workouts w ON w.id = s.workout_id JOIN exercises e ON e.id = s.exercise_id
        WHERE s.user_id = ? AND s.is_warmup = 0 AND s.weight_kg > 0 AND s.reps > 0 AND e.kind = 'weight' AND w.performed_at >= ?
        ORDER BY w.performed_at DESC, w.id DESC", [$uid, date('Y-m-d', strtotime('-42 days'))]);
    $by = [];
    foreach ($rs as $r) {
        $x = &$by[$r['id']];
        $x ??= ['id' => (int)$r['id'], 'name' => $r['name'], 'last' => $r['performed_at'], 'lastw' => (int)$r['wid'], 'kg' => 0.0, 'reps' => 0, 'sess' => [], 'prev' => 0.0];
        $x['sess'][(int)$r['wid']] = true;
        $e1 = (float)$r['weight_kg'] * (1 + (int)$r['reps'] / 30);
        if ((int)$r['wid'] === $x['lastw']) {
            if ($e1 > $x['kg'] * (1 + $x['reps'] / 30)) { $x['kg'] = (float)$r['weight_kg']; $x['reps'] = (int)$r['reps']; }
        } else {
            $x['prev'] = max($x['prev'], $e1);
        }
        unset($x);
    }
    $out = [];
    foreach ($by as $x) {
        $x['sessions'] = count($x['sess']);
        unset($x['sess']);
        $out[] = $x;
    }
    usort($out, fn($a, $b) => strcmp((string)$b['last'], (string)$a['last']) ?: $b['sessions'] <=> $a['sessions']);
    return array_slice($out, 0, $limit);
}

/** Simple double progression: reach 10 reps, then add weight and drop to about 8; otherwise add a rep. */
function coach_targets(int $uid, string $unit): array
{
    $stuck = ai_stuck_lift($uid);
    $out = [];
    foreach (coach_recent_lifts($uid, 8) as $l) {
        $kg = $l['kg'];
        $step = $kg >= 100 ? 5.0 : 2.5;
        $cur = $l['reps'] . ' x ' . fmt_weight($kg, $unit);
        if ($stuck !== null && $l['name'] === $stuck) {
            $go = 'Stuck for a month. Do a lighter week at ' . fmt_weight(round($kg * 0.9 / 2.5) * 2.5, $unit) . ', then build back up.';
        } elseif ($l['reps'] >= 10) {
            $go = 'Go up to ' . fmt_weight($kg + $step, $unit) . ' and aim for 8 reps.';
        } elseif ($l['reps'] >= 5) {
            $go = 'Same weight, aim for ' . ($l['reps'] + 1) . ' reps.';
        } else {
            $go = 'Same weight, aim for 5 reps before going up.';
        }
        $out[] = ['name' => $l['name'], 'last' => $cur, 'go' => $go, 'when' => rel_time((string)$l['last']), 'sessions' => $l['sessions']];
    }
    return $out;
}

/** Short card on Today: three things to aim for. */
function coach_card(array $u): void
{
    coach_ensure();
    $uid = (int)$u['id'];
    if (!coach_on($u)) {
        if ((int)val('SELECT COUNT(*) FROM workouts WHERE user_id = ?', [$uid]) >= 3) {
            echo '<p class="muted small" style="margin:.4rem 0"><a href="' . e(url('coach')) . '">Turn on the coach</a> to see what to aim for in your next workout.</p>';
        }
        return;
    }
    $t = array_slice(coach_targets($uid, $u['unit'] ?? 'kg'), 0, 3);
    if (!$t) { return; }
    ?>
<div class="card aicard coachcard">
  <b>Aim for next time</b>
  <?php foreach ($t as $x): ?><div class="coachline"><span><?= e($x['name']) ?></span><small><?= e($x['go']) ?></small></div><?php endforeach; ?>
  <a class="small" href="<?= e(url('coach')) ?>">All lifts and coaching</a>
</div>
<?php
}

/* ================= "What should I train today?" (free, rule-based, from the member's own history) ================= */

function train_groups(): array
{
    return ['push' => ['Push', ['Chest', 'Shoulders'], 'chest, shoulders and triceps'], 'pull' => ['Pull', ['Back', 'Arms'], 'back and biceps'], 'legs' => ['Legs', ['Legs', 'Core'], 'legs and core']];
}

/** Which of push, pull and legs is most due. Returns [key => ['days' => int|null, 'score' => float]] sorted best first. */
function train_rank(int $uid): array
{
    $area = [];
    foreach (muscle_areas() as $a => $regs) { foreach ($regs as $m) { $area[$m] = $a; } }
    $last = [];
    foreach (rows("SELECT e.subs s, COUNT(*) c, MAX(w.performed_at) d FROM workout_sets ws JOIN workouts w ON w.id = ws.workout_id JOIN exercises e ON e.id = ws.exercise_id
        WHERE ws.user_id = ? AND ws.is_warmup = 0 AND e.subs <> '' AND w.performed_at >= ? GROUP BY e.subs", [$uid, date('Y-m-d', strtotime('-60 days'))]) as $r) {
        $prim = explode(',', $r['s'])[0];
        $a = $area[$prim] ?? null;
        if ($a !== null && (int)$r['c'] >= 2 && (!isset($last[$a]) || $r['d'] > $last[$a])) { $last[$a] = $r['d']; }
    }
    $out = [];
    foreach (train_groups() as $k => [$name, $areas]) {
        $newest = null;
        foreach ($areas as $a) { if (isset($last[$a]) && ($newest === null || $last[$a] > $newest)) { $newest = $last[$a]; } }
        $days = $newest ? (int)floor((time() - strtotime((string)$newest)) / 86400) : null;
        // trained in the last 2 days: needs rest, so it ranks low; never trained: ranks high but below something overdue
        $score = $days === null ? 12.0 : ($days < 2 ? -5.0 + $days : (float)min($days, 14));
        $out[$k] = ['days' => $days, 'score' => $score];
    }
    uasort($out, fn($a, $b) => $b['score'] <=> $a['score']);
    return $out;
}

/** Exercises for a group: what the member already does (most used first), topped up from the library. */
function train_items(int $uid, string $key): array
{
    $area = [];
    foreach (muscle_areas() as $a => $regs) { foreach ($regs as $m) { $area[$m] = $a; } }
    $g = train_groups()[$key];
    $mus = ['push' => ['chest', 'shoulders', 'triceps'], 'pull' => ['lats', 'traps', 'lowback', 'biceps', 'forearms'], 'legs' => ['quads', 'hamstrings', 'glutes', 'calves', 'abs', 'obliques']][$key];
    $want = fn(string $subs) => in_array(explode(',', $subs)[0], $mus, true);
    $mine = rows("SELECT e.id, e.name, e.subs, COUNT(*) c FROM workout_sets ws JOIN workouts w ON w.id = ws.workout_id JOIN exercises e ON e.id = ws.exercise_id
        WHERE ws.user_id = ? AND ws.is_warmup = 0 AND e.kind IN ('weight','bodyweight') AND e.active = 1 AND e.subs <> '' AND w.performed_at >= ? GROUP BY e.id, e.name, e.subs ORDER BY c DESC", [$uid, date('Y-m-d', strtotime('-90 days'))]);
    $items = []; $perMuscle = [];
    foreach ($mine as $r) {
        if (!$want($r['subs'])) { continue; }
        $pm = explode(',', $r['subs'])[0];
        if (($perMuscle[$pm] ?? 0) >= 2) { continue; }
        $perMuscle[$pm] = ($perMuscle[$pm] ?? 0) + 1;
        $items[$r['id']] = ['id' => (int)$r['id'], 'name' => $r['name'], 'sets' => 3, 'reps' => '8-10'];
        if (count($items) >= 6) { break; }
    }
    if (count($items) < 5) {
        foreach (rows("SELECT e.id, e.name, e.subs, (SELECT COUNT(*) FROM workout_sets x WHERE x.exercise_id = e.id) c FROM exercises e WHERE e.active = 1 AND e.kind IN ('weight','bodyweight') AND e.subs <> '' ORDER BY c DESC LIMIT 400") as $r) {
            if (isset($items[$r['id']]) || !$want($r['subs'])) { continue; }
            $pm = explode(',', $r['subs'])[0];
            if (($perMuscle[$pm] ?? 0) >= 2) { continue; }
            $perMuscle[$pm] = ($perMuscle[$pm] ?? 0) + 1;
            $items[$r['id']] = ['id' => (int)$r['id'], 'name' => $r['name'], 'sets' => 3, 'reps' => '8-10'];
            if (count($items) >= 6) { break; }
        }
    }
    return array_values($items);
}

function train_why(array $rank, string $key): string
{
    $g = train_groups()[$key];
    $d = $rank[$key]['days'];
    $t = $d === null ? 'You have not trained ' . $g[2] . ' lately.' : ($d === 0 ? 'You trained ' . $g[2] . ' today.' : ucfirst($g[2]) . ' last trained ' . $d . ' day' . ($d === 1 ? '' : 's') . ' ago.');
    $rest = [];
    foreach ($rank as $k => $r) {
        if ($k !== $key && $r['days'] !== null && $r['days'] < 2) { $rest[] = strtolower(train_groups()[$k][2]) . ($r['days'] === 0 ? ' today' : ' yesterday'); }
    }
    return $t . ($rest ? ' You did ' . implode(' and ', $rest) . ', so those can rest.' : '');
}

/** One slim line on Today. */
function train_card(array $u): void
{
    $uid = (int)$u['id'];
    if ((int)val('SELECT COUNT(*) FROM workouts WHERE user_id = ?', [$uid]) < 3) { return; }
    $rank = train_rank($uid);
    $key = array_key_first($rank);
    ?>
<div class="card">
  <b>Train today: <?= e(train_groups()[$key][0]) ?></b>
  <p class="muted small" style="margin:.2rem 0 .6rem"><?= e(train_why($rank, $key)) ?></p>
  <a class="btn small" href="<?= e(url('train')) ?>">See the workout</a>
</div>
<?php
}
