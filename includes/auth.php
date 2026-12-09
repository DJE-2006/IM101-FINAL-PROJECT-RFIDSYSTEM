<?php
// Session-based login and role checks.
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

// For api/ endpoints: 401/403 JSON. Roles: 'admin', 'instructor'.
function require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u) json_err('Please log in', 401);
    if ($roles && !in_array($u['role'], $roles, true)) json_err('You do not have access to this', 403);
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
