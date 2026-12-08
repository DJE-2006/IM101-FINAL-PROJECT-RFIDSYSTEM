<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {attendance_id, status} -> instructor correction (fires trg_attendance_before_update)
require_method('POST');
$me = require_role('admin', 'instructor');
$id = int_in('attendance_id');
$status = str_in('status', 20);
if (!in_array($status, ['Present', 'Late', 'Absent'], true)) json_err('Status must be Present, Late or Absent');
// Only the owner of the row's session or an admin (fn_can_manage_session).
try {
    $st = db()->prepare('SELECT session_id FROM attendance WHERE attendance_id = ?');
    $st->execute([$id]);
    $sessionId = $st->fetchColumn();
} catch (PDOException $e) { json_err(db_error($e), 500); }
if ($sessionId === false) json_err('Attendance record not found', 404);
require_session_access($me, (int)$sessionId);
try {
    $st = db()->prepare('UPDATE attendance SET status = ? WHERE attendance_id = ?');
    $st->execute([$status, $id]);
    if ($st->rowCount() === 0) json_err('Attendance record not found', 404);
    db()->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('attendance','CORRECTED', ?)")
        ->execute(["Attendance $id set to $status by " . $me['username']]);
} catch (PDOException $e) { json_err(db_error($e), 422); }
json_ok(null, 'Attendance updated');
