<?php
declare(strict_types=1);

$u = require_login();
define('GAME_CSS', true);
$uid = (int)$u['id'];
$newToken = null;

if (is_post()) {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');

    if ($do === 'ai_pref') {
        ai_usage_ensure();
        $new = ['ai_off' => empty($_POST['ai_on']) ? 1 : 0, 'ai_week_on' => empty($_POST['ai_week_on']) ? 0 : 1, 'ai_month_on' => empty($_POST['ai_month_on']) ? 0 : 1, 'ai_note_on' => empty($_POST['ai_note_on']) ? 0 : 1];
        q('UPDATE users SET ai_off = ?, ai_week_on = ?, ai_month_on = ?, ai_note_on = ? WHERE id = ?', [$new['ai_off'], $new['ai_week_on'], $new['ai_month_on'], $new['ai_note_on'], $uid]);
        $fresh = row('SELECT * FROM users WHERE id = ?', [$uid]);
        if (!$new['ai_off'] && $fresh) {
            // switching a recap on makes the first one right away, then it follows the calendar (weekly from Monday 12:00, monthly from the 1st at 12:00)
            if ($new['ai_week_on'] && empty($u['ai_week_on'])) { ai_week_note($fresh); }
            if ($new['ai_month_on'] && empty($u['ai_month_on'])) { ai_month_note($fresh); }
        }
        flash($new['ai_off'] ? 'AI help is off for you.' : 'AI settings saved.');
        redirect('settings#ai');
    }

    if ($do === 'profile') {
        $dn = clean_text((string)($_POST['display_name'] ?? ''), 60);
        $bio = clean_text((string)($_POST['bio'] ?? ''), 300);
        $unit = ($_POST['unit'] ?? 'kg') === 'lb' ? 'lb' : 'kg';
        $bwIn = trim((string)($_POST['bodyweight'] ?? ''));
        $bw = null;
        if ($bwIn !== '') {
            $v = (float)str_replace(',', '.', $bwIn);
            $bw = $unit === 'lb' ? $v / LB_PER_KG : $v;
            $bw = ($bw >= 20 && $bw <= 400) ? round($bw, 1) : null;
        }
        $vis = in_array($_POST['visibility'] ?? '', ['public', 'members', 'followers'], true) ? $_POST['visibility'] : 'public';
        $pre = in_array($_POST['prefill'] ?? '', ['first', 'all', 'none'], true) ? $_POST['prefill'] : 'first';
        $skin = isset(skin_list()[$_POST['skin'] ?? '']) ? (string)$_POST['skin'] : 'auto';
        bw_ensure();
        $rem = (int)($_POST['bw_remind'] ?? 4);
        $rem = in_array($rem, [0, 1, 2, 4, 8], true) ? $rem : 4;
        $bwChanged = $bw !== null && ($u['bodyweight_kg'] === null || abs((float)$u['bodyweight_kg'] - $bw) > 0.05);
        q('UPDATE users SET bw_remind = ?' . ($bwChanged ? ', bw_updated = ?' : '') . ' WHERE id = ?', $bwChanged ? [$rem, now(), $uid] : [$rem, $uid]);
        q('UPDATE users SET display_name = ?, bio = ?, unit = ?, bodyweight_kg = ?, visibility = ?, share_public = ?, prefill = ?, skin = ? WHERE id = ?',
          [$dn ?: null, $bio ?: null, $unit, $bw, $vis, $vis === 'followers' ? 0 : 1, $pre, $skin, $uid]);
        if ($bwChanged && $bw !== null) { bw_log($uid, (float)$bw); }
        flash('Settings saved.');
    } elseif ($do === 'looks') {
        prof_look_ensure();
        $mode = ($_POST['avatar_mode'] ?? 'photo') === 'hero' ? 'hero' : 'photo';
        $show = (array)($_POST['show'] ?? []);
        $keys = ['team', 'title', 'founder', 'role'];
        if (!empty($_POST['sup_shown'])) { $keys[] = 'supporter'; }
        if (!empty($_POST['reg_shown'])) { $keys[] = 'regular'; }
        $hide = array_values(array_filter($keys, fn($k) => !in_array($k, $show, true)));
        q('UPDATE users SET avatar_mode = ?, hide_icons = ?, rewards_inline = ? WHERE id = ?', [$mode, implode(',', $hide), !empty($_POST['rewards_inline']) ? 1 : 0, $uid]);
        flash('Saved. Your avatar and name icons are updated.');
    } elseif ($do === 'gamemode') {
        game_off_ensure();
        q('UPDATE users SET game_off = ? WHERE id = ?', [($_POST['game'] ?? '') === 'off' ? 1 : 0, $uid]);
        flash(($_POST['game'] ?? '') === 'off' ? 'Classic mode is on. The game is hidden, and nothing is lost.' : 'The game is back on.');
        redirect('settings#game');
    } elseif ($do === 'logscreen') {
        est_on($u);
        fin_menu($u);
        q('UPDATE users SET show_est = ?, fin_menu = ? WHERE id = ?', [!empty($_POST['show_est']) ? 1 : 0, ($_POST['fin_style'] ?? '') === 'menu' ? 1 : 0, $uid]);
        flash('Saved. Your workout screen is updated.');
    } elseif ($do === 'email') {
        $email = clean_text((string)($_POST['email'] ?? ''), 190);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('That email address does not look right.', 'err');
        } elseif ($email !== '' && row('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $uid])) {
            flash('That email is already used by another account.', 'err');
        } else {
            if ($email !== (string)($u['email'] ?? '')) {
                q('UPDATE users SET email = ?, email_verified_at = NULL, email_token = NULL WHERE id = ?', [$email ?: null, $uid]);
                if ($email !== '') {
                    mail_user_verify(row('SELECT * FROM users WHERE id = ?', [$uid]));
                    flash('Email saved. We sent a confirmation link to ' . $email . '.');
                } else {
                    flash('Email removed.');
                }
            }
        }
    } elseif ($do === 'resend_verify') {
        if (empty($u['email'])) {
            flash('Add your email address first, then we can send the confirmation.', 'err');
        } elseif (!empty($u['email_verified_at'])) {
            flash('Your email is already confirmed.');
        } elseif (!rate_ok('rv:' . $uid, 6, 3600)) {
            flash('You asked for a lot of mails in a short time. Wait about 10 minutes and try again. Check your spam folder too.', 'err');
        } else {
            rate_hit('rv:' . $uid);
            [$ok, $err] = mail_user_verify($u);
            flash($ok ? 'Confirmation mail sent to ' . $u['email'] . '. Check spam too.' : 'Could not send the mail right now. Try again later.', $ok ? 'ok' : 'err');
        }
    } elseif ($do === 'hide_onboard') {
        q('UPDATE users SET onboard_hidden = 1 WHERE id = ?', [$uid]);
        redirect('feed');
    } elseif ($do === 'about') {
        $g = in_array($_POST['gender'] ?? '', ['male', 'female', 'other'], true) ? $_POST['gender'] : null;
        $goal = in_array($_POST['goal'] ?? '', ['strength', 'muscle', 'fatloss', 'endurance', 'health'], true) ? $_POST['goal'] : null;
        $optout = empty($_POST['mail_ok']) ? 1 : 0;
        $tzIn = (string)($_POST['timezone'] ?? '');
        q('UPDATE users SET gender = ?, goal = ?, email_optout = ?, timezone = ? WHERE id = ?', [$g, $goal, $optout, valid_tz($tzIn) ? $tzIn : null, $uid]);
        flash('Saved.');
    } elseif ($do === 'password') {
        $old = (string)($_POST['old'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify($old, $u['password_hash'])) {
            flash('Your current password is wrong.', 'err');
        } elseif (strlen($new) < 8) {
            flash('New password must be at least 8 characters.', 'err');
        } else {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            remember_forget(true, $uid);
            remember_issue($uid);
            session_regenerate_id(true);
            flash('Password changed.');
        }
    } elseif ($do === 'token_new') {
        $kname = trim(clean_text((string)($_POST['kname'] ?? ''), 40));
        if ((int)val('SELECT COUNT(*) FROM api_keys WHERE user_id = ?', [$uid]) >= 20) {
            flash('You already have 20 keys. Revoke some first.', 'err');
        } else {
            api_keys_ensure();
            api_key_create($uid, $kname !== '' ? $kname : 'Key ' . date('M j'));
            $nid = (int)val('SELECT MAX(id) FROM api_keys WHERE user_id = ?', [$uid]);
            redirect('settings?newkey=' . $nid . '#api');
        }
    } elseif ($do === 'token_revoke') {
        q('UPDATE users SET api_token_hash = NULL WHERE id = ?', [$uid]);
        flash('Old main key revoked.');
    } elseif ($do === 'key_del') {
        api_keys_ensure();
        q('DELETE FROM api_keys WHERE id = ? AND user_id = ?', [(int)($_POST['id'] ?? 0), $uid]);
        flash('Key revoked.');
    } elseif ($do === 'delete') {
        if (!password_verify((string)($_POST['pw'] ?? ''), $u['password_hash'])) {
            flash('Wrong password. Your account was NOT deleted.', 'err');
        } elseif (($_POST['confirm'] ?? '') !== 'DELETE') {
            flash('Type DELETE to confirm. Your account was NOT deleted.', 'err');
        } else {
            q('DELETE FROM users WHERE id = ?', [$uid]);
            logout_user();
            start_session();
            flash('Your account and all your data have been deleted.');
            redirect('');
        }
    }
    if ($newToken === null) {
        redirect('settings');
    }
    $u = row('SELECT * FROM users WHERE id = ?', [$uid]);
}

$bwShow = $u['bodyweight_kg'] !== null ? fmt_num($u['unit'] === 'lb' ? (float)$u['bodyweight_kg'] * LB_PER_KG : (float)$u['bodyweight_kg'], 1) : '';
$apiBase = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . url('api/v1');

layout_header('Settings');
?>
<h1 class="pagetitle">Settings</h1>
<div class="narrowcol">
<div class="card">
  <h3>Profile &amp; preferences</h3>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="do" value="profile">
    <label>Display name <input name="display_name" maxlength="60" value="<?= e($u['display_name'] ?? '') ?>" placeholder="<?= e($u['username']) ?>"><small class="muted">You can change this any time. Your handle @<?= e($u['username']) ?> stays the same: it is what you log in with and what others use to mention you and find your profile. Want a different handle? Send a message to <a href="<?= e(url('u/Sozu')) ?>">@Sozu</a>.</small></label>
    <label>Bio <textarea name="bio" rows="2" maxlength="300"><?= e($u['bio'] ?? '') ?></textarea></label>
    <div class="row2">
      <label>Units <select name="unit"><option value="kg" <?= $u['unit'] === 'kg' ? 'selected' : '' ?>>Kilograms</option><option value="lb" <?= $u['unit'] === 'lb' ? 'selected' : '' ?>>Pounds</option></select></label>
      <label>Bodyweight <small class="muted">(for pull-ups, push-ups, etc.)</small>
        <input name="bodyweight" inputmode="decimal" value="<?= e($bwShow) ?>" placeholder="75"></label>
    </div>
    <?php bw_ensure(); $bwRem = (int)val('SELECT bw_remind FROM users WHERE id = ?', [$uid]); ?>
    <label>Remind me to update my weight
      <select name="bw_remind">
        <?php foreach ([1 => 'Every week', 2 => 'Every 2 weeks', 4 => 'Every 4 weeks', 8 => 'Every 8 weeks', 0 => 'Never'] as $k => $lbl): ?>
        <option value="<?= $k ?>" <?= $bwRem === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Who can see my workouts and posts
      <select name="visibility">
        <option value="public" <?= $u['visibility'] === 'public' ? 'selected' : '' ?>>Everyone (public, also people who aren't logged in)</option>
        <option value="members" <?= $u['visibility'] === 'members' ? 'selected' : '' ?>>Members only (logged-in members)</option>
        <option value="followers" <?= $u['visibility'] === 'followers' ? 'selected' : '' ?>>Only people who follow me</option>
      </select></label>
    <label>Look &amp; colours <select name="skin"><?php foreach (skin_list() as $k => $sk): ?><option value="<?= e($k) ?>" <?= ($u['skin'] ?? 'auto') === $k ? 'selected' : '' ?>><?= e($sk[0]) ?></option><?php endforeach; ?></select></label>
    <div class="skinrow"><?php foreach (skin_list() as $k => $sk): if ($k === 'auto') { continue; } ?><span class="skinchip" title="<?= e($sk[0] . ': ' . $sk[4]) ?>"><i style="background:<?= e($sk[1]) ?>"></i><i style="background:<?= e($sk[2]) ?>"></i><i style="background:<?= e($sk[3]) ?>"></i></span><?php endforeach; ?></div>
    <label>When I add an exercise to a workout
      <select name="prefill">
        <option value="first" <?= $u['prefill'] === 'first' ? 'selected' : '' ?>>Fill in the first set like last time (default)</option>
        <option value="all" <?= $u['prefill'] === 'all' ? 'selected' : '' ?>>Copy all sets from last time</option>
        <option value="none" <?= $u['prefill'] === 'none' ? 'selected' : '' ?>>Start empty (I still see last time's numbers)</option>
      </select></label>
    <button class="btn" type="submit">Save</button>
  </form>
</div>

<div class="card" id="game">
  <h2>Game features</h2>
  <p class="muted small">Bosses, gear, potions, teams and your character. Switch them off for a calmer, more classic feel: points, levels, achievements, workouts and the community stay. Nothing is deleted, and when you switch back you continue where you were.</p>
  <form method="post" action="<?= e(url('settings')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="gamemode">
    <label class="check"><input type="radio" name="game" value="on"<?= game_off($u) ? '' : ' checked' ?>> Game on (default)</label>
    <label class="check"><input type="radio" name="game" value="off"<?= game_off($u) ? ' checked' : '' ?>> Classic mode: hide the game</label>
    <button class="btn" type="submit">Save</button>
  </form>
</div>

<div class="card" id="potions">
  <h2>Auto potions</h2>
  <?= potion_auto_form($uid, url('shop'), false) ?>
</div>
<div class="card">
  <h2>Workout screen</h2>
  <form method="post" id="wsform">
    <?= csrf_field() ?><input type="hidden" name="do" value="logscreen">
    <div class="wsgrid">
      <div>
        <p class="muted small" style="margin-top:0">Finish button on phones</p>
        <label class="check"><input type="radio" name="fin_style" value="bar" <?= !fin_menu($u) ? 'checked' : '' ?>> Wide bar above the bottom menu (default)</label>
        <label class="check"><input type="radio" name="fin_style" value="menu" <?= fin_menu($u) ? 'checked' : '' ?>> The centre button of the bottom menu turns into Finish</label>
        <p class="muted small" style="margin:12px 0 4px">Points</p>
        <label class="check"><input type="checkbox" name="show_est" value="1" <?= est_on($u) ? 'checked' : '' ?>> Show a live points estimate while I log</label>
        <p class="muted small">Either way, your points count up on screen when you finish the workout. On a computer the Finish bar is always used.</p>
        <button class="btn" type="submit">Save</button>
      </div>
      <div class="wsp" id="wsp" aria-hidden="true">
        <div class="wsp-phone">
          <div class="wsp-head"><i></i><b></b></div>
          <div class="wsp-card"><div class="wsp-t">Barbell Bench Press</div>
            <div class="wsp-row"><span>1</span><em>60 kg</em><em>8 reps</em><u></u></div>
            <div class="wsp-row"><span>2</span><em>60 kg</em><em>8 reps</em><u></u></div></div>
          <div class="wsp-est">62 points estimated</div>
          <div class="wsp-bar">Finish workout</div>
          <div class="wsp-nav"><i></i><i></i><b class="wsp-fab">Track</b><i></i><i></i></div>
        </div>
        <p class="muted small" style="text-align:center;margin:6px 0 0">Preview</p>
      </div>
    </div>
  </form>
</div>
<div class="card" id="looks">
  <h3>Avatar &amp; name icons</h3>
  <?php prof_look_ensure(); $hidNow = name_icons_hidden((string)$u['username']); $isStaffU = is_staff($u); ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="do" value="looks">
    <p class="muted small" style="margin-top:0">Your avatar shows next to your name in the feed, comments and rankings.</p>
    <label class="check"><input type="radio" name="avatar_mode" value="photo" <?= ($u['avatar_mode'] ?? 'photo') !== 'hero' ? 'checked' : '' ?>> My profile photo</label>
    <label class="check"><input type="radio" name="avatar_mode" value="hero" <?= ($u['avatar_mode'] ?? 'photo') === 'hero' ? 'checked' : '' ?>> My hero (dressed in your gear)</label>
    <p class="muted small" style="margin:12px 0 4px">Workouts in the feed</p>
    <label class="check"><input type="checkbox" name="rewards_inline" value="1" <?= !empty($u['rewards_inline']) ? 'checked' : '' ?>> Show achievements, quests and boss hits inside the workout card (instead of as lines under it)</label>
    <p class="muted small" style="margin:12px 0 4px">Icons next to my name</p>
    <label class="check"><input type="checkbox" name="show[]" value="team" <?= !in_array('team', $hidNow, true) ? 'checked' : '' ?>> Team badge</label>
    <label class="check"><input type="checkbox" name="show[]" value="title" <?= !in_array('title', $hidNow, true) ? 'checked' : '' ?>> Trophy for a season title</label>
    <?php if ($isStaffU): ?>
    <label class="check"><input type="checkbox" name="show[]" value="role" <?= !in_array('role', $hidNow, true) ? 'checked' : '' ?>> Admin or moderator shield</label>
    <label class="check"><input type="checkbox" name="show[]" value="founder" <?= !in_array('founder', $hidNow, true) ? 'checked' : '' ?>> Founder crown (if you have it)</label>
    <?php endif; ?>
    <?php if (supporter_active($uid)): ?>
    <input type="hidden" name="sup_shown" value="1">
    <label class="check"><input type="checkbox" name="show[]" value="supporter" <?= !in_array('supporter', $hidNow, true) ? 'checked' : '' ?>> Supporter heart</label>
    <?php endif; ?>
    <?php if (act_is_regular($uid)): ?>
    <input type="hidden" name="reg_shown" value="1">
    <label class="check"><input type="checkbox" name="show[]" value="regular" <?= !in_array('regular', $hidNow, true) ? 'checked' : '' ?>> Regular flame</label>
    <?php endif; ?>
    <p><button class="btn" type="submit">Save</button></p>
  </form>
</div>

<div class="card" id="about">
  <h3>About you</h3>
  <p class="muted small">Optional. Gender may be used for strength standards later. It is never shown on your profile.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="do" value="about">
    <label>Gender
      <select name="gender"><option value="">Prefer not to say</option>
        <?php foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $k => $l): ?><option value="<?= $k ?>" <?= ($u['gender'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select></label>
    <label>Main goal
      <select name="goal"><option value="">Not chosen</option>
        <?php foreach (['strength' => 'Get stronger', 'muscle' => 'Build muscle', 'fatloss' => 'Lose fat', 'endurance' => 'Endurance', 'health' => 'Stay healthy'] as $k => $l): ?><option value="<?= $k ?>" <?= ($u['goal'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select></label>
    <label>Time zone <small class="muted">(used for your workout times)</small>
      <select name="timezone" id="tzselect" <?= !empty($u['timezone']) ? 'data-set="1"' : '' ?>><option value="">Server default</option>
        <?php foreach (DateTimeZone::listIdentifiers() as $tzn): ?><option value="<?= e($tzn) ?>" <?= ($u['timezone'] ?? '') === $tzn ? 'selected' : '' ?>><?= e($tzn) ?></option><?php endforeach; ?>
      </select></label>
    <label class="check"><input type="checkbox" name="mail_ok" value="1" <?= empty($u['email_optout']) ? 'checked' : '' ?>> Send me friendly reminder emails</label>
    <button class="btn" type="submit">Save</button>
  </form>
</div>

<?php if (setting('ai_usage_ok2') === '1' || ai_conf()['key'] !== ''): ai_usage_ensure(); ?>
<div class="card" id="ai">
  <h3>AI help</h3>
  <p class="muted small" style="margin-top:0">Everything here is optional. Everyone gets a small daily and weekly amount, and the bars show how much you have used. Supporters get more.</p>
  <?= ai_quota_html($uid) ?>
  <form method="post" style="margin-top:.6rem"><?= csrf_field() ?><input type="hidden" name="do" value="ai_pref">
    <label class="check"><input type="checkbox" name="ai_on" value="1" <?= empty(me()['ai_off']) ? 'checked' : '' ?>> Use AI help (workout plans, ideas and coach tips when you ask)</label>
    <label class="check"><input type="checkbox" name="ai_week_on" value="1" <?= !empty(me()['ai_week_on']) ? 'checked' : '' ?>> Weekly recap <small class="muted">(first one right away, then every Monday after 12:00)</small></label>
    <label class="check"><input type="checkbox" name="ai_month_on" value="1" <?= !empty(me()['ai_month_on']) ? 'checked' : '' ?>> Monthly review <small class="muted">(first one right away, then on the 1st after 12:00)</small></label>
    <label class="check"><input type="checkbox" name="ai_note_on" value="1" <?= !empty(me()['ai_note_on']) ? 'checked' : '' ?>> A short note after each workout</label>
    <button class="btn" type="submit">Save</button>
  </form>
</div>
<?php endif; ?>
<div class="card">
  <h3>Invite friends</h3>
  <p class="muted small">Share your link. When someone joins you get 30 supporter days, and 15 more every time they are still active. You also earn <?= REFERRAL_CREDITS ?> credits when they log their first workout. <a href="<?= e(url('supporter')) ?>">How it works</a></p>
  <input readonly value="<?= e(site_url('register?ref=' . $u['username'])) ?>" data-select>
  <p class="small">Joined through you: <b><?= (int)val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$uid]) ?></b> · Your credits: <b><?= (int)($u['credits'] ?? 0) ?></b></p>
</div>

<div class="card" id="email">
  <h3>Email <?php if (!empty($u['email'])): ?><small class="<?= !empty($u['email_verified_at']) ? 'ok' : 'muted' ?>"><?= !empty($u['email_verified_at']) ? '✓ confirmed' : 'not confirmed' ?></small><?php endif; ?></h3>
  <form method="post" class="row2">
    <?= csrf_field() ?><input type="hidden" name="do" value="email">
    <label>Email address <input type="email" name="email" value="<?= e($u['email'] ?? '') ?>"></label>
    <div><button class="btn" type="submit">Update</button></div>
  </form>
</div>

<div class="card">
  <h3>Change password</h3>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="do" value="password">
    <label>Current password <input type="password" name="old" autocomplete="current-password" required></label>
    <label>New password <input type="password" name="new" autocomplete="new-password" minlength="8" required></label>
    <button class="btn" type="submit">Change password</button>
  </form>
</div>

<?php
api_keys_ensure();
$popKey = null;
if (isset($_GET['newkey'])) {
    $pk = row('SELECT * FROM api_keys WHERE id = ? AND user_id = ?', [(int)$_GET['newkey'], $uid]);
    if ($pk && api_key_reveal($pk) !== '') { $popKey = [$pk['name'], api_key_reveal($pk)]; }
}
if ($popKey): ?>
<div class="modal" id="keymodal" role="dialog" aria-modal="true" aria-label="New API key">
  <a class="modal-bg" href="<?= e(url('settings')) ?>#api" aria-label="Close"></a>
  <div class="modal-box">
    <div class="modal-ico">🔑</div>
    <h3>Key "<?= e($popKey[0]) ?>" is ready</h3>
    <p class="muted small">Tap the key to copy it. You can also find it again in the list below any time.</p>
    <button type="button" class="keycopy big" data-copy="<?= e($popKey[1]) ?>"><code><?= e($popKey[1]) ?></code><span>Tap to copy</span></button>
    <a class="btn ghost" href="<?= e(url('settings')) ?>#api">Done</a>
  </div>
</div>
<?php endif;
$myKeys = rows('SELECT * FROM api_keys WHERE user_id = ? ORDER BY id DESC', [$uid]); ?>
<div class="card" id="api">
  <h3>API access</h3>
  <p class="muted small">Use an API key to read your workouts from another site or app (for example another site of yours), or to log workouts from a script.
     Base URL: <code><?= e($apiBase) ?></code></p>
  <p class="muted small">You can have many keys, one per app or site (the Android app makes its own). Creating a new key never touches the others. Keep keys private: anyone with a key can log steps and read your data as you.</p>
  <?php foreach ($myKeys as $k): $kv = api_key_reveal($k); ?>
    <div class="keybox">
      <div class="keyhead">
        <div><b><?= e($k['name']) ?></b><br><small class="muted">made <?= e(date('M j', strtotime($k['created_at']))) ?> · <?= $k['last_used'] ? 'last used ' . e(rel_time($k['last_used'])) : 'never used' ?></small></div>
        <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><button class="btn ghost danger small" name="do" value="key_del" type="submit">Revoke</button></form>
      </div>
      <?php if ($kv !== ''): ?>
        <button type="button" class="keycopy" data-copy="<?= e($kv) ?>"><code><?= e($kv) ?></code><span>Tap to copy</span></button>
      <?php else: ?><p class="muted small" style="margin:.4rem 0 0">Made before keys could be shown again. Create a new one if you need to see it.</p><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if (!empty($u['api_token_hash'])): ?>
    <form method="post" class="inl" style="margin:.3rem 0"><?= csrf_field() ?><b>Main key (older)</b> <small class="muted">still works</small>
      <button class="btn ghost danger small" name="do" value="token_revoke" type="submit">Revoke</button></form>
  <?php endif; ?>
  <form method="post" class="newkey"><?= csrf_field() ?>
    <input name="kname" maxlength="40" placeholder="Name, e.g. snakediet">
    <button class="btn" name="do" value="token_new" type="submit">Create new key</button>
  </form>
</div>

<div class="card">
  <h3>Your data</h3>
  <p class="muted small">Download everything you have logged here as a JSON file.</p>
  <a class="btn ghost" href="<?= e(url('settings/export')) ?>">Download my data</a>
  <hr>
  <h4>Delete account</h4>
  <p class="muted small">This permanently deletes your account, workouts, comments and everything else. It cannot be undone.</p>
  <form method="post" data-confirm="Really delete your account and all data?">
    <?= csrf_field() ?><input type="hidden" name="do" value="delete">
    <label>Password <input type="password" name="pw" autocomplete="current-password" required></label>
    <label>Type DELETE to confirm <input name="confirm" autocomplete="off" required></label>
    <button class="btn danger" type="submit">Delete my account</button>
  </form>
</div>
</div>
<?php layout_footer('', ['tz.js', 'copy.js', 'wspreview.js']); ?>
