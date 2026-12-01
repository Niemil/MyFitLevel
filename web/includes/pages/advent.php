<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
game_ensure();
$st = game_advent_state();
if (!$st['on'] && !$st['over']) {
    flash('The advent calendar opens on 1 December.');
    redirect('shop');
}
$opened = game_advent_opened($uid, $st['year']);
$layout = game_advent_layout();
$items = game_advent_items();
$ready = $st['on'] && !in_array($st['day'], $opened, true);

if (is_post()) {
    csrf_check();
    $info = $st['on'] ? game_advent_open_ex($uid) : null;
    flash($info ? $info['icon'] . ' Door ' . $info['day'] . ': ' . $info['name'] . ' (' . $info['text'] . ')' : 'Nothing to open right now.', $info ? 'ok' : 'err');
    redirect('advent');
}

define('GAME_CSS', true);
layout_header('Advent calendar', 'shop');
?>
<h1 class="pagetitle">Advent calendar <?= (int)$st['year'] ?></h1>
<p class="muted small" style="margin-top:0">One door a day, the same gift for everyone. Doors 20 to 24 hold permanent treasures. A missed door stays shut.</p>

<div class="advcal" id="advcal" data-open="<?= isset($_GET['open']) && $ready ? 1 : 0 ?>" data-url="<?= e(url('act/advent')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-today="<?= $st['on'] ? (int)$st['day'] : 0 ?>">
  <img class="adv-bg" src="<?= e(asset('advent-scene.svg')) ?>" alt="Wolves training in a gym decorated for Christmas">
  <div class="adv-doors">
  <?php foreach ($layout as $day):
      $done = in_array($day, $opened, true);
      $today = $st['on'] && $day === $st['day'];
      $past = $st['over'] || $day < $st['day'];
      $cls = 'adv-door' . ($done ? ' open' : '') . ($today && !$done ? ' today' : '') . ($day >= 20 ? ' rare' : '') . (!$done && $past && !$today ? ' missed' : '');
      $info = $done ? game_advent_info($day) : null; ?>
    <div class="<?= $cls ?>" data-day="<?= $day ?>">
      <span class="ad-back"><?= $info ? e($info['icon']) : '' ?></span>
      <?php if ($today && !$done): ?>
        <button type="button" class="ad-front" aria-label="Open door <?= $day ?>"><b><?= $day ?></b></button>
      <?php else: ?>
        <span class="ad-front"><b><?= $day ?></b></span>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<?php if ($ready): ?>
<form method="post" class="advbtn"><?= csrf_field() ?><button class="btn" type="submit" id="advopen">Open today's door</button></form>
<?php elseif ($st['on']): ?>
<p class="muted small advbtn">Today's door is open. Come back tomorrow for door <?= min(24, (int)$st['day'] + 1) ?>.</p>
<?php endif; ?>

<?php if ($opened): ?>
<div class="card"><h3>What you have collected</h3>
  <?php foreach ($opened as $d): $i = game_advent_info((int)$d); ?>
    <div class="advrow"><span class="gi-ic"><?= e($i['icon']) ?></span><span><b>Door <?= (int)$d ?>: <?= e($i['name']) ?></b><br><small class="muted"><?= e($i['text']) ?></small></span></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="advmodal" id="advmodal" hidden role="dialog" aria-modal="true" aria-labelledby="advm-name">
  <div class="advm-box">
    <div class="advm-door">Door <span id="advm-day"></span></div>
    <div class="advm-ic" id="advm-ic"></div>
    <h2 id="advm-name"></h2>
    <p id="advm-text"></p>
    <p class="muted small" id="advm-note"></p>
    <div class="advm-btns"><a class="btn" id="advm-link" href="#"></a><button type="button" class="btn ghost" id="advm-close">Close</button></div>
  </div>
</div>
<?php layout_footer('shop', ['advent.js']);
