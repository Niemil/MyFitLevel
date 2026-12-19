<?php
declare(strict_types=1);

/* Coach page: opt-in. Targets for recent lifts, weekly rhythm, body-area balance, one short AI line a week. */
$u = require_login();
$uid = (int)$u['id'];
coach_ensure();
if (is_post() && ($_POST['do'] ?? '') === 'prefs') {
    csrf_check();
    $m = (string)($_POST['mode'] ?? '');
    q('UPDATE users SET coach_mode = ? WHERE id = ?', [in_array($m, ['build', 'strength', 'maintain'], true) ? $m : null, $uid]);
    flash('Coach style saved.');
    redirect('coach');
}
if (is_post()) {
    csrf_check();
    q('UPDATE users SET coach_on = ? WHERE id = ?', [empty($_POST['on']) ? 0 : 1, $uid]);
    flash(empty($_POST['on']) ? 'Coach is off.' : 'Coach is on.');
    redirect('coach');
}
$on = coach_on($u);
layout_header('Coach', 'today');
?>
<div class="narrowcol">
<h1>Coach</h1>
<div class="card">
  <p style="margin-top:0">The coach looks at what you actually lifted in the last six weeks and tells you what to aim for next time. It uses simple progression rules, so it is free and works for everyone. Turn it off any time.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="on" value="<?= $on ? 0 : 1 ?>">
    <button class="btn <?= $on ? 'ghost' : '' ?>" type="submit"><?= $on ? 'Turn coach off' : 'Turn coach on' ?></button>
  </form>
</div>
<?php if ($on): $cm = coach_mode($u, true); ?>
<div class="card">
  <h3 style="margin-top:0">Coach style</h3>
  <p class="muted small" style="margin-top:0">Pick what you are going for. It changes the rep ranges and what the coach says while you train. Cutting weight? Choose Maintain and it helps you hold on to your muscle.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="prefs">
    <?php foreach (['' => ['Automatic', 'Follows the goal in your settings'], 'build' => ['Build muscle', 'Add reps, then weight. Steady progress'], 'strength' => ['Get stronger', 'Heavier sets, fewer reps'], 'maintain' => ['Maintain', 'Hold your weights and reps, good for a cut']] as $k => [$l, $d]): ?>
    <label class="radiorow" style="display:block;margin:.35rem 0"><input type="radio" name="mode" value="<?= e($k) ?>" <?= $cm === $k ? 'checked' : '' ?>> <b><?= e($l) ?></b> <small class="muted"><?= e($d) ?></small></label>
    <?php endforeach; ?>
    <button class="btn" type="submit" style="margin-top:.5rem">Save</button>
  </form>
  <p class="muted small" style="margin-bottom:0">In the logger, tap Hide on the coach to mute it for now. Show coach brings it back.</p>
</div>
<?php
    $unit = $u['unit'] ?? 'kg';
    $t = coach_targets($uid, $unit);
    $wk = [];
    for ($i = 0; $i < 4; $i++) {
        $a = date('Y-m-d', strtotime('monday this week') - $i * 604800);
        $wk[] = (int)val('SELECT COUNT(*) FROM workouts WHERE user_id = ? AND performed_at >= ? AND performed_at < ?', [$uid, $a, date('Y-m-d', strtotime($a) + 604800)]);
    }
    $avg = array_sum($wk) / 4;
    $heat = muscle_heat($uid, 14);
    $areas = [];
    foreach (muscle_areas() as $a => $regs) { $areas[$a] = (int)round(array_sum(array_map(fn($r) => $heat[$r] ?? 0, $regs))); }
    $low = array_keys(array_filter($areas, fn($n) => $n === 0));
    $tip = '';
    if (ai_ready() && $t) {
        $goal = (string)($u['goal'] ?? 'not chosen');
        $facts = 'Goal: ' . $goal . '. Workouts per week, newest first: ' . implode(', ', $wk) . '. Lifts and what to do next: ' . implode('; ', array_map(fn($x) => $x['name'] . ' ' . $x['last'] . ' -> ' . $x['go'], array_slice($t, 0, 5)))
            . '. Body areas with no sets in 14 days: ' . ($low ? implode(', ', $low) : 'none') . '.';
        $tip = ai_note($uid, 'coach', date('o-\WW'), AI_VOICE . 'You are a calm coach. In max 45 words and 2 sentences say the single most useful thing for this member this week, given their goal. No lists.', $facts, 110, 2);
    }
?>
<?php if ($tip !== ''): ?><div class="card aicard"><b>This week</b><p style="margin:.3rem 0 0"><?= e($tip) ?></p></div><?php endif; ?>
<div class="card">
  <h3 style="margin-top:0">Aim for next time</h3>
  <?php if (!$t): ?><p class="muted">Log a few weight workouts and your targets show up here.</p><?php endif; ?>
  <?php foreach ($t as $x): ?>
  <div class="coachline"><span><b><?= e($x['name']) ?></b> <small class="muted">last <?= e($x['last']) ?>, <?= e($x['when']) ?></small></span><small><?= e($x['go']) ?></small></div>
  <?php endforeach; ?>
  <p class="muted small" style="margin-bottom:0">Rule of thumb: when you reach 10 reps on your main set, add a little weight and start again around 8. Otherwise, add one rep.</p>
</div>
<div class="card">
  <h3 style="margin-top:0">Your rhythm</h3>
  <p style="margin:0">Workouts per week, last four weeks (this week first): <b><?= e(implode(', ', $wk)) ?></b>. Average <?= e(number_format($avg, 1)) ?>.</p>
  <?php if ($low): ?><p class="muted" style="margin:.5rem 0 0">No sets for <?= e(implode(', ', $low)) ?> in the last two weeks.</p><?php endif; ?>
</div>
<?php endif; ?>
</div>
<?php layout_footer(); ?>
