<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {username, password} -> starts a session (data includes the CSRF token)
// Login attempt limit: 5 wrong passwords in a row lock the account for 15 minutes
// (app_user.failed_logins / locked_until). An admin saving the user on the Users page unlocks it.
const MAX_FAILED_LOGINS = 5;
const LOCK_MINUTES = 15;
require_method('POST');
$username = str_in('username', 50);
$password = str_in('password', 255);
try {
    $st = db()->prepare('SELECT user_id, username, password, role, instructor_name, failed_logins,
                                GREATEST(0, CEIL(TIMESTAMPDIFF(SECOND, NOW(), locked_until) / 60)) AS locked_minutes
                           FROM app_user WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();
} catch (PDOException $e) { json_err('Database connection failed: ' . db_error($e), 500); }

if ($u && (int)$u['locked_minutes'] > 0) {
    json_err(sprintf('Too many wrong passwords. This account is locked for %d more minute%s.',
                     $u['locked_minutes'], $u['locked_minutes'] == 1 ? '' : 's'), 429);
}
if (!$u || !password_verify($password, $u['password'])) {
    if ($u) {
        try {
            $fails = (int)$u['failed_logins'] + 1;
            if ($fails >= MAX_FAILED_LOGINS) {
                db()->prepare('UPDATE app_user SET failed_logins = 0, locked_until = NOW() + INTERVAL ? MINUTE WHERE user_id = ?')
                    ->execute([LOCK_MINUTES, $u['user_id']]);
                db()->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('app_user', 'LOCKED', ?)")
                    ->execute([sprintf('User %s locked for %d minutes after %d wrong passwords',
                                       $u['username'], LOCK_MINUTES, MAX_FAILED_LOGINS)]);
                json_err(sprintf('Too many wrong passwords. This account is locked for %d minutes.', LOCK_MINUTES), 429);
            }
            db()->prepare('UPDATE app_user SET failed_logins = ? WHERE user_id = ?')->execute([$fails, $u['user_id']]);
        } catch (PDOException $e) { json_err(db_error($e), 500); }
    }
    json_err('Wrong username or password', 401);
}
try {
    db()->prepare('UPDATE app_user SET failed_logins = 0, locked_until = NULL WHERE user_id = ?')->execute([$u['user_id']]);
} catch (PDOException $e) { json_err(db_error($e), 500); }
session_regenerate_id(true);
unset($u['password'], $u['failed_logins'], $u['locked_minutes']);
$_SESSION = ['user' => $u, 'last_seen' => time()];
json_ok($u + ['csrf' => csrf_token()], 'Welcome, ' . $u['instructor_name']);
