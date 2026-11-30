<?php
declare(strict_types=1);

/* AI workout plan: the member answers a few questions, Claude picks exercises from our library, each day is saved as a routine. */
$u = require_login();
$uid = (int)$u['id'];
$goals = ['Build muscle', 'Get stronger', 'Lose fat', 'General fitness', 'Get back into training'];
$gears = ['Full gym', 'Dumbbells only', 'Home, no equipment'];
$plan = null;
$options = null;

if (is_post()) {
    csrf_check();
    $do = (string)($_POST['do'] ?? 'make');
    if ($do === 'save') {
        $raw = json_decode((string)($_POST['plan'] ?? ''), true);
        $made = [];
        foreach ((array)($raw['days'] ?? []) as $d) {
            $payload = [];
            foreach ((array)($d['items'] ?? []) as $it) {
                if (row('SELECT id FROM exercises WHERE id = ? AND active = 1', [(int)($it['id'] ?? 0)])) {
                    $payload[] = ['id' => (int)$it['id'], 'n' => max(1, min(6, (int)($it['sets'] ?? 3))), 'reps' => clean_text((string)($it['reps'] ?? ''), 12)];
                }
            }
            if ($payload && (int)val('SELECT COUNT(*) FROM routines WHERE user_id = ?', [$uid]) < 50) {
                q('INSERT INTO routines (user_id, name, payload, created_at) VALUES (?,?,?,?)',
                  [$uid, mb_substr(clean_text((string)($raw['title'] ?? 'Plan'), 30) . ' - ' . clean_text((string)($d['name'] ?? 'Day'), 25), 0, 60), json_encode($payload), now()]);
                $made[] = (int)db()->lastInsertId();
            }
        }
        if ($made) {
            flash('Saved as routines. Start any of them from Track.');
            redirect('log?routine=' . $made[0]);
        }
        flash('Nothing to save.', 'err');
        redirect('plan');
    }
    if ($do === 'start') {
        $o = json_decode((string)($_POST['opt'] ?? ''), true);
        $payload = [];
        foreach ((array)($o['items'] ?? []) as $it) {
            if (row('SELECT id FROM exercises WHERE id = ? AND active = 1', [(int)($it['id'] ?? 0)])) {
                $payload[] = ['id' => (int)$it['id'], 'n' => max(1, min(6, (int)($it['sets'] ?? 3))), 'reps' => clean_text((string)($it['reps'] ?? ''), 12)];
            }
        }
        if ($payload && (int)val('SELECT COUNT(*) FROM routines WHERE user_id = ?', [$uid]) < 50) {
            q('INSERT INTO routines (user_id, name, payload, created_at) VALUES (?,?,?,?)', [$uid, clean_text((string)($o['name'] ?? 'Workout'), 40) . ' ' . date('j M'), json_encode($payload), now()]);
            redirect('log?routine=' . (int)db()->lastInsertId());
        }
        flash('Nothing to start.', 'err');
        redirect('plan');
    }
    if (!ai_ready()) {
        flash('The plan helper is not available right now.', 'err');
        redirect('plan');
    }
    if ($do === 'today') {
        $max = ai_per_day($uid);
        if (!rate_ok('aiplan:' . $uid, $max, 86400)) {
            flash('You have used your ' . $max . ' suggestions for today. Come back tomorrow.', 'err');
            redirect('plan');
        }
        $want = clean_text((string)($_POST['want'] ?? ''), 200);
        $mins = max(20, min(120, (int)($_POST['mins'] ?? 60)));
        if ($want === '') {
            flash('Tell me roughly what you feel like training.', 'err');
            redirect('plan');
        }
        rate_hit('aiplan:' . $uid);
        $r = ai_day_options($u, $want, $mins);
        if ($r['ok']) {
            $options = $r['options'];
        } else {
            flash($r['error'], 'err');
        }
    }
    if ($do === 'today') {
        goto render;
    }
    $max = ai_per_day($uid);
    if (!rate_ok('aiplan:' . $uid, $max, 86400)) {
        flash('You have used your ' . $max . ' plans for today. Come back tomorrow.', 'err');
        redirect('plan');
    }
    $goal = in_array($_POST['goal'] ?? '', $goals, true) ? (string)$_POST['goal'] : 'General fitness';
    $gear = in_array($_POST['gear'] ?? '', $gears, true) ? (string)$_POST['gear'] : 'Full gym';
    $days = max(1, min(6, (int)($_POST['days'] ?? 3)));
    $mins = max(20, min(120, (int)($_POST['mins'] ?? 60)));
    $notes = clean_text((string)($_POST['notes'] ?? ''), 300);
    $exp = in_array($_POST['exp'] ?? '', ['Beginner', 'Some experience', 'Experienced'], true) ? (string)$_POST['exp'] : 'Beginner';
    $extra = 'Experience: ' . $exp . '.';
    $fat = '';
    if ($goal === 'Lose fat') {
        coach_ensure();
        $unit = $u['unit'] ?? 'kg';
        $cv = (float)str_replace(',', '.', (string)($_POST['cur_w'] ?? ''));
        $tv = (float)str_replace(',', '.', (string)($_POST['tgt_w'] ?? ''));
        $wks = max(4, min(52, (int)($_POST['weeks'] ?? 12)));
        $cur = $unit === 'lb' ? $cv / LB_PER_KG : $cv;
        $tgt = $unit === 'lb' ? $tv / LB_PER_KG : $tv;
        if (empty($_POST['adult'])) {
            flash('Weight-loss targets are only for adults. Tick the box to confirm you are 18 or older, or pick another goal.', 'err');
            redirect('plan');
        }
        if ($cur >= 30 && $cur <= 300) {
            q('UPDATE users SET bodyweight_kg = ?, bw_updated = ? WHERE id = ?', [round($cur, 1), now(), $uid]);
            if ($tgt >= 30 && $tgt < $cur) {
                q('UPDATE users SET goal_kg = ? WHERE id = ?', [round($tgt, 1), $uid]);
                $rate = ($cur - $tgt) / $wks;
                $safe = $cur * 0.01;
                $extra .= ' Current weight ' . round($cur, 1) . ' kg, target ' . round($tgt, 1) . ' kg in ' . $wks . ' weeks.';
                if ($rate > $safe) {
                    $extra .= ' That pace is faster than the usual safe 0.5 to 1 percent of bodyweight per week, so keep the plan sensible and say in the tip that a slower pace is more realistic.';
                    $fat = 'That is a fast pace (' . number_format($rate, 1) . ' kg a week). Most people do better with about ' . number_format($safe, 1) . ' kg a week or less, so the target may take longer.';
                }
            }
        }
        if ($fat !== '') { flash($fat); }
        $extra .= ' Goal: fat loss while keeping muscle.';
    }
    rate_hit('aiplan:' . $uid);
    $r = ai_plan($u, $goal, $days, $mins, $gear, $notes, $goal === 'Lose fat' ? $extra : '');
    if ($goal !== 'Lose fat' && $exp !== 'Beginner') { /* experience is only sent with the fat-loss block for now */ }
    if ($r['ok']) {
        $plan = $r['plan'];
    } else {
        flash($r['error'], 'err');
    }
}

render:
layout_header('Workout plan', 'log');
?>
<div class="narrowcol">
<h1 class="pagetitle">Plan my workouts</h1>
<?php if (ai_ready()): ?><div class="card"><?= ai_quota_html($uid) ?></div><?php endif; ?>
<?php if (!ai_ready()): ?>
<div class="card"><p class="muted"><?= !empty($u['ai_off']) ? 'AI help is turned off in your settings.' : 'The plan helper is not switched on yet. Check back soon.' ?> <?= !empty($u['ai_off']) ? '<a href="' . e(url('settings#ai')) . '">Turn it on</a>' : '' ?></p></div>
<?php elseif ($options): ?>
<p class="muted">Pick the one you like. It opens in the logger, ready to go.</p>
<?php foreach ($options as $o): ?>
<div class="card">
  <h3 style="margin:0"><?= e($o['name']) ?></h3>
  <?php if ($o['focus'] !== ''): ?><p class="muted small" style="margin:.2rem 0 .4rem"><?= e($o['focus']) ?></p><?php endif; ?>
  <ul class="planlist">
    <?php foreach ($o['items'] as $it): ?><li><b><?= e($it['name']) ?></b> <span class="muted"><?= (int)$it['sets'] ?> x <?= e($it['reps'] ?: 'as many as you can') ?></span></li><?php endforeach; ?>
  </ul>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="start"><input type="hidden" name="opt" value="<?= e(json_encode($o)) ?>">
    <button class="btn wide" type="submit">Start this workout</button>
  </form>
</div>
<?php endforeach; ?>
<p class="center"><a class="btn ghost" href="<?= e(url('plan')) ?>">Ask for something else</a></p>
<?php elseif ($plan): ?>
<div class="card">
  <h2 style="margin-top:0"><?= e($plan['title']) ?></h2>
  <?php foreach ($plan['days'] as $d): ?>
  <h3><?= e($d['name']) ?></h3>
  <ul class="planlist">
    <?php foreach ($d['items'] as $it): ?><li><b><?= e($it['name']) ?></b> <span class="muted"><?= (int)$it['sets'] ?> x <?= e($it['reps'] ?: 'as many as you can') ?></span></li><?php endforeach; ?>
  </ul>
  <?php endforeach; ?>
  <?php if ($plan['tip'] !== ''): ?><p class="muted small"><?= e($plan['tip']) ?></p><?php endif; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="save">
    <input type="hidden" name="plan" value="<?= e(json_encode($plan)) ?>">
    <button class="btn big wide" type="submit">Save and start the first workout</button>
  </form>
  <p class="small muted" style="margin-bottom:0">Plans are a starting point, not medical advice. Stop if something hurts.</p>
</div>
<?php else: ?>
<div class="card">
  <h3 style="margin-top:0">What do you feel like today?</h3>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="today">
    <label>Tell me roughly <textarea name="want" rows="2" maxlength="200" placeholder="e.g. push day, or legs and a bit of core" required></textarea></label>
    <label>Minutes <select name="mins"><?php foreach ([30, 45, 60, 75, 90] as $n): ?><option <?= $n === 60 ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
    <button class="btn big wide" type="submit">Give me 3 workouts</button>
  </form>
</div>
<div class="card">
  <h3 style="margin-top:0">Or plan my whole week</h3>
  <p class="muted" style="margin-top:0">Answer a few questions and get a plan made from our exercise library. Each day is saved as a routine you can start with one tap.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="make">
    <label>Goal <select name="goal" data-goal><?php $pre = ['fatloss' => 'Lose fat', 'strength' => 'Get stronger', 'muscle' => 'Build muscle'][$u['goal'] ?? ''] ?? ''; foreach ($goals as $g): ?><option <?= $g === $pre ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></label>
    <div class="row2">
      <label>Days per week <select name="days"><?php foreach ([2, 3, 4, 5, 6] as $n): ?><option <?= $n === 3 ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
      <label>Minutes per workout <select name="mins"><?php foreach ([30, 45, 60, 75, 90] as $n): ?><option <?= $n === 60 ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
    </div>
    <label>Experience <select name="exp"><?php foreach (['Beginner', 'Some experience', 'Experienced'] as $g): ?><option><?= e($g) ?></option><?php endforeach; ?></select></label>
    <div class="fatbox" data-fat>
      <p class="muted small" style="margin:.2rem 0 .6rem">Tell me where you are and where you want to be, and the plan keeps your muscle while you lose fat, with some fun calorie burners.</p>
      <div class="row2">
        <label>Weight now (<?= e($u['unit'] ?? 'kg') ?>) <input name="cur_w" inputmode="decimal" value="<?= !empty($u['bodyweight_kg']) ? e(number_format((($u['unit'] ?? 'kg') === 'lb' ? (float)$u['bodyweight_kg'] * LB_PER_KG : (float)$u['bodyweight_kg']), 1, '.', '')) : '' ?>"></label>
        <label>Target weight (<?= e($u['unit'] ?? 'kg') ?>) <input name="tgt_w" inputmode="decimal"></label>
      </div>
      <label>In how many weeks? <select name="weeks"><?php foreach ([8, 12, 16, 20, 26, 40, 52] as $n): ?><option <?= $n === 12 ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
      <label class="check"><input type="checkbox" name="adult" value="1"> I am 18 or older</label>
      <?php snake_tip(); ?>
    </div>
    <label>Equipment <select name="gear"><?php foreach ($gears as $g): ?><option><?= e($g) ?></option><?php endforeach; ?></select></label>
    <label>Anything else? <small class="muted">(optional)</small><textarea name="notes" rows="2" maxlength="300" placeholder="e.g. bad shoulder, beginner, want bigger legs"></textarea></label>
    <button class="btn big wide" type="submit">Make my plan</button>
  </form>
</div>
<?php endif; ?>

</div>
<?php layout_footer('plan', ['plan.js']); ?>
