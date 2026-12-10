<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/assign.php';
// POST {schedule_ids: [int, ...], instructor_id: int | null}   (admins only)
//   Hands the subjects to that instructor; null = "Not assigned". All or nothing:
//   a time clash or an unknown subject and nothing changes (see includes/assign.php).
//   instructor_id must be sent, so a missing value never unassigns by accident.
require_method('POST');
$me = require_role('admin');

$raw = input()['schedule_ids'] ?? null;
if (!is_array($raw) || !$raw) json_err('Pick at least one subject');
if (count($raw) > 500) json_err('At most 500 subjects at a time');
$ids = [];
foreach ($raw as $v) {
    if (!is_numeric($v) || (int)$v != $v || (int)$v <= 0) json_err('schedule_ids must be positive whole numbers');
    $ids[] = (int)$v;
}
if (!array_key_exists('instructor_id', input())) json_err('instructor_id is required (null = not assigned)');
$to = int_in('instructor_id', false);

$pdo = db();
try {
    if (!assign_instructor_ok($pdo, $to)) json_err('Choose an instructor account to handle these subjects');
    $r = assign_subjects($pdo, $ids, $to, (int)$me['user_id']);
    $name = null;
    if ($to !== null) {
        $st = $pdo->prepare('SELECT instructor_name FROM app_user WHERE user_id = ?');
        $st->execute([$to]);
        $name = $st->fetchColumn();
    }
    $n = count(array_unique($ids));
    $what = $n === 1 ? 'Subject' : "$n subjects";
    $msg = $r['changed'] === 0
        ? ($to === null ? "$what already not assigned" : "$what already handled by $name")
        : ($to === null ? "$what set to Not assigned" : "$what now handled by $name")
          . ($r['unchanged'] ? " ({$r['unchanged']} already were)" : '');
    json_ok($r, $msg);
} catch (AssignError $e) {
    json_err($e->getMessage(), $e->getCode());
} catch (PDOException $e) {
    json_err(db_error($e));
}
