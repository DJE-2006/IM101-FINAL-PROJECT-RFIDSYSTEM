<?php
// Subject assignment tests: an admin hands subjects to instructors
// (api/schedules/assign.php, the edit form in api/schedules/save.php),
// all or nothing, logged in audit_log; and session access after a handover
// (fn_can_manage_session: the starter keeps the session, the new instructor gets it).
// Runs against the database in includes/config.php.
//
// Run (from the project folder, with the web server running):
//   php -d extension=pdo_pgsql tests/subject_assignment_test.php
// Options (environment variables): BASE_URL (default http://localhost:8000),
//   ADMIN_PASS (default admin123, the seed password).
//
// Creates three temporary instructors (t_assign_a/b/c, password instructor123), three
// subjects named 'TEST assign ...' and one class session, and deletes them at the end
// (also when a test fails). Real subjects and accounts are never changed. The audit_log
// rows the tests cause are kept: the audit log is never deleted from.
// Exit code 0 = all passed, 1 = a test failed.

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // php -S serves this folder too

require_once __DIR__ . '/../includes/db.php';

$BASE  = rtrim(getenv('BASE_URL') ?: 'http://localhost:8000', '/');
$APASS = getenv('ADMIN_PASS') ?: 'admin123';
$IHASH = '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.';   // instructor123 (seed)
$stats = ['pass' => 0, 'fail' => 0, 'skip' => 0];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $stats;
    $stats[$ok ? 'pass' : 'fail']++;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok || $detail === '' ? '' : "  ($detail)") . PHP_EOL;
}

function one(string $sql, array $args = [])
{
    $st = db()->prepare($sql);
    $st->execute($args);
    $row = $st->fetch(PDO::FETCH_NUM);
    return $row ? $row[0] : null;
}

function run(string $sql, array $args = []): void { db()->prepare($sql)->execute($args); }
function yes($v): bool { return in_array($v, [true, 't', 1, '1'], true); }
function can(int $user, int $session): bool { return yes(one('SELECT fn_can_manage_session(?, ?)', [$user, $session])); }
function owner(int $schedule): ?int { $v = one('SELECT instructor_id FROM schedule WHERE schedule_id = ?', [$schedule]); return $v === null ? null : (int)$v; }
function audits(): int { return (int)one("SELECT max(log_id) FROM audit_log"); }
function auditsSince(int $from, string $like): int
{
    return (int)one("SELECT count(*) FROM audit_log WHERE log_id > ? AND table_name = 'schedule' AND details LIKE ?", [$from, $like]);
}

function http(string $method, string $path, array $data = [], ?string $cookie = null): array
{
    global $BASE;
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($cookie) $headers[] = "Cookie: $cookie";
    $opts = ['method' => $method, 'ignore_errors' => true, 'timeout' => 20, 'header' => ''];
    $url = $BASE . $path;
    if ($method === 'GET') { if ($data) $url .= '?' . http_build_query($data); }
    else $opts['content'] = json_encode($data);
    $opts['header'] = implode("\r\n", $headers);
    $body = @file_get_contents($url, false, stream_context_create(['http' => $opts]));
    $hdrs = $http_response_header ?? [];
    $code = preg_match('#^HTTP/\S+\s+(\d+)#', $hdrs[0] ?? '', $m) ? (int)$m[1] : 0;
    $set = null;
    foreach ($hdrs as $h) if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $h, $m)) $set = $m[1];
    return ['code' => $code, 'json' => json_decode((string)$body, true), 'cookie' => $set, 'body' => (string)$body];
}

function login(string $user, string $pass): ?string
{
    $r = http('POST', '/api/auth/login.php', ['username' => $user, 'password' => $pass]);
    return ($r['json']['ok'] ?? false) ? $r['cookie'] : null;
}

try { db(); } catch (PDOException $e) { fwrite(STDERR, 'Cannot connect to the database: ' . db_error($e) . PHP_EOL); exit(1); }
if (http('GET', '/api/auth/me.php')['code'] === 0) { fwrite(STDERR, "Server not reachable at $BASE: start it first.\n"); exit(1); }

function cleanup(): void
{
    run("DELETE FROM attendance WHERE session_id IN (SELECT cs.session_id FROM class_session cs
           JOIN schedule s ON s.schedule_id = cs.schedule_id WHERE s.subject_name LIKE 'TEST assign %')");
    run("DELETE FROM class_session WHERE schedule_id IN (SELECT schedule_id FROM schedule WHERE subject_name LIKE 'TEST assign %')");
    run("DELETE FROM schedule WHERE subject_name LIKE 'TEST assign %'");
    run("DELETE FROM class_session WHERE instructor_id IN (SELECT user_id FROM app_user WHERE username LIKE 't\\_assign\\_%')");
    run("DELETE FROM app_user WHERE username LIKE 't\\_assign\\_%'");
}

cleanup();   // leftovers of an earlier interrupted run
try {
    // ------------------------------------------------------------ fixtures
    $mk = fn(string $u, string $n) => (int)one("INSERT INTO app_user (username, password, role, instructor_name)
                                                VALUES (?, ?, 'instructor', ?) RETURNING user_id", [$u, $IHASH, $n]);
    $IA = $mk('t_assign_a', 'TEST Assign A');
    $IB = $mk('t_assign_b', 'TEST Assign B');
    $IC = $mk('t_assign_c', 'TEST Assign C');
    $sub = fn(string $n, string $day, string $s, string $e) => (int)one("INSERT INTO schedule (subject_name, day, start_time, end_time, room)
                                                                         VALUES (?, ?, ?, ?, 'TBA') RETURNING schedule_id", [$n, $day, $s, $e]);
    $S1 = $sub('TEST assign one',   'Monday',  '06:00', '07:00');
    $S2 = $sub('TEST assign two',   'Monday',  '06:30', '07:30');   // overlaps S1
    $S3 = $sub('TEST assign three', 'Tuesday', '06:00', '07:00');
    $adminUser = one("SELECT username FROM app_user WHERE role = 'admin' ORDER BY user_id LIMIT 1");
    $adminId   = (int)one("SELECT user_id FROM app_user WHERE username = ?", [$adminUser]);
    $jar = ['admin' => login($adminUser, $APASS), 'a' => login('t_assign_a', 'instructor123'),
            'b' => login('t_assign_b', 'instructor123'), 'c' => login('t_assign_c', 'instructor123')];
    if (in_array(null, $jar, true)) throw new RuntimeException('login failed for ' . implode(', ', array_keys($jar, null, true)) . ' (set ADMIN_PASS)');
    $assign = fn(?string $who, array $ids, $to, bool $send = true) =>
        http('POST', '/api/schedules/assign.php', $send ? ['schedule_ids' => $ids, 'instructor_id' => $to] : ['schedule_ids' => $ids],
             $who ? $jar[$who] : null);

    // ------------------------------------------------------------ 1. who may assign
    echo "api/schedules/assign.php: refused requests\n";
    check('logged out: 401', $assign(null, [$S1], $IA)['code'] === 401);
    $r = $assign('a', [$S1], $IA);
    check('instructor: 403', $r['code'] === 403, $r['body']);
    check('...subject unchanged', owner($S1) === null);
    $r = $assign('admin', [$S1], null, false);
    check('instructor_id missing: 400, nothing unassigned by accident', $r['code'] === 400, $r['body']);
    $r = $assign('admin', [$S1], $adminId);
    check('an admin account cannot handle subjects: 400', $r['code'] === 400 && str_contains($r['json']['message'] ?? '', 'instructor account'), $r['body']);
    $r = $assign('admin', [], $IA);
    check('no subjects picked: 400', $r['code'] === 400, $r['body']);
    $r = $assign('admin', [$S1, 'x'], $IA);
    check('bad schedule id: 400', $r['code'] === 400, $r['body']);

    // ------------------------------------------------------------ 2. assigning
    echo "\nassigning\n";
    $from = audits();
    $r = $assign('admin', [$S1, $S3, 987654321], $IA);
    check('unknown subject in the batch: 404', $r['code'] === 404 && str_contains($r['json']['message'] ?? '', '987654321'), $r['body']);
    check('...all or nothing: the known ones were not assigned', owner($S1) === null && owner($S3) === null);

    $r = $assign('admin', [$S1, $S3], $IA);
    check('bulk assign 2 subjects: 200, changed 2', $r['code'] === 200 && ($r['json']['data']['changed'] ?? null) === 2, $r['body']);
    check('...both now handled by A', owner($S1) === $IA && owner($S3) === $IA);
    check('...one ASSIGNED audit row each, naming who did it',
          auditsSince($from, "%to user $IA by user $adminId") === 2
          && (int)one("SELECT count(*) FROM audit_log WHERE log_id > ? AND action = 'ASSIGNED'", [$from]) === 2);

    $from = audits();
    $r = $assign('admin', [$S1, $S3], $IA);
    check('same assignment again: 200, changed 0', $r['code'] === 200 && ($r['json']['data']['changed'] ?? null) === 0, $r['body']);
    check('...no audit row when nothing changed', audits() === $from);

    $r = $assign('admin', [$S2], $IA);
    check('clash with a class the instructor already has: 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'clash'), $r['body']);
    check('...subject not assigned', owner($S2) === null);

    $r = $assign('admin', [$S1, $S2], $IB);
    check('two picked subjects clash with each other: 409', $r['code'] === 409 && str_contains($r['json']['message'] ?? '', 'both are picked'), $r['body']);
    check('...all or nothing: S1 still with A, S2 still not assigned', owner($S1) === $IA && owner($S2) === null);
    check('...no audit rows written', audits() === $from);

    $r = $assign('admin', [$S3], null);
    check('set to Not assigned: 200', $r['code'] === 200 && owner($S3) === null, $r['body']);
    check('...UNASSIGNED audit row', (int)one("SELECT count(*) FROM audit_log WHERE log_id > ? AND action = 'UNASSIGNED' AND details LIKE ?",
                                               [$from, "%Subject $S3 %from user $IA to nobody%"]) === 1);

    // the edit form logs a change of instructor too
    $from = audits();
    $edit = fn(?int $to) => http('POST', '/api/schedules/save.php', ['schedule_id' => $S3, 'subject_name' => 'TEST assign three',
        'day' => 'Tuesday', 'start_time' => '06:00', 'end_time' => '07:00', 'room' => 'TBA', 'instructor_id' => $to], $jar['admin']);
    $r = $edit($IB);
    check('edit form: hand S3 to B', $r['code'] === 200 && owner($S3) === $IB, $r['body']);
    check('...ASSIGNED audit row from the edit form', auditsSince($from, "%Subject $S3 %from nobody to user $IB by user $adminId") === 1);
    $from = audits();
    $edit($IB);
    check('edit form without a change of instructor: no audit row', audits() === $from);

    // ------------------------------------------------------------ 3. sessions after a handover
    echo "\nsession access after a handover\n";
    $sess = (int)one("INSERT INTO class_session (schedule_id, session_date, instructor_id, status)
                      VALUES (?, CURRENT_DATE, ?, 'open') RETURNING session_id", [$S1, $IA]);
    check('A (started it, handles it) can manage the session', can($IA, $sess));
    check('B cannot yet', !can($IB, $sess));

    $r = $assign('admin', [$S1], $IB);
    check('hand S1 from A to B while its session is open: 200', $r['code'] === 200 && owner($S1) === $IB, $r['body']);
    check('B (handles it now) can manage the open session', can($IB, $sess));
    check('A (started it) keeps the session', can($IA, $sess));
    check('C (neither) cannot', !can($IC, $sess));

    $list = fn($who) => http('GET', '/api/attendance/list.php', ['session_id' => $sess], $jar[$who])['code'];
    check('attendance/list: B 200, A 200, C 403', $list('b') === 200 && $list('a') === 200 && $list('c') === 403);
    $ids = fn($who) => array_map(fn($s) => (int)$s['session_id'], http('GET', '/api/sessions/list.php', [], $jar[$who])['json']['data'] ?? []);
    check('sessions/list shows it to B and A, not to C',
          in_array($sess, $ids('b'), true) && in_array($sess, $ids('a'), true) && !in_array($sess, $ids('c'), true));
    $r = http('POST', '/api/sessions/close.php', ['session_id' => $sess], $jar['c']);
    check('C cannot close it', $r['code'] !== 200 && one('SELECT status FROM class_session WHERE session_id = ?', [$sess]) === 'open', $r['body']);
    $r = http('POST', '/api/sessions/close.php', ['session_id' => $sess], $jar['b']);
    check('B (new instructor) closes it: COMMIT', $r['code'] === 200 && one('SELECT status FROM class_session WHERE session_id = ?', [$sess]) === 'closed', $r['body']);
    check('the session still records A as the one who started it', (int)one('SELECT instructor_id FROM class_session WHERE session_id = ?', [$sess]) === $IA);
} catch (Throwable $e) {
    check('test run', false, $e->getMessage());
} finally {
    cleanup();
    check('temporary data removed', (int)one("SELECT count(*) FROM schedule WHERE subject_name LIKE 'TEST assign %'") === 0
          && (int)one("SELECT count(*) FROM app_user WHERE username LIKE 't\\_assign\\_%'") === 0);
}

echo "\n{$stats['pass']} passed, {$stats['fail']} failed, {$stats['skip']} skipped\n";
exit($stats['fail'] ? 1 : 0);
