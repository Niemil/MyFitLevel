<?php
declare(strict_types=1);

/* What should I train today? Free and rule-based. It learns from how the member really trains: cardio only, full body, their own split, or push/pull/legs as a start. */
$u = require_login();
$uid = (int)$u['id'];
$plan = train_plan($uid);
$groups = $plan['groups'];
if (is_post()) {
    csrf_check();
    $k = (string)($_POST['g'] ?? '');
    if (isset($groups[$k])) {
        $items = train_items($uid, $groups[$k]);
        if ($items && (int)val('SELECT COUNT(*) FROM routines WHERE user_id = ?', [$uid]) < 50) {
            $payload = array_map(fn($i) => ['id' => $i['id'], 'n' => $i['sets'], 'reps' => $i['reps']], $items);
            q('INSERT INTO routines (user_id, name, payload, created_at) VALUES (?,?,?,?)', [$uid, mb_substr($groups[$k]['name'], 0, 40) . ' ' . date('j M'), json_encode($payload), now()]);
            redirect('log?routine=' . (int)db()->lastInsertId());
        }
    }
    flash('Could not build that workout.', 'err');
    redirect('train');
}
layout_header('Train today', 'log');
?>
<div class="narrowcol">
<h1 class="pagetitle"><?= $plan['mode'] === 'cardio' ? 'Your cardio goals' : 'What should I train today?' ?></h1>
<?php if ($plan['mode'] === 'cardio'): $c = train_cardio($uid); $gl = $c['goal']; ?>
<p class="muted">You mostly do cardio, so here are goals for this week, based on your last few weeks.</p>
<div class="card">
  <h3 style="margin-top:0">This week</h3>
  <?php foreach ([['Time', (int)$c['now']['min'], (int)$gl['min'], 'min'], ['Sessions', (int)$c['now']['n'], (int)$gl['n'], '']] + ($gl['km'] > 0 ? [2 => ['Distance', (float)$c['now']['km'], (float)$gl['km'], 'km']] : []) as [$lbl, $now, $goal, $unit]): ?>
  <div class="coachline"><span><b><?= e($lbl) ?></b> <?= e((string)$now) ?> of <?= e((string)$goal) ?> <?= e($unit) ?></span><div class="xpbar"><i style="width:<?= (int)min(100, $goal > 0 ? $now / $goal * 100 : 0) ?>%"></i></div></div>
  <?php endforeach; ?>
  <p class="muted small" style="margin-bottom:0">Your usual week: about <?= e(number_format($c['avg']['n'], 1)) ?> sessions and <?= (int)round($c['avg']['min']) ?> minutes. Goals are about 10 percent above that, so they stay doable.</p>
</div>
<div class="card">
  <h3 style="margin-top:0">Ideas to keep it fresh</h3>
  <ul class="planlist">
    <li>One easy, longer session each week, slower than you think.</li>
    <li>One shorter session with a few harder intervals.</li>
    <li>Add 15 to 20 minutes of strength training once a week. It protects your muscles and helps your joints.</li>
  </ul>
  <a class="btn wide" href="<?= e(url('log')) ?>">Log a session</a>
</div>
<?php else: ?>
<p class="muted"><?= [
    'new' => 'A simple push, pull and legs start. When you have logged a few more workouts, this learns how you train.',
    'full' => 'You usually train the whole body, so this is a full-body day that starts with what has waited longest.',
    'split' => 'These are your own usual training days, ordered by what is most due.',
][$plan['mode']] ?? '' ?></p>
<?php $first = true; foreach ($groups as $k => $g): $items = train_items($uid, $g); if (!$items) { continue; } ?>
<div class="card">
  <?php if ($first): ?><span class="muted small">Best pick today</span><?php endif; ?>
  <h3 style="margin:.1rem 0 0"><?= e($g['name']) ?></h3>
  <p class="muted small" style="margin:.2rem 0 .5rem"><?= e($g['why']) ?></p>
  <ul class="planlist"><?php foreach ($items as $it): ?><li><b><?= e($it['name']) ?></b> <span class="muted"><?= (int)$it['sets'] ?> x <?= e($it['reps']) ?></span></li><?php endforeach; ?></ul>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="g" value="<?= e($k) ?>"><button class="btn <?= $first ? 'big wide' : 'ghost wide' ?>" type="submit">Start this workout</button></form>
</div>
<?php $first = false; endforeach; ?>
<?php endif; ?>
<?php if (ai_ready()): ?><p class="center"><a class="btn ghost" href="<?= e(url('plan')) ?>">Want something different? Ask the AI</a></p><?php endif; ?>
</div>
<?php layout_footer(); ?>
