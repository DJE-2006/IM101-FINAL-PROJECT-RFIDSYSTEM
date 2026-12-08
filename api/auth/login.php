<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {username, password} -> starts a session
require_method('POST');
$username = str_in('username', 50);
$password = str_in('password', 255);
try {
    $st = db()->prepare('SELECT user_id, username, password, role, instructor_name FROM app_user WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();
} catch (PDOException $e) { json_err('Database connection failed: ' . db_error($e), 500); }
if (!$u || !password_verify($password, $u['password'])) json_err('Wrong username or password', 401);
session_regenerate_id(true);
unset($u['password']);
$_SESSION['user'] = $u;
json_ok($u, 'Welcome, ' . $u['instructor_name']);
