<?php
declare(strict_types=1);

/**
 * Static poses for the dressed companion. A pose is a small description (arms, legs, head tilt, face, props); gear is placed from
 * the same description, so gloves, weapon, boots, armor and helmet follow the body in every pose.
 * Hand and elbow points are in the 240 x 300 drawing; the left shoulder is at 58,160 and the right at 182,160.
 * arm = [elbowX, elbowY, handX, handY, handStyle, onTop]   handStyle: fist | open | thumb | peace | point
 */

const FITO_POSE_SPLIT = '<g transform="translate(240 0) scale(-1 1)">';

function fito_poses(): array
{
    $idleL = [26, 190, 58, 228, 'fist', false];
    $idleR = [214, 190, 182, 228, 'fist', false];
    return [
        'idle'    => ['name' => 'Hands on hips', 'price' => 0,   'cat' => 'Gym'],
        'flex'    => ['name' => 'Double biceps', 'price' => 0,   'cat' => 'Gym', 'face' => 'idle', 'L' => [26, 174, 32, 108, 'fist', false], 'R' => [214, 174, 208, 108, 'fist', false]],
        'victory' => ['name' => 'Victory', 'price' => 50, 'cat' => 'Happy', 'face' => 'cheer', 'L' => [32, 132, 25, 80, 'fist', false], 'R' => [208, 132, 215, 80, 'fist', false]],
        'relaxed' => ['name' => 'Relaxed', 'price' => 50, 'cat' => 'Chill', 'face' => 'idle', 'head' => 3, 'L' => [36, 202, 38, 250, 'open', false], 'R' => [204, 202, 202, 250, 'open', false]],
        'wave'    => ['name' => 'Hello', 'price' => 50, 'cat' => 'Happy', 'face' => 'cheer', 'L' => [36, 202, 38, 250, 'open', false], 'R' => [214, 130, 226, 82, 'open', false]],
        'thumbs'  => ['name' => 'Thumbs up', 'price' => 50, 'cat' => 'Happy', 'face' => 'cheer', 'L' => $idleL, 'R' => [214, 178, 214, 136, 'thumb', false]],
        'peace'   => ['name' => 'Peace', 'price' => 50, 'cat' => 'Happy', 'face' => 'cheer', 'head' => -4, 'L' => $idleL, 'R' => [216, 138, 198, 92, 'peace', false]],
        'salute'  => ['name' => 'Salute', 'price' => 50, 'cat' => 'Gym', 'face' => 'idle', 'L' => $idleL, 'R' => [222, 130, 178, 66, 'open', true]],
        'tpose'   => ['name' => 'T-pose', 'price' => 50, 'cat' => 'Funny', 'face' => 'idle', 'L' => [22, 160, -2, 160, 'fist', false], 'R' => [218, 160, 242, 160, 'fist', false]],
        'guard'   => ['name' => 'Ready to fight', 'price' => 75, 'cat' => 'Gym', 'face' => 'idle', 'legs' => [7, -7], 'L' => [54, 204, 92, 152, 'fist', false], 'R' => [186, 204, 148, 152, 'fist', false]],
        'think'   => ['name' => 'Thinking', 'price' => 75, 'cat' => 'Funny', 'face' => 'idle', 'head' => -5, 'L' => [90, 214, 146, 196, 'fist', true], 'R' => [200, 208, 144, 150, 'fist', true]],
        'facepalm' => ['name' => 'Facepalm', 'price' => 75, 'cat' => 'Funny', 'face' => 'oops', 'head' => 6, 'L' => $idleL, 'R' => [204, 186, 144, 96, 'open', true]],
        'shrug'   => ['name' => 'No idea', 'price' => 75, 'cat' => 'Funny', 'face' => 'oops', 'L' => [28, 200, 8, 176, 'open', false], 'R' => [212, 200, 232, 176, 'open', false]],
        'model'   => ['name' => 'Model pose', 'price' => 100, 'cat' => 'Chill', 'face' => 'idle', 'head' => -7, 'tilt' => 4, 'legs' => [-4, 8], 'L' => [18, 122, 76, 84, 'fist', false], 'R' => $idleR],
        'disco'   => ['name' => 'Disco', 'price' => 100, 'cat' => 'Funny', 'face' => 'cheer', 'head' => 5, 'tilt' => -5, 'legs' => [8, -4], 'L' => $idleL, 'R' => [212, 118, 224, 58, 'point', false]],
        'dab'     => ['name' => 'Dab', 'price' => 100, 'cat' => 'Funny', 'face' => 'idle', 'head' => -22, 'L' => [96, 130, 104, 88, 'fist', true], 'R' => [212, 122, 236, 78, 'open', false]],
        'love'    => ['name' => 'Heart hands', 'price' => 100, 'cat' => 'Happy', 'face' => 'cheer', 'head' => 4, 'L' => [58, 210, 112, 184, 'open', false], 'R' => [182, 210, 128, 184, 'open', false], 'prop' => 'heart'],
        'sit'     => ['name' => 'Sitting', 'price' => 100, 'cat' => 'Chill', 'face' => 'idle', 'shift' => 18, 'legs' => [5, -5], 'L' => [34, 212, 70, 246, 'fist', false], 'R' => [206, 212, 170, 246, 'fist', false], 'prop' => 'bench'],
        'cool'    => ['name' => 'Too cool', 'price' => 100, 'cat' => 'Chill', 'face' => 'idle', 'head' => -4, 'tilt' => 3, 'legs' => [6, -3], 'L' => [20, 150, 52, 112, 'open', false], 'R' => [190, 206, 178, 248, 'open', false], 'prop' => 'shades'],
        'nap'     => ['name' => 'Nap', 'price' => 100, 'cat' => 'Chill', 'face' => 'idle', 'head' => 9, 'tilt' => -3, 'L' => [64, 212, 112, 196, 'fist', true], 'R' => [176, 212, 128, 196, 'fist', true], 'prop' => 'sleep'],
    ];
}

function fito_pose_def(string $key): ?array
{
    $all = fito_poses();
    if ($key === 'idle' || !isset($all[$key])) { return null; }
    $p = $all[$key];
    $p['key'] = $key;
    $p += ['head' => 0, 'tilt' => 0, 'shift' => 0, 'lie' => false, 'legs' => [0, 0], 'prop' => ''];
    return $p;
}

/** One arm: upper arm, forearm, a soft highlight and the hand. */
function fito_pose_arm(int $sx, int $sy, array $a): string
{
    [$ex, $ey, $hx, $hy, $style] = $a;
    $fur = 'url(#ftFur)'; $furL = 'url(#ftFurL)';
    $limb = 'stroke="' . $fur . '" stroke-linecap="round" fill="none"';
    $mx = ($sx + $ex) / 2; $my = ($sy + $ey) / 2;
    $ang = round(rad2deg(atan2($ey - $sy, $ex - $sx)));
    $s = '<path d="M' . $sx . ' ' . $sy . 'L' . $ex . ' ' . $ey . '" ' . $limb . ' stroke-width="34"/><path d="M' . $ex . ' ' . $ey . 'L' . $hx . ' ' . $hy . '" ' . $limb . ' stroke-width="28"/>'
        . '<ellipse cx="' . $mx . '" cy="' . $my . '" rx="16" ry="11" fill="#dfe3ec" opacity=".45" transform="rotate(' . $ang . ' ' . $mx . ' ' . $my . ')"/>';
    $len = max(1.0, sqrt(($hx - $ex) ** 2 + ($hy - $ey) ** 2));
    $ux = ($hx - $ex) / $len; $uy = ($hy - $ey) / $len;     // direction of the forearm
    $px = -$uy; $py = $ux;                                   // across it
    $st = 'stroke="#343a48" stroke-width="2.4" stroke-linecap="round" opacity=".6"';
    $at = static fn(float $f, float $n): string => round($hx + $ux * $f + $px * $n, 1) . ' ' . round($hy + $uy * $f + $py * $n, 1);
    switch ($style) {
        case 'open':
            $s .= '<circle cx="' . $hx . '" cy="' . $hy . '" r="17" fill="' . $furL . '"/>';
            foreach ([-12, -4, 4, 12] as $n) {
                $s .= '<path d="M' . $at(8, $n * .8) . 'L' . $at(26 - abs($n) * .4, $n * 1.5) . '" stroke="' . $furL . '" stroke-width="8" stroke-linecap="round"/>';
            }
            $s .= '<path d="M' . $at(0, -14) . 'L' . $at(14, -24) . '" stroke="' . $furL . '" stroke-width="8" stroke-linecap="round"/>';
            break;
        case 'thumb':
            $s .= '<circle cx="' . $hx . '" cy="' . $hy . '" r="17" fill="' . $furL . '"/><path d="M' . $at(4, -4) . 'L' . $at(38, -4) . '" stroke="#343a48" stroke-opacity=".35" stroke-width="15" stroke-linecap="round"/><path d="M' . $at(4, -4) . 'L' . $at(38, -4) . '" stroke="' . $furL . '" stroke-width="12" stroke-linecap="round"/>'
                . '<path d="M' . $at(-6, 4) . 'L' . $at(-8, 12) . 'M' . $at(2, 5) . 'L' . $at(0, 13) . '" ' . $st . '/>';
            break;
        case 'peace':
            $s .= '<circle cx="' . $hx . '" cy="' . $hy . '" r="16" fill="' . $furL . '"/>'
                . '<path d="M' . $at(6, -5) . 'L' . $at(34, -13) . '" stroke="' . $furL . '" stroke-width="8" stroke-linecap="round"/>'
                . '<path d="M' . $at(6, 5) . 'L' . $at(34, 13) . '" stroke="' . $furL . '" stroke-width="8" stroke-linecap="round"/>';
            break;
        case 'point':
            $s .= '<circle cx="' . $hx . '" cy="' . $hy . '" r="16" fill="' . $furL . '"/><path d="M' . $at(6, 0) . 'L' . $at(34, 0) . '" stroke="' . $furL . '" stroke-width="8" stroke-linecap="round"/>';
            break;
        default:
            $s .= '<circle cx="' . $hx . '" cy="' . $hy . '" r="18" fill="' . $furL . '"/><path d="M' . $at(-6, -8) . 'L' . $at(4, -8) . 'M' . $at(-8, 0) . 'L' . $at(4, 0) . 'M' . $at(-6, 8) . 'L' . $at(4, 8) . '" ' . $st . '/>';
    }
    return $s;
}

/** One leg (left side, drawn as in the standing pose). The right leg is the mirror image. */
function fito_pose_leg(): string
{
    return '<path d="M80 240L116 240L114 272L78 272Z" fill="url(#ftFur)"/>'
        . '<path d="M66 268Q94 256 118 268L120 285Q92 292 64 285Z" fill="#1d2233"/><path d="M64 280Q92 287 120 281L120 286Q92 293 64 286Z" fill="#e9ecf3"/>'
        . '<path d="M82 262L112 262" stroke="#fff" stroke-opacity=".6" stroke-width="3" stroke-linecap="round"/>';
}

function fito_pose_leg_t(array $P, string $side): string
{
    $deg = (float)($P['legs'][$side === 'L' ? 0 : 1] ?? 0);
    return $side === 'L' ? ($deg ? 'rotate(' . $deg . ' 98 240)' : '') : ($deg ? 'rotate(' . $deg . ' 142 240)' : '');
}

/** Rebuilds arms and legs (and shifts the upper body when sitting) on the standing drawing. Runs on the raw drawing, before the colours are set. */
function fito_pose_apply(string $svg, array $P): string
{
    // another face (cheer or oops) for this pose
    $face = $P['face'] ?? 'idle';
    if ($face !== 'idle') {
        $alt = fito_build($face, 100, '', false);
        $h = strpos($alt, '<g class="f-head">');
        if ($h !== false) {
            $svg = substr($svg, 0, (int)strpos($svg, '<g class="f-head">')) . substr($alt, $h);
        }
    }
    // legs: the same two legs, optionally turned a little
    $lg = '<g class="f-legs"><g' . (($t = fito_pose_leg_t($P, 'L')) ? ' transform="' . $t . '"' : '') . '>' . fito_pose_leg() . '</g>'
        . '<g' . (($t = fito_pose_leg_t($P, 'R')) ? ' transform="' . $t . '"' : '') . '><g transform="translate(240 0) scale(-1 1)">' . fito_pose_leg() . '</g></g></g>';
    $svg = preg_replace('#<g class="f-legs">.*?</g>#s', $lg, $svg, 1);
    // arms: those on top are drawn after the head
    $below = '';
    $top = '';
    foreach (['L' => 58, 'R' => 182] as $side => $sx) {
        $a = $P[$side];
        $g = '<g class="f-arm' . $side . '">' . fito_pose_arm($sx, 160, $a) . '</g>';
        if (!empty($a[5])) { $top .= $g; } else { $below .= $g; }
    }
    $prop = (string)($P['prop'] ?? '');
    if ($prop === 'heart') {
        $top .= '<g class="f-prop"><path d="M120 190C86 168 100 138 120 156C140 138 154 168 120 190Z" fill="#ff5a8a" stroke="#b02a5e" stroke-width="2.4"/><path d="M106 152Q110 146 116 150" stroke="#fff" stroke-opacity=".7" stroke-width="3" fill="none" stroke-linecap="round"/></g>';
    }
    $svg = preg_replace('#<g class="f-armL">.*?(?=<g class="f-head">)#s', $below, $svg, 1);
    $svg = preg_replace('#(<g class="f-head">.*)</svg>$#s', '$1' . $top . '</svg>', $svg, 1);
    // sitting: the upper body moves down onto a bench
    if ($P['shift']) {
        $svg = preg_replace('#(</g>)(<path d="M70 218L170 218)#', '$1<!--SH--><g class="f-shift" transform="translate(0 ' . (int)$P['shift'] . ')">$2', $svg, 1);
        $svg = preg_replace('#</svg>$#', '</g></svg>', $svg, 1);
    }
    return $svg;
}

/** After the gear is on: head tilt, body tilt, props and the lying poses. */
function fito_pose_finish(string $svg, array $P): string
{
    if ($P['head']) {
        $svg = str_replace('<g class="f-head">', '<g class="f-head" transform="rotate(' . (float)$P['head'] . ' 120 150)">', $svg);
    }
    $prop = (string)$P['prop'];
    $back = '';
    if ($prop === 'bench') {
        $back = '<rect x="26" y="248" width="188" height="16" rx="6" fill="#2b3142"/><rect x="26" y="248" width="188" height="5" rx="2.5" fill="#46506a"/><rect x="36" y="262" width="12" height="28" rx="3" fill="#1d2233"/><rect x="192" y="262" width="12" height="28" rx="3" fill="#1d2233"/>';
        $svg = preg_replace('#(<g class="f-legs">)#', $back . '$1', $svg, 1);
    }
    if ($prop === 'shades' || $prop === 'sleep') {
        $face = $prop === 'shades'
            ? '<path d="M70 86H170L166 100Q150 114 132 100H108Q90 114 74 100Z" fill="#10131d"/><path d="M80 90L96 90M144 90L160 90" stroke="#fff" stroke-opacity=".55" stroke-width="3" stroke-linecap="round"/>'
            : '<ellipse cx="94" cy="94" rx="18" ry="9" fill="url(#ftFur)"/><ellipse cx="146" cy="94" rx="18" ry="9" fill="url(#ftFur)"/><path d="M78 94Q94 104 110 94M130 94Q146 104 162 94" stroke="#10131d" stroke-width="3.4" stroke-linecap="round" fill="none"/>';
        $svg = preg_replace('#(<path d="M92 68L100 88")#', $face . '$1', $svg, 1);
    }
    if ($P['lie']) {
        $towel = '<rect x="-40" y="196" width="320" height="84" rx="10" fill="#e4572e"/><path d="M-40 214H280M-40 238H280M-40 262H280" stroke="#fff" stroke-opacity=".8" stroke-width="10"/>';
        $extra = $prop === 'sleep'
            ? '<text x="196" y="52" font-family="Georgia,serif" font-weight="bold" font-size="30" fill="#bfe4ff">Z</text><text x="220" y="30" font-family="Georgia,serif" font-weight="bold" font-size="22" fill="#bfe4ff">z</text>'
            : '<circle cx="262" cy="42" r="22" fill="#ffd54a"/><path d="M262 6V-4M262 78V88M226 42H216M298 42H308M236 16L229 9M288 68L295 75M236 68L229 75M288 16L295 9" stroke="#ffd54a" stroke-width="4" stroke-linecap="round"/>';
        $svg = preg_replace('#<ellipse class="f-shadow"[^>]*/>#', '', $svg);
        $svg = preg_replace('#(<svg[^>]*>)(.*)</svg>$#s', '$1' . $towel . '<g transform="translate(-6 -2) rotate(-90 120 150)">$2</g>' . $extra . '</svg>', $svg, 1);
        $hh = preg_match('#<svg[^>]* height="(\d+)"#', $svg, $m) ? (int)round((int)$m[1] * 0.8) : 180;
        $svg = preg_replace('#width="\d+" height="\d+" viewBox="[^"]*"#', 'width="' . (int)round($hh * 1.36) . '" height="' . $hh . '" viewBox="-40 28 340 250"', $svg, 1);
    } elseif ($P['tilt'] || $prop === 'sleep') {
        $zz = $prop === 'sleep' ? '<text x="178" y="44" font-family="Georgia,serif" font-weight="bold" font-size="30" fill="#bfe4ff">Z</text><text x="204" y="22" font-family="Georgia,serif" font-weight="bold" font-size="22" fill="#bfe4ff">z</text>' : '';
        $svg = preg_replace('#(<svg[^>]*>)(.*)</svg>$#s', '$1<g transform="rotate(' . (float)$P['tilt'] . ' 120 285)">$2</g>' . $zz . '</svg>', $svg, 1);
    }
    // room for raised hands, weapons and wide arms
    $svg = preg_replace_callback('#<svg([^>]*?) width="(\d+)" height="(\d+)" viewBox="0 0 240 300"#', function ($m) {
        $h = (int)$m[3];
        return '<svg' . $m[1] . ' width="' . (int)round($h * 300 / 356) . '" height="' . $h . '" viewBox="-30 -56 300 356"';
    }, $svg, 1);
    return $svg;
}


/* ================= Owning and choosing poses ================= */

function fito_poses_ensure(): void
{
    static $done = false;
    if ($done || setting('fito_poses_ok1') === '1') { $done = true; return; }
    $done = true;
    try {
        q("CREATE TABLE IF NOT EXISTS user_poses (
            user_id INT UNSIGNED NOT NULL, pose VARCHAR(12) NOT NULL, got_at DATETIME NOT NULL, PRIMARY KEY (user_id, pose),
            CONSTRAINT fk_upose_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!row("SHOW COLUMNS FROM char_look LIKE 'pose'")) {
            q("ALTER TABLE char_look ADD COLUMN pose VARCHAR(12) NOT NULL DEFAULT 'idle'");
        }
        set_setting('fito_poses_ok1', '1');
    } catch (Throwable $e) {
        error_log('fito_poses_ensure: ' . $e->getMessage());
        $done = false;
    }
}

/** Free poses, or ones the member has bought. */
function fito_pose_usable(int $uid, string $pose): bool
{
    $all = fito_poses();
    if (!isset($all[$pose])) { return false; }
    if ((int)$all[$pose]['price'] === 0) { return true; }
    static $own = [];
    if (!isset($own[$uid])) {
        $own[$uid] = array_column(rows('SELECT pose FROM user_poses WHERE user_id = ?', [$uid]), 'pose');
    }
    return in_array($pose, $own[$uid], true);
}

/** Buys a pose with coins. Returns an error text, or '' when it worked. */
function fito_pose_buy(int $uid, string $pose): string
{
    fito_poses_ensure();
    $all = fito_poses();
    if (!isset($all[$pose])) { return 'Unknown pose.'; }
    $price = (int)$all[$pose]['price'];
    if ($price === 0 || fito_pose_usable($uid, $pose)) { return 'You already have this pose.'; }
    $w = game_wallet($uid);
    if ((int)$w['coins'] < $price) { return 'You need ' . $price . ' coins for this pose.'; }
    $n = q('INSERT IGNORE INTO user_poses (user_id, pose, got_at) VALUES (?,?,?)', [$uid, $pose, now()])->rowCount();
    if ($n < 1) { return 'You already have this pose.'; }
    game_coins_add($uid, -$price, 'shop', 'Pose: ' . $all[$pose]['name']);
    return '';
}
