<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {attendance_id, status, remarks?} -> instructor correction (fires trg_attendance_before_update)
// Excused = an excused absence or late arrival (left out of the attendance rate); remarks is an
// optional note such as "medical certificate" (sent empty = removed, left out = unchanged).
require_method('POST');
$me = require_role('admin', 'instructor');
$id = int_in('attendance_id');
$status = str_in('status', 20);
if (!in_array($status, ['Present', 'Late', 'Absent', 'Excused'], true)) json_err('Status must be Present, Late, Absent or Excused');
$setRemarks = array_key_exists('remarks', input());
$remarks = $setRemarks ? str_in('remarks', 255, false) : null;
// Only the owner of the row's session or an admin (fn_can_manage_session).
try {
    $st = db()->prepare('SELECT session_id FROM attendance WHERE attendance_id = ?');
    $st->execute([$id]);
    $sessionId = $st->fetchColumn();
} catch (PDOException $e) { json_err(db_error($e), 500); }
if ($sessionId === false) json_err('Attendance record not found', 404);
require_session_access($me, (int)$sessionId);
try {
    $st = $setRemarks
        ? db()->prepare('UPDATE attendance SET status = ?, remarks = ? WHERE attendance_id = ?')
        : db()->prepare('UPDATE attendance SET status = ? WHERE attendance_id = ?');
    $st->execute($setRemarks ? [$status, $remarks, $id] : [$status, $id]);
    db()->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('attendance','CORRECTED', ?)")
        ->execute([mb_substr("Attendance $id set to $status" . ($remarks !== null ? " ($remarks)" : '')
                             . ' by ' . $me['username'], 0, 255)]);
} catch (PDOException $e) { json_err(db_error($e), 422); }
json_ok(null, 'Attendance updated');
