<?php
// Session-based login and role checks, idle timeout and CSRF token.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// Idle timeout: a staff session with no request for IDLE_TIMEOUT_MINUTES (config.php,
// default 30) is logged out, so a PC left open in the faculty room does not stay signed in.
// The kiosk keeps working: its taps use the kiosk token, not this login.
const IDLE_TIMEOUT_DEFAULT = 30;
if (isset($_SESSION['user'])) {
    $idle = (defined('IDLE_TIMEOUT_MINUTES') ? (int)IDLE_TIMEOUT_MINUTES : IDLE_TIMEOUT_DEFAULT) * 60;
    if ($idle > 0 && isset($_SESSION['last_seen']) && time() - (int)$_SESSION['last_seen'] > $idle) {
        $_SESSION = ['timed_out' => true];
        session_regenerate_id(true);
    } else {
        $_SESSION['last_seen'] = time();
    }
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

// CSRF token: random per login session. api.js sends it back in the X-CSRF-Token header on
// every POST, and require_role() refuses a POST without it. Another site (or another app on
// this PC) cannot read the token, so it cannot make a logged-in browser change data.
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        json_err('Security check failed (missing or old page token). Reload the page and try again.', 403,
                 ['action' => 'CSRF']);
    }
}

// For api/ endpoints: 401/403 JSON. Roles: 'admin', 'instructor'.
// Every POST that needs a login also needs the CSRF token.
function require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u) json_err(!empty($_SESSION['timed_out']) ? 'You were logged out after being idle. Please log in again.'
                                                     : 'Please log in', 401);
    if ($roles && !in_array($u['role'], $roles, true)) json_err('You do not have access to this', 403);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') csrf_check();
    return $u;
}

// Ownership: may this user act on this class session (and its attendance rows)?
// The rule lives in SQL (fn_can_manage_session); this only turns its answer into
// 404 (no such session) or 403 (someone else's class) for api/ endpoints.
// Needs db.php (every api/ endpoint loads it before this file).
function require_session_access(array $u, int $sessionId): void
{
    try {
        $st = db()->prepare('SELECT EXISTS (SELECT 1 FROM class_session WHERE session_id = ?) AS found,
                                    fn_can_manage_session(?, ?) AS allowed');
        $st->execute([$sessionId, (int)$u['user_id'], $sessionId]);
        $r = $st->fetch();
    } catch (PDOException $e) { json_err(db_error($e), 500); }
    $yes = fn($v) => in_array($v, [true, 't', 1, '1'], true);
    if (!$yes($r['found'])) json_err('Class session not found', 404);
    if (!$yes($r['allowed'])) json_err('This is not your class session', 403);
}

// Subject ownership: may this user edit this schedule and its class list?
// The rule lives in SQL (fn_can_manage_schedule: admins, or the instructor who
// handles the subject); this turns its answer into 404 or 403.
function require_schedule_access(array $u, int $scheduleId): void
{
    try {
        $st = db()->prepare('SELECT EXISTS (SELECT 1 FROM schedule WHERE schedule_id = ?) AS found,
                                    fn_can_manage_schedule(?, ?) AS allowed');
        $st->execute([$scheduleId, (int)$u['user_id'], $scheduleId]);
        $r = $st->fetch();
    } catch (PDOException $e) { json_err(db_error($e), 500); }
    $yes = fn($v) => in_array($v, [true, 't', 1, '1'], true);
    if (!$yes($r['found'])) json_err('Schedule not found', 404);
    if (!$yes($r['allowed'])) json_err('This subject is handled by another instructor', 403);
}

// For public/ pages: redirect to login instead of JSON.
function page_require_role(string ...$roles): array
{
    $u = current_user();
    $base = rtrim(str_replace(chr(92), '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/');
    if (!$u) { header("Location: $base/index.php"); exit; }
    if ($roles && !in_array($u['role'], $roles, true)) {
        header("Location: $base/" . ($u['role'] === 'admin' ? 'admin' : 'instructor') . '/dashboard.php');
        exit;
    }
    return $u;
}
