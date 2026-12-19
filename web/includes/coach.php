<?php
declare(strict_types=1);

/* Optional coach: looks at what the member really lifted lately and says what to aim for next time. Rule-based (free), with one short AI line per week. */

function coach_ensure(): void
{
    static $done = false;
    if ($done || setting('coach_ok3') === '1') { $done = true; return; }
    $done = true;
    if (!row("SHOW COLUMNS FROM users LIKE 'coach_on'")) {
        q('ALTER TABLE users ADD COLUMN coach_on TINYINT(1) NOT NULL DEFAULT 0');
    }
    if (!row("SHOW COLUMNS FROM users LIKE 'goal_kg'")) {
        q('ALTER TABLE users ADD COLUMN goal_kg DECIMAL(5,1) NULL');
    }
    if (!row("SHOW COLUMNS FROM users LIKE 'coach_mode'")) {
        q('ALTER TABLE users ADD COLUMN coach_mode VARCHAR(10) NULL');
    }
    set_setting('coach_ok3', '1');
}

function coach_on(array $u): bool
{
    coach_ensure();
    return (bool)val('SELECT coach_on FROM users WHERE id = ?', [(int)$u['id']]);
}

/** Coaching style: build (muscle), strength, maintain (hold what you have, e.g. while cutting). Own choice first, otherwise from the goal. */
function coach_mode(array $u, bool $explicitOnly = false): string
{
    coach_ensure();
    $m = (string)val('SELECT coach_mode FROM users WHERE id = ?', [(int)$u['id']]);
    if (in_array($m, ['build', 'strength', 'maintain'], true)) { return $m; }
    if ($explicitOnly) { return ''; }
    return match ((string)(val('SELECT goal FROM users WHERE id = ?', [(int)$u['id']]) ?: 'muscle')) {
        'strength' => 'strength', 'fatloss' => 'maintain', default => 'build',
    };
}

/** Weight lifts trained in the last 6 weeks: best working set of the latest session, plus how many sessions. */
function coach_recent_lifts(int $uid, int $limit = 10): array
{
    $rs = rows("SELECT e.id, e.name, e.subs, w.id wid, w.performed_at, s.weight_kg, s.reps
        FROM workout_sets s JOIN workouts w ON w.id = s.workout_id JOIN exercises e ON e.id = s.exercise_id
        WHERE s.user_id = ? AND s.is_warmup = 0 AND s.weight_kg > 0 AND s.reps > 0 AND e.kind = 'weight' AND w.performed_at >= ?
        ORDER BY w.performed_at DESC, w.id DESC", [$uid, date('Y-m-d', strtotime('-90 days'))]);
    $by = [];
    foreach ($rs as $r) {
        $x = &$by[$r['id']];
        $x ??= ['id' => (int)$r['id'], 'name' => $r['name'], 'subs' => (string)$r['subs'], 'last' => $r['performed_at'], 'lastw' => (int)$r['wid'], 'kg' => 0.0, 'reps' => 0, 'sess' => [], 'prev' => 0.0];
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
function coach_targets(int $uid, string $unit, int $limit = 8): array
{
    $stuck = ai_stuck_lift($uid);
    $out = [];
    foreach (coach_recent_lifts($uid, $limit) as $l) {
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
        $out[] = ['name' => $l['name'], 'subs' => $l['subs'], 'last' => $cur, 'go' => $go, 'when' => rel_time((string)$l['last']), 'sessions' => $l['sessions']];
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
    $all = coach_targets($uid, $u['unit'] ?? 'kg', 40);
    // follow the day we suggest, so the two cards never disagree (legs day = leg lifts)
    $title = 'Aim for next time';
    $plan = train_plan($uid);
    if ($plan['groups'] && in_array($plan['mode'], ['split', 'new'], true)) {
        $g = $plan['groups'][array_key_first($plan['groups'])];
        $mine = array_values(array_filter($all, fn($x) => in_array(explode(',', (string)$x['subs'])[0], $g['mus'], true)));
        if (!$mine) { return; }
        $all = $mine;
        $title = 'Aim for today: ' . $g['name'];
    }
    $t = array_slice($all, 0, 3);
    if (!$t) { return; }
    ?>
<div class="card aicard coachcard">
  <b><?= e($title) ?></b>
  <?php foreach ($t as $x): ?><div class="coachline"><span><?= e($x['name']) ?></span><small><?= e($x['go']) ?></small></div><?php endforeach; ?>
  <a class="small" href="<?= e(url('coach')) ?>">All lifts and coaching</a>
</div>
<?php
}

/* ================= "What should I train today?" (free, rule-based, learns how the member really trains) ================= */

/** Primary-muscle lists per body area. */
function train_area_muscles(array $areas): array
{
    $m = [];
    foreach ($areas as $a) { foreach (muscle_areas()[$a] ?? [] as $x) { $m[] = $x; } }
    return $m;
}

/**
 * Works out how this member trains from the last 120 days.
 * mode: 'new' (too little history, push/pull/legs as a start), 'cardio' (mostly cardio), 'full' (full-body sessions),
 * 'split' (their own day types, e.g. chest+arms, back, legs). groups are ranked: what is most due first.
 */
function train_plan(int $uid): array
{
    static $cache = [];
    if (isset($cache[$uid])) { return $cache[$uid]; }
    $area = [];
    foreach (muscle_areas() as $a => $regs) { foreach ($regs as $m) { $area[$m] = $a; } }
    $rs = rows("SELECT w.id wid, w.performed_at d, e.kind k, e.subs s, COUNT(*) c FROM workout_sets ws JOIN workouts w ON w.id = ws.workout_id JOIN exercises e ON e.id = ws.exercise_id
        WHERE ws.user_id = ? AND ws.is_warmup = 0 AND w.performed_at >= ? GROUP BY w.id, w.performed_at, e.kind, e.subs ORDER BY w.performed_at DESC", [$uid, date('Y-m-d', strtotime('-120 days'))]);
    $w = [];
    foreach ($rs as $r) {
        $x = &$w[$r['wid']];
        $x ??= ['d' => $r['d'], 'cardio' => 0, 'str' => 0, 'areas' => []];
        if (in_array($r['k'], ['cardio', 'duration'], true)) { $x['cardio'] += (int)$r['c']; }
        else {
            $x['str'] += (int)$r['c'];
            $pm = explode(',', (string)$r['s'])[0];
            if (isset($area[$pm])) { $x['areas'][$area[$pm]] = ($x['areas'][$area[$pm]] ?? 0) + (int)$r['c']; }
        }
        unset($x);
    }
    $n = count($w);
    $plan = ['mode' => 'new', 'groups' => [], 'n' => $n];
    $ppl = ['push' => ['Push', ['chest', 'shoulders', 'triceps'], 'chest, shoulders and triceps', ['Chest', 'Shoulders']], 'pull' => ['Pull', ['lats', 'traps', 'lowback', 'biceps', 'forearms'], 'back and biceps', ['Back', 'Arms']], 'legs' => ['Legs', ['quads', 'hamstrings', 'glutes', 'calves', 'abs', 'obliques'], 'legs and core', ['Legs', 'Core']]];
    $lastOf = function (array $areas) use ($w): ?string {
        $best = null;
        foreach ($w as $x) {
            $hit = 0;
            foreach ($areas as $a) { if (($x['areas'][$a] ?? 0) >= 2) { $hit++; } }
            if ($hit >= max(1, (int)ceil(count($areas) * 0.6)) && ($best === null || $x['d'] > $best)) { $best = $x['d']; }
        }
        return $best;
    };
    $score = function (?string $d): array {
        $days = $d ? (int)floor((time() - strtotime($d)) / 86400) : null;
        return [$days, $days === null ? 12.0 : ($days < 2 ? -5.0 + $days : (float)min($days, 14))];
    };
    $cardioW = count(array_filter($w, fn($x) => $x['cardio'] > $x['str']));
    if ($n >= 3 && $cardioW / $n >= 0.7) {
        $plan['mode'] = 'cardio';
        return $cache[$uid] = $plan;
    }
    $strW = array_filter($w, fn($x) => $x['str'] > 0 && $x['areas']);
    if (count($strW) >= 3) {
        $avg = array_sum(array_map(fn($x) => count(array_filter($x['areas'], fn($c) => $c >= 2)), $strW)) / count($strW);
        if ($avg >= 3.5 || count(array_filter($strW, fn($x) => count(array_filter($x['areas'], fn($c) => $c >= 2)) >= 4)) / count($strW) >= 0.5) {
            // full-body trainer: every session covers most areas; steer towards the areas that have waited longest
            $plan['mode'] = 'full';
            $stale = [];
            foreach (array_keys(muscle_areas()) as $a) { $stale[$a] = $lastOf([$a]); }
            uasort($stale, fn($x, $y) => strcmp((string)$x, (string)$y));
            $order = array_slice(array_keys($stale), 0, 6);
            [$days] = $score($lastOf(array_keys(muscle_areas())));
            $plan['groups']['full'] = ['name' => 'Full body', 'mus' => train_area_muscles($order), 'areas' => $order, 'days' => $days, 'score' => 10.0,
                'why' => 'You usually train the whole body. Start with ' . strtolower($order[0]) . ' and ' . strtolower($order[1]) . ', which have waited longest.'];
            return $cache[$uid] = $plan;
        }
        // their own day types: the most common combinations of body areas
        $combos = [];
        foreach ($strW as $x) {
            $k = array_keys(array_filter($x['areas'], fn($c) => $c >= 2)); sort($k);
            if ($k && count($k) <= 3) { $combos[implode('+', $k)] = ($combos[implode('+', $k)] ?? 0) + 1; }
        }
        arsort($combos);
        $types = array_slice(array_keys(array_filter($combos, fn($c) => $c >= 2)), 0, 4);
        // a body area they train but no day type covers (often legs) still gets its own day, so it is never forgotten
        $covered = [];
        foreach ($types as $t) { foreach (explode('+', $t) as $a) { $covered[$a] = true; } }
        foreach (['Legs', 'Back', 'Chest', 'Shoulders'] as $a) {
            if (isset($covered[$a])) { continue; }
            $hits = count(array_filter($strW, fn($x) => ($x['areas'][$a] ?? 0) >= 2));
            if ($hits >= ($a === 'Legs' ? 1 : 2) && count($types) < 6) { $types[] = $a; $covered[$a] = true; }
        }
        // their own rotation: which day type usually follows the one they did last
        $label = function (array $x) use ($types): ?string {
            $best = null; $bs = 0;
            foreach ($types as $t) { $sc = 0; foreach (explode('+', $t) as $a) { $sc += $x['areas'][$a] ?? 0; } if ($sc > $bs) { $bs = $sc; $best = $t; } }
            return $best;
        };
        $seq = [];
        foreach (array_reverse($strW, true) as $x) { $seq[] = $label($x); }
        $nextAfter = null;
        $lastLabel = $seq ? end($seq) : null;
        if ($lastLabel !== null) {
            $cnt = [];
            for ($i = 0; $i < count($seq) - 1; $i++) { if ($seq[$i] === $lastLabel && $seq[$i + 1] !== null && $seq[$i + 1] !== $lastLabel) { $cnt[$seq[$i + 1]] = ($cnt[$seq[$i + 1]] ?? 0) + 1; } }
            if ($cnt) { arsort($cnt); $nextAfter = array_key_first($cnt); }
        }
        if (count($types) >= 2) {
            $plan['mode'] = 'split';
            foreach ($types as $t) {
                $areas = explode('+', $t);
                [$days, $sc] = $score($lastOf($areas));
                if ($t === $nextAfter) { $sc += 3; }
                $plan['groups'][$t] = ['name' => count($areas) > 1 ? implode(', ', array_slice($areas, 0, -1)) . ' and ' . end($areas) : $areas[0], 'mus' => train_area_muscles($areas), 'areas' => $areas, 'days' => $days, 'score' => $sc,
                    'why' => ($days === null ? 'You have not done this lately.' : ($days === 0 ? 'You did this today.' : 'You did this ' . $days . ' day' . ($days === 1 ? '' : 's') . ' ago.')) . ' It is one of your usual training days.'];
            }
            uasort($plan['groups'], fn($a, $b) => $b['score'] <=> $a['score']);
            return $cache[$uid] = $plan;
        }
    }
    // little or mixed history: push, pull, legs as a sensible start
    foreach ($ppl as $k => [$name, $mus, $label, $areas]) {
        [$days, $sc] = $score($lastOf($areas));
        $plan['groups'][$k] = ['name' => $name, 'mus' => $mus, 'areas' => $areas, 'days' => $days, 'score' => $sc,
            'why' => $days === null ? 'You have not trained ' . $label . ' lately.' : ($days === 0 ? 'You trained ' . $label . ' today.' : ucfirst($label) . ' last trained ' . $days . ' day' . ($days === 1 ? '' : 's') . ' ago.')];
    }
    uasort($plan['groups'], fn($a, $b) => $b['score'] <=> $a['score']);
    return $cache[$uid] = $plan;
}

/** Exercises for a group: what the member already does (most used first), topped up from the library. */
function train_items(int $uid, array $g): array
{
    $mus = $g['mus'];
    $want = fn(string $subs) => in_array(explode(',', $subs)[0], $mus, true);
    $max = ($g['name'] ?? '') === 'Full body' ? 7 : 6;
    $mine = rows("SELECT e.id, e.name, e.subs, COUNT(*) c FROM workout_sets ws JOIN workouts w ON w.id = ws.workout_id JOIN exercises e ON e.id = ws.exercise_id
        WHERE ws.user_id = ? AND ws.is_warmup = 0 AND e.kind IN ('weight','bodyweight') AND e.active = 1 AND e.subs <> '' AND w.performed_at >= ? GROUP BY e.id, e.name, e.subs ORDER BY c DESC", [$uid, date('Y-m-d', strtotime('-90 days'))]);
    $byArea = [];
    foreach (muscle_areas() as $a => $regs) { foreach ($regs as $m) { $byArea[$m] = $a; } }
    $order = $g['areas'] ?? [];
    $items = []; $per = [];
    $take = function (array $list) use (&$items, &$per, $want, $max, $order, $byArea) {
        // round-robin over the areas in priority order so a full-body day touches everything
        foreach ([0, 1] as $round) {
            foreach ($order ?: [''] as $a) {
                foreach ($list as $r) {
                    if (count($items) >= $max) { return; }
                    if (isset($items[$r['id']]) || !$want($r['subs'])) { continue; }
                    $pm = explode(',', $r['subs'])[0];
                    if ($a !== '' && ($byArea[$pm] ?? '') !== $a) { continue; }
                    if (($per[$pm] ?? 0) > $round) { continue; }
                    $per[$pm] = ($per[$pm] ?? 0) + 1;
                    $items[$r['id']] = ['id' => (int)$r['id'], 'name' => $r['name'], 'sets' => 3, 'reps' => '8-10'];
                    break;
                }
            }
        }
    };
    $take($mine);
    if (count($items) < 5) {
        $lib = rows("SELECT e.id, e.name, e.subs, (SELECT COUNT(*) FROM workout_sets x WHERE x.exercise_id = e.id) c FROM exercises e WHERE e.active = 1 AND e.kind IN ('weight','bodyweight') AND e.subs <> '' ORDER BY c DESC LIMIT 400");
        $take($lib);
    }
    return array_values($items);
}

/** Weekly cardio goals from the last four weeks: a little more than the member already does. */
function train_cardio(int $uid): array
{
    $mon = strtotime('monday this week');
    $weeks = [];
    for ($i = 0; $i < 5; $i++) {
        $a = date('Y-m-d', $mon - $i * 604800); $b = date('Y-m-d', $mon - ($i - 1) * 604800);
        $r = row("SELECT COUNT(DISTINCT w.id) n, COALESCE(SUM(ws.duration_sec),0) sec, COALESCE(SUM(ws.distance_m),0) m FROM workouts w JOIN workout_sets ws ON ws.workout_id = w.id JOIN exercises e ON e.id = ws.exercise_id
            WHERE w.user_id = ? AND w.performed_at >= ? AND w.performed_at < ? AND e.kind IN ('cardio','duration')", [$uid, $a, $b]);
        $weeks[] = ['n' => (int)$r['n'], 'min' => (int)round($r['sec'] / 60), 'km' => round($r['m'] / 1000, 1)];
    }
    $this_ = array_shift($weeks);
    $prev = array_filter($weeks, fn($x) => $x['n'] > 0);
    $cnt = max(1, count($prev));
    $avg = ['n' => array_sum(array_column($prev, 'n')) / $cnt, 'min' => array_sum(array_column($prev, 'min')) / $cnt, 'km' => array_sum(array_column($prev, 'km')) / $cnt];
    return ['now' => $this_, 'avg' => $avg,
        'goal' => ['n' => max(2, (int)round($avg['n'])), 'min' => max(30, (int)(round($avg['min'] * 1.1 / 5) * 5)), 'km' => $avg['km'] > 0 ? max(2.0, round($avg['km'] * 1.1 * 2) / 2) : 0]];
}

/** One slim card on Today. */
function train_card(array $u): void
{
    $uid = (int)$u['id'];
    $p = train_plan($uid);
    if ($p['n'] < 3) { return; }
    if ($p['mode'] === 'cardio') {
        $c = train_cardio($uid);
        ?>
<div class="card">
  <b>Your week: <?= (int)$c['now']['min'] ?> of <?= (int)$c['goal']['min'] ?> minutes</b>
  <p class="muted small" style="margin:.2rem 0 .6rem"><?= (int)$c['now']['n'] ?> of <?= (int)$c['goal']['n'] ?> sessions<?= $c['goal']['km'] > 0 ? ', ' . number_format($c['now']['km'], 1) . ' of ' . number_format($c['goal']['km'], 1) . ' km' : '' ?>. A small step up from your usual week.</p>
  <a class="btn small" href="<?= e(url('train')) ?>">See your goals</a>
</div>
<?php
        return;
    }
    $key = array_key_first($p['groups']);
    $g = $p['groups'][$key];
    ?>
<div class="card">
  <b>Train today: <?= e($g['name']) ?></b>
  <p class="muted small" style="margin:.2rem 0 .6rem"><?= e($g['why']) ?></p>
  <a class="btn small" href="<?= e(url('train')) ?>">See the workout</a>
</div>
<?php
}


/**
 * Rule-based "push me" suggestion for one exercise (free, no AI calls).
 * Uses the exercise's own history, the user's goal and how long it was since they trained it.
 * Returns null when there is nothing sensible to say. Weight is in the user's unit.
 */
function coach_suggest(array $u, int $exId, float $step): ?array
{
    $uid = (int)$u['id'];
    $ex = row('SELECT id, kind FROM exercises WHERE id = ?', [$exId]);
    if (!$ex || !in_array($ex['kind'], ['weight', 'bodyweight'], true)) {
        return null;
    }
    $lb = ($u['unit'] ?? 'kg') === 'lb';
    $f = $lb ? LB_PER_KG : 1.0;
    $step = $step > 0 ? $step : ($lb ? 5.0 : 2.5);
    $goal = (string)(val('SELECT goal FROM users WHERE id = ?', [$uid]) ?: 'muscle');
    $mode = coach_mode($u);
    if (coach_mode($u, true) !== '') {
        [$lo, $hi] = $mode === 'strength' ? [3, 6] : [8, 12];
    } else {
        [$lo, $hi] = match ($goal) {
            'strength' => [3, 6],
            'endurance', 'fatloss', 'health' => [10, 15],
            default => [8, 12],
        };
    }
    $wids = rows('SELECT s.workout_id, MAX(w.performed_at) at FROM workout_sets s JOIN workouts w ON w.id = s.workout_id
                  WHERE s.user_id = ? AND s.exercise_id = ? AND s.is_warmup = 0 GROUP BY s.workout_id ORDER BY at DESC LIMIT 6', [$uid, $exId]);
    if (!$wids) {
        return null;
    }
    $sessions = [];
    foreach ($wids as $r) {
        $sets = rows('SELECT weight_kg, reps FROM workout_sets WHERE user_id = ? AND exercise_id = ? AND workout_id = ? AND is_warmup = 0 AND reps > 0',
            [$uid, $exId, (int)$r['workout_id']]);
        if (!$sets) {
            continue;
        }
        $top = null;
        $e1 = 0.0;
        foreach ($sets as $x) {
            $w = $x['weight_kg'] !== null ? (float)$x['weight_kg'] * $f : 0.0;
            $rp = (int)$x['reps'];
            if (!$top || $w > $top['w'] || ($w == $top['w'] && $rp > $top['r'])) {
                $top = ['w' => $w, 'r' => $rp];
            }
            $e1 = max($e1, $w * (1 + min($rp, 12) / 30));
        }
        $sessions[] = ['days' => (int)round((strtotime(date('Y-m-d')) - strtotime(date('Y-m-d', strtotime((string)$r['at'])))) / 86400),
            'w' => $top['w'], 'r' => $top['r'], 'n' => count($sets), 'e1' => $e1];
    }
    if (!$sessions) {
        return null;
    }
    $L = $sessions[0];
    $best = max(array_column($sessions, 'e1'));
    $bw = $L['w'] <= 0;
    $round = fn(float $v): float => round(round($v / $step) * $step, 2);
    $w = $L['w'];
    $r = $L['r'];
    $why = '';
    $days = $L['days'];

    if ($days > 14) {
        // Time off: do not push, ease back in.
        if ($days <= 35) {
            $why = 'It has been ' . ceil($days / 7) . ' weeks. Repeat last time, no rush.';
        } elseif ($days <= 90) {
            $w = $bw ? 0 : $round($w * 0.9);
            $why = 'A while since you did this. Start a bit lighter and build back.';
        } else {
            $w = $bw ? 0 : $round($w * 0.8);
            $r = max($r, $lo);
            $why = 'Long break. Ease back in with a lighter weight.';
        }
    } else {
        // Stuck? Same top weight and no better reps over the last three sessions.
        $stuck = $mode !== 'maintain' && count($sessions) >= 3 && $sessions[0]['w'] == $sessions[1]['w'] && $sessions[1]['w'] == $sessions[2]['w']
            && $sessions[0]['r'] <= $sessions[2]['r'] && !$bw;
        if ($stuck) {
            $w = $round($w * 0.9);
            $r = $hi;
            $why = 'Stuck for a few sessions. Drop 10% and rebuild, it usually breaks the plateau.';
        } elseif ($mode === 'maintain' && $r < $hi) {
            $why = 'Hold it. Matching last time is a win while you keep your muscle.';
        } elseif ($r >= $hi) {
            if ($bw) {
                $r += 2;
                $why = 'You hit the top of the range. Add reps.';
            } else {
                $w = $round($w + max($step, $w * 0.025));
                $r = $lo;
                $why = 'You reached the top of the rep range. Add weight.';
            }
        } elseif ($r < $lo) {
            $r = $lo;
            $why = 'Stay at this weight and aim for ' . $lo . ' reps.';
        } else {
            $r = min($hi, $r + ($hi - $r > 3 ? 2 : 1));
            $why = 'Same weight, beat your reps.';
        }
    }
    $est = $bw ? 0.0 : $w * (1 + min($r, 12) / 30);
    $pr = $days <= 14 && empty($stuck) && $est > 0 && $est > $best * 1.001;
    return ['ok' => true, 'w' => $bw ? '' : (string)$w, 'r' => $r, 'n' => max(1, min(6, $L['n'])), 'why' => $why, 'pr' => $pr, 'lo' => $lo, 'hi' => $hi, 'mode' => $mode,
        'last' => ['w' => $L['w'], 'r' => $L['r'], 'days' => $days]];
}
