<?php
declare(strict_types=1);

/* What should I train today? Free and rule-based: looks at what the member trained recently and picks what is due. */
$u = require_login();
$uid = (int)$u['id'];
$groups = train_groups();
if (is_post()) {
    csrf_check();
    $k = (string)($_POST['g'] ?? '');
    if (isset($groups[$k])) {
        $items = train_items($uid, $k);
        if ($items && (int)val('SELECT COUNT(*) FROM routines WHERE user_id = ?', [$uid]) < 50) {
            $payload = array_map(fn($i) => ['id' => $i['id'], 'n' => $i['sets'], 'reps' => $i['reps']], $items);
            q('INSERT INTO routines (user_id, name, payload, created_at) VALUES (?,?,?,?)', [$uid, $groups[$k][0] . ' ' . date('j M'), json_encode($payload), now()]);
            redirect('log?routine=' . (int)db()->lastInsertId());
        }
    }
    flash('Could not build that workout.', 'err');
    redirect('train');
}
$rank = train_rank($uid);
layout_header('Train today', 'log');
?>
<div class="narrowcol">
<h1 class="pagetitle">What should I train today?</h1>
<p class="muted">Based on what you trained in the last weeks. Free, and built from the exercises you already use.</p>
<?php $first = true; foreach ($rank as $k => $r): $items = train_items($uid, $k); if (!$items) { continue; } ?>
<div class="card">
  <?php if ($first): ?><span class="muted small">Best pick today</span><?php endif; ?>
  <h3 style="margin:.1rem 0 0"><?= e($groups[$k][0]) ?></h3>
  <p class="muted small" style="margin:.2rem 0 .5rem"><?= e(train_why($rank, $k)) ?></p>
  <ul class="planlist"><?php foreach ($items as $it): ?><li><b><?= e($it['name']) ?></b> <span class="muted"><?= (int)$it['sets'] ?> x <?= e($it['reps']) ?></span></li><?php endforeach; ?></ul>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="g" value="<?= e($k) ?>"><button class="btn <?= $first ? 'big wide' : 'ghost wide' ?>" type="submit">Start this workout</button></form>
</div>
<?php $first = false; endforeach; ?>
<?php if (ai_ready()): ?><p class="center"><a class="btn ghost" href="<?= e(url('plan')) ?>">Want something different? Ask the AI</a></p><?php endif; ?>
</div>
<?php layout_footer(); ?>
