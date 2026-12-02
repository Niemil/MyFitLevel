<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
game_ensure();
today_ensure();
define('GAME_CSS', true);
$defs = today_widgets();

if (is_post()) {
    csrf_check();
    if (($_POST['do'] ?? '') === 'reset') {
        today_save($uid, null);
        flash('Back to the standard Today page.');
        redirect('today/edit');
    }
    $posted = array_values(array_filter((array)($_POST['order'] ?? []), fn($k) => is_string($k) && isset($defs[$k])));
    $on = array_flip(array_filter((array)($_POST['on'] ?? []), 'is_string'));
    $shown = array_values(array_filter($posted, fn($k) => isset($on[$k])));
    $mv = (string)($_POST['move'] ?? '');
    if ($mv !== '' && str_contains($mv, '|')) {
        [$mk, $dir] = explode('|', $mv, 2);
        $i = array_search($mk, $shown, true);
        if ($i !== false) {
            $j = $dir === 'up' ? $i - 1 : $i + 1;
            if ($j >= 0 && $j < count($shown)) { [$shown[$i], $shown[$j]] = [$shown[$j], $shown[$i]]; }
        }
    }
    $s = ['order' => $shown];
    $choices = graph_choices($uid);
    foreach (['graph', 'graph2'] as $g) {
        $c = (string)($_POST[$g] ?? '');
        if (isset($choices[$c])) { $s[$g] = $c; }
    }
    today_save($uid, $s);
    flash($mv !== '' ? 'Moved.' : 'Saved. This is your Today page now.');
    redirect('today/edit' . ($mv !== '' ? '#w-' . explode('|', $mv)[0] : ''));
}

$u = row('SELECT * FROM users WHERE id = ?', [$uid]);
$st = today_settings($u);
$shown = today_keys($u);
$hidden = array_values(array_diff(array_keys($defs), $shown));
$choices = graph_choices($uid);
layout_header('Customise Today', 'today');
?>
<h1 class="pagetitle">Customise Today</h1>
<p class="muted small" style="margin-top:0">Pick which cards you see and move them up or down. The hero card and your daily chest always stay on top. <?= empty($u['today_layout']) ? 'You are using the standard page.' : 'You are using your own layout.' ?></p>

<form method="post" class="card todayedit"><?= csrf_field() ?>
<?php foreach (array_merge($shown, $hidden) as $idx => $k): $d = $defs[$k]; $isOn = in_array($k, $shown, true); ?>
  <div class="te-row<?= $isOn ? '' : ' off' ?>" id="w-<?= e($k) ?>">
    <input type="hidden" name="order[]" value="<?= e($k) ?>">
    <label class="te-main"><input type="checkbox" name="on[]" value="<?= e($k) ?>"<?= $isOn ? ' checked' : '' ?>>
      <span><b><?= e($d[0]) ?></b> <small class="muted"><?= e($d[3]) ?></small><br><small class="muted"><?= e($d[1]) ?></small></span></label>
    <?php if ($k === 'graph' || $k === 'graph2'): $cur = (string)($st[$k] ?? ($k === 'graph2' ? 'steps' : 'volume')); ?>
    <select name="<?= e($k) ?>" aria-label="What the graph shows"><?php foreach ($choices as $ck => $cl): ?><option value="<?= e($ck) ?>"<?= $ck === $cur ? ' selected' : '' ?>><?= e($cl) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
    <?php if ($isOn): ?><span class="te-mv"><button class="btn ghost small" name="move" value="<?= e($k) ?>|up" aria-label="Move up"<?= $idx === 0 ? ' disabled' : '' ?>>&uarr;</button><button class="btn ghost small" name="move" value="<?= e($k) ?>|down" aria-label="Move down"<?= $idx === count($shown) - 1 ? ' disabled' : '' ?>>&darr;</button></span><?php endif; ?>
  </div>
<?php endforeach; ?>
  <div class="btnrow" style="margin-top:12px"><button class="btn" type="submit">Save</button><a class="btn ghost" href="<?= e(url('today')) ?>">Back to Today</a></div>
</form>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="reset">
  <b>Start over</b><p class="muted small" style="margin:.3rem 0 .6rem">Puts the page back exactly as it is for everyone else.</p>
  <button class="btn ghost" type="submit">Reset to standard</button></form>
<?php layout_footer(); ?>
