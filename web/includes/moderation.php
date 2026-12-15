<?php
declare(strict_types=1);

/* Roles (admin / moderator), reports, suspensions and the moderation log. */

function is_staff(?array $u): bool
{
    return $u && (!empty($u['is_admin']) || !empty($u['is_mod']));
}

/** Small shield icon next to the name of an admin or moderator. Looks the role up once per request. */
/** Columns for the member's own choices: avatar_mode ('photo' or 'hero') and hide_icons (comma list of: team, title, founder, role). */
function prof_look_ensure(): void
{
    static $done = false;
    if ($done || setting('prof_look_ok3') === '1') { $done = true; return; }
    $done = true;
    if (!row("SHOW COLUMNS FROM users LIKE 'avatar_mode'")) {
        q("ALTER TABLE users ADD COLUMN avatar_mode VARCHAR(6) NOT NULL DEFAULT 'photo', ADD COLUMN hide_icons VARCHAR(60) NOT NULL DEFAULT ''");
    }
    if (!row("SHOW COLUMNS FROM users LIKE 'rewards_inline'")) {
        q("ALTER TABLE users ADD COLUMN rewards_inline TINYINT(1) NOT NULL DEFAULT 0");
    }
    if (!row("SHOW COLUMNS FROM users LIKE 'potion_remind'")) {
        q("ALTER TABLE users ADD COLUMN potion_remind TINYINT(1) NOT NULL DEFAULT 0");
    }
    set_setting('prof_look_ok3', '1');
}

/** Bodyweight reminder columns: when the weight was last updated and how many weeks until we ask again (0 = off). */
function bw_ensure(): void
{
    static $done = false;
    if ($done || setting('bw_remind_ok') === '1') { $done = true; return; }
    $done = true;
    if (!row("SHOW COLUMNS FROM users LIKE 'bw_updated'")) {
        q("ALTER TABLE users ADD COLUMN bw_updated DATETIME NULL, ADD COLUMN bw_remind TINYINT UNSIGNED NOT NULL DEFAULT 4");
        q("UPDATE users SET bw_updated = ? WHERE bodyweight_kg IS NOT NULL", [now()]);
    }
    set_setting('bw_remind_ok', '1');
}

/** Small card on Today: asks for a fresh bodyweight when it is older than the member's chosen interval. */
function bw_reminder_card(array $u): void
{
    bw_ensure();
    $r = row('SELECT bodyweight_kg, bw_updated, bw_remind, unit, created_at FROM users WHERE id = ?', [(int)$u['id']]);
    if (!$r || (int)$r['bw_remind'] === 0 || !$r['bodyweight_kg']) {
        return;
    }
    $age = time() - (int)strtotime((string)($r['bw_updated'] ?: $r['created_at']));
    if ($age < (int)$r['bw_remind'] * 7 * 86400) {
        return;
    }
    $lb = $r['unit'] === 'lb';
    $cur = fmt_num($lb ? (float)$r['bodyweight_kg'] * LB_PER_KG : (float)$r['bodyweight_kg'], 1);
    ?>
<div class="card bwcard">
  <b>Time to update your weight?</b>
  <p class="muted small" style="margin:.2rem 0 .6rem">Bodyweight exercises and squats use it for points. Last saved: <?= e($cur) ?> <?= $lb ? 'lb' : 'kg' ?>.</p>
  <form method="post" action="<?= e(url('act/bw_quick')) ?>" class="commentform">
    <?= csrf_field() ?>
    <input name="bodyweight" inputmode="decimal" placeholder="<?= e($cur) ?>" aria-label="Bodyweight" required>
    <button class="btn small" type="submit">Update</button>
  </form>
  <form method="post" action="<?= e(url('act/bw_quick')) ?>" style="margin-top:.4rem">
    <?= csrf_field() ?><input type="hidden" name="same" value="1">
    <button class="btn ghost small" type="submit">Still the same</button>
  </form>
</div>
<?php
}

/** Icons a member chose to hide next to their name: [username => ['team','role',...]] */
function name_icons_hidden(string $username): array
{
    static $map = null;
    if ($map === null) {
        prof_look_ensure();
        $map = [];
        foreach (rows("SELECT username, hide_icons FROM users WHERE hide_icons <> ''") as $r) {
            $map[$r['username']] = explode(',', $r['hide_icons']);
        }
    }
    return $map[$username] ?? [];
}

/** One clickable name icon. $d = title, text, how to get it, optional button [url, label]. */
function name_badge(string $type, string $cls, string $inner, string $owner, array $d): string
{
    return '<span class="nb ' . $cls . '" role="button" tabindex="0" data-nb="' . e($type) . '" data-o="' . e($owner) . '" data-t="' . e($d[0]) . '" data-d="' . e($d[1]) . '" data-h="' . e($d[2]) . '"'
        . (!empty($d[3]) ? ' data-u="' . e($d[3][0]) . '" data-ul="' . e($d[3][1]) . '"' : '') . ' title="' . e($d[0]) . '">' . $inner . '</span>';
}

/** An achievement icon that opens the same popup as the name icons. $at = earned date or null; $pct = progress when not earned. */
function ach_icon(array $d, ?string $at, int $pct = 0, string $cls = 'badge'): string
{
    $how = $at ? 'Earned ' . date('j M Y', strtotime($at)) : 'Not earned yet: ' . $pct . '% of the way.';
    return name_badge($at ? 'ach' : 'ach-locked', $cls . ($at ? '' : ' locked'), (string)$d[2], '', [(string)$d[0], (string)$d[1], $how, [url('badges'), 'All achievements']]);
}

function role_badge(array $r): string
{
    static $founder = null, $staff = null;
    $uname = (string)($r['username'] ?? '');
    $owner = display_name($r + ['display_name' => null]) ?: $uname;
    if ($founder === null) {
        $founder = (string)val('SELECT username FROM users WHERE is_admin = 1 ORDER BY id ASC LIMIT 1');
    }
    if ($staff === null) {
        $staff = [];
        foreach (rows('SELECT username, is_admin, is_mod FROM users WHERE is_admin = 1 OR is_mod = 1') as $s) {
            $staff[$s['username']] = $s['is_admin'] ? 'admin' : 'mod';
        }
    }
    $hid = name_icons_hidden($uname);
    $out = game_user_badges($uname, $owner) . supporter_mark($uname, $owner) . regular_mark($uname, $owner);
    $role = $staff[$uname] ?? null;
    if ($role) {
        if ($role === 'admin' && $uname === $founder && !in_array('founder', $hid, true)) {
            $out .= name_badge('founder', 'role founder', icon('crown'), $owner, ['Founder', $owner . ' created MyFitLevel and runs it.', 'There is only one founder, and this crown cannot be earned or bought.', [url('about'), 'About MyFitLevel']]);
        }
        if (!in_array('role', $hid, true)) {
            $out .= $role === 'admin'
                ? name_badge('admin', 'role admin', icon('shield'), $owner, ['Site admin', 'Admins look after the site: members, settings, events and keeping things fair.', 'Admins are chosen by the founder.', [url('staff'), 'See all admins and moderators']])
                : name_badge('mod', 'role mod', icon('shield'), $owner, ['Moderator', 'Moderators keep the community friendly. They handle reports and remove spam.', 'Moderators are picked by the admins from active, helpful members. If something looks wrong, use the flag button on a post or workout.', [url('staff'), 'See all admins and moderators']]);
        }
    }
    return $out === '' ? '' : '<span class="nbs">' . $out . '</span>';
}

function mod_log(int $actor, string $action, ?int $targetUser, string $detail = ''): void
{
    q('INSERT INTO mod_log (actor_id, action, target_user_id, detail, created_at) VALUES (?,?,?,?,?)',
      [$actor, $action, $targetUser, mb_substr($detail, 0, 300), now()]);
}

/** Lifts suspensions that have run out (at most once a minute). */
function ban_sweep(): void
{
    if ((int)setting('ban_sweep', '0') > time() - 60) {
        return;
    }
    set_setting('ban_sweep', (string)time());
    q('UPDATE users SET is_banned = 0, banned_until = NULL, ban_reason = NULL WHERE is_banned = 1 AND banned_until IS NOT NULL AND banned_until < ?', [now()]);
}

/** $days = null for permanent. Staff can never suspend an admin; mods cannot suspend other mods. */
function ban_user(array $actor, int $targetId, ?int $days, string $reason): string
{
    $t = row('SELECT id, username, is_admin, is_mod FROM users WHERE id = ?', [$targetId]);
    if (!$t || (int)$t['id'] === (int)$actor['id']) {
        return 'Cannot do that.';
    }
    if ($t['is_admin'] || ($t['is_mod'] && empty($actor['is_admin']))) {
        return 'You cannot suspend that member.';
    }
    $until = $days ? date('Y-m-d H:i:s', time() + $days * 86400) : null;
    q('UPDATE users SET is_banned = 1, banned_until = ?, ban_reason = ? WHERE id = ?', [$until, mb_substr($reason, 0, 200) ?: null, $targetId]);
    mod_log((int)$actor['id'], $days ? "suspend {$days}d" : 'suspend permanent', $targetId, $reason);
    return '';
}

const REPORT_REASONS = ['spam' => 'Spam or ads', 'abuse' => 'Harassment or abuse', 'offensive' => 'Offensive or inappropriate', 'fake' => 'Fake or misleading', 'other' => 'Something else'];

/** "Report" button + tiny form for someone else's content. */
function report_button(?array $viewer, string $kind, int $id, int $ownerId): string
{
    if (!$viewer || (int)$viewer['id'] === $ownerId) {
        return '';
    }
    $h = '<details class="reportbox"><summary class="act" title="Report"><svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 21V4M5 4h11l-2 4 2 4H5"/></svg></summary>'
       . '<form method="post" action="' . e(url('act/report')) . '" class="reportform">' . csrf_field()
       . '<input type="hidden" name="kind" value="' . e($kind) . '"><input type="hidden" name="id" value="' . $id . '">'
       . '<input type="hidden" name="back" value="' . e($_SERVER['REQUEST_URI'] ?? '/') . '"><select name="reason">';
    foreach (REPORT_REASONS as $k => $lbl) {
        $h .= '<option value="' . e($k) . '">' . e($lbl) . '</option>';
    }
    return $h . '</select><button class="btn small" type="submit">Send report</button></form></details>';
}
