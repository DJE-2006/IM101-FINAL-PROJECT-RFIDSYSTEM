<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {schedule_id} -> DELETE (RESTRICT: blocked if it has class sessions)
require_method('POST');
require_role('admin');
$id = int_in('schedule_id');
try {
    $st = db()->prepare('DELETE FROM schedule WHERE schedule_id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) json_err('Schedule not found', 404);
} catch (PDOException $e) {
    json_err(str_contains($e->getMessage(), 'fk_session_schedule')
        ? 'This schedule already has class sessions, so it cannot be deleted (ON DELETE RESTRICT).'
        : db_error($e));
}
json_ok(null, 'Schedule deleted');
