<?php
declare(strict_types=1);

/* A Today page each member can arrange: which cards show and in what order. Stored as JSON on the user. Not set = the standard layout. */

function today_ensure(): void
{
    static $done = false;
    if ($done || setting('today_layout_ok1') === '1') { $done = true; return; }
    $done = true;
    if (!row("SHOW COLUMNS FROM users LIKE 'today_layout'")) {
        q('ALTER TABLE users ADD COLUMN today_layout TEXT NULL');
    }
    q('CREATE TABLE IF NOT EXISTS bw_log (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, day DATE NOT NULL, kg DECIMAL(5,1) NOT NULL,
        UNIQUE KEY uq_bwl (user_id, day), CONSTRAINT fk_bwl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    set_setting('today_layout_ok1', '1');
}

/** Remember a weigh-in so the weight graph has history. */
function bw_log(int $uid, float $kg): void
{
    try {
        today_ensure();
        q('INSERT INTO bw_log (user_id, day, kg) VALUES (?,?,?) ON DUPLICATE KEY UPDATE kg = VALUES(kg)', [$uid, date('Y-m-d'), round($kg, 1)]);
    } catch (Throwable $e) {
        error_log('bw_log: ' . $e->getMessage());
    }
}

/** key => [label, what it is, shown by default, group, renderer]. The order here is the standard order. */
function today_widgets(): array
{
    return [
        'recent'       => ['Recent workouts', 'Your last workouts as thin rows. Tap one to see what you did.', true, 'Training', fn(array $u) => today_recent_card($u)],
        'routine_next' => ['Next routine', 'Which of your routines is next in the rotation.', true, 'Training', fn(array $u) => routine_next_card($u)],
        'train'        => ['Train today', 'What to train today, based on your own rhythm.', true, 'Training', fn(array $u) => train_card($u)],
        'coach'        => ['Aim for next time', 'The coach: what to try on your lifts.', true, 'Training', fn(array $u) => coach_card($u)],
        'scheduled'    => ['Scheduled routine', 'The routine you planned for today.', true, 'Training', fn(array $u) => today_card($u)],
        'ai_week'      => ['Your week (AI note)', 'Short weekly recap, when you have it turned on.', true, 'Training', fn(array $u) => ai_week_card($u)],
        'ai_month'     => ['Your month (AI note)', 'Monthly review, when you have it turned on.', true, 'Training', fn(array $u) => ai_month_card($u)],
        'week'         => ['Weekly goal and events', 'Weekly goal progress, streak and live events.', true, 'Training', fn(array $u) => week_card($u)],
        'fito'         => ['Fito says', 'A tip from your hero.', true, 'Game', fn(array $u) => fito_coach_card($u)],
        'feed'         => ['Boss and coins', 'This week\'s boss, your damage and coins.', true, 'Game', fn(array $u) => game_feed_card($u)],
        'boss'         => ['Boss arena', 'Who hits the boss hardest this week.', true, 'Game', fn(array $u) => game_boss_arena($u)],
        'steps'        => ['Steps today', 'Steps against your daily goal.', true, 'Body', fn(array $u) => game_steps_bar($u)],
        'quick'        => ['Update weight or steps', 'Quick form for weight and steps (also earlier days).', true, 'Body', fn(array $u) => quick_update_card($u)],
        'snake'        => ['SnakeDiet tip', 'Pointer to snakediet.org, for fat loss goals.', true, 'Other', fn(array $u) => snake_card($u)],
        // new, off until you add them
        'team'         => ['My team', 'Your team, its level and the team boss.', false, 'Game', fn(array $u) => today_team_card($u)],
        'records'      => ['Latest records', 'Your newest personal records.', false, 'Training', fn(array $u) => today_records_card($u)],
        'nextach'      => ['Next achievement', 'The achievement you are closest to.', false, 'Game', fn(array $u) => today_nextach_card($u)],
        'graph'        => ['Graph', 'A graph you choose: an exercise, cardio, volume, steps or weight.', false, 'Body', fn(array $u) => today_graph_card($u)],
        'graph2'       => ['Second graph', 'A second graph, if one is not enough.', false, 'Body', fn(array $u) => today_graph_card($u, 2)],
    ];
}

function today_default_keys(): array
{
    $out = [];
    foreach (today_widgets() as $k => $w) { if ($w[2]) { $out[] = $k; } }
    return $out;
}

/** Stored settings: ['order' => [keys shown, in order], 'graph' => choice, 'graph2' => choice]. */
function today_settings(array $u): array
{
    today_ensure();
    $raw = (string)($u['today_layout'] ?? '');
    $j = $raw !== '' ? json_decode($raw, true) : null;
    return is_array($j) ? $j : [];
}

function today_keys(array $u): array
{
    $s = today_settings($u);
    if (!isset($s['order']) || !is_array($s['order'])) { return today_default_keys(); }
    $defs = today_widgets();
    return array_values(array_unique(array_filter($s['order'], fn($k) => is_string($k) && isset($defs[$k]))));
}

function today_save(int $uid, ?array $s): void
{
    today_ensure();
    q('UPDATE users SET today_layout = ? WHERE id = ?', [$s === null ? null : json_encode($s), $uid]);
}

function today_render(array $u): void
{
    $defs = today_widgets();
    foreach (today_keys($u) as $k) {
        if (game_off($u) && ($defs[$k][3] ?? '') === 'Game') { continue; }
        try { ($defs[$k][4])($u); } catch (Throwable $e) { error_log('today widget ' . $k . ': ' . $e->getMessage()); }
    }
}


/** "5 h ago", "3 days ago", or the date when it was more than a week ago. */
function when_short(string $dt): string
{
    $t = strtotime($dt);
    if (!$t) { return $dt; }
    $d = time() - $t;
    if ($d < 3600) { return max(1, intdiv($d, 60)) . ' min ago'; }
    if ($d < 86400) { return intdiv($d, 3600) . ' h ago'; }
    if ($d < 86400 * 2) { return 'yesterday'; }
    if ($d < 86400 * 7) { return intdiv($d, 86400) . ' days ago'; }
    return date('j M', $t) . (date('Y', $t) !== date('Y') ? date(' Y', $t) : '');
}

/** Thin expandable rows with the last few workouts. */
function today_recent_card(array $u): void
{
    $uid = (int)$u['id'];
    $lb = ($u['unit'] ?? 'kg') === 'lb'; $k = $lb ? LB_PER_KG : 1.0; $un = $lb ? 'lb' : 'kg'; $du = $lb ? 'mi' : 'km';
    $ws = rows('SELECT id, title, performed_at, volume_kg, set_count, duration_sec FROM workouts WHERE user_id = ? ORDER BY performed_at DESC, id DESC LIMIT 5', [$uid]);
    if (!$ws) { return; }
    $ids = array_map(fn($w) => (int)$w['id'], $ws);
    $in = implode(',', $ids);
    $area = [];
    foreach (muscle_areas() as $a => $regs) { foreach ($regs as $m) { $area[$m] = $a; } }
    $ex = [];
    foreach (rows("SELECT s.workout_id wid, e.name, e.kind, e.subs, COUNT(*) sets, MAX(s.weight_kg) mx, MAX(s.reps) mr, SUM(s.reps) tr, COALESCE(SUM(s.distance_m),0) dist, COALESCE(SUM(s.duration_sec),0) dur,
        (SELECT x.reps FROM workout_sets x WHERE x.workout_id = s.workout_id AND x.exercise_id = s.exercise_id AND x.is_warmup = 0 ORDER BY x.weight_kg DESC, x.reps DESC LIMIT 1) topreps
        FROM workout_sets s JOIN exercises e ON e.id = s.exercise_id WHERE s.workout_id IN ($in) AND s.is_warmup = 0 GROUP BY s.workout_id, e.id, e.name, e.kind, e.subs ORDER BY MIN(s.id)") as $r) {
        $ex[(int)$r['wid']][] = $r;
    }
    echo '<section class="card recentw"><b>Recent workouts</b>';
    foreach ($ws as $w) {
        $list = $ex[(int)$w['id']] ?? [];
        $cnt = [];
        foreach ($list as $r) { $a = $area[explode(',', (string)$r['subs'])[0]] ?? null; if ($a && !in_array($r['kind'], ['cardio', 'duration'], true)) { $cnt[$a] = ($cnt[$a] ?? 0) + (int)$r['sets']; } }
        arsort($cnt);
        $what = trim((string)$w['title']) !== '' ? (string)$w['title'] : ($cnt ? implode(', ', array_slice(array_keys($cnt), 0, 2)) : ($list && in_array($list[0]['kind'], ['cardio', 'duration'], true) ? $list[0]['name'] : 'Workout'));
        echo '<details class="rw"><summary><span class="rw-t">' . e($what) . '</span><span class="rw-d muted">' . e(when_short((string)$w['performed_at'])) . '</span></summary><div class="rw-b">';
        foreach ($list as $r) {
            if ((float)$r['mx'] > 0) { $line = (int)$r['sets'] . ' sets, top ' . fmt_num((float)$r['mx'] * $k, 1) . ' ' . $un . ' × ' . (int)$r['topreps']; }
            elseif ((float)$r['dist'] > 0) { $line = fmt_num((float)$r['dist'] / 1000 * ($lb ? 0.621371 : 1), 1) . ' ' . $du . ((float)$r['dur'] > 0 ? ' in ' . fmt_duration((int)$r['dur']) : ''); }
            elseif ((float)$r['dur'] > 0 && !(int)$r['tr']) { $line = fmt_duration((int)$r['dur']); }
            else { $line = (int)$r['sets'] . ' sets, ' . (int)$r['tr'] . ' reps'; }
            echo '<div class="rw-x"><span>' . e($r['name']) . '</span><small class="muted">' . e($line) . '</small></div>';
        }
        $meta = [date('D j M, H:i', strtotime((string)$w['performed_at']))];
        if ((int)$w['duration_sec'] > 0) { $meta[] = fmt_duration((int)$w['duration_sec']); }
        if ((float)$w['volume_kg'] > 0) { $meta[] = fmt_big((float)$w['volume_kg'] * $k) . ' ' . $un . ' lifted'; }
        echo '<p class="muted small" style="margin:.4rem 0 0">' . e(implode(' · ', $meta)) . ' · <a href="' . e(url('workout/' . (int)$w['id'])) . '">Open workout</a></p></div></details>';
    }
    echo '</section>';
}

/* ---------- new cards ---------- */

function today_team_card(array $u): void
{
    $tm = game_team_of((int)$u['id']);
    if (!$tm) {
        echo '<section class="card"><b>Team</b><p class="muted small" style="margin:.3rem 0 .6rem">You are not in a team yet. Teams share a boss, a vault and bonuses.</p><a class="btn small" href="' . e(url('teams')) . '">Find a team</a></section>';
        return;
    }
    $n = (int)val('SELECT COUNT(*) FROM team_members WHERE team_id = ?', [(int)$tm['id']]);
    $need = game_team_xp_need((int)$tm['level'] + 1);
    $pct = $need > 0 ? (int)min(100, floor((int)$tm['xp'] / $need * 100)) : 0;
    $b = game_team_bonus((int)$tm['id']);
    echo '<a class="card" href="' . e(url('team/' . (int)$tm['id'])) . '" style="display:block;color:inherit"><div class="sb-top"><b>' . e((string)$tm['emoji']) . ' ' . e((string)$tm['name']) . '</b><span class="muted small">level ' . (int)$tm['level'] . ' · ' . $n . ' member' . ($n === 1 ? '' : 's') . '</span></div>'
       . '<div class="sb-track"><i style="width:' . $pct . '%"></i></div><p class="muted small" style="margin:.4rem 0 0">+' . (int)$b['dmg'] . '% damage, +' . (int)$b['coin'] . '% coins from your team</p></a>';
}

function today_records_card(array $u): void
{
    $uid = (int)$u['id'];
    $k = ($u['unit'] ?? 'kg') === 'lb' ? LB_PER_KG : 1.0;
    $un = $k === 1.0 ? 'kg' : 'lb';
    $rs = rows("SELECT e.name, s.weight_kg, s.reps, DATE(w.performed_at) d, w.id wid FROM workout_sets s JOIN workouts w ON w.id = s.workout_id JOIN exercises e ON e.id = s.exercise_id
        WHERE s.user_id = ? AND s.is_pr = 1 AND s.is_warmup = 0 ORDER BY w.performed_at DESC, s.id DESC LIMIT 12", [$uid]);
    if (!$rs) { return; }
    $seen = []; echo '<section class="card"><b>Latest records</b>';
    foreach ($rs as $r) {
        if (isset($seen[$r['name']]) || count($seen) >= 3) { continue; }
        $seen[$r['name']] = 1;
        $what = (float)$r['weight_kg'] > 0 ? fmt_num((float)$r['weight_kg'] * $k, 1) . ' ' . $un . ' × ' . (int)$r['reps'] : (int)$r['reps'] . ' reps';
        echo '<a class="gb-row" href="' . e(url('workout/' . (int)$r['wid'])) . '"><span class="grow">' . e($r['name']) . '<br><small class="muted">' . e(date('j M', strtotime($r['d']))) . '</small></span><b>' . e($what) . '</b></a>';
    }
    echo '</section>';
}

function today_nextach_card(array $u): void
{
    $uid = (int)$u['id'];
    $earned = array_column(rows('SELECT code FROM user_badges WHERE user_id = ?', [$uid]), 'code');
    $stats = user_stats($uid);
    $best = null; $bp = -1;
    foreach (badge_defs() as $code => $d) {
        if (in_array($code, $earned, true)) { continue; }
        $p = (int)min(99, floor(metric_value($stats, $d[3]) / max(1, $d[4]) * 100));
        if ($p > $bp) { $bp = $p; $best = $d; }
    }
    if (!$best) { return; }
    echo '<a class="card" href="' . e(url('badges')) . '" style="display:block;color:inherit"><div class="sb-top"><b>' . $best[2] . ' ' . e($best[0]) . '</b><span class="muted small">' . $bp . '%</span></div><div class="sb-track"><i style="width:' . $bp . '%"></i></div><p class="muted small" style="margin:.4rem 0 0">' . e($best[1]) . '</p></a>';
}

/* ---------- graphs ---------- */

/** What a graph can show: 'volume', 'steps', 'weight', 'cardio' or 'ex:<id>'. */
function graph_choices(int $uid): array
{
    $out = ['volume' => 'Weekly volume (lifting)', 'steps' => 'Steps, last 14 days', 'weight' => 'Bodyweight', 'cardio' => 'Cardio distance per week'];
    foreach (rows('SELECT e.id, e.name FROM workout_sets s JOIN exercises e ON e.id = s.exercise_id WHERE s.user_id = ? AND s.is_warmup = 0 GROUP BY e.id, e.name ORDER BY COUNT(*) DESC LIMIT 60', [$uid]) as $r) {
        $out['ex:' . (int)$r['id']] = $r['name'];
    }
    return $out;
}

/** Returns [title, svg or message]. $metric picks the view for one exercise: null = the best fit. */
function graph_build(array $u, string $choice): array
{
    $uid = (int)$u['id'];
    $lb = ($u['unit'] ?? 'kg') === 'lb';
    $k = $lb ? LB_PER_KG : 1.0; $un = $lb ? 'lb' : 'kg';
    if ($choice === 'steps') {
        $pts = [];
        $have = array_column(rows('SELECT day, steps FROM daily_steps WHERE user_id = ? AND day >= ?', [$uid, date('Y-m-d', strtotime('-13 days'))]), 'steps', 'day');
        for ($i = 13; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i days")); $pts[] = [date('j M', strtotime($d)), (float)($have[$d] ?? 0)]; }
        return ['Steps, last 14 days', chart_bars($pts, ' steps')];
    }
    if ($choice === 'weight') {
        today_ensure();
        $pts = [];
        foreach (array_reverse(rows('SELECT day, kg FROM bw_log WHERE user_id = ? ORDER BY day DESC LIMIT 40', [$uid])) as $r) { $pts[] = [date('j M', strtotime($r['day'])), (float)$r['kg'] * $k]; }
        return ['Bodyweight (' . $un . ')', count($pts) >= 2 ? chart_line($pts, ' ' . $un, 1) : '<p class="muted small">Weigh in a couple of times and the line appears. Use Update weight on this page.</p>'];
    }
    if ($choice === 'cardio') {
        $wk = [];
        for ($i = 11; $i >= 0; $i--) { $wk[date('Y-m-d', strtotime("monday this week -$i weeks"))] = 0.0; }
        foreach (rows('SELECT w.performed_at, s.distance_m FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.user_id = ? AND s.distance_m > 0 AND w.performed_at >= ?', [$uid, date('Y-m-d', strtotime('monday this week -11 weeks'))]) as $r) {
            $m = date('Y-m-d', strtotime('monday this week', strtotime($r['performed_at'])));
            if (isset($wk[$m])) { $wk[$m] += (float)$r['distance_m'] / 1000 * ($lb ? 0.621371 : 1); }
        }
        $pts = []; foreach ($wk as $m => $v) { $pts[] = [date('j M', strtotime($m)), $v]; }
        return ['Cardio per week (' . ($lb ? 'miles' : 'km') . ')', array_sum(array_column($pts, 1)) > 0 ? chart_bars($pts, $lb ? ' mi' : ' km') : '<p class="muted small">No distance logged yet.</p>'];
    }
    if (str_starts_with($choice, 'ex:')) {
        $id = (int)substr($choice, 3);
        $ex = row('SELECT id, name, kind FROM exercises WHERE id = ?', [$id]);
        if ($ex) {
            $rs = array_reverse(rows('SELECT DATE(w.performed_at) d, MAX(s.weight_kg * (1 + s.reps / 30)) e1, MAX(s.reps) mr, SUM(s.reps) tr, SUM(s.distance_m) dist, SUM(s.duration_sec) dur
                FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.user_id = ? AND s.exercise_id = ? AND s.is_warmup = 0 GROUP BY DATE(w.performed_at) ORDER BY d DESC LIMIT 30', [$uid, $id]));
            $pts = [];
            if ($ex['kind'] === 'cardio' && array_sum(array_column($rs, 'dist')) > 0) {
                foreach ($rs as $r) { $pts[] = [date('j M', strtotime($r['d'])), (float)$r['dist'] / 1000 * ($lb ? 0.621371 : 1)]; }
                $t = $ex['name'] . ': distance per session (' . ($lb ? 'mi' : 'km') . ')'; $u2 = $lb ? ' mi' : ' km'; $dec = 1;
            } elseif (array_sum(array_column($rs, 'e1')) > 0) {
                foreach ($rs as $r) { $pts[] = [date('j M', strtotime($r['d'])), (float)$r['e1'] * $k]; }
                $t = $ex['name'] . ': estimated one-rep max (' . $un . ')'; $u2 = ' ' . $un; $dec = 0;
            } elseif (array_sum(array_column($rs, 'dur')) > 0) {
                foreach ($rs as $r) { $pts[] = [date('j M', strtotime($r['d'])), (float)$r['dur'] / 60]; }
                $t = $ex['name'] . ': minutes per session'; $u2 = ' min'; $dec = 0;
            } else {
                foreach ($rs as $r) { $pts[] = [date('j M', strtotime($r['d'])), (float)$r['tr']]; }
                $t = $ex['name'] . ': total reps per session'; $u2 = ' reps'; $dec = 0;
            }
            return [$t, count($pts) >= 2 ? chart_line($pts, $u2, $dec) : '<p class="muted small">Needs at least two sessions to draw a line.</p>'];
        }
    }
    // volume (default)
    $wk = [];
    for ($i = 11; $i >= 0; $i--) { $wk[date('Y-m-d', strtotime("monday this week -$i weeks"))] = 0.0; }
    foreach (rows('SELECT performed_at, volume_kg FROM workouts WHERE user_id = ? AND performed_at >= ?', [$uid, date('Y-m-d', strtotime('monday this week -11 weeks'))]) as $r) {
        $m = date('Y-m-d', strtotime('monday this week', strtotime($r['performed_at'])));
        if (isset($wk[$m])) { $wk[$m] += (float)$r['volume_kg'] * $k; }
    }
    $pts = []; foreach ($wk as $m => $v) { $pts[] = [date('j M', strtotime($m)), $v]; }
    return ['Weekly volume (' . $un . ')', chart_bars($pts, ' ' . $un)];
}

function today_graph_card(array $u, int $n = 1): void
{
    $s = today_settings($u);
    $choice = (string)($s[$n === 2 ? 'graph2' : 'graph'] ?? ($n === 2 ? 'steps' : 'volume'));
    [$title, $svg] = graph_build($u, $choice);
    $more = str_starts_with($choice, 'ex:') ? url('lift/' . $u['username'] . '/' . (int)substr($choice, 3)) : url('insights');
    echo '<section class="card graphcard"><div class="sb-top"><b>' . e($title) . '</b><a class="small" href="' . e($more) . '">More graphs</a></div>' . $svg . '</section>';
}
