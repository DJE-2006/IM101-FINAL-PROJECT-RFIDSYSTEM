<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {current_password, new_password} -> the logged-in user changes their own password.
// The current password must be right; the new one needs at least 8 characters and must differ.
require_method('POST');
$me = require_role('admin', 'instructor');
$current = str_in('current_password', 255);
$new     = str_in('new_password', 100);
if (mb_strlen($new) < 8) json_err('The new password needs at least 8 characters');
if ($new === $current) json_err('The new password must be different from the current one');
try {
    $st = db()->prepare('SELECT password FROM app_user WHERE user_id = ?');
    $st->execute([$me['user_id']]);
    $hash = $st->fetchColumn();
    if ($hash === false) json_err('Please log in', 401);
    if (!password_verify($current, $hash)) json_err('The current password is wrong', 422);
    db()->prepare('UPDATE app_user SET password = ? WHERE user_id = ?')
        ->execute([password_hash($new, PASSWORD_BCRYPT), $me['user_id']]);
    db()->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('app_user', 'PASSWORD_CHANGED', ?)")
        ->execute(['User ' . $me['username'] . ' changed their own password']);
} catch (PDOException $e) { json_err(db_error($e), 500); }
session_regenerate_id(true);
json_ok(null, 'Password changed');
