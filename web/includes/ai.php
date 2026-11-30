<?php
declare(strict_types=1);

/*
 * Small Claude helper. The API key lives in config/ai.json (private, never in the database or the repo).
 * A monthly spending cap stops all AI features when reached. Costs are estimated from the token counts in each reply.
 */

function ai_conf(): array
{
    $d = ['url' => 'https://api.anthropic.com/v1/messages', 'key' => '', 'model' => 'claude-haiku-4-5', 'cap_kr' => 5.0, 'member_kr' => 1.0, 'member_day' => 0.25, 'member_week' => 1.0, 'sup_mult' => 3, 'per_day' => 3, 'on' => 1];
    $f = APP_ROOT . '/config/ai.json';
    if (is_file($f)) {
        $j = json_decode((string)file_get_contents($f), true);
        if (is_array($j)) {
            $d = array_merge($d, $j);
        }
    }
    return $d;
}

function ai_conf_save(array $c): bool
{
    $f = APP_ROOT . '/config/ai.json';
    @mkdir(dirname($f), 0775, true);
    $ok = @file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT), LOCK_EX) !== false;
    @chmod($f, 0600);
    return $ok;
}

function ai_ready(): bool
{
    $c = ai_conf();
    if ($c['key'] === '' || empty($c['on'])) { return false; }
    $me = function_exists('me') ? me() : null;
    return !($me && !empty($me['ai_off']));   // members can turn the AI helper off for themselves
}

/** Estimated spend this month in kr. */
function ai_spent(): float
{
    $v = (string)setting('ai_spent', '');
    [$m, $kr] = array_pad(explode('|', $v, 2), 2, '0');
    return $m === date('Y-m') ? (float)$kr : 0.0;
}

function ai_budget_left(): bool
{
    return ai_spent() < (float)ai_conf()['cap_kr'];
}

function ai_add_spend(float $kr): void
{
    set_setting('ai_spent', date('Y-m') . '|' . round(ai_spent() + $kr, 4));
}

/* ---- who used the AI and what it roughly cost (admin only, never shown to members) ---- */
function ai_usage_ensure(): void
{
    static $done = false;
    if ($done || setting('ai_usage_ok3') === '1') { $done = true; return; }
    $done = true;
    if (!(int)val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'ai_off'")) {
        q('ALTER TABLE users ADD COLUMN ai_off TINYINT(1) NOT NULL DEFAULT 0');
    }
    q("CREATE TABLE IF NOT EXISTS ai_usage (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL DEFAULT 0,
        kind VARCHAR(16) NOT NULL,
        kr DECIMAL(8,4) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_user (user_id, created_at), KEY idx_time (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    foreach (['ai_week_on', 'ai_month_on', 'ai_note_on'] as $col) {
        if (!(int)val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?", [$col])) {
            q('ALTER TABLE users ADD COLUMN ' . $col . ' TINYINT(1) NOT NULL DEFAULT 0');
        }
    }
    set_setting('ai_usage_ok3', '1');
}

/** Tells the next ai_call() which member and feature it is for (for the usage log and the per-member limit). */
function ai_ctx(int $uid, string $kind): void
{
    $GLOBALS['AI_CTX'] = [$uid, $kind];
}

function ai_member_spent(int $uid, string $since = ''): float
{
    ai_usage_ensure();
    return (float)val('SELECT COALESCE(SUM(kr),0) FROM ai_usage WHERE user_id = ? AND created_at >= ?', [$uid, $since !== '' ? $since : date('Y-m-01')]);
}

/** The number of uses is no longer limited by itself, only by how much a member has used in kronor (see ai_member_blocked). */
function ai_per_day(int $uid): int
{
    return 50;
}

/** Returns a short message if this member has used up today's or the last seven days' allowance, otherwise ''. Supporters get more. */
function ai_member_blocked(int $uid): string
{
    $c = ai_conf();
    $m = supporter_mult($uid);
    if (ai_member_spent($uid, date('Y-m-d')) >= (float)$c['member_day'] * $m) {
        return 'You have used your AI help for today. It comes back tomorrow.';
    }
    if (ai_member_spent($uid, date('Y-m-d H:i:s', time() - 7 * 86400)) >= (float)$c['member_week'] * $m) {
        return 'You have used your AI help for this week. It comes back a little each day.';
    }
    return '';
}

/** How much of today's and the last 7 days' AI allowance a member has used, as whole percents (no money shown). */
function ai_quota_pct(int $uid): array
{
    $c = ai_conf();
    $m = supporter_mult($uid);
    $d = (float)$c['member_day'] * $m;
    $w = (float)$c['member_week'] * $m;
    return [
        'day' => $d > 0 ? (int)min(100, round(ai_member_spent($uid, date('Y-m-d')) / $d * 100)) : 100,
        'week' => $w > 0 ? (int)min(100, round(ai_member_spent($uid, date('Y-m-d H:i:s', time() - 7 * 86400)) / $w * 100)) : 100,
    ];
}

/** Two small bars with the allowance used. */
function ai_quota_html(int $uid): string
{
    $q = ai_quota_pct($uid);
    $bar = fn(string $l, int $p) => '<div class="aiq"><span>' . e($l) . '</span><i><b style="width:' . $p . '%"></b></i><em>' . $p . '%</em></div>';
    return '<div class="aiquota">' . $bar('Today', $q['day']) . $bar('Last 7 days', $q['week']) . '</div>';
}

/** One call. Returns ['ok' => bool, 'text' => string, 'error' => string]. */
function ai_call(string $system, string $user, int $maxTokens = 900): array
{
    $c = ai_conf();
    if ($c['key'] === '' || empty($c['on'])) {
        return ['ok' => false, 'text' => '', 'error' => 'AI is not set up.'];
    }
    if (!ai_budget_left()) {
        return ['ok' => false, 'text' => '', 'error' => 'The AI helper is resting until next month.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'text' => '', 'error' => 'The server cannot reach the AI service.'];
    }
    [$ctxUid, $ctxKind] = $GLOBALS['AI_CTX'] ?? [0, 'other'];
    ai_usage_ensure();
    if ($ctxUid > 0 && (int)val('SELECT ai_off FROM users WHERE id = ?', [(int)$ctxUid]) === 1) {
        return ['ok' => false, 'text' => '', 'error' => 'AI help is turned off in your settings.'];
    }
    if ($ctxUid > 0 && ($why = ai_member_blocked((int)$ctxUid)) !== '') {
        return ['ok' => false, 'text' => '', 'error' => $why];
    }
    $ch = curl_init((string)$c['url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $c['key'], 'anthropic-version: 2023-06-01'],
        CURLOPT_POSTFIELDS => json_encode([
            'model' => $c['model'], 'max_tokens' => $maxTokens, 'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
        ]),
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if ($code !== 200 || !is_array($j)) {
        $msg = is_array($j) ? (string)($j['error']['message'] ?? '') : $err;
        error_log('ai_call ' . $code . ': ' . $msg);
        return ['ok' => false, 'text' => '', 'error' => $code === 401 ? 'The AI key was not accepted.' : 'The AI helper did not answer. Try again in a moment.'];
    }
    $in = (int)($j['usage']['input_tokens'] ?? 0);
    $out = (int)($j['usage']['output_tokens'] ?? 0);
    // Haiku-class pricing, rounded up on purpose: $1 per million in, $5 per million out, about 11 kr per dollar.
    $cost = ($in * 1 + $out * 5) / 1e6 * 11 * 1.2;
    ai_add_spend($cost);
    ai_usage_ensure();
    q('INSERT INTO ai_usage (user_id, kind, kr, created_at) VALUES (?,?,?,?)', [(int)$ctxUid, mb_substr((string)$ctxKind, 0, 16), round($cost, 4), now()]);
    $text = '';
    foreach ((array)($j['content'] ?? []) as $b) {
        if (($b['type'] ?? '') === 'text') {
            $text .= (string)$b['text'];
        }
    }
    return ['ok' => true, 'text' => trim($text), 'error' => ''];
}

/**
 * Builds a workout plan from the member's answers. The AI may only use exercises from our library;
 * the result is saved as a routine so the logger can start it with one tap.
 */
function ai_plan(array $u, string $goal, int $days, int $minutes, string $gear, string $notes, string $extra = ''): array
{
    ai_ctx((int)$u['id'], 'plan');
    $kinds = $extra !== '' ? "'weight','bodyweight','cardio'" : "'weight','bodyweight'";
    $ex = rows("SELECT id, name, equipment FROM exercises WHERE active = 1 AND kind IN ($kinds) ORDER BY name");
    $list = [];
    foreach ($ex as $r) {
        $list[] = $r['id'] . ':' . $r['name'];
    }
    $sys = "You write safe, sensible gym workout plans. Reply with JSON only, no prose, in this shape: "
         . '{"title":"short name","days":[{"name":"Day name","items":[{"id":123,"sets":3,"reps":"8-10"}]}],"tip":"one short sentence"}. '
         . "Use ONLY exercise ids from the list the user gives. 4 to 7 exercises per day. Beginner-friendly unless told otherwise. No medical advice."
         . ($extra !== '' ? " This member wants to lose body fat. Keep heavy compound strength training as the base so they keep their muscle (do not turn it into only cardio), and add one or two short calorie-burning finishers per week that are fun and easy to stick to (for example incline walking, cycling, rowing or circuits) using cardio exercises from the list. Keep sessions realistic for a beginner. Never mention diets or calories in the tip beyond one short sentence." : '');
    $hist = [];
    foreach (coach_recent_lifts((int)$u['id'], 10) as $l) {
        $hist[] = $l['name'] . ': best recent set ' . round($l['kg'], 1) . ' kg x ' . $l['reps'] . ', ' . $l['sessions'] . ' sessions in 6 weeks';
    }
    $usr = "Goal: $goal\n" . ($extra !== '' ? $extra . "\n" : '') . "Days per week: $days\nMinutes per session: $minutes\nEquipment: $gear\nNotes: $notes\n"
         . ($hist ? "What this member has actually been lifting lately (build the plan around these, same movements first, sensible progression):\n" . implode("\n", $hist) . "\n" : '')
         . "\nExercises (id:name):\n" . implode("\n", $list);
    $r = ai_call($sys, $usr, 1400);
    if (!$r['ok']) {
        return $r;
    }
    $t = $r['text'];
    if (preg_match('/\{.*\}/s', $t, $m)) {
        $t = $m[0];
    }
    $j = json_decode($t, true);
    if (!is_array($j) || empty($j['days'])) {
        return ['ok' => false, 'text' => '', 'error' => 'Could not build a plan this time. Try again.'];
    }
    $valid = array_column($ex, 'name', 'id');
    $out = ['title' => clean_text((string)($j['title'] ?? 'My plan'), 50) ?: 'My plan', 'tip' => clean_text((string)($j['tip'] ?? ''), 200), 'days' => []];
    foreach (array_slice((array)$j['days'], 0, 6) as $d) {
        $items = [];
        foreach (array_slice((array)($d['items'] ?? []), 0, 8) as $it) {
            $id = (int)($it['id'] ?? 0);
            if (isset($valid[$id])) {
                $items[] = ['id' => $id, 'name' => $valid[$id], 'sets' => max(1, min(6, (int)($it['sets'] ?? 3))), 'reps' => clean_text((string)($it['reps'] ?? ''), 12)];
            }
        }
        if ($items) {
            $out['days'][] = ['name' => clean_text((string)($d['name'] ?? 'Workout'), 40) ?: 'Workout', 'items' => $items];
        }
    }
    if (!$out['days']) {
        return ['ok' => false, 'text' => '', 'error' => 'Could not build a plan this time. Try again.'];
    }
    return ['ok' => true, 'plan' => $out, 'error' => ''];
}

/* ================= Short AI notes: workout comment and weekly recap (cached, one call each) ================= */

function ai_notes_ensure(): void
{
    static $done = false;
    if ($done || setting('ai_notes_ok') === '1') { $done = true; return; }
    $done = true;
    q("CREATE TABLE IF NOT EXISTS ai_notes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        kind VARCHAR(12) NOT NULL,
        ref VARCHAR(20) NOT NULL,
        body TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_note (user_id, kind, ref)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    set_setting('ai_notes_ok', '1');
}

/** Returns a cached note, or makes it once. Nothing is made when AI is off, over budget or the member hit the daily limit. */
function ai_note(int $uid, string $kind, string $ref, string $system, string $facts, int $maxTokens, int $perDay): string
{
    ai_notes_ensure();
    $have = val('SELECT body FROM ai_notes WHERE user_id = ? AND kind = ? AND ref = ?', [$uid, $kind, $ref]);
    if ($have !== null && $have !== false) {
        return (string)$have;
    }
    if (!ai_ready() || !ai_budget_left() || !rate_ok('ainote:' . $kind . ':' . $uid, $perDay, 86400)) {
        return '';
    }
    rate_hit('ainote:' . $kind . ':' . $uid);
    ai_ctx($uid, $kind);
    $r = ai_call($system, $facts, $maxTokens);
    if (!$r['ok'] || $r['text'] === '') {
        return '';
    }
    $t = clean_text($r['text'], 600);
    q('INSERT IGNORE INTO ai_notes (user_id, kind, ref, body, created_at) VALUES (?,?,?,?,?)', [$uid, $kind, $ref, $t, now()]);
    return $t;
}

const AI_VOICE = "You are a friendly, honest gym buddy inside a fitness tracker. Plain text only, no emoji, no markdown, no medical advice. Be specific to the numbers you are given and never invent facts. ";

/** One or two sentences about a finished workout. */
function ai_workout_note(array $u, array $w): string
{
    $lines = [];
    foreach ($w['exercises'] as $ex) {
        $best = null;
        $pr = false;
        foreach ($ex['sets'] as $s) {
            if (!empty($s['is_warmup'])) { continue; }
            $v = (float)($s['weight_kg'] ?? 0) * max(1, (int)($s['reps'] ?? 1));
            if ($best === null || $v > $best[0]) { $best = [$v, $s]; }
            $pr = $pr || !empty($s['is_pr']);
        }
        if ($best) {
            $s = $best[1];
            $lines[] = $ex['name'] . ': ' . count($ex['sets']) . ' sets, best ' . ($s['weight_kg'] !== null ? round((float)$s['weight_kg'], 1) . ' kg x ' : '') . (int)($s['reps'] ?? 0) . ($pr ? ' (new personal record)' : '');
        }
    }
    $facts = 'Workout "' . ($w['title'] ?: 'Workout') . '", ' . (int)$w['points'] . " points, level " . (int)$u['level'] . ".\n" . implode("\n", array_slice($lines, 0, 8));
    return ai_note((int)$u['id'], 'workout', (string)$w['id'],
        AI_VOICE . 'Write 1 or 2 short sentences (max 35 words) reacting to this workout: praise something real, and if useful one small tip for next time.', $facts, 110, 8);
}

/** A stuck lift: trained at least 3 times in the last 4 weeks, but the best estimated 1RM is no higher than before. */
function ai_stuck_lift(int $uid): ?string
{
    $r = row("SELECT e.name,
        MAX(CASE WHEN w.performed_at >= ? THEN s.weight_kg * (1 + s.reps / 30) END) recent,
        MAX(CASE WHEN w.performed_at < ? AND w.performed_at >= ? THEN s.weight_kg * (1 + s.reps / 30) END) older,
        COUNT(DISTINCT CASE WHEN w.performed_at >= ? THEN w.id END) sessions
        FROM workout_sets s JOIN workouts w ON w.id = s.workout_id JOIN exercises e ON e.id = s.exercise_id
        WHERE s.user_id = ? AND s.is_warmup = 0 AND s.weight_kg > 0 AND s.reps > 0 AND e.kind = 'weight' AND w.performed_at >= ?
        GROUP BY e.id HAVING sessions >= 3 AND older IS NOT NULL AND recent <= older * 1.005 ORDER BY sessions DESC LIMIT 1",
        [date('Y-m-d', strtotime('-28 days')), date('Y-m-d', strtotime('-28 days')), date('Y-m-d', strtotime('-90 days')), date('Y-m-d', strtotime('-28 days')), $uid, date('Y-m-d', strtotime('-90 days'))]);
    return $r ? (string)$r['name'] : null;
}

/** Recap of last week, made once per week on first visit. Empty when there was no workout. */
function ai_week_note(array $u): string
{
    $uid = (int)$u['id'];
    $mon = strtotime('monday this week', time() - 12 * 3600);   // a new recap shows from Monday 12:00, until then last week's stays
    $from = date('Y-m-d', $mon - 7 * 86400);
    $to = date('Y-m-d', $mon);
    $st = row('SELECT COUNT(*) n, COALESCE(SUM(points),0) pts, COALESCE(SUM(set_count),0) sets FROM workouts WHERE user_id = ? AND performed_at >= ? AND performed_at < ?', [$uid, $from, $to]);
    if (!$st || (int)$st['n'] === 0) {
        return '';
    }
    $prev = row('SELECT COUNT(*) n, COALESCE(SUM(points),0) pts FROM workouts WHERE user_id = ? AND performed_at >= ? AND performed_at < ?', [$uid, date('Y-m-d', $mon - 14 * 86400), $from]);
    $prs = (int)val('SELECT COUNT(*) FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.user_id = ? AND s.is_pr = 1 AND w.performed_at >= ? AND w.performed_at < ?', [$uid, $from, $to]);
    $stuck = ai_stuck_lift($uid);
    $facts = "Last week: {$st['n']} workouts, {$st['sets']} sets, {$st['pts']} points, $prs personal records. The week before: {$prev['n']} workouts, {$prev['pts']} points."
        . ($stuck ? "\nThe lift \"$stuck\" has not gone up in about a month." : '');
    return ai_note($uid, 'week', date('o-\WW', $mon),
        AI_VOICE . 'Write a short recap of last week in max 40 words, 2 sentences. Compare with the week before if useful. ' . ($stuck ? 'End with one practical tip for the stuck lift (for example a lighter deload week, one more or fewer reps, or smaller weight jumps).' : 'End with one encouraging goal for this week.'),
        $facts, 120, 3);
}

/** A compact AI card: first sentence visible, the rest on tap. */
function ai_text_card(string $title, string $t): void
{
    $parts = preg_split('/(?<=[.!?])\s+/', $t, 2);
    $first = (string)$parts[0];
    $rest = (string)($parts[1] ?? '');
    ?>
<div class="card aicard">
  <?php if ($rest !== ''): ?>
  <details><summary><b><?= e($title) ?></b> <span class="muted"><?= e($first) ?></span></summary><p style="margin:.4rem 0 0"><?= e($rest) ?></p></details>
  <?php else: ?><b><?= e($title) ?></b> <span class="muted"><?= e($first) ?></span><?php endif; ?>
</div>
<?php
}

function ai_week_card(array $u): void
{
    if (empty($u['ai_week_on'])) { return; }
    $t = ai_week_note($u);
    if ($t !== '') {
        ai_text_card('Your week', $t);
    }
}


/** Three alternative single workouts for what the member asked for today. */
function ai_day_options(array $u, string $want, int $minutes): array
{
    ai_ctx((int)$u['id'], 'today');
    $ex = rows("SELECT id, name FROM exercises WHERE active = 1 AND kind IN ('weight','bodyweight') ORDER BY name");
    $list = array_map(fn($r) => $r['id'] . ':' . $r['name'], $ex);
    $recent = array_column(rows('SELECT DISTINCT e.name FROM workout_sets s JOIN exercises e ON e.id = s.exercise_id WHERE s.user_id = ? ORDER BY s.id DESC LIMIT 12', [(int)$u['id']]), 'name');
    $sys = "You are an experienced personal trainer. The member says what they want to train today. Reply with JSON only, no prose: "
         . '{"options":[{"name":"short name","focus":"one short line on the style","items":[{"id":123,"sets":3,"reps":"8-10"}]}]}. '
         . "Give exactly 3 options that really differ (for example heavy and simple, higher volume, short and efficient). Use ONLY exercise ids from the list. 4 to 7 exercises each, big lifts first. "
         . "Respect the time. Prefer exercises the member already knows when it fits. No medical advice.";
    $usr = "Today I want: $want\nTime: $minutes minutes\nExercises I have used lately: " . implode(', ', $recent) . "\n\nExercises (id:name):\n" . implode("\n", $list);
    $r = ai_call($sys, $usr, 1500);
    if (!$r['ok']) {
        return $r;
    }
    $t = $r['text'];
    if (preg_match('/\{.*\}/s', $t, $m)) {
        $t = $m[0];
    }
    $j = json_decode($t, true);
    $valid = array_column($ex, 'name', 'id');
    $opts = [];
    foreach (array_slice((array)($j['options'] ?? []), 0, 3) as $o) {
        $items = [];
        foreach (array_slice((array)($o['items'] ?? []), 0, 8) as $it) {
            $id = (int)($it['id'] ?? 0);
            if (isset($valid[$id])) {
                $items[] = ['id' => $id, 'name' => $valid[$id], 'sets' => max(1, min(6, (int)($it['sets'] ?? 3))), 'reps' => clean_text((string)($it['reps'] ?? ''), 12)];
            }
        }
        if (count($items) >= 3) {
            $opts[] = ['name' => clean_text((string)($o['name'] ?? 'Workout'), 40) ?: 'Workout', 'focus' => clean_text((string)($o['focus'] ?? ''), 120), 'items' => $items];
        }
    }
    if (!$opts) {
        return ['ok' => false, 'text' => '', 'error' => 'Could not build a workout this time. Try again.'];
    }
    return ['ok' => true, 'options' => $opts, 'error' => ''];
}

/** Monthly review from the last 30 days, with muscle balance. Made once per calendar month. */
function ai_month_note(array $u): string
{
    $uid = (int)$u['id'];
    $from = date('Y-m-d', strtotime('-30 days'));
    $st = row('SELECT COUNT(*) n, COALESCE(SUM(points),0) pts, COALESCE(SUM(set_count),0) sets FROM workouts WHERE user_id = ? AND performed_at >= ?', [$uid, $from]);
    if (!$st || (int)$st['n'] < 3) {
        return '';
    }
    $prs = (int)val('SELECT COUNT(*) FROM workout_sets s JOIN workouts w ON w.id = s.workout_id WHERE s.user_id = ? AND s.is_pr = 1 AND w.performed_at >= ?', [$uid, $from]);
    $heat = muscle_heat($uid, 30);
    $areas = [];
    foreach (muscle_areas() as $a => $regs) {
        $areas[] = $a . ': ' . (int)round(array_sum(array_map(fn($r) => $heat[$r] ?? 0, $regs))) . ' sets';
    }
    $goal = (string)($u['goal'] ?? '');
    $facts = "Last 30 days: {$st['n']} workouts, {$st['sets']} sets, $prs personal records.\nSets per body area: " . implode('; ', $areas) . '.' . ($goal !== '' ? "\nTheir stated goal: $goal." : '');
    return ai_note($uid, 'month', date('Y-m', time() - 12 * 3600),
        AI_VOICE . 'Act as an experienced personal trainer reviewing the member\'s month in max 55 words. Mention what went well, point out any body area that is clearly behind the others (if any) and give one concrete suggestion for the next month. If the goal is fat loss you may mention that tracking food and fasting at snakediet.org can help, but only in one short clause.',
        $facts, 230, 2);
}

function ai_month_card(array $u): void
{
    if (empty($u['ai_month_on'])) { return; }
    $t = ai_month_note($u);
    if ($t !== '') {
        ai_text_card('Your month', $t);
    }
}

/** A calm pointer to snakediet.org for members who want to lose weight. */
/** Small tip about snakediet.org: one line, the rest opens on tap. 18+ only wording. */
function snake_tip(): void
{
    ?>
<details class="snaketip">
  <summary><b>Tip: track food on snakediet.org</b> <span class="muted">Free sister site.</span></summary>
  <p class="muted small" style="margin:.5rem 0">Losing weight comes down to eating a bit less than you burn. snakediet.org is where you log food, try fasting windows (fewer, bigger meals can make it easier to eat less), and get help from an AI. If you have an Android phone, your steps and activity sync there too. For adults 18 and over.</p>
  <a class="btn ghost small" href="https://snakediet.org" rel="noopener">Open snakediet.org</a>
</details>
<?php
}

function snake_card(array $u): void
{
    if (($u['goal'] ?? '') === 'fatloss') {
        snake_tip();
    }
}
