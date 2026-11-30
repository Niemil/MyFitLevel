<?php
declare(strict_types=1);

/*
 * Small Claude helper. The API key lives in config/ai.json (private, never in the database or the repo).
 * A monthly spending cap stops all AI features when reached. Costs are estimated from the token counts in each reply.
 */

function ai_conf(): array
{
    $d = ['key' => '', 'model' => 'claude-haiku-4-5', 'cap_kr' => 5.0, 'per_day' => 3, 'on' => 1];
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
    return $c['key'] !== '' && !empty($c['on']);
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
    $ch = curl_init('https://api.anthropic.com/v1/messages');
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
    ai_add_spend(($in * 1 + $out * 5) / 1e6 * 11 * 1.2);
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
function ai_plan(array $u, string $goal, int $days, int $minutes, string $gear, string $notes): array
{
    $ex = rows("SELECT id, name, equipment FROM exercises WHERE active = 1 AND kind IN ('weight','bodyweight') ORDER BY name");
    $list = [];
    foreach ($ex as $r) {
        $list[] = $r['id'] . ':' . $r['name'];
    }
    $sys = "You write safe, sensible gym workout plans. Reply with JSON only, no prose, in this shape: "
         . '{"title":"short name","days":[{"name":"Day name","items":[{"id":123,"sets":3,"reps":"8-10"}]}],"tip":"one short sentence"}. '
         . "Use ONLY exercise ids from the list the user gives. 4 to 7 exercises per day. Beginner-friendly unless told otherwise. No medical advice.";
    $usr = "Goal: $goal\nDays per week: $days\nMinutes per session: $minutes\nEquipment: $gear\nNotes: $notes\n\nExercises (id:name):\n" . implode("\n", $list);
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
