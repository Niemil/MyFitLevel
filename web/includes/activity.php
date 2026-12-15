<?php
declare(strict_types=1);

/**
 * Hidden activity score and the "Regular" status.
 *
 * Every real action adds points to the member's day (with caps so nothing can be farmed):
 * visits, daily chest, workouts, props, comments and posts. The score is the last 30 days
 * plus a consistency bonus for weeks with 3+ active days. Members above the threshold are
 * Regulars (and lose it again if they go quiet). The number is never shown, only ranks.
 */

const ACT_W = [
    // kind => [points each, max counted per day]
    'visit'   => [1, 3],
    'steps'   => [3, 1],
    'checkin' => [3, 1],
    'workout' => [10, 2],
    'props'   => [1, 10],
    'comment' => [3, 5],
    'post'    => [4, 3],
];

function act_ensure(): void
{
    static $done = false;
    if ($done) { return; }
    $done = true;
    if (setting('act_ok1') === '1') { return; }
    q('CREATE TABLE IF NOT EXISTS activity_days (
        user_id INT UNSIGNED NOT NULL, day DATE NOT NULL, pts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        visits TINYINT UNSIGNED NOT NULL DEFAULT 0, checkin TINYINT UNSIGNED NOT NULL DEFAULT 0, workouts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        props TINYINT UNSIGNED NOT NULL DEFAULT 0, comments TINYINT UNSIGNED NOT NULL DEFAULT 0, posts TINYINT UNSIGNED NOT NULL DEFAULT 0, steps TINYINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, day), KEY idx_day (day)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    q('CREATE TABLE IF NOT EXISTS activity_pairs (
        user_id INT UNSIGNED NOT NULL, day DATE NOT NULL, target_id INT UNSIGNED NOT NULL, n TINYINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, day, target_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    q('CREATE TABLE IF NOT EXISTS activity_status (
        user_id INT UNSIGNED NOT NULL PRIMARY KEY, score INT NOT NULL DEFAULT 0, regular TINYINT(1) NOT NULL DEFAULT 0,
        since DATE NULL, updated_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Start with what members have already done in the last 30 days, so the lists are not empty on day one.
    $from = date('Y-m-d', strtotime('-30 days'));
    foreach ([
        ['workouts', 'workouts', 'DATE(performed_at)', 'user_id', 'performed_at', 'workout'],
        ['props', 'props', 'DATE(created_at)', 'user_id', 'created_at', 'props'],
        ['comments', 'comments', 'DATE(created_at)', 'user_id', 'created_at', 'comment'],
        ['posts', 'posts', 'DATE(created_at)', 'user_id', 'created_at', 'post'],
    ] as [$tbl, $col, $dexpr, $ucol, $tcol, $kind]) {
        foreach (rows("SELECT $ucol AS uid, $dexpr AS d, COUNT(*) AS n FROM $tbl WHERE $tcol >= ? GROUP BY $ucol, $dexpr", [$from]) as $r) {
            [$pp, $cap] = ACT_W[$kind];
            $n = min((int)$r['n'], $cap);
            q("INSERT INTO activity_days (user_id, day, pts, $col) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE pts = pts + VALUES(pts), $col = VALUES($col)",
              [(int)$r['uid'], $r['d'], $n * $pp, $n]);
        }
    }
    set_setting('act_ok1', '1');
}

/** Record one real action. Never throws and never blocks the page. */
function act_log(int $uid, string $kind, int $target = 0): void
{
    try {
        act_ensure();
        if (!isset(ACT_W[$kind]) || $uid <= 0) { return; }
        [$pp, $cap] = ACT_W[$kind];
        $col = ['visit' => 'visits', 'checkin' => 'checkin', 'steps' => 'steps', 'workout' => 'workouts', 'props' => 'props', 'comment' => 'comments', 'post' => 'posts'][$kind];
        $day = date('Y-m-d');
        // Giving props or comments to the same person over and over only counts twice a day.
        if (($kind === 'props' || $kind === 'comment') && $target > 0) {
            q('INSERT INTO activity_pairs (user_id, day, target_id, n) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE n = n + 1', [$uid, $day, $target]);
            if ((int)val('SELECT n FROM activity_pairs WHERE user_id = ? AND day = ? AND target_id = ?', [$uid, $day, $target]) > 2) { return; }
        }
        $cur = (int)val("SELECT $col FROM activity_days WHERE user_id = ? AND day = ?", [$uid, $day]);
        if ($cur >= $cap) { return; }
        q("INSERT INTO activity_days (user_id, day, pts, $col) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE pts = pts + ?, $col = $col + 1", [$uid, $day, $pp, $pp]);
    } catch (Throwable $e) {
    }
}

function act_min(): int
{
    $v = setting('act_regular_min');
    return $v !== null && $v !== '' ? max(10, (int)$v) : 100;
}

/** Score = last 30 days + 10 for each of the last 8 weeks with 3+ active days (max 80). */
function act_recompute(bool $force = false): void
{
    try {
        act_ensure();
        if (!$force && (int)setting('act_calc_at') > time() - 3600) { return; }
        set_setting('act_calc_at', (string)time());
        $from = date('Y-m-d', strtotime('-55 days'));
        $by = [];
        foreach (rows('SELECT user_id, day, pts FROM activity_days WHERE day >= ?', [$from]) as $r) {
            $by[(int)$r['user_id']][$r['day']] = (int)$r['pts'];
        }
        $old = [];
        foreach (rows('SELECT user_id, regular, since FROM activity_status') as $r) { $old[(int)$r['user_id']] = $r; }
        $min = act_min();
        $admins = array_map('intval', array_column(rows('SELECT id FROM users WHERE is_admin = 1'), 'id'));
        $today = strtotime(date('Y-m-d'));
        foreach ($by + array_fill_keys(array_keys($old), []) as $uid => $days) {
            $days = $by[$uid] ?? [];
            $sum = 0;
            for ($i = 0; $i < 30; $i++) { $sum += $days[date('Y-m-d', $today - $i * 86400)] ?? 0; }
            $bonus = 0;
            for ($w = 0; $w < 8; $w++) {
                $act = 0;
                for ($i = 0; $i < 7; $i++) { if (($days[date('Y-m-d', $today - ($w * 7 + $i) * 86400)] ?? 0) >= 4) { $act++; } }
                if ($act >= 3) { $bonus += 10; }
            }
            $score = $sum + $bonus;
            $was = (int)($old[$uid]['regular'] ?? 0);
            $reg = in_array((int)$uid, $admins, true) ? 0 : ($was ? ($score >= (int)round($min * 0.7) ? 1 : 0) : ($score >= $min ? 1 : 0));
            $since = $reg ? ($was ? ($old[$uid]['since'] ?? date('Y-m-d')) : date('Y-m-d')) : null;
            q('INSERT INTO activity_status (user_id, score, regular, since, updated_at) VALUES (?,?,?,?,?)
               ON DUPLICATE KEY UPDATE score = VALUES(score), regular = VALUES(regular), since = VALUES(since), updated_at = VALUES(updated_at)',
              [$uid, $score, $reg, $since, now()]);
        }
    } catch (Throwable $e) {
    }
}

/** username => true for every current Regular */
function act_regulars(): array
{
    static $m = null;
    if ($m === null) {
        $m = [];
        try {
            act_ensure();
            foreach (rows('SELECT us.username FROM activity_status s JOIN users us ON us.id = s.user_id WHERE s.regular = 1 AND us.is_banned = 0 AND us.is_admin = 0') as $r) { $m[$r['username']] = true; }
        } catch (Throwable $e) {
        }
    }
    return $m;
}

function regular_icon(): string
{
    // laurel wreath around a star: a steady, earned mark
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<g id="rl"><path d="M11 21C6 20 3 16 3 11"/><path d="M4.2 8.6c-.2-1.400.3-2.500 1.400-3.200.3 1.300-.1 2.400-1.400 3.200zM3.600 13.200c-1.300-.5-2.100-1.400-2.300-2.700 1.300-.1 2.300.5 2.300 2.700zM5.900 17.200c-1.200-.8-1.800-1.900-1.700-3.200 1.200.4 2 1.400 1.700 3.200zM9 19.700c-1-.9-1.400-2-1.100-3.200 1.100.5 1.700 1.500 1.100 3.200z" fill="currentColor" stroke="none"/></g>'
        . '<use href="#rl" transform="translate(24 0) scale(-1 1)"/>'
        . '<path d="M12 6.500l1.300 2.700 3 .4-2.200 2 .6 3-2.700-1.500-2.700 1.500.6-3-2.200-2 3-.4z" fill="currentColor" stroke="none"/></svg>';
}

function regular_mark(string $username, string $owner = ''): string
{
    if (!isset(act_regulars()[$username]) || in_array('regular', name_icons_hidden($username), true)) { return ''; }
    $o = $owner !== '' ? $owner : $username;
    return name_badge('regular', 'role regular', regular_icon(), $o, ['Regular', $o . ' is a regular here, part of the community and showing up week after week.', 'Consistency is key. Use the site and be part of the community and it will find you. It fades if you stay away for a while.', [url('leaderboard?board=active'), 'Most active']]);
}

function act_is_regular(int $uid): bool
{
    act_ensure();
    return (bool)val('SELECT regular FROM activity_status WHERE user_id = ?', [$uid]);
}

/** Top members by score over the last N days (for lists and the feed card). Numbers stay hidden. */
function act_top(int $days, int $limit): array
{
    act_ensure();
    return rows('SELECT us.id, us.username, us.display_name, us.avatar_token, us.level, SUM(a.pts) AS s
                 FROM activity_days a JOIN users us ON us.id = a.user_id
                 WHERE us.is_banned = 0 AND us.is_admin = 0 AND a.day > ? GROUP BY us.id, us.username, us.display_name, us.avatar_token, us.level
                 HAVING s >= 8 ORDER BY s DESC, us.id LIMIT ' . (int)$limit, [date('Y-m-d', strtotime('-' . $days . ' days'))]);
}

/** Current run of days in a row with real activity (4+ points). */
function act_streaks(): array
{
    act_ensure();
    $by = [];
    foreach (rows('SELECT user_id, day FROM activity_days WHERE pts >= 4 AND day >= ? ORDER BY user_id, day DESC', [date('Y-m-d', strtotime('-120 days'))]) as $r) {
        $by[(int)$r['user_id']][] = $r['day'];
    }
    $out = [];
    $today = date('Y-m-d');
    $yest = date('Y-m-d', strtotime('-1 day'));
    foreach ($by as $uid => $days) {
        if ($days[0] !== $today && $days[0] !== $yest) { continue; }
        $n = 1;
        for ($i = 1; $i < count($days); $i++) {
            if ($days[$i] === date('Y-m-d', strtotime($days[$i - 1] . ' -1 day'))) { $n++; } else { break; }
        }
        $out[$uid] = $n;
    }
    arsort($out);
    return $out;
}
