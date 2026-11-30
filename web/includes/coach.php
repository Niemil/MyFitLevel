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
