<?php
declare(strict_types=1);

$u = require_login();
$uid = (int)$u['id'];
$q = clean_text((string)($_GET['q'] ?? ''), 40);
$ql = mb_strtolower($q);
$like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';

// Pages: name, link, words people might type
$pages = [
    ['Today', 'today', 'home start dashboard'], ['Log a workout', 'log', 'track workout train sets reps start'],
    ['Feed', 'feed', 'posts friends community'], ['Quests', 'quests', 'missions questline tasks'],
    ['Weekly boss', 'boss', 'fight damage hit'], ['Shop & gear', 'shop', 'buy coins items equipment potions weapons armor'],
    ['Wardrobe and fitting room', 'wardrobe', 'try on look outfit clothes'], ['Character', 'character', 'animal species poses build eyes avatar'],
    ['Poses', 'character#poses', 'flex victory sit funny dab'], ['Boosts', 'boosts', 'potion boost'],
    ['Challenges', 'challenges', 'compete'], ['Achievements', 'badges', 'badges medals'],
    ['Levels', 'levels', 'level xp progress'], ['Points & coins', 'history', 'ledger history coins points'],
    ['Routines', 'routines', 'program plan template'], ['Schedule', 'routines#schedule', 'calendar plan week'],
    ['Exercise library', 'exercises', 'exercises muscles'], ['Gyms', 'gyms', 'gym location'],
    ['Steps', 'steps', 'walk sync health connect'], ['Insights', 'insights', 'stats charts progress analysis'],
    ['Goals & events', 'goals', 'goal event target'], ['My lists', 'lists', 'saved favourites'],
    ['Members', 'members', 'people find users'], ['Groups', 'groups', 'community group'],
    ['Teams', 'teams', 'team squad'], ['Messages', 'messages', 'chat dm inbox'],
    ['Supporter', 'supporter', 'invite referral premium support'], ['Help us grow', 'support', 'invite share'],
    ['Settings', 'settings', 'account password email units notifications potion reminder'], ['How points work', 'points', 'scoring xp'],
    ['Send feedback', 'feedback', 'contact suggestion bug help'], ['Advent calendar', 'advent', 'christmas doors'],
];
$res = ['Pages' => [], 'Exercises' => [], 'Items' => [], 'Poses' => [], 'Members' => []];
if (mb_strlen($q) >= 2) {
    foreach ($pages as [$n, $l, $kw]) {
        if (mb_strpos(mb_strtolower($n . ' ' . $kw), $ql) !== false) { $res['Pages'][] = [$n, url($l), '']; }
    }
    foreach (rows('SELECT slug, name, muscle, equipment FROM exercises WHERE active = 1 AND (name LIKE ? OR muscle LIKE ?) ORDER BY name LIMIT 10', [$like, $like]) as $x) {
        $res['Exercises'][] = [$x['name'], url('exercises/' . $x['slug']), trim($x['muscle'] . ($x['equipment'] ? ' · ' . $x['equipment'] : ''))];
    }
    $n = 0;
    foreach (game_items() as $k => $i) {
        if (strpos($k, 'look_') === 0) { continue; }
        if (mb_strpos(mb_strtolower($i[0] . ' ' . ($i[6] ?? '')), $ql) !== false && $n++ < 12) {
            $res['Items'][] = [$i[0], url('shop?q=' . rawurlencode($q)), ucfirst((string)$i[2]) . ($i[5] > 0 ? ' · ' . $i[5] . ' coins' : ' · not for sale')];
        }
    }
    foreach (fito_poses() as $pk => $pp) {
        if (mb_strpos(mb_strtolower($pk . ' ' . $pp['name'] . ' ' . $pp['cat']), $ql) !== false) { $res['Poses'][] = [$pp['name'], url('character#poses'), $pp['cat'] . ' · ' . ($pp['price'] > 0 ? $pp['price'] . ' coins' : 'free')]; }
    }
    foreach (rows('SELECT username, display_name, level FROM users WHERE is_banned = 0 AND (username LIKE ? OR display_name LIKE ?) ORDER BY xp DESC LIMIT 8', [$like, $like]) as $m) {
        $res['Members'][] = [display_name($m) . ' (@' . $m['username'] . ')', url('u/' . $m['username']), 'Level ' . (int)$m['level']];
    }
}
$total = array_sum(array_map('count', $res));

layout_header('Search');
?>
<h1 class="pagetitle">Search</h1>
<form method="get" action="<?= e(url('search')) ?>" class="shopsearch">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Pages, exercises, items, poses, members" autocomplete="off" autofocus aria-label="Search">
</form>
<?php if ($q !== '' && mb_strlen($q) < 2): ?><p class="muted">Type at least two letters.</p>
<?php elseif ($q !== '' && !$total): ?><p class="muted">Nothing found for "<?= e($q) ?>". Try another word, or <a href="<?= e(url('feedback')) ?>">tell us what you were looking for</a>.</p>
<?php endif; ?>
<?php foreach ($res as $label => $list): if (!$list) { continue; } ?>
<div class="card">
  <h3><?= e($label) ?></h3>
  <?php foreach ($list as [$n, $l, $sub]): ?>
  <div class="gb-row" style="gap:10px;flex-wrap:wrap"><a class="grow" href="<?= e($l) ?>"><?= e($n) ?></a><span class="muted small"><?= e($sub) ?></span></div>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>
<?php layout_footer(); ?>
