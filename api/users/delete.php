<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {user_id} -> DELETE (RESTRICT: blocked if the instructor has class sessions)
require_method('POST');
$me = require_role('admin');
$id = int_in('user_id');
if ($id === (int)$me['user_id']) json_err('You cannot delete your own account');
try {
    $st = db()->prepare('DELETE FROM app_user WHERE user_id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) json_err('User not found', 404);
} catch (PDOException $e) {
    json_err(str_contains($e->getMessage(), 'fk_session_instructor')
        ? 'This instructor has class sessions, so the account cannot be deleted (ON DELETE RESTRICT).'
        : db_error($e));
}
json_ok(null, 'User deleted');
