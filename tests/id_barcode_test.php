<?php
// ID barcode tests: students without an RFID card, the ID-barcode-in-the-card-field guard,
// and kiosk check-in by scanning the school ID (sp_process_rfid_tap method BARCODE)
// or by typing it (method MANUAL).
// Runs against the database in includes/config.php, after database/upgrade.sql.
//
// Run (from the project folder; start.bat's server running for the HTTP part):
//   php -d extension=pdo_pgsql tests/id_barcode_test.php
// Options (environment variables): BASE_URL (default http://localhost:8000),
//   ADMIN_PASS (default admin123, the seed password).
//
// Creates temporary students 987650001-987650005, one schedule and one class session,
// and deletes them at the end (also when a test fails). The audit_log rows the tests
// cause are kept: the audit log is never deleted from.
// Exit code 0 = all passed, 1 = a test failed.

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // php -S serves this folder too

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/kiosk.php';

$BASE  = rtrim(getenv('BASE_URL') ?: 'http://localhost:8000', '/');
$APASS = getenv('ADMIN_PASS') ?: 'admin123';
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

function one(string $sql, array $args = [])
{
    $st = db()->prepare($sql);
    $st->execute($args);
    $row = $st->fetch(PDO::FETCH_NUM);
    return $row ? $row[0] : null;
}

function run(string $sql, array $args = []): void { db()->prepare($sql)->execute($args); }

// PostgreSQL booleans may come back as true or 't' depending on the driver.
function yes(string $sql, array $args = []): bool { return in_array(one($sql, $args), [true, 't', 1, '1'], true); }

function register(int $id, ?string $uid): string
{
    return (string)one("CALL txn_register_student(?, 'Barcode Test Student', ?, '{}'::int[], NULL)", [$id, $uid]);
}

function tap(string $credential, ?int $session, string $method): array
{
    return json_decode((string)one('CALL sp_process_rfid_tap(?, ?::int, ?, NULL)', [$credential, $session, $method]), true) ?? [];
}

try {
    db();
} catch (PDOException $e) {
    fwrite(STDERR, 'Cannot connect to the database: ' . db_error($e) . PHP_EOL);
    exit(1);
}
if (one("SELECT count(*) FROM information_schema.columns WHERE table_name = 'attendance' AND column_name = 'time_in_method'") != 1) {
    fwrite(STDERR, "attendance.time_in_method is missing: run database/upgrade.sql first.\n");
    exit(1);
}

[$A, $B, $C, $D] = [987650001, 987650002, 987650003, 987650004];   // temporary students
$card = 'FE' . strtoupper(bin2hex(random_bytes(4)));                 // temporary card UID
$schedule = $session = null;

function cleanup(): void
{
    global $schedule, $session;
    run('DELETE FROM student WHERE student_id BETWEEN 987650001 AND 987650005');   // CASCADE: enrollments, attendance
    if ($session)  run('DELETE FROM class_session WHERE session_id = ?', [$session]);
    if ($schedule) run('DELETE FROM schedule WHERE schedule_id = ?', [$schedule]);
}

cleanup();   // leftovers of an earlier interrupted run
try {
    // ------------------------------------------------------------ 1. registration
    echo "txn_register_student\n";
    $r = register($A, null);
    check('no card: COMMIT', str_starts_with($r, 'COMMIT'), $r);
    check('no card: rfid_uid is NULL', yes('SELECT rfid_uid IS NULL FROM student WHERE student_id = ?', [$A]));
    check('no card: audit says ID barcode only',
          (int)one("SELECT count(*) FROM audit_log WHERE action = 'REGISTERED' AND details LIKE ?", ["%$A%without a card%"]) > 0);
    $r = register($B, '');
    check("empty card '' is stored as no card (a 2nd NULL is allowed)", str_starts_with($r, 'COMMIT')
          && yes('SELECT rfid_uid IS NULL FROM student WHERE student_id = ?', [$B]), $r);
    $r = register($C, (string)$C);
    check('card UID = student ID (barcode in the card field): ROLLBACK', str_starts_with($r, 'ROLLBACK') && str_contains($r, 'ID barcode'), $r);
    check('...and the student was not created', (int)one('SELECT count(*) FROM student WHERE student_id = ?', [$C]) === 0);
    $r = register($D, strtolower($card));
    check('normal card still works (stored upper case)', str_starts_with($r, 'COMMIT')
          && one('SELECT rfid_uid FROM student WHERE student_id = ?', [$D]) === $card, $r);

    // ------------------------------------------------------------ 2. card assigned later
    echo "\ntrg_student_after_update\n";
    run('UPDATE student SET rfid_uid = ? WHERE student_id = ?', ['ABC' . substr($card, 2), $B]);
    check('card assigned later is logged as "(none) replaced by"',
          (int)one("SELECT count(*) FROM audit_log WHERE action = 'RFID_CHANGED' AND details LIKE ?", ["%$B%(none) replaced by ABC%"]) > 0);
    run('UPDATE student SET rfid_uid = NULL WHERE student_id = ?', [$B]);
    check('card removed is logged as "replaced by (none)"',
          (int)one("SELECT count(*) FROM audit_log WHERE action = 'RFID_CHANGED' AND details LIKE ?", ["%$B%replaced by (none)%"]) > 0);

    // ------------------------------------------------------------ 3. kiosk lookup
    echo "\nsp_process_rfid_tap\n";
    $r = tap('987650999', null, 'BARCODE');
    check('BARCODE unknown ID: UNKNOWN', ($r['action'] ?? '') === 'UNKNOWN', json_encode($r));
    $r = tap((string)$A, null, 'RFID');
    check('RFID with a student ID number does not find the student', ($r['action'] ?? '') === 'UNKNOWN', json_encode($r));
    $r = tap((string)$A, null, 'BARCODE');
    check('BARCODE known ID, no class: NO_SESSION', ($r['action'] ?? '') === 'NO_SESSION', json_encode($r));
    $r = tap('99999999999999', null, 'BARCODE');
    check('BARCODE number too big for an ID: UNKNOWN (no error)', ($r['action'] ?? '') === 'UNKNOWN', json_encode($r));
    $r = tap('987650998', null, 'MANUAL');
    check('MANUAL unknown ID: UNKNOWN', ($r['action'] ?? '') === 'UNKNOWN', json_encode($r));
    check('MANUAL unknown ID: audit says typed',
          (int)one("SELECT count(*) FROM audit_log WHERE action = 'UNKNOWN_ID' AND details LIKE ?", ['%987650998 was typed%']) > 0);
    $r = tap((string)$A, null, 'MANUAL');
    check('MANUAL known ID, no class: NO_SESSION', ($r['action'] ?? '') === 'NO_SESSION', json_encode($r));

    $day = date('l');
    $instructor = one("SELECT user_id FROM app_user WHERE role = 'instructor' ORDER BY user_id LIMIT 1");
    if ($day === 'Sunday' || $instructor === null) {
        skip('time-in by ID barcode', $day === 'Sunday' ? 'no classes on Sunday (schedule CHECK)' : 'no instructor account');
    } else {
        $schedule = (int)one("INSERT INTO schedule (subject_name, day, start_time, end_time, room)
                              VALUES ('TEST Barcode check-in', ?, '00:00', '23:59', 'TEST') RETURNING schedule_id", [$day]);
        $session = (int)one('INSERT INTO class_session (schedule_id, instructor_id) VALUES (?, ?) RETURNING session_id',
                            [$schedule, $instructor]);
        run('INSERT INTO student_schedule (student_id, schedule_id) VALUES (?, ?), (?, ?)', [$A, $schedule, $D, $schedule]);

        $r = tap('*' . $A . '*', $session, 'BARCODE');   // scanner start/stop characters are ignored
        check('BARCODE scan: TIME_IN', ($r['action'] ?? '') === 'TIME_IN' && ($r['method'] ?? '') === 'BARCODE', json_encode($r));
        check('attendance.time_in_method = BARCODE',
              one('SELECT time_in_method FROM attendance WHERE student_id = ? AND session_id = ?', [$A, $session]) === 'BARCODE');
        check('audit log says ID barcode',
              (int)one("SELECT count(*) FROM audit_log WHERE action = 'TIME_IN' AND details LIKE ?", ["%$A%session $session%ID barcode%"]) > 0);
        $r = tap((string)$A, $session, 'BARCODE');
        check('second scan within a minute: DUPLICATE', ($r['action'] ?? '') === 'DUPLICATE', json_encode($r));

        $r = tap($card, $session, 'RFID');
        check('RFID card tap: TIME_IN with method RFID', ($r['action'] ?? '') === 'TIME_IN' && ($r['method'] ?? '') === 'RFID', json_encode($r));
        check('attendance.time_in_method = RFID',
              one('SELECT time_in_method FROM attendance WHERE student_id = ? AND session_id = ?', [$D, $session]) === 'RFID');

        run('INSERT INTO student_schedule (student_id, schedule_id) VALUES (?, ?)', [$B, $schedule]);
        $r = tap((string)$B, $session, 'MANUAL');
        check('MANUAL typed ID: TIME_IN', ($r['action'] ?? '') === 'TIME_IN' && ($r['method'] ?? '') === 'MANUAL', json_encode($r));
        check('attendance.time_in_method = MANUAL',
              one('SELECT time_in_method FROM attendance WHERE student_id = ? AND session_id = ?', [$B, $session]) === 'MANUAL');
        check('audit log says typed ID',
              (int)one("SELECT count(*) FROM audit_log WHERE action = 'TIME_IN' AND details LIKE ?", ["%$B%session $session%typed ID%"]) > 0);

        run("UPDATE attendance SET status = 'Absent' WHERE student_id = ? AND session_id = ?", [$A, $session]);
        check('marking Absent clears the method',
              yes('SELECT time_in_method IS NULL FROM attendance WHERE student_id = ? AND session_id = ?', [$A, $session]));

        // trg_attendance_before_update: records cannot be moved to another student,
        // but follow a student whose ID number is corrected (ON UPDATE CASCADE).
        $before = (int)one('SELECT attendance_id FROM attendance WHERE student_id = ? AND session_id = ?', [$A, $session]);
        run('UPDATE attendance SET student_id = ? WHERE attendance_id = ?', [$B, $before]);
        check('attendance cannot be moved to another student', (int)one('SELECT student_id FROM attendance WHERE attendance_id = ?', [$before]) === $A);
        $E = 987650005;
        run('UPDATE student SET student_id = ? WHERE student_id = ?', [$E, $D]);
        check('ID correction carries the attendance along (no orphan rows)',
              (int)one('SELECT count(*) FROM attendance WHERE student_id = ? AND session_id = ?', [$E, $session]) === 1
              && (int)one('SELECT count(*) FROM attendance WHERE student_id = ?', [$D]) === 0);
    }

    // ------------------------------------------------------------ 4. HTTP endpoints
    echo "\nHTTP endpoints ($BASE)\n";
    $http = function (string $method, string $path, array $data = [], ?string $cookie = null) use ($BASE): array {
        $headers = ['Accept: application/json', 'Content-Type: application/json'];
        if ($cookie) $headers[] = "Cookie: $cookie";
        $opts = ['method' => $method, 'ignore_errors' => true, 'timeout' => 20];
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
    };

    if ($http('GET', '/api/auth/me.php')['code'] === 0) {
        skip('all HTTP tests', "server not reachable at $BASE: run start.bat first");
    } else {
        $adminUser = one("SELECT username FROM app_user WHERE role = 'admin' ORDER BY user_id LIMIT 1");
        $login = $http('POST', '/api/auth/login.php', ['username' => $adminUser, 'password' => $APASS]);
        $jar = ($login['json']['ok'] ?? false) ? $login['cookie'] : null;
        if (!$jar) {
            skip('student HTTP tests', 'admin login failed: set ADMIN_PASS');
        } else {
            $r = $http('POST', '/api/students/create.php', ['student_id' => $C, 'student_name' => 'Barcode Test C', 'rfid_uid' => '', 'schedule_ids' => []], $jar);
            check('students/create without a card: 200', $r['code'] === 200 && ($r['json']['ok'] ?? false), $r['body']);
            $r = $http('POST', '/api/students/update.php', ['student_id' => $C, 'student_name' => 'Barcode Test C', 'rfid_uid' => (string)$C], $jar);
            check('students/update with card UID = student ID: 400', $r['code'] === 400 && str_contains($r['json']['message'] ?? '', 'ID barcode'), $r['body']);
            check('...card still empty', yes('SELECT rfid_uid IS NULL FROM student WHERE student_id = ?', [$C]));
            $r = $http('GET', '/api/students/list.php', ['q' => (string)$C], $jar);
            $hit = array_values(array_filter($r['json']['data'] ?? [], fn($s) => (int)$s['student_id'] === $C));
            check('students/list shows the student with rfid_uid null', $hit && $hit[0]['rfid_uid'] === null, $r['body']);
        }

        $r = $http('POST', '/api/attendance/tap.php', ['method' => 'BARCODE', 'student_id' => (string)$A]);
        check('tap BARCODE without a kiosk token: 403', $r['code'] === 403, $r['body']);
        if (kiosk_secret() === null || $instructor === null) {
            skip('tap BARCODE from an activated kiosk', 'KIOSK_SECRET is not set');
        } else {
            $token = kiosk_token_issue(['user_id' => $instructor])['token'];
            $r = $http('POST', '/api/attendance/tap.php', ['method' => 'BARCODE', 'student_id' => '987650999', 'kiosk_token' => $token]);
            if (kiosk_barcode_enabled()) {
                check('tap BARCODE unknown ID from kiosk: UNKNOWN', ($r['json']['data']['action'] ?? '') === 'UNKNOWN', $r['body']);
            } else {
                check('tap BARCODE while turned off: 403 BARCODE_OFF', $r['code'] === 403 && ($r['json']['data']['action'] ?? '') === 'BARCODE_OFF', $r['body']);
            }
            $r = $http('POST', '/api/attendance/tap.php', ['method' => 'MANUAL', 'student_id' => '9876-50999', 'kiosk_token' => $token]);
            if (kiosk_manual_enabled()) {
                check('tap MANUAL unknown ID (dash allowed): UNKNOWN', ($r['json']['data']['action'] ?? '') === 'UNKNOWN'
                      && str_contains($r['json']['message'] ?? '', '987650999'), $r['body']);
                $r = $http('POST', '/api/attendance/tap.php', ['method' => 'MANUAL', 'student_id' => '5984x2517', 'kiosk_token' => $token]);
                check('tap MANUAL with a letter: refused before the database', ($r['json']['data']['action'] ?? '') === 'UNKNOWN'
                      && str_contains($r['json']['message'] ?? '', 'digits'), $r['body']);
            } else {
                check('tap MANUAL while turned off: 403 MANUAL_OFF', $r['code'] === 403 && ($r['json']['data']['action'] ?? '') === 'MANUAL_OFF', $r['body']);
            }
            $r = $http('POST', '/api/attendance/tap.php', ['method' => 'NFC', 'rfid_uid' => 'ABCD', 'kiosk_token' => $token]);
            check('tap with an unknown method: 400', $r['code'] === 400, $r['body']);
        }
        $page = @file_get_contents($BASE . '/kiosk/index.php') ?: '';
        check('kiosk shows the "Scan your school ID" button only when enabled',
              str_contains($page, 'id="modeBtn"') === kiosk_barcode_enabled());
        check('kiosk shows the "Type your school ID" button only when enabled',
              str_contains($page, 'id="manualBtn"') === kiosk_manual_enabled());
    }
} catch (Throwable $e) {
    check('test run', false, $e->getMessage());
} finally {
    cleanup();
    check('temporary data removed', (int)one('SELECT count(*) FROM student WHERE student_id BETWEEN 987650001 AND 987650005') === 0);
}

echo "\n{$stats['pass']} passed, {$stats['fail']} failed, {$stats['skip']} skipped\n";
exit($stats['fail'] ? 1 : 0);
