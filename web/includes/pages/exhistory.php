<?php
declare(strict_types=1);

/* Your last sessions of one exercise (JSON), used by the logger's history popup. */

header('Cache-Control: private, no-store');
$u = me();
if (!$u) {
    json_out(['ok' => false, 'error' => 'Not logged in'], 401);
}
$uid = (int)$u['id'];
$ex = row('SELECT id, name, kind, per_side FROM exercises WHERE id = ?', [(int)$args[0]]);
if (!$ex) {
    json_out(['ok' => false, 'error' => 'Unknown exercise'], 404);
}
$lb = ($u['unit'] ?? 'kg') === 'lb';
$wids = rows('SELECT s.workout_id, MAX(w.performed_at) at FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.user_id = ? AND s.exercise_id = ? GROUP BY s.workout_id ORDER BY at DESC LIMIT 10', [$uid, (int)$ex['id']]);
$sessions = [];
if ($wids) {
    $ids = array_map(fn($r) => (int)$r['workout_id'], $wids);
    $by = [];
    foreach (rows('SELECT workout_id, weight_kg, reps, duration_sec, distance_m, is_warmup, is_pr FROM workout_sets WHERE user_id = ? AND exercise_id = ? AND workout_id IN (' . in_clause($ids) . ') ORDER BY id', array_merge([$uid, (int)$ex['id']], $ids)) as $s) {
        $by[(int)$s['workout_id']][] = $s;
    }
    $today = strtotime(date('Y-m-d'));
    foreach ($wids as $r) {
        $ts = strtotime((string)$r['at']);
        $days = (int)round(($today - strtotime(date('Y-m-d', $ts))) / 86400);
        $sets = [];
        $best = 0.0;
        foreach ($by[(int)$r['workout_id']] ?? [] as $s) {
            if ($ex['kind'] === 'weight' || $ex['kind'] === 'bodyweight') {
                $kg = $s['weight_kg'] !== null ? (float)$s['weight_kg'] : null;
                $w = $kg === null ? '' : (string)round($lb ? $kg * LB_PER_KG : $kg, 1);
                $txt = ($w !== '' ? $w . ' x ' : '') . (int)$s['reps'];
                if (!(int)$s['is_warmup'] && $kg !== null && (int)$s['reps'] > 0) {
                    $best = max($best, $kg * (1 + min((int)$s['reps'], 12) / 30));
                }
            } else {
                $txt = ($s['duration_sec'] ? round((int)$s['duration_sec'] / 60, 1) . ' min' : '') . ($s['distance_m'] ? ' ' . round($s['distance_m'] / 1000, 2) . ' km' : '');
            }
            $sets[] = ['t' => trim($txt), 'wu' => (int)$s['is_warmup'], 'pr' => (int)$s['is_pr']];
        }
        $sessions[] = [
            'id' => (int)$r['workout_id'],
            'date' => date('D j M Y', $ts),
            'ago' => $days <= 0 ? 'today' : ($days === 1 ? 'yesterday' : ($days < 14 ? $days . ' days ago' : ($days < 60 ? intdiv($days, 7) . ' weeks ago' : intdiv($days, 30) . ' months ago'))),
            'sets' => $sets,
            'e1rm' => $best > 0 ? round($lb ? $best * LB_PER_KG : $best, 1) : null,
            'url' => url('workout/' . (int)$r['workout_id']),
        ];
    }
}
json_out([
    'ok' => true,
    'name' => $ex['name'],
    'unit' => $lb ? 'lb' : 'kg',
    'sessions' => $sessions,
    'page' => url('lift/' . $u['username'] . '/' . (int)$ex['id']),
]);
