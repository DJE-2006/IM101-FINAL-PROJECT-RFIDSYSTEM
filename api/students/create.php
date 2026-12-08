<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {student_id, student_name, rfid_uid, schedule_ids[]} -> CALL txn_register_student
require_method('POST');
require_role('admin');
$id   = int_in('student_id');
$name = str_in('student_name', 100);
$uid  = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', str_in('rfid_uid', 50)));
if (strlen($uid) < 4) json_err('RFID UID must have at least 4 hex characters (0-9, A-F)');
$sched = input()['schedule_ids'] ?? [];
if (!is_array($sched)) json_err('schedule_ids must be a list');
try {
    $st = db()->prepare('CALL txn_register_student(?, ?, ?, ?::int[], NULL)');
    $st->execute([$id, $name, $uid, pg_int_array($sched)]);
    $result = $st->fetchColumn();
} catch (PDOException $e) { json_err(db_error($e), 500); }
if (str_starts_with($result, 'ROLLBACK')) json_err($result, 422, ['result' => $result]);
json_ok(['result' => $result], $result);
