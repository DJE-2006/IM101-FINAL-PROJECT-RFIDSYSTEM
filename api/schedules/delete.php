<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {schedule_id} -> DELETE (RESTRICT: blocked if it has class sessions)
// Admins: any subject. Instructors: only subjects they handle (fn_can_manage_schedule).
require_method('POST');
$me = require_role('admin', 'instructor');
$id = int_in('schedule_id');
require_schedule_access($me, $id);
$pdo = db();
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT subject_name FROM schedule WHERE schedule_id = ? FOR UPDATE');
    $st->execute([$id]);
    $name = $st->fetchColumn();
    if ($name === false) { $pdo->rollBack(); json_err('Schedule not found', 404); }
    $pdo->prepare('DELETE FROM schedule WHERE schedule_id = ?')->execute([$id]);
    $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('schedule', 'DELETED', ?)")
        ->execute([mb_substr("Subject $id $name deleted by user {$me['user_id']}", 0, 255)]);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(str_contains($e->getMessage(), 'fk_session_schedule')
        ? 'This schedule already has class sessions, so it cannot be deleted (ON DELETE RESTRICT).'
        : db_error($e));
}
json_ok(null, 'Schedule deleted');
