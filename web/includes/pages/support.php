<?php
declare(strict_types=1);

/* Public page: how inviting works, what supporters get, how to help and what is planned. */
$u = me();
$mult = (string)(ai_conf()['sup_mult'] ?? 3);
layout_header('Help us grow', '', ['index' => true, 'path' => 'support', 'desc' => 'Invite friends, get supporter perks, help build the community. How it works and what is planned.']);
?>
<div class="narrowcol supbox">
<h1>Help us grow</h1>
<div class="card prose">
  <p style="margin-top:0"><?= e(site_name()) ?> is free, open source and has no ads. The founder runs it alone, and the best help right now is simple: bring more people who like to train.</p>

  <h3>Invite a friend, you both get supporter perks</h3>
  <ul>
    <li><b>You</b> get <?= REF_SIGNUP_DAYS ?> supporter days when a friend joins through your link and confirms their email.</li>
    <li><b>Your friend</b> gets <?= REF_JOIN_DAYS ?> supporter days and <?= REF_JOIN_COINS ?> coins as a welcome.</li>
    <li><b>Keep it going.</b> Stay active and you keep earning days: use the tracker, log your lifting, cardio or any workout. Friends you invited who stay active keep extending your days. If you joined through a friend's link, staying active earns you <?= REF_JOIN_EXTEND ?> more days each week, up to <?= REF_JOIN_MAX ?> days in total.</li>
    <li>Right now this is the only way to become a supporter.</li>
  </ul>

  <h3>What a supporter gets</h3>
  <ul>
    <li>A small heart next to your name</li>
    <li>A monthly package: 500 coins and a 7-day Fortune Tonic</li>
    <li>Supporter outfits, wings, auras and charms to wear while you are a supporter</li>
    <li><?= e($mult) ?> times the AI help allowance</li>
  </ul>
  <div class="cta" style="margin:1rem 0">
    <?php if ($u): ?><a class="btn" href="<?= e(url('supporter')) ?>">Get my invite link</a>
    <?php else: ?><a class="btn" href="<?= e(url('register')) ?>">Create a free account</a><a class="btn ghost" href="<?= e(url('login')) ?>">Log in</a><?php endif; ?>
  </div>

  <h3>Join the team</h3>
  <p>Want to do more than invite? We need people who can spread the word about the site, think about what would make it better, and say what most members would like. Team members get better perks than regular supporters. Tell the founder you want to help, either through the <a href="<?= e(url('feedback')) ?>">feedback form</a> or with a post on the site.</p>

  <h3>Where we are going</h3>
  <ul>
    <li><b>Android on Google Play.</b> We want to publish the Android app on Google Play, but Google asks for 12 active testers first. The more active members we have, the sooner it happens.</li>
    <li><b>Your ideas.</b> We can build almost anything that fits a friendly, gamified community. Post a suggestion and the founder reads it and decides if it fits. Every idea is welcome.</li>
    <li><b>Running costs.</b> Hosting and the AI helper are paid for privately. If the community grows and the bills grow with it, we may add an optional, low-priced supporter subscription. It would mostly be cosmetic, with a few extra coins and a bigger AI allowance. It would never be pay to win.</li>
    <li><b>What will not change.</b> The site stays free to use and open source, and nothing important is locked behind a paywall.</li>
  </ul>
  <p class="muted small">Questions or ideas? Use the <a href="<?= e(url('feedback')) ?>">feedback form</a>. Our <a href="<?= e(url('about')) ?>">About page</a> tells more about the project.</p>
</div>
</div>
<?php layout_footer(''); ?>
