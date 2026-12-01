<?php
declare(strict_types=1);

if (me()) {
    redirect('today');
}
$open = setting('registration', '1') === '1';
$error = '';
$f = ['username' => '', 'email' => ''];
$refName = clean_text((string)($_GET['ref'] ?? $_POST['ref'] ?? $_COOKIE['fitref'] ?? ''), 30);
if (!empty($_GET['ref']) && !headers_sent()) {
    setcookie('fitref', $refName, ['expires' => time() + 14 * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
}
$refUser = $refName !== '' ? row('SELECT id, username FROM users WHERE username = ? AND is_banned = 0', [$refName]) : null;

// Most likely weight unit: a country header from the host if there is one, otherwise the browser language (the page script refines it from the time zone).
$cc = strtoupper((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? $_SERVER['HTTP_X_COUNTRY_CODE'] ?? ''));
if ($cc === '' && preg_match('/^[a-z]{2,3}[-_]([A-Za-z]{2})/', (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $lm)) {
    $cc = strtoupper($lm[1]);
}
$unitGuess = in_array($cc, ['US', 'LR', 'MM'], true) ? 'lb' : 'kg';

if (is_post() && $open) {
    csrf_check();
    $f['username'] = clean_text((string)($_POST['username'] ?? ''), 30);
    $f['email'] = clean_text((string)($_POST['email'] ?? ''), 190);
    $pass = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password2'] ?? '');
    $unit = ($_POST['unit'] ?? 'kg') === 'lb' ? 'lb' : 'kg';
    $ipKey = 'reg:' . client_ip();

    if (!empty($_POST['website'])) {            // honeypot
        redirect('');
    } elseif (!rate_ok($ipKey, 5, 3600)) {
        $error = 'Too many sign-ups from your connection. Try again later.';
    } elseif (!valid_username($f['username'])) {
        $error = 'Username must be 3–20 characters: letters, numbers and underscore only.';
    } elseif ($f['email'] === '' || !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a working email address. We send a confirmation link to it.';
    } elseif (strlen($pass) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($pass !== $pass2) {
        $error = 'The two passwords do not match.';
    } elseif (row('SELECT id FROM users WHERE username = ?', [$f['username']])) {
        $error = 'That username is taken.';
    } elseif ($f['email'] !== '' && row('SELECT id FROM users WHERE email = ?', [$f['email']])) {
        $error = 'That email is already registered.';
    } else {
        $tzIn = (string)($_POST['tz'] ?? '');
        q('INSERT INTO users (username, email, password_hash, unit, created_at, referred_by, timezone) VALUES (?,?,?,?,?,?,?)',
          [$f['username'], $f['email'] ?: null, password_hash($pass, PASSWORD_DEFAULT), $unit, now(), $refUser['id'] ?? null, valid_tz($tzIn) ? $tzIn : null]);
        $id = (int)db()->lastInsertId();
        supporter_reg_ip_store($id);
        if (!empty($refUser['id']) && (int)$refUser['id'] !== $id) {
            referral_signup($id, (int)$refUser['id']);
        }
        if ($f['email'] !== '') {
            mail_user_verify(row('SELECT * FROM users WHERE id = ?', [$id]));
        }
        rate_hit($ipKey);
        stats_signup_record();
        login_user($id);
        redirect('welcome');
    }
}

layout_header('Join free', '', ['index' => true, 'path' => 'register', 'desc' => 'Create a free account: log workouts, earn points, level up and join the community.']);
?>
<?php if ($refUser && $open):
    $inv = row('SELECT id, username, display_name, level, visibility FROM users WHERE id = ?', [$refUser['id']]);
    $invName = display_name($inv ?: $refUser); ?>
<section class="invite">
  <p class="inv-kicker">You have been invited</p>
  <h1 class="inv-title"><span class="inv-name"><?= e($invName) ?></span> <span class="inv-w" style="--i:1">invited</span> <span class="inv-w" style="--i:2">you</span> <span class="inv-w" style="--i:3">to</span> <span class="inv-w" style="--i:4">MyFitLevel</span></h1>
  <?php if ($inv && ($inv['visibility'] ?? 'public') === 'public'): ?>
  <div class="inv-hero"><?= game_hero_svg((int)$inv['id'], 150) ?><span><?= e($invName) ?> <?= level_chip((int)$inv['level']) ?></span></div>
  <?php endif; ?>
  <p class="inv-sub">A free workout community. Log your training, earn points, level up and team up against the weekly boss. Join through this link and you get <?= REF_JOIN_DAYS ?> days of supporter perks and <?= REF_JOIN_COINS ?> coins after you confirm your email.</p>
  <a class="btn inv-cta" href="#join">Join <?= e($invName) ?> now</a>
  <div class="inv-tiles">
    <div style="--i:1"><b>Log in seconds</b><span>Sets, reps and cardio. Points and levels update straight away.</span></div>
    <div style="--i:2"><b>Quests and badges</b><span>Every workout moves you forward, with goals to chase.</span></div>
    <div style="--i:3"><b>Weekly boss</b><span>Train, hit the boss and win coins with your team.</span></div>
    <div style="--i:4"><b>Your own hero</b><span>Dress your character with gear and outfits you earn.</span></div>
    <div style="--i:5"><b>Free, no ads</b><span>Open source, no selling of data.</span></div>
  </div>
</section>
<?php endif; ?>
<div class="card narrow" id="join">
  <h2>Join <?= e(site_name()) ?></h2>
  <?php if (!$open): ?>
    <p class="muted">Registration is closed right now. Please check back later.</p>
  <?php else: ?>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <label>Username
      <input name="username" value="<?= e($f['username']) ?>" maxlength="20" autocomplete="username" required<?= $refUser ? '' : ' autofocus' ?>>
    </label>
    <?php if ($refUser): ?><input type="hidden" name="ref" value="<?= e($refUser['username']) ?>"><p class="invby"><?= icon('heart') ?> You were invited by <b><?= e($refUser['username']) ?></b></p><?php endif; ?>
    <label>Email <small class="muted">(we send a confirmation link, also used if you forget your password)</small>
      <input type="email" name="email" value="<?= e($f['email']) ?>" autocomplete="email" required>
    </label>
    <label>Password <small class="muted">(8+ characters)</small>
      <input type="password" name="password" autocomplete="new-password" required>
    </label>
    <label>Repeat password
      <input type="password" name="password2" autocomplete="new-password" required>
    </label>
    <fieldset class="seg"<?= is_post() ? '' : ' data-auto="1"' ?>>
      <legend>Weight units <small class="muted">(you can change this later in Settings)</small></legend>
      <label><input type="radio" name="unit" value="kg" <?= ($_POST['unit'] ?? $unitGuess) !== 'lb' ? 'checked' : '' ?>><span>Metric · kg</span></label>
      <label><input type="radio" name="unit" value="lb" <?= ($_POST['unit'] ?? $unitGuess) === 'lb' ? 'checked' : '' ?>><span>Imperial · lb</span></label>
    </fieldset>
    <input type="hidden" name="tz" id="tzfield" value="">
    <div class="hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
    <button class="btn wide" type="submit">Create account</button>
  </form>
  <p class="muted center">Already a member? <a href="<?= e(url('login')) ?>">Log in</a></p>
  <?php endif; ?>
</div>
<?php layout_footer('', ['tz.js']); ?>
