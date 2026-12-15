<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
game_ensure();
$cat = game_items();
$boosts = game_boosts();

if (is_post()) {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    $key = (string)($_POST['item'] ?? '');
    $w = game_wallet($uid);
    if ($do === 'buy' && isset($cat[$key]) && $cat[$key][5] > 0 && fa_locked_for($u, $key)) {
        flash(fa_supporter_only($key) ? 'That one is for supporters. See the Supporter page to find out how to become one.' : 'That one is for the team only.', 'err');
    } elseif ($do === 'buy' && isset($cat[$key]) && $cat[$key][5] > 0) {
        $cost = game_price_for($u, $key, $cat) < 0 ? 0 : (int)$cat[$key][5];
        $own = (int)val('SELECT COUNT(*) FROM game_items WHERE user_id = ? AND item = ?', [$uid, $key]);
        if ($own) {
            flash('You already own that.', 'err');
        } elseif ((int)$u['level'] < game_item_req($key)) {
            flash('You need level ' . game_item_req($key) . ' for that.', 'err');
        } elseif (($me = game_item_muscle_error($uid, $key)) !== null) {
            flash($me, 'err');
        } elseif ((int)$w['coins'] < $cost) {
            flash('Not enough coins yet. Keep training!', 'err');
        } else {
            if ($cost > 0) { game_coins_add($uid, -$cost, 'shop', $cat[$key][0]); }
            game_give_item($uid, $key, $cost > 0 ? 'shop' : (fa_supporter_only($key) && !is_staff($u) ? 'supporter' : 'staff'));
            flash('Bought ' . trim($cat[$key][1] . ' ' . $cat[$key][0]) . '.');
        }
    } elseif ($do === 'equip' && isset($cat[$key])) {
        if (fa_locked_for($u, $key)) {
            flash('That one is for supporters right now.', 'err');
        } elseif ((int)$u['level'] < game_item_req($key)) {
            flash('You need level ' . game_item_req($key) . ' to wear that.', 'err');
        } elseif (($me = game_item_muscle_error($uid, $key)) !== null) {
            flash($me, 'err');
        } elseif ((int)val('SELECT COUNT(*) FROM game_items WHERE user_id = ? AND item = ?', [$uid, $key])) {
            $slot = $cat[$key][2];
            $same = array_keys(array_filter($cat, fn($i) => $i[2] === $slot));
            q('UPDATE game_items SET equipped = 0 WHERE user_id = ? AND item IN (' . in_clause($same) . ')', array_merge([$uid], $same));
            q('UPDATE game_items SET equipped = 1 WHERE user_id = ? AND item = ?', [$uid, $key]);
            flash('Equipped ' . $cat[$key][0] . '.');
        }
    } elseif ($do === 'wear_tried') {
        // wardrobe: buy whatever is missing (and affordable, and allowed) from the tried-on list, then wear it all
        $bought = 0; $worn = 0; $skipped = [];
        foreach (array_slice(array_unique(array_filter(explode(',', (string)($_POST['keys'] ?? '')))), 0, 12) as $k) {
            if (!isset($cat[$k]) || fa_locked_for($u, $k)) { continue; }
            $has = (int)val('SELECT COUNT(*) FROM game_items WHERE user_id = ? AND item = ?', [$uid, $k]);
            if (!$has) {
                $w = game_wallet($uid);
                $cost = game_price_for($u, $k, $cat) < 0 ? 0 : (int)$cat[$k][5];
                if ($cat[$k][5] <= 0 || (int)$u['level'] < game_item_req($k) || game_item_muscle_error($uid, $k) !== null || (int)$w['coins'] < $cost) {
                    $skipped[] = $cat[$k][0];
                    continue;
                }
                if ($cost > 0) { game_coins_add($uid, -$cost, 'shop', $cat[$k][0]); }
                game_give_item($uid, $k, $cost > 0 ? 'shop' : (fa_supporter_only($k) && !is_staff($u) ? 'supporter' : 'staff'));
                $bought++;
            } elseif ((int)$u['level'] < game_item_req($k) || game_item_muscle_error($uid, $k) !== null) {
                $skipped[] = $cat[$k][0];
                continue;
            }
            $slot = $cat[$k][2];
            $same = array_keys(array_filter($cat, fn($i) => $i[2] === $slot));
            q('UPDATE game_items SET equipped = 0 WHERE user_id = ? AND item IN (' . in_clause($same) . ')', array_merge([$uid], $same));
            q('UPDATE game_items SET equipped = 1 WHERE user_id = ? AND item = ?', [$uid, $k]);
            $worn++;
        }
        flash(($worn ? 'Now wearing ' . $worn . ' item' . ($worn > 1 ? 's' : '') . ($bought ? ' (bought ' . $bought . ')' : '') . '.' : 'Nothing could be worn.')
            . ($skipped ? ' Not possible yet: ' . implode(', ', $skipped) . ' (coins, level or muscle level).' : ''), $worn ? 'ok' : 'err');
    } elseif ($do === 'sell' && isset($cat[$key])) {
        $r = row('SELECT got_at, source FROM game_items WHERE user_id = ? AND item = ?', [$uid, $key]);
        if ($r && $r['source'] === 'shop' && $cat[$key][5] > 0) {
            $v = game_sell_value($key, (string)$r['got_at']);
            q('DELETE FROM game_items WHERE user_id = ? AND item = ?', [$uid, $key]);
            game_coins_add($uid, $v, 'shop', 'Sold ' . $cat[$key][0]);
            flash('Sold ' . $cat[$key][0] . ' for ' . $v . ' coins.');
        } else {
            flash('Only items you bought can be sold.', 'err');
        }
    } elseif ($do === 'unequip' && isset($cat[$key])) {
        q('UPDATE game_items SET equipped = 0 WHERE user_id = ? AND item = ?', [$uid, $key]);
    } elseif ($do === 'best' && in_array($_POST['mode'] ?? '', ['dmg', 'coin', 'both'], true)) {
        $map = game_best_loadout($u, (string)$_POST['mode']);
        game_wear_keys($uid, array_values($map), $cat, false);
        [$bd, $bc] = game_slotmap_stats($map, $cat);
        flash('Best gear on: +' . $bd . '% damage, +' . $bc . '% coins.');
    } elseif ($do === 'lo_save' && ($n = (int)($_POST['n'] ?? 0)) >= 1 && $n <= 3) {
        game_loadout_ensure();
        $items = array_column(rows('SELECT item FROM game_items WHERE user_id = ? AND equipped = 1', [$uid]), 'item');
        $nm = clean_text((string)($_POST['name'] ?? ''), 24) ?: 'Loadout ' . $n;
        q('REPLACE INTO game_loadouts (user_id, n, name, items) VALUES (?,?,?,?)', [$uid, $n, $nm, implode(',', $items)]);
        flash('Saved what you are wearing as "' . $nm . '".');
    } elseif ($do === 'lo_wear' && ($n = (int)($_POST['n'] ?? 0)) >= 1 && $n <= 3) {
        game_loadout_ensure();
        $lo = row('SELECT name, items FROM game_loadouts WHERE user_id = ? AND n = ?', [$uid, $n]);
        if ($lo) {
            $keys = array_values(array_filter(explode(',', (string)$lo['items']), fn($k) => game_item_wearable($u, $k, $cat)
                && (int)val('SELECT COUNT(*) FROM game_items WHERE user_id = ? AND item = ?', [$uid, $k])));
            game_wear_keys($uid, $keys, $cat, true);
            flash('Now wearing "' . $lo['name'] . '".');
        }
    } elseif ($do === 'lo_del' && ($n = (int)($_POST['n'] ?? 0)) >= 1 && $n <= 3) {
        game_loadout_ensure();
        q('DELETE FROM game_loadouts WHERE user_id = ? AND n = ?', [$uid, $n]);
        flash('Loadout removed.');
    } elseif ($do === 'chest') {
        $got = game_chest_claim($uid);
        flash($got ? '🎁 Chest opened: +' . $got . ' coins!' : 'Today\'s chest is already opened.', $got ? 'ok' : 'err');
    } elseif ($do === 'advent') {
        $m = game_advent_open($uid);
        flash($m !== '' ? $m : 'That door is not available (already opened, or it is not December).', $m !== '' ? 'ok' : 'err');
    } elseif ($do === 'potauto') {
        potion_auto_save($uid, !empty($_POST['on']), (int)($_POST['min'] ?? 100), !empty($_POST['dmg']), !empty($_POST['coin']));
        if (!empty($_POST['ajax'])) { json_out(['ok' => true, 'msg' => 'Saved.']); }
        flash('Auto potion settings saved.');
        redirect('settings#potions');
    } elseif ($do === 'drink') {
        $m = game_potion_drink($uid, (int)($_POST['id'] ?? 0));
        if (!empty($_POST['ajax'])) {
            [$actTxt, $totHtml] = potion_state($uid);
            json_out(['ok' => $m !== '', 'msg' => $m !== '' ? $m : 'That potion is not in your bag.', 'act' => $actTxt, 'tot' => $totHtml]);
        }
        flash($m !== '' ? $m : 'That potion is not in your bag.', $m !== '' ? 'ok' : 'err');
    } elseif ($do === 'boost' && isset($boosts[$key]) && !empty($_POST['keep'])) {
        [$bn, $bi, $pct, $hrs, $price, $kind] = $boosts[$key];
        if ((int)$w['coins'] < $price) {
            flash('Not enough coins yet.', 'err');
        } elseif (count(game_potion_bag($uid)) >= 30) {
            flash('Your potion bag is full. Drink one first.', 'err');
        } else {
            game_coins_add($uid, -$price, 'shop', $bn);
            game_potion_store($uid, $kind === 'coin' ? 'coin' : 'dmg', $pct, $hrs, $bn, $bi, 'shop');
            flash($bi . ' ' . $bn . ' is in your potion bag.');
        }
    } elseif ($do === 'boost' && isset($boosts[$key])) {
        [$bn, $bi, $pct, $hrs, $price, $kind] = $boosts[$key];
        if (($kind === 'coin' ? game_coin_boost_active($w) : game_boost_active($w)) >= $pct) {
            flash('You already have a potion at least that strong running.', 'err');
        } elseif ((int)$w['coins'] < $price) {
            flash('Not enough coins yet.', 'err');
        } else {
            game_coins_add($uid, -$price, 'shop', $bn);
            $col = $kind === 'coin' ? 'coin_boost' : 'boost';
            q("UPDATE game_wallet SET {$col}_pct = ?, {$col}_until = ? WHERE user_id = ?", [$pct, date('Y-m-d H:i:s', time() + $hrs * 3600), $uid]);
            flash($bi . ' ' . $bn . ' active: +' . $pct . '% ' . ($kind === 'coin' ? 'coins' : 'damage') . ' for ' . ($hrs >= 48 ? intdiv($hrs, 24) . ' days' : $hrs . ' hours') . '.');
        }
    }
    $back = (string)($_POST['back'] ?? '');
    if ($back === 'wardrobe') {
        $bt = implode(',', array_filter(array_map(fn($k) => isset($cat[$k]) ? $k : '', explode(',', (string)($_POST['bt'] ?? '')))));
        redirect('wardrobe?s=' . preg_replace('/[^a-z_]/', '', (string)($_POST['bs'] ?? 'armor')) . ($bt !== '' ? '&t=' . $bt : '') . '#items');
    }
    redirect(in_array($back, ['feed', 'today', 'boss', 'shop', 'log', 'advent'], true) ? $back : 'shop');
}

$w = game_wallet($uid);
$ownedRows = rows('SELECT item, equipped, source, got_at FROM game_items WHERE user_id = ?', [$uid]);
$owned = array_column($ownedRows, 'equipped', 'item');
$ownedBy = array_column($ownedRows, null, 'item');
$gear = game_gear($uid);
$boostPct = game_boost_active($w);
$hist = rows('SELECT * FROM game_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 8', [$uid]);
$slots = ['weapon' => 'Weapons', 'helmet' => 'Helmets', 'armor' => 'Armor', 'gloves' => 'Gloves', 'boots' => 'Boots', 'charm' => 'Charms', 'wings' => 'Wings', 'aura' => 'Auras', 'relic' => 'Boss relics', 'namefx' => 'Name effects', 'frame' => 'Avatar frames', 'banner' => 'Profile banners'];
$coinBoost = game_coin_boost_active($w);

define('GAME_CSS', true);
layout_header('Shop', 'quests');
?>
<h1 class="pagetitle">🪙 Shop &amp; gear</h1>
<div class="card gwallet">
  <div><b><?= number_format((int)$w['coins']) ?></b><span>coins</span></div>
  <div><b>+<?= $gear['dmg'] + $boostPct ?>%</b><span>damage from gear<?= $boostPct ? ' &amp; potion' : '' ?></span></div>
  <div><b><?= number_format((int)$w['dmg_total']) ?></b><span>total damage</span></div>
  <div><b><?= (int)$w['kills'] ?></b><span>bosses helped down</span></div>
</div>
<?php
$jump = ['potions' => 'Potions', 'equipment' => 'Equipment'];
foreach (game_set_defs() as $sid => $sdef) { $jump['set-' . $sid] = $sdef['name']; }
$jump += ['namefx' => 'Name effects', 'frame' => 'Frames', 'banner' => 'Banners', 'poses' => 'Poses'];
echo jump_nav($jump);
?>
<div class="shopsearch"><input type="search" id="shopq" placeholder="Search items, e.g. helmet, titan, wings" autocomplete="off" aria-label="Search the shop"><small class="muted" id="shopqn"></small></div>
<p><a href="<?= e(url('wardrobe')) ?>">Wardrobe and fitting room</a> <span class="muted small">· try on anything, and buy look-only outfits with no stats</span></p>
<p class="muted">Coins come from your first two workouts each day, team quests and boss prizes. Gear is permanent. Level still matters most: a high level hits much harder than any item.</p>

<?php game_chest_card($uid); ?>
<div class="card" id="potions">
  <h3>Potions</h3>
  <?php if ($boostPct): ?><p class="ok">Active: +<?= $boostPct ?>% damage until <?= e(date('M j H:i', strtotime((string)$w['boost_until']))) ?>.</p><?php endif; ?>
  <div class="gshop">
  <?php if ($coinBoost): ?><p class="ok">Active: +<?= $coinBoost ?>% coins until <?= e(date('M j H:i', strtotime((string)$w['coin_boost_until']))) ?>.</p><?php endif; ?>
  <?php foreach ($boosts as $k => [$bn, $bi, $pct, $hrs, $price, $kind]): ?>
    <form method="post" class="gitem"><?= csrf_field() ?><input type="hidden" name="do" value="boost"><input type="hidden" name="item" value="<?= e($k) ?>">
      <span class="gi-ic"><?= e($bi) ?></span><b><?= e($bn) ?></b><small>+<?= $pct ?>% <?= $kind === 'coin' ? 'coins' : 'damage' ?> for <?= $hrs >= 48 ? intdiv($hrs, 24) . ' days' : $hrs . 'h' ?></small>
      <button class="btn small" type="submit" <?= (int)$w['coins'] < $price ? 'disabled' : '' ?>>🪙 <?= $price ?></button>
      <button class="btn small ghost" type="submit" name="keep" value="1" title="Buy it and keep it in your potion bag" <?= (int)$w['coins'] < $price ? 'disabled' : '' ?>>Keep</button></form>
  <?php endforeach; ?>
  </div>
</div>

<?php $bag = game_potion_bag($uid); if ($bag): ?>
<div class="card" id="bag">
  <h3>Your potion bag</h3>
  <p class="muted small" style="margin-top:0">Saved potions do nothing until you drink them. Drink one right before you train, so its hours count. <a href="<?= e(url('settings#potions')) ?>">Get a reminder when you start a workout</a>.</p>
  <div class="gshop">
  <?php foreach ($bag as $p): ?>
    <form method="post" class="gitem"><?= csrf_field() ?><input type="hidden" name="do" value="drink"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <span class="gi-ic"><?= e($p['icon']) ?></span><b><?= e($p['name']) ?></b><small><?= e(game_potion_text((string)$p['kind'], (int)$p['pct'], (int)$p['hours'])) ?></small>
      <button class="btn small" type="submit">Drink</button></form>
  <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php game_advent_card($uid, 'shop'); ?>
<?php
$cosSlots = ['namefx', 'frame', 'banner'];
$gearSlots = ['weapon' => 'Weapon', 'helmet' => 'Helmet', 'armor' => 'Armor', 'gloves' => 'Gloves', 'boots' => 'Boots', 'charm' => 'Charm', 'wings' => 'Wings', 'aura' => 'Aura'];
$wearing = $gear['by_slot'];
$setKeys = array_keys(game_set_items());

/** One item as a card with its button. */
$piece = function (string $k) use ($cat, $owned, $ownedBy, $wearing, $u, $w): void {
    [$n, $ic, $sl, $dm, $cn, $price, $fl] = $cat[$k];
    $has = isset($owned[$k]);
    $cur = $wearing[$sl] ?? null;
    $req = game_item_req($k);
    $locked = (int)$u['level'] < $req || game_item_muscle_error((int)$u['id'], $k) !== null;
    ?>
    <form method="post" class="gitem<?= $has && $owned[$k] ? ' on' : '' ?><?= $price === 0 ? ' rare' : '' ?>"><?= csrf_field() ?><input type="hidden" name="item" value="<?= e($k) ?>">
      <span class="gi-ic"><?= $ic === '' ? cosm_preview($k, $sl) : (in_array($sl, ['weapon', 'helmet', 'armor', 'gloves', 'boots', 'charm', 'wings', 'aura'], true) ? gear_icon($k, 52) : e($ic)) ?></span><b><?= e($n) ?></b>
      <small><?= $ic === '' ? e($fl) : '' ?><?= $dm ? '+' . $dm . '% damage' : '' ?><?= $dm && $cn ? ' · ' : '' ?><?= $cn ? '+' . $cn . '% coins' : '' ?><?= $req > 1 ? ' · level ' . $req : '' ?><?= game_item_muscle_text($k) !== '' ? ' · ' . e(game_item_muscle_text($k)) : '' ?></small>
      <?php if (!$has && $cur && $cur !== $k && $ic !== ''):
          $cd = $cat[$cur][3]; $cc = $cat[$cur][4]; $dd = $dm - $cd; $dc = $cn - $cc; ?>
        <small class="muted">If worn instead of <?= e($cat[$cur][0]) ?>: <?= ($dd >= 0 ? '+' : '') . $dd ?>% damage, <?= ($dc >= 0 ? '+' : '') . $dc ?>% coins</small>
      <?php endif; ?>
      <?php if ($has): ?>
        <?php if ($owned[$k]): ?><input type="hidden" name="do" value="unequip"><button class="btn ghost small" type="submit">Worn ✔</button>
        <?php else: ?><input type="hidden" name="do" value="equip"><button class="btn small" type="submit" <?= $locked ? 'disabled' : '' ?>><?= $cur ? 'Swap in' : 'Wear' ?></button><?php endif; ?>
        <?php if (($ownedBy[$k]['source'] ?? '') === 'shop' && $price > 0): $sv = (int)game_sell_value($k, (string)$ownedBy[$k]['got_at']); ?><button class="btn ghost small" type="submit" name="do" value="sell" data-confirm="Sell for <?= $sv ?> coins?">Sell <?= $sv ?></button><?php endif; ?>
      <?php else: ?><input type="hidden" name="do" value="buy"><button class="btn small" type="submit" <?= (int)$w['coins'] < $price || $locked ? 'disabled' : '' ?>>🪙 <?= $price ?></button><?php endif; ?>
    </form>
    <?php
};
?>
<?php
game_loadout_ensure();
$bestOpt = ['dmg' => 'Best for damage', 'coin' => 'Best for coins', 'both' => 'Best overall'];
$los = array_column(rows('SELECT n, name, items FROM game_loadouts WHERE user_id = ?', [$uid]), null, 'n');
?>
<div class="card" id="quickgear">
  <h3>Quick gear</h3>
  <p class="muted small" style="margin-top:0">Wearing now: <b>+<?= (int)$gear['dmg'] ?>% damage</b>, <b>+<?= (int)$gear['coin'] ?>% coins</b>. Gear never changes your points, only boss damage and coins.</p>
  <div class="qgrow">
  <?php foreach ($bestOpt as $mk => $ml): $bm = game_best_loadout($u, $mk); [$bd, $bc] = game_slotmap_stats($bm, $cat); ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="best"><input type="hidden" name="mode" value="<?= e($mk) ?>">
      <button class="btn small ghost" type="submit"><?= e($ml) ?></button><small class="muted">+<?= (int)$bd ?>% dmg · +<?= (int)$bc ?>% coins</small></form>
  <?php endforeach; ?>
  </div>
  <p class="muted small" style="margin:14px 0 4px">Saved loadouts (gear and looks)</p>
  <?php for ($n = 1; $n <= 3; $n++): $lo = $los[$n] ?? null; ?>
    <div class="qlo">
      <form method="post" class="qlo-form"><?= csrf_field() ?><input type="hidden" name="n" value="<?= $n ?>">
        <input type="text" name="name" maxlength="24" value="<?= e($lo['name'] ?? '') ?>" placeholder="Loadout <?= $n ?> name">
        <button class="btn small ghost" name="do" value="lo_save" type="submit"><?= $lo ? 'Overwrite' : 'Save current' ?></button>
        <?php if ($lo): ?><button class="btn small" name="do" value="lo_wear" type="submit">Wear</button>
        <button class="btn small ghost" name="do" value="lo_del" type="submit" aria-label="Delete loadout">Delete</button><?php endif; ?>
      </form>
    </div>
  <?php endfor; ?>
</div>
<div class="card" id="equipment">
  <h3>Equipment <small class="muted">· tap an item for details</small></h3>
  <div class="eqgrid">
    <?php foreach ($gearSlots as $sl => $label): $k = $wearing[$sl] ?? null; ?>
      <?php if ($k): ?>
      <button type="button" class="eqslot" data-info="eqi-<?= e($sl) ?>" title="Tap for details">
        <span class="eqic"><?= gear_icon($k, 44) ?></span>
        <small class="muted"><?= e($label) ?></small>
        <b><?= e($cat[$k][0]) ?></b>
      </button>
      <?php else: ?>
      <a class="eqslot empty" href="#<?= $sl === 'weapon' || $sl === 'helmet' || $sl === 'armor' || $sl === 'gloves' || $sl === 'boots' ? 'set-wan' : 'owned' ?>">
        <span class="eqic"></span>
        <small class="muted"><?= e($label) ?></small>
        <b>Empty</b>
      </a>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php foreach ($gearSlots as $sl => $label): $k = $wearing[$sl] ?? null; if (!$k) { continue; }
      [$n, $ic, $slx, $dm, $cn, $price, $fl] = $cat[$k];
      $src = (string)($ownedBy[$k]['source'] ?? '');
      $srcTxt = ['shop' => 'Bought in the shop', 'boss' => 'Boss drop', 'advent' => 'Advent calendar', 'chest' => 'Chest', 'achievement' => 'Achievement'][$src] ?? 'Earned';
      $setDef = null; $setN = 0;
      if (preg_match('/^set_([a-z]+)_[wahgb]$/', $k, $mm) && isset(game_set_defs()[$mm[1]])) {
          $setDef = game_set_defs()[$mm[1]];
          foreach (['w', 'a', 'h', 'g', 'b'] as $sf) { if (!empty($owned['set_' . $mm[1] . '_' . $sf])) { $setN++; } }
      } ?>
  <div class="eqinfo" id="eqi-<?= e($sl) ?>" hidden>
    <div class="eqi-head"><span class="eqic"><?= gear_icon($k, 64) ?></span><div><b><?= e($n) ?></b><br><small class="muted"><?= e($label) ?><?= $req = game_item_req($k) > 1 ? ' · level ' . game_item_req($k) : '' ?></small></div></div>
    <p class="small" style="margin:8px 0 0"><?= $dm ? '+' . $dm . '% damage' : '' ?><?= $dm && $cn ? ' · ' : '' ?><?= $cn ? '+' . $cn . '% coins' : '' ?><?= !$dm && !$cn ? 'Look only, no bonus.' : '' ?></p>
    <p class="muted small" style="margin:4px 0 0"><?= e($srcTxt) ?><?= $setDef ? '' : ($src === 'shop' ? '' : '') ?></p>
    <?php if ($setDef): ?><p class="small" style="margin:6px 0 0"><b><?= e($setDef['name']) ?> set</b> (<?= e($setDef['theme']) ?>), <?= $setN ?>/5 owned.<br><span class="muted">3 worn: <?= $setDef['b3'][0] || $setDef['b3'][1] ? ($setDef['b3'][0] ? '+' . $setDef['b3'][0] . '% damage ' : '') . ($setDef['b3'][1] ? '+' . $setDef['b3'][1] . '% coins' : '') : 'no bonus' ?> · all 5: <?= ($setDef['b5'][0] ? '+' . $setDef['b5'][0] . '% damage ' : '') . ($setDef['b5'][1] ? '+' . $setDef['b5'][1] . '% coins' : '') ?></span></p><?php endif; ?>
    <form method="post" class="eqi-act"><?= csrf_field() ?><input type="hidden" name="item" value="<?= e($k) ?>"><input type="hidden" name="do" value="unequip">
      <button class="btn small" type="submit">Take off</button>
      <a class="btn ghost small" href="<?= e(url('wardrobe')) ?>">Fitting room</a>
      <button class="btn ghost small" type="button" data-close>Close</button></form>
  </div>
  <?php endforeach; ?>
  <p style="margin-bottom:4px"><b>+<?= (int)$gear['dmg'] ?>% damage · +<?= (int)$gear['coin'] ?>% coins</b> <span class="muted small">from everything you wear</span></p>
  <?php foreach ($gear['set_bonus'] as $sb): ?><p class="small ok" style="margin:2px 0"><?= e($sb['set']) ?> set (<?= (int)$sb['n'] ?>/5 worn): <?= $sb['dmg'] ? '+' . (int)$sb['dmg'] . '% damage ' : '' ?><?= $sb['coin'] ? '+' . (int)$sb['coin'] . '% coins' : '' ?></p><?php endforeach; ?>
  <p class="muted small" style="margin-bottom:0">One item per slot, so items never stack. Matching set pieces give a bonus: 3 pieces a little, all 5 a lot.</p>
</div>

<?php foreach (game_set_defs() as $sid => $sdef):
    $cnt = 0; $wornN = 0;
    foreach ($sdef['pieces'] as $slot => $pp) { $kk = 'set_' . $sid . '_' . ['weapon' => 'w', 'helmet' => 'h', 'armor' => 'a', 'gloves' => 'g', 'boots' => 'b'][$slot]; if (isset($owned[$kk])) { $cnt++; } if (!empty($owned[$kk])) { $wornN++; } } ?>
<div class="card" id="set-<?= e($sid) ?>">
  <h3><?= e($sdef['name']) ?> set <small class="muted">· <?= e($sdef['theme']) ?> · <?= $cnt ?>/5 owned</small></h3>
  <p class="muted small" style="margin-top:0">3 pieces worn: <?= $sdef['b3'][0] || $sdef['b3'][1] ? ($sdef['b3'][0] ? '+' . $sdef['b3'][0] . '% damage ' : '') . ($sdef['b3'][1] ? '+' . $sdef['b3'][1] . '% coins' : '') : 'no bonus' ?> · all 5 worn: <?= ($sdef['b5'][0] ? '+' . $sdef['b5'][0] . '% damage ' : '') . ($sdef['b5'][1] ? '+' . $sdef['b5'][1] . '% coins' : '') ?></p>
  <div class="gshop">
    <?php foreach (['weapon' => 'w', 'armor' => 'a', 'helmet' => 'h', 'gloves' => 'g', 'boots' => 'b'] as $slot => $suf) { $piece('set_' . $sid . '_' . $suf); } ?>
  </div>
</div>
<?php endforeach; ?>

<?php
// Other gear you own: older items, boss drops and achievement items
$otherOwned = array_filter(array_keys($owned), fn($k) => isset($cat[$k]) && !in_array($cat[$k][2], $cosSlots, true) && !in_array($k, $setKeys, true) && strpos($k, 'look_') !== 0);
if ($otherOwned): ?>
<div class="card" id="owned">
  <h3>Other gear you own</h3>
  <div class="gshop"><?php foreach ($otherOwned as $k) { $piece($k); } ?></div>
</div>
<?php endif; ?>

<?php foreach ($cosSlots as $slot): $label = $slots[$slot]; ?>
<div class="card" id="<?= e($slot) ?>">
  <h3><?= e($label) ?></h3>
  <div class="gshop"><?php foreach ($cat as $k => $i2) { if ($i2[2] === $slot) { $piece($k); } } ?></div>
</div>
<?php endforeach; ?>
<?php
$pl = fito_look($uid); $pp = fito_poses(); $pown = rows('SELECT pose FROM user_poses WHERE user_id = ?', [$uid]);
?>
<div class="card" id="poses">
  <h3>Poses <small class="muted">· <?= count($pp) ?> poses from 50 coins</small></h3>
  <p class="muted small" style="margin-top:0">Flex, victory, sitting, funny ones. Your gear and look follow every pose, and you preview each one on your own character before you buy.</p>
  <div class="posestrip"><?php foreach (['flex', 'victory', 'dab', 'cool'] as $pk) { if (isset($pp[$pk])) { echo '<span>' . fito_dressed(['pose' => $pk] + $pl, 80) . '</span>'; } } ?></div>
  <a class="btn" href="<?= e(url('character#poses')) ?>">Browse poses</a>
</div>
<p class="muted small">Rare boss drops, relics and advent treasures show up here once you win them, and they cannot be bought.</p>

<?php if ($hist): ?>
<div class="card"><h4>Recent coins</h4>
  <?php foreach ($hist as $h): ?><div class="gb-row"><span class="grow small"><?= e($h['note'] ?: $h['kind']) ?></span><b class="<?= (int)$h['amount'] >= 0 ? 'ok' : '' ?>"><?= (int)$h['amount'] >= 0 ? '+' : '' ?><?= (int)$h['amount'] ?></b><span class="muted small"><?= e(rel_time((string)$h['created_at'])) ?></span></div><?php endforeach; ?>
</div>
<?php endif; ?>
<script src="<?= e(asset('keepscroll.js')) ?>" defer></script>
<script src="<?= e(asset('shopui.js')) ?>" defer></script>
<?php layout_footer(); ?>
