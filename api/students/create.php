<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {student_id, student_name, rfid_uid?, schedule_ids[]} -> CALL txn_register_student
// rfid_uid may be empty: the student has no card yet and checks in with the ID barcode.
require_method('POST');
require_role('admin');
$id   = int_in('student_id');
$name = str_in('student_name', 100);
$uid  = rfid_uid_in($id);
$sched = input()['schedule_ids'] ?? [];
if (!is_array($sched)) json_err('schedule_ids must be a list');
try {
    $st = db()->prepare('CALL txn_register_student(?, ?, ?, ?::int[], NULL)');
    $st->execute([$id, $name, $uid, pg_int_array($sched)]);
    $result = $st->fetchColumn();
} catch (PDOException $e) { json_err(db_error($e), 500); }
if (str_starts_with($result, 'ROLLBACK')) json_err($result, 422, ['result' => $result]);
json_ok(['result' => $result], $result);
