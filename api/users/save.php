<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {user_id?, username, password?, role, instructor_name} -> INSERT or UPDATE
require_method('POST');
$me = require_role('admin');
$id   = int_in('user_id', false);
$user = str_in('username', 50);
$pass = str_in('password', 255, !$id);
$role = str_in('role', 20);
$name = str_in('instructor_name', 100);
if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $user)) json_err('Username: 3-50 letters, numbers, _ or .');
if (!in_array($role, ['admin', 'instructor'], true)) json_err('Role must be admin or instructor');
if ($pass !== null && strlen($pass) < 6) json_err('Password must be at least 6 characters');
if ($id && $id === (int)$me['user_id'] && $role !== 'admin') json_err('You cannot remove your own admin role');
try {
    if ($id) {
        // saving a user also unlocks it (login attempt limit, api/auth/login.php)
        $sql = 'UPDATE app_user SET username=?, role=?, instructor_name=?, failed_logins=0, locked_until=NULL'
             . ($pass ? ', password=?' : '') . ' WHERE user_id=?';
        $args = [$user, $role, $name];
        if ($pass) $args[] = password_hash($pass, PASSWORD_BCRYPT);
        $args[] = $id;
        $st = db()->prepare($sql);
        $st->execute($args);
        if ($st->rowCount() === 0) json_err('User not found', 404);
        json_ok(['user_id' => $id], 'User updated');
    }
    $st = db()->prepare('INSERT INTO app_user (username, password, role, instructor_name) VALUES (?,?,?,?)');
    $st->execute([$user, password_hash($pass, PASSWORD_BCRYPT), $role, $name]);
    json_ok(['user_id' => (int)db()->lastInsertId()], 'User added');
} catch (PDOException $e) {
    json_err(str_contains($e->getMessage(), 'uq_user_username') ? 'That username is taken' : db_error($e));
}
