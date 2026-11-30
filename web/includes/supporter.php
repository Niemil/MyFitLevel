<?php
declare(strict_types=1);

/*
 * Supporters: members who help pay for hosting and AI. Status is a date (supporter_until); buying or being given
 * days always adds exactly that many days on top of whatever is left. No automatic billing.
 */

function supporter_ensure(): void
{
    static $done = false;
    if ($done || setting('supporter_ok1') === '1') { $done = true; return; }
    $done = true;
    try {
        $has = fn(string $c) => (int)val("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = ?", [$c]);
        if (!$has('supporter_until')) {
            q('ALTER TABLE users ADD COLUMN supporter_until DATETIME NULL');
        }
        if (!$has('supporter_pkg_at')) {
            q('ALTER TABLE users ADD COLUMN supporter_pkg_at DATETIME NULL');
        }
        q("CREATE TABLE IF NOT EXISTS supporter_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL, days INT NOT NULL,
            source VARCHAR(12) NOT NULL DEFAULT 'admin', created_at DATETIME NOT NULL, KEY idx_sl (user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        set_setting('supporter_ok1', '1');
    } catch (Throwable $e) {
        error_log('supporter_ensure: ' . $e->getMessage());
        $done = false;
    }
}

function supporter_until(int $uid): int
{
    supporter_ensure();
    $v = (string)val('SELECT supporter_until FROM users WHERE id = ?', [$uid]);
    return $v !== '' ? (int)strtotime($v) : 0;
}

function supporter_active(int $uid): bool
{
    return $uid > 0 && supporter_until($uid) > time();
}

/** Adds exactly $days days after the current end (or from now if it has run out). Negative days take time away. */
function supporter_add(int $uid, int $days, string $source = 'admin'): int
{
    supporter_ensure();
    $days = max(-3650, min(3650, $days));
    if ($days === 0) { return supporter_until($uid); }
    $cur = supporter_until($uid);
    $base = $days > 0 ? max($cur, time()) : $cur;
    $new = $base + $days * 86400;
    if ($new <= time()) {
        q('UPDATE users SET supporter_until = NULL WHERE id = ?', [$uid]);
        $new = 0;
    } else {
        q('UPDATE users SET supporter_until = ? WHERE id = ?', [date('Y-m-d H:i:s', $new), $uid]);
    }
    q('INSERT INTO supporter_log (user_id, days, source, created_at) VALUES (?,?,?,?)', [$uid, $days, mb_substr($source, 0, 12), now()]);
    return $new;
}

/** username => true for every active supporter (one query per request). */
function supporter_names(): array
{
    static $m = null;
    if ($m === null) {
        $m = [];
        try {
            supporter_ensure();
            foreach (rows('SELECT username FROM users WHERE supporter_until > ?', [now()]) as $r) {
                $m[$r['username']] = true;
            }
        } catch (Throwable $e) {
            error_log('supporter_names: ' . $e->getMessage());
        }
    }
    return $m;
}

/** Small emblem next to a supporter's name. */
function supporter_mark(string $username): string
{
    return isset(supporter_names()[$username]) ? '<span class="role supporter" title="Supporter of MyFitLevel">' . icon('heart') . '</span>' : '';
}

/** How much more AI a supporter gets (limits are multiplied by this). */
function supporter_mult(int $uid): float
{
    if (!supporter_active($uid)) { return 1.0; }
    return max(1.0, min(10.0, (float)(ai_conf()['sup_mult'] ?? 3)));
}

/** The monthly package: coins and a 7-day coin potion. Once every 30 days while a supporter. */
function supporter_pkg_ready(int $uid): bool
{
    if (!supporter_active($uid)) { return false; }
    $at = (string)val('SELECT supporter_pkg_at FROM users WHERE id = ?', [$uid]);
    return $at === '' || strtotime($at) <= time() - 30 * 86400;
}

function supporter_pkg_claim(int $uid): string
{
    if (!supporter_pkg_ready($uid)) { return ''; }
    // The UPDATE only matches while the package is still unclaimed, so a double click cannot pay twice.
    $n = q('UPDATE users SET supporter_pkg_at = ? WHERE id = ? AND (supporter_pkg_at IS NULL OR supporter_pkg_at <= ?)', [now(), $uid, date('Y-m-d H:i:s', time() - 30 * 86400)])->rowCount();
    if ($n < 1) { return ''; }
    game_coins_add($uid, 500, 'supporter', 'Supporter package');
    $w = game_wallet($uid);
    if (game_coin_boost_active($w) < 20) {
        q('UPDATE game_wallet SET coin_boost_pct = 20, coin_boost_until = ? WHERE user_id = ?', [date('Y-m-d H:i:s', time() + 168 * 3600), $uid]);
    }
    return '500 coins and a 7-day Fortune Tonic';
}
