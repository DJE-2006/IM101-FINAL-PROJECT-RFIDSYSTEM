<?php
// Ownership tests: fn_can_manage_session, txn_close_session and the api/ endpoints
// that use require_session_access. Runs against the database in includes/config.php.
//
// Run (from the project folder, with start.bat's server running for the HTTP part):
//   php -d extension=pdo_pgsql tests/ownership_test.php
// Options (environment variables):
//   BASE_URL       default http://localhost:8000
//   ADMIN_PASS     default admin123       (seed password)
//   INSTR_PASS     default instructor123  (seed password)
//
// Changes no data: it only tries forbidden actions and checks they were refused.
// Exit code 0 = all passed, 1 = a test failed.

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // php -S serves this folder too

require_once __DIR__ . '/../includes/db.php';

$BASE  = rtrim(getenv('BASE_URL') ?: 'http://localhost:8000', '/');
$PASS  = ['admin' => getenv('ADMIN_PASS') ?: 'admin123', 'instructor' => getenv('INSTR_PASS') ?: 'instructor123'];
$stats = ['pass' => 0, 'fail' => 0, 'skip' => 0];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $stats;
    $stats[$ok ? 'pass' : 'fail']++;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok || $detail === '' ? '' : "  ($detail)") . PHP_EOL;
}

function skip(string $name, string $why): void
{
    global $stats;
    $stats['skip']++;
    echo "  SKIP $name  ($why)" . PHP_EOL;
}

function q(string $sql, array $args = []): array
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function one(string $sql, array $args = [])
{
    $rows = q($sql, $args);
    return $rows ? reset($rows[0]) : null;
}

function truthy($v): bool { return in_array($v, [true, 't', 1, '1'], true); }

function can(int $userId, int $sessionId): bool
{
    return truthy(one('SELECT fn_can_manage_session(?, ?)', [$userId, $sessionId]));
}

// ---------------------------------------------------------------- fixtures
// Picked from the live data so the tests survive reseeding.
try {
    db();
} catch (PDOException $e) {
    fwrite(STDERR, 'Cannot connect to the database: ' . db_error($e) . PHP_EOL);
    exit(1);
}

// A session with attendance rows whose owner is an instructor.
$fx = q("SELECT cs.session_id, cs.instructor_id, u.username
           FROM class_session cs JOIN app_user u ON u.user_id = cs.instructor_id
          WHERE u.role = 'instructor'
            AND EXISTS (SELECT 1 FROM attendance a WHERE a.session_id = cs.session_id)
          ORDER BY cs.session_id LIMIT 1");
if (!$fx) { fwrite(STDERR, "No class session with attendance owned by an instructor: nothing to test.\n"); exit(1); }
$S     = (int)$fx[0]['session_id'];
$owner = ['id' => (int)$fx[0]['instructor_id'], 'username' => $fx[0]['username']];

// ...and an instructor with no claim on it: did not start it and does not handle its subject.
$other = q("SELECT user_id, username FROM app_user
             WHERE role = 'instructor' AND user_id <> ?
               AND user_id IS DISTINCT FROM (SELECT sch.instructor_id FROM class_session cs
                                               JOIN schedule sch ON sch.schedule_id = cs.schedule_id
                                              WHERE cs.session_id = ?)
             ORDER BY user_id LIMIT 1", [$owner['id'], $S]);
$admin = q("SELECT user_id, username FROM app_user WHERE role = 'admin' ORDER BY user_id LIMIT 1");
if (!$other || !$admin) { fwrite(STDERR, "Need a second instructor and an admin account.\n"); exit(1); }
$other = ['id' => (int)$other[0]['user_id'], 'username' => $other[0]['username']];
$admin = ['id' => (int)$admin[0]['user_id'], 'username' => $admin[0]['username']];

$noSession = (int)one('SELECT COALESCE(MAX(session_id), 0) + 100000 FROM class_session');
$noUser    = (int)one('SELECT COALESCE(MAX(user_id), 0) + 100000 FROM app_user');
$noRow     = (int)one('SELECT COALESCE(MAX(attendance_id), 0) + 100000 FROM attendance');
$row       = q('SELECT attendance_id, status FROM attendance WHERE session_id = ? ORDER BY attendance_id LIMIT 1', [$S])[0];

echo "Fixtures: session $S owned by {$owner['username']}, other instructor {$other['username']}, admin {$admin['username']}\n";

// ---------------------------------------------------------------- 1. the SQL rule
echo "\nfn_can_manage_session\n";
check('owner can manage own session', can($owner['id'], $S));
check('admin can manage any session', can($admin['id'], $S));
check('other instructor cannot', !can($other['id'], $S));
check('unknown session is refused', !can($owner['id'], $noSession));
check('unknown user is refused', !can($noUser, $S));
check('admin cannot manage an unknown session', !can($admin['id'], $noSession));

$mismatch = (int)one("SELECT COUNT(*) FROM app_user u CROSS JOIN class_session cs
                         JOIN schedule sch ON sch.schedule_id = cs.schedule_id
                       WHERE fn_can_manage_session(u.user_id, cs.session_id)
                             <> (u.role = 'admin' OR cs.instructor_id = u.user_id
                                 OR (u.role = 'instructor' AND sch.instructor_id = u.user_id))");
check('matches "admin, starter or current subject instructor" for every user x session', $mismatch === 0, "$mismatch mismatches");

// ---------------------------------------------------------------- 2. txn_close_session
echo "\ntxn_close_session\n";
$open = q("SELECT cs.session_id, cs.instructor_id FROM class_session cs
            JOIN app_user u ON u.user_id = cs.instructor_id
           WHERE cs.status = 'open' AND u.role = 'instructor' ORDER BY cs.session_id LIMIT 1");
if (!$open) {
    skip('non-owner cannot close an open session', 'no open session in the data');
} else {
    $openId = (int)$open[0]['session_id'];
    $intruder = (int)one("SELECT user_id FROM app_user WHERE role = 'instructor' AND user_id <> ? ORDER BY user_id LIMIT 1",
                         [(int)$open[0]['instructor_id']]);
    if (can($intruder, $openId)) { // guard: never let the test close a real session
        skip('non-owner cannot close an open session', 'picked user turned out to be allowed');
    } else {
        $result = (string)one('CALL txn_close_session(?, ?, NULL)', [$openId, $intruder]);
        check('non-owner gets ROLLBACK', str_starts_with($result, 'ROLLBACK'), $result);
        check('ROLLBACK names the ownership rule', str_contains($result, 'assigned instructor or an admin'), $result);
        check('session is still open', one('SELECT status FROM class_session WHERE session_id = ?', [$openId]) === 'open');
    }
}
$result = (string)one('CALL txn_close_session(?, ?, NULL)', [$noSession, $admin['id']]);
check('unknown session gets ROLLBACK', str_starts_with($result, 'ROLLBACK'), $result);

// ---------------------------------------------------------------- 3. the api/ endpoints
echo "\nHTTP endpoints ($BASE)\n";

// Minimal HTTP client with a per-user cookie jar; no curl extension needed.
function http(string $method, string $path, array $data = [], ?string $cookie = null): array
{
    global $BASE;
    $url = $BASE . $path;
    $headers = ['Accept: application/json'];
    if ($cookie) $headers[] = "Cookie: $cookie";
    $opts = ['method' => $method, 'ignore_errors' => true, 'timeout' => 20];
    if ($method === 'GET') {
        if ($data) $url .= '?' . http_build_query($data);
    } else {
        $headers[] = 'Content-Type: application/json';
        $opts['content'] = json_encode($data);
    }
    $opts['header'] = implode("\r\n", $headers);
    $body = @file_get_contents($url, false, stream_context_create(['http' => $opts]));
    $hdrs = $http_response_header ?? [];
    if ($body === false && !$hdrs) return ['code' => 0, 'json' => null, 'cookie' => null];
    $code = preg_match('#^HTTP/\S+\s+(\d+)#', $hdrs[0] ?? '', $m) ? (int)$m[1] : 0;
    $set = null;
    foreach ($hdrs as $h) {
        if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $h, $m)) $set = $m[1];
    }
    return ['code' => $code, 'json' => json_decode((string)$body, true), 'cookie' => $set];
}

function login(string $username, string $password): ?string
{
    $r = http('POST', '/api/auth/login.php', ['username' => $username, 'password' => $password]);
    return ($r['code'] === 200 && ($r['json']['ok'] ?? false)) ? $r['cookie'] : null;
}

if (http('GET', '/api/auth/me.php')['code'] === 0) {
    skip('all HTTP tests', "server not reachable at $BASE: run start.bat first");
} else {
    $jar = [
        'owner' => login($owner['username'], $PASS['instructor']),
        'other' => login($other['username'], $PASS['instructor']),
        'admin' => login($admin['username'], $PASS['admin']),
    ];
    $missing = array_keys(array_filter($jar, fn($c) => $c === null));
    if ($missing) {
        skip('all HTTP tests', 'login failed for ' . implode(', ', $missing) . ': set ADMIN_PASS / INSTR_PASS');
    } else {
        // attendance/list
        $list = fn($who, $sid) => http('GET', '/api/attendance/list.php', ['session_id' => $sid], $who ? $jar[$who] : null);
        check('attendance/list: owner 200', ($r = $list('owner', $S))['code'] === 200, "got {$r['code']}");
        check('attendance/list: owner sees the rows', count($r['json']['data'] ?? []) > 0);
        check('attendance/list: admin 200', ($r = $list('admin', $S))['code'] === 200, "got {$r['code']}");
        check('attendance/list: other instructor 403', ($r = $list('other', $S))['code'] === 403, "got {$r['code']}");
        check('attendance/list: 403 leaks no rows', ($r['json']['data'] ?? null) === null);
        check('attendance/list: unknown session 404', ($r = $list('owner', $noSession))['code'] === 404, "got {$r['code']}");
        check('attendance/list: logged out 401', ($r = $list(null, $S))['code'] === 401, "got {$r['code']}");

        // attendance/update: only refused paths, so no data changes
        $upd = fn($who, $id) => http('POST', '/api/attendance/update.php',
                                     ['attendance_id' => $id, 'status' => $row['status'] === 'Late' ? 'Present' : 'Late'], $jar[$who]);
        check('attendance/update: other instructor 403', ($r = $upd('other', (int)$row['attendance_id']))['code'] === 403, "got {$r['code']}");
        check('attendance/update: row unchanged after 403',
              one('SELECT status FROM attendance WHERE attendance_id = ?', [$row['attendance_id']]) === $row['status']);
        check('attendance/update: unknown row 404', ($r = $upd('owner', $noRow))['code'] === 404, "got {$r['code']}");

        // sessions/list
        $sessions = fn($who) => http('GET', '/api/sessions/list.php', [], $jar[$who])['json']['data'] ?? null;
        $mine = $sessions('owner');
        // own = started by the owner, or a session of a subject the owner handles now
        $ownIds = array_map('intval', array_column(q('SELECT cs.session_id FROM class_session cs
                                                         JOIN schedule sch ON sch.schedule_id = cs.schedule_id
                                                        WHERE cs.instructor_id = ? OR sch.instructor_id = ?',
                                                     [$owner['id'], $owner['id']]), 'session_id'));
        $want = count($ownIds);
        check('sessions/list: owner sees only own sessions',
              is_array($mine) && !array_diff(array_map(fn($s) => (int)$s['session_id'], $mine), $ownIds));
        check('sessions/list: owner sees all own sessions', is_array($mine) && count($mine) === $want, 'got ' . count($mine ?? []) . ", want $want");
        check('sessions/list: other instructor does not see the session',
              !in_array($S, array_map(fn($s) => (int)$s['session_id'], $sessions('other') ?? []), true));
        $all = $sessions('admin');
        $total = (int)one('SELECT COUNT(*) FROM class_session');
        check('sessions/list: admin sees every session', is_array($all) && count($all) === $total, 'got ' . count($all ?? []) . ", want $total");
    }
}

// ---------------------------------------------------------------- summary
echo "\n{$stats['pass']} passed, {$stats['fail']} failed, {$stats['skip']} skipped\n";
exit($stats['fail'] ? 1 : 0);
