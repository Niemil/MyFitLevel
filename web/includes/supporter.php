<?php
declare(strict_types=1);

/*
 * Supporters: members who help pay for hosting and AI. Status is a date (supporter_until); buying or being given
 * days always adds exactly that many days on top of whatever is left. No automatic billing.
 */

function supporter_ensure(): void
{
    static $done = false;
    if ($done || setting('supporter_ok5') === '1') { $done = true; return; }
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
        if (!$has('ref_due')) {
            q('ALTER TABLE users ADD COLUMN ref_due DATETIME NULL, ADD KEY idx_ref_due (ref_due)');
        }
        if (!$has('reg_ip')) {
            q('ALTER TABLE users ADD COLUMN reg_ip CHAR(16) NULL');
        }
        if (!$has('ref_paid')) {
            q('ALTER TABLE users ADD COLUMN ref_paid TINYINT(1) NOT NULL DEFAULT 0');
        }
        if (!$has('ref_inv_due')) {
            q('ALTER TABLE users ADD COLUMN ref_inv_due DATETIME NULL, ADD COLUMN ref_inv_days SMALLINT NOT NULL DEFAULT 0, ADD KEY idx_ref_inv_due (ref_inv_due)');
        }
        set_setting('supporter_ok5', '1');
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

/** Hollow gold-to-red heart with a glint, drawn like the founder crown (outline, 24 grid). */
function supporter_heart_svg(): string
{
    static $n = 0;
    $id = 'shg' . (++$n);
    return '<svg class="ic sup-heart" viewBox="0 0 24 24" fill="none" aria-hidden="true">'
        . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0" stop-color="#ffe27a"/><stop offset=".45" stop-color="#ff9d3d"/><stop offset="1" stop-color="#e5283c"/>'
        . '</linearGradient></defs>'
        . '<path d="M12 20.500C5.500 16 3 12.500 3 9A4.600 4.600 0 0 1 12 7.400 4.600 4.600 0 0 1 21 9c0 3.500-2.500 7-9 11.500z" fill="url(#' . $id . ')" fill-opacity=".14" stroke="url(#' . $id . ')" stroke-width="2" stroke-linejoin="round"/>'
        . '<path class="sup-glint" d="M6 9.200A2.600 2.600 0 0 1 8.400 6.900" stroke="#fff" stroke-width="1.500" stroke-linecap="round"/>'
        . '</svg>';
}

/** Small emblem next to a supporter's name. */
function supporter_mark(string $username, string $owner = ''): string
{
    if (!isset(supporter_names()[$username]) || in_array('supporter', name_icons_hidden($username), true)) {
        return '';
    }
    $o = $owner !== '' ? $owner : $username;
    return name_badge('supporter', 'role supporter', supporter_heart_svg(), $o, ['Supporter', $o . ' supports MyFitLevel. The site is free and paid for by one person, and supporters help it grow.', 'For now you become a supporter by inviting friends who join and keep training. Supporters get free outfits, a monthly package and more AI help.', [url('supporter'), 'About supporters']]);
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

/* ================= Referrals =================
 * Someone joins through your link: you get 30 supporter days at once. When their first 30 days are over, and every 15 days
 * after that, you get 15 more days as long as they are still active. Referral days never reach more than 60 days ahead.
 */
const REF_SIGNUP_DAYS = 30;
const REF_EXTEND_DAYS = 15;
const REF_MAX_AHEAD_DAYS = 60;
/* The member who was invited gets a smaller welcome: 7 supporter days and 200 coins, then 7 more days each week they stay
 * active (2 workouts in the week, or visiting every day or so), at most 30 days in total from this. */
const REF_JOIN_DAYS = 7;
const REF_JOIN_COINS = 200;
const REF_JOIN_EXTEND = 7;
const REF_JOIN_MAX = 30;

/** Active enough: trained in the last 7 days and at least 3 times in the last 28 days. */
function referral_member_active(int $uid): bool
{
    $w7 = (int)val('SELECT COUNT(*) FROM workouts WHERE user_id = ? AND performed_at >= ?', [$uid, date('Y-m-d H:i:s', time() - 7 * 86400)]);
    if ($w7 < 1) { return false; }
    return (int)val('SELECT COUNT(*) FROM workouts WHERE user_id = ? AND performed_at >= ?', [$uid, date('Y-m-d H:i:s', time() - 28 * 86400)]) >= 3;
}

/** Gives referral days unless the member is already more than 60 days ahead. Returns true if given. */
function referral_give(int $referrer, int $days, string $why): bool
{
    if ($referrer <= 0 || supporter_until($referrer) > time() + REF_MAX_AHEAD_DAYS * 86400) { return false; }
    supporter_add($referrer, $days, 'referral');
    try { notify($referrer, null, 'supporter', null, $why); } catch (Throwable $e) {}
    return true;
}

/** Days (and maybe coins) for the member who was invited, never more than REF_JOIN_MAX days in total. */
function referral_invited_give(int $uid, int $days, string $why, int $coins = 0): bool
{
    $got = (int)val('SELECT ref_inv_days FROM users WHERE id = ?', [$uid]);
    $days = min($days, REF_JOIN_MAX - $got);
    if ($days < 1) { return false; }
    supporter_add($uid, $days, 'referred');
    q('UPDATE users SET ref_inv_days = ref_inv_days + ? WHERE id = ?', [$days, $uid]);
    if ($coins > 0) { game_coins_add($uid, $coins, 'referral', 'Joined through an invite'); }
    try { notify($uid, null, 'supporter', null, $why); } catch (Throwable $e) {}
    return true;
}

/** Active this week: two workouts in the last 7 days, or seen on the site in the last two days. */
function referral_invited_active(int $uid): bool
{
    if ((int)val('SELECT COUNT(*) FROM workouts WHERE user_id = ? AND performed_at >= ?', [$uid, date('Y-m-d H:i:s', time() - 7 * 86400)]) >= 2) { return true; }
    $seen = (string)val('SELECT last_seen FROM users WHERE id = ?', [$uid]);
    return $seen !== '' && strtotime($seen) >= time() - 2 * 86400;
}

/** A short one-way fingerprint of the connection, only used to notice sign-ups from the same place. */
function supporter_ip_hash(): string
{
    $salt = (string)setting('ip_salt', '');
    if ($salt === '') {
        $salt = bin2hex(random_bytes(16));
        set_setting('ip_salt', $salt);
    }
    return substr(hash_hmac('sha256', client_ip(), $salt), 0, 16);
}

/** Remembers where an account was created from (hash only). */
function supporter_reg_ip_store(int $uid): void
{
    supporter_ensure();
    q('UPDATE users SET reg_ip = ? WHERE id = ?', [supporter_ip_hash(), $uid]);
}

/**
 * Someone joined because of $referrer (through the link, or by naming them afterwards).
 * If both accounts were made from the same connection the 30 days at once are skipped; they can still earn the
 * activity days later, so a partner or flatmate is not shut out.
 */
function referral_signup(int $newUid, int $referrer): void
{
    supporter_ensure();
    q('UPDATE users SET ref_due = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + REF_SIGNUP_DAYS * 86400), $newUid]);
    referral_pay_signup($newUid);   // pays now if the email is already confirmed, otherwise when it gets confirmed
}

/** The 30 days at once. Only paid after the new member has confirmed their email, and only once. */
function referral_pay_signup(int $newUid): void
{
    supporter_ensure();
    $n = q('UPDATE users SET ref_paid = 1 WHERE id = ? AND ref_paid = 0 AND ref_due IS NOT NULL AND referred_by IS NOT NULL AND email_verified_at IS NOT NULL', [$newUid])->rowCount();
    if ($n < 1) { return; }
    $r = row('SELECT referred_by, reg_ip FROM users WHERE id = ?', [$newUid]);
    $referrer = (int)($r['referred_by'] ?? 0);
    $a = (string)($r['reg_ip'] ?? '');
    $b = (string)val('SELECT reg_ip FROM users WHERE id = ?', [$referrer]);
    q('UPDATE users SET ref_inv_due = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + REF_JOIN_EXTEND * 86400), $newUid]);
    if ($a !== '' && $a === $b) {
        return;
    }
    referral_invited_give($newUid, REF_JOIN_DAYS, 'You joined through an invite. You got ' . REF_JOIN_DAYS . ' supporter days and ' . REF_JOIN_COINS . ' coins.', REF_JOIN_COINS);
    referral_give($referrer, REF_SIGNUP_DAYS, 'Someone joined through your link. You got ' . REF_SIGNUP_DAYS . ' supporter days.');
}

/** Call when a member's email has just been confirmed. */
function referral_verified(int $uid): void
{
    referral_pay_signup($uid);
}

/** A member names who invited them after signing up. Returns an error text, or '' when it worked. */
function referral_claim(array $u, string $name): string
{
    $uid = (int)$u['id'];
    if (!empty($u['referred_by'])) { return 'You have already named who invited you.'; }
    if (strtotime((string)$u['created_at']) < time() - 14 * 86400) { return 'This can only be done during your first two weeks.'; }
    if (!rate_ok('refclaim:' . $uid, 5, 86400)) { return 'Too many tries today.'; }
    rate_hit('refclaim:' . $uid);
    $r = row('SELECT id, referred_by, created_at, is_banned FROM users WHERE username = ?', [trim($name)]);
    if (!$r || $r['is_banned'] || (int)$r['id'] === $uid) { return 'Could not find that member.'; }
    if (strtotime((string)$r['created_at']) >= strtotime((string)$u['created_at']) || (int)$r['referred_by'] === $uid) { return 'That member cannot be your inviter.'; }
    $n = q('UPDATE users SET referred_by = ? WHERE id = ? AND referred_by IS NULL', [(int)$r['id'], $uid])->rowCount();
    if ($n < 1) { return 'You have already named who invited you.'; }
    referral_signup($uid, (int)$r['id']);
    return '';
}

/** Pays the 15-day extensions that are due (at most once an hour, a few at a time). */
function referral_sweep(): void
{
    if ((int)setting('ref_sweep', '0') > time() - 3600) { return; }
    set_setting('ref_sweep', (string)time());
    supporter_ensure();
    foreach (rows('SELECT u.id, u.referred_by, u.ref_due, u.created_at, u.is_banned FROM users u WHERE u.ref_due IS NOT NULL AND u.ref_due <= ? LIMIT 100', [now()]) as $r) {
        $id = (int)$r['id'];
        if ($r['is_banned'] || !$r['referred_by'] || strtotime((string)$r['created_at']) < time() - 400 * 86400) {
            q('UPDATE users SET ref_due = NULL WHERE id = ?', [$id]);
        } elseif (referral_member_active($id) && (string)val('SELECT email_verified_at FROM users WHERE id = ?', [$id]) !== '') {
            $next = max(strtotime((string)$r['ref_due']) + REF_EXTEND_DAYS * 86400, time() + 86400);
            q('UPDATE users SET ref_due = ? WHERE id = ?', [date('Y-m-d H:i:s', $next), $id]);
            referral_give((int)$r['referred_by'], REF_EXTEND_DAYS, 'A friend you invited is still active. You got ' . REF_EXTEND_DAYS . ' more supporter days.');
        } else {
            q('UPDATE users SET ref_due = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + 3 * 86400), $id]);   // look again in a few days
        }
    }
    foreach (rows('SELECT id, referred_by, created_at, is_banned, ref_inv_days FROM users WHERE ref_inv_due IS NOT NULL AND ref_inv_due <= ? LIMIT 100', [now()]) as $r) {
        $id = (int)$r['id'];
        if ($r['is_banned'] || !$r['referred_by'] || (int)$r['ref_inv_days'] >= REF_JOIN_MAX || strtotime((string)$r['created_at']) < time() - 120 * 86400) {
            q('UPDATE users SET ref_inv_due = NULL WHERE id = ?', [$id]);
        } elseif (referral_invited_active($id) && (string)val('SELECT email_verified_at FROM users WHERE id = ?', [$id]) !== '') {
            referral_invited_give($id, REF_JOIN_EXTEND, 'You are still active. You got ' . REF_JOIN_EXTEND . ' more supporter days.');
            q('UPDATE users SET ref_inv_due = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + REF_JOIN_EXTEND * 86400), $id]);
        } else {
            q('UPDATE users SET ref_inv_due = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + 2 * 86400), $id]);
        }
    }
}
