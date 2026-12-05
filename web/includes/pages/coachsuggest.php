<?php
declare(strict_types=1);

/* Coach suggestion for one exercise (JSON), used by the logger when the coach is switched on. */

header('Cache-Control: private, no-store');
$u = me();
if (!$u) {
    json_out(['ok' => false], 401);
}
if (!coach_on($u)) {
    json_out(['ok' => false, 'off' => true]);
}
$res = coach_suggest($u, (int)$args[0], (float)($_GET['step'] ?? 0));
json_out($res ?: ['ok' => false]);
