<?php
declare(strict_types=1);
/* Front page: scroll story, AI showcase and feature index. Variables from home.php: $open, $landBoss. */
$bossEmoji = '👹';
if (!empty($landBoss)) {
    $rr = game_roster_by_key((string)$landBoss['boss_key']);
    $bossEmoji = $rr[2] ?? $bossEmoji;
}
?>
<link rel="stylesheet" href="<?= e(asset('story.css')) ?>">

<section class="story" id="story" aria-label="How it works">
  <div class="story-in">
    <div class="story-stage" aria-hidden="true">
      <div class="phone">
        <div class="scene on">
          <h4>Bench press</h4>
          <div class="mrow"><i>✓</i>60 kg × 8<small>+31</small></div>
          <div class="mrow"><i>✓</i>65 kg × 8<small>+34</small></div>
          <div class="mrow"><i>✓</i>70 kg × 6<small>+38 PR</small></div>
          <div class="mpts"><b data-to="103">0</b><span>points earned</span></div>
        </div>
        <div class="scene">
          <h4>Your level</h4>
          <div class="mlevel"><div class="big">Level 12</div><span class="pop">LEVEL UP</span></div>
          <div class="mbar"><b style="--w:100%"></b></div>
        </div>
        <div class="scene">
          <h4>Weekly boss</h4>
          <div class="boss"><?= e($bossEmoji) ?><span class="dmg a">-420</span><span class="dmg b">-615</span><span class="dmg c">-380</span></div>
          <div class="mbar"><b style="--w:38%"></b></div>
          <div class="mrow">Everyone's workouts hit it<small>38% left</small></div>
        </div>
        <div class="scene">
          <h4>Ask for a workout</h4>
          <div class="mtype">Push day, 45 minutes</div>
          <div class="opt"><b>Heavy and simple</b><span>5 exercises, low reps</span></div>
          <div class="opt"><b>More volume</b><span>6 exercises, 3 x 10</span></div>
          <div class="opt"><b>Short and efficient</b><span>4 exercises, 35 min</span></div>
        </div>
        <div class="scene">
          <h4>Muscle levels</h4>
          <?php foreach ([['Chest', 8, 72], ['Back', 6, 55], ['Shoulders', 5, 40], ['Arms', 7, 64], ['Core', 4, 30], ['Legs', 9, 85]] as [$mn, $ml, $mw]): ?>
          <div class="mus"><span><?= e($mn) ?></span><div class="mbar"><b style="--w:<?= $mw ?>%"></b></div><em><?= $ml ?></em></div>
          <?php endforeach; ?>
        </div>
        <div class="scene">
          <h4>Feed</h4>
          <div class="feedc"><b>New personal record</b><span>Back squat, 100 kg x 5</span><br><span class="pr">12 props</span></div>
          <div class="feedc"><b>Level 15 reached</b><span>Your friends can cheer you on</span></div>
          <div class="feedc"><b>Team boss defeated</b><span>Shared loot for everyone who hit it</span></div>
        </div>
      </div>
    </div>
    <ol class="story-steps">
      <li class="st on"><span class="st-k">01</span><h2 class="shine">Log a set in seconds</h2><p>Pick an exercise, nudge weight and reps, tick the set. Your last session is pre-filled and every set earns points.</p></li>
      <li class="st"><span class="st-k">02</span><h2 class="shine">Watch your level climb</h2><p>Points build your level from 1 to 100. Heavier lifts and personal records pay more.</p></li>
      <li class="st"><span class="st-k">03</span><h2 class="shine">Fight the weekly boss</h2><p>Every workout hits the boss. Take it down together for coins and rare gear.</p></li>
      <li class="st"><span class="st-k">04</span><h2 class="shine">Tell the AI what you feel like</h2><p>Say "push day" and get three workouts to choose from. Pick one and it opens, ready to log.</p></li>
      <li class="st"><span class="st-k">05</span><h2 class="shine">Every muscle levels up</h2><p>Train an area and it grows. Cover all six in a week for a damage bonus against the boss.</p></li>
      <li class="st"><span class="st-k">06</span><h2 class="shine">Train with people</h2><p>Follow friends, give props, join teams and groups, and take on challenges together.</p></li>
    </ol>
  </div>
</section>

<section class="aishow rv" aria-label="AI coach">
  <p class="ai-big" aria-hidden="true">AI</p>
  <h2>A coach in your pocket, free for everyone</h2>
  <p class="sub">Plans, notes and reviews written for your own training. Examples below.</p>
  <div class="aigrid">
    <div class="aic">
      <span class="tag">Workout ideas</span>
      <h3>"Push day, 45 minutes"</h3>
      <p>Three different workouts built from the exercise library, based on what you use.</p>
      <div class="ex"><b>Heavy and simple</b><br>Bench press 4 x 5<br>Overhead press 3 x 6<br>Incline dumbbell press 3 x 8<br>Triceps pushdown 3 x 10</div>
    </div>
    <div class="aic">
      <span class="tag">Coach note</span>
      <h3>After every workout</h3>
      <p>One or two honest sentences about the session you just logged.</p>
      <div class="ex">"New bench record. Your volume is up, so next week keep the weight and add a rep to each set."</div>
    </div>
    <div class="aic">
      <span class="tag">Weekly and monthly review</span>
      <h3>See the bigger picture</h3>
      <p>Your week and month in a few lines, with a tip when a lift stalls or an area falls behind.</p>
      <div class="ex">"Four workouts this week, up from three. Legs are behind the rest, so add two leg sets per week."</div>
    </div>
  </div>
  <p class="fine">Want to lose weight? The sister site <a href="https://snakediet.org" rel="noopener">snakediet.org</a> adds fasting and food tracking, and it connects to your account here.</p>
</section>

<section class="fidx rv" aria-label="Everything you can do">
  <h2 class="shine">Everything in one place</h2>
  <p class="sub">Free, no ads, and open source.</p>
  <div class="fgrid">
    <?php foreach ([
        ['Fast logger', 'Pre-filled sets, warm-ups, timers and notes.'],
        ['Points and levels', 'Level 1 to 100 from every set, run and walk.'],
        ['Muscle levels', 'Each muscle has its own level and gear.'],
        ['Quests', 'Daily and weekly goals with rewards.'],
        ['Weekly boss', 'The whole community hits it.'],
        ['Teams and raids', 'Join a team and take on harder bosses.'],
        ['Hero and wardrobe', 'Outfits, wings and auras to collect.'],
        ['Achievements', 'Hundreds of badges with progress bars.'],
        ['Community feed', 'Props, comments and follows.'],
        ['Groups and challenges', 'Compete or cheer each other on.'],
        ['Routines and plans', 'Save workouts and start them in one tap.'],
        ['AI workout ideas', 'Plans, notes and reviews.'],
        ['Steps and cardio', 'Walks, runs and rides count too.'],
        ['Workout photos', 'Add up to three photos to a workout.'],
        ['Insights', 'Records, volume and a muscle heat map.'],
        ['Android app and API', 'Health Connect steps and an open API.'],
    ] as [$ft, $fd]): ?>
    <div><b><?= e($ft) ?></b><span><?= e($fd) ?></span></div>
    <?php endforeach; ?>
  </div>
  <?php if ($open): ?><p class="center" style="margin-top:22px"><a class="btn big" href="<?= e(url('register')) ?>">Create a free account</a></p><?php endif; ?>
</section>
