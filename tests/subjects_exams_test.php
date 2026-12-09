<?php
// Subjects, bulk enrollment, closing attendance and exam days:
// fn_can_manage_schedule, sp_start_session (exam), fn_is_late / txn_close_session with the
// exam's own time, and the api/schedules + api/sessions endpoints.
// Runs against the database in includes/config.php, after database/upgrade.sql.
//
// Run (from the project folder; the web server running for the HTTP part):
//   php -d extension=pdo_pgsql tests/subjects_exams_test.php
// Options (environment variables):
//   BASE_URL     default http://localhost:8000  (XAMPP: http://localhost/IM101_PRXSolid_RFID)
//   ADMIN_PASS   default admin123       (seed password)
//   INSTR_PASS   default instructor123  (seed password)
//
// Creates temporary students 987660001-987660005, schedules named 'TEST subj ...' and their
// sessions, and deletes them at the end (also when a test fails). Audit rows are kept.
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
function one(string $sql, array $args = [])
{
    $st = db()->prepare($sql);
    $st->execute($args);
    $row = $st->fetch(PDO::FETCH_NUM);
    return $row ? $row[0] : null;
}
function run(string $sql, array $args = []): void { db()->prepare($sql)->execute($args); }
function yes(string $sql, array $args = []): bool { return in_array(one($sql, $args), [true, 't', 1, '1'], true); }
function refused(string $sql, array $args, string $needle): bool
{
    try { run($sql, $args); return false; } catch (PDOException $e) { return str_contains($e->getMessage(), $needle); }
}

// Minimal HTTP client with a per-user cookie (same as ownership_test.php).
function http(string $method, string $path, array $data = [], ?string $cookie = null): array
{
    global $BASE;
    $url = $BASE . $path;
    $headers = ['Accept: application/json'];
    if ($cookie) $headers[] = "Cookie: $cookie";
    $opts = ['method' => $method, 'ignore_errors' => true, 'timeout' => 20];
    if ($method === 'GET') { if ($data) $url .= '?' . http_build_query($data); }
    else { $headers[] = 'Content-Type: application/json'; $opts['content'] = json_encode($data); }
    $opts['header'] = implode("\r\n", $headers);
    $body = @file_get_contents($url, false, stream_context_create(['http' => $opts]));
    $hdrs = $http_response_header ?? [];
    if ($body === false && !$hdrs) return ['code' => 0, 'json' => null, 'cookie' => null];
    $code = preg_match('#^HTTP/\S+\s+(\d+)#', $hdrs[0] ?? '', $m) ? (int)$m[1] : 0;
    $set = null;
    foreach ($hdrs as $h) if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $h, $m)) $set = $m[1];
    return ['code' => $code, 'json' => json_decode((string)$body, true), 'cookie' => $set];
}
function login(string $username, string $password): ?string
{
    $r = http('POST', '/api/auth/login.php', ['username' => $username, 'password' => $password]);
    return ($r['code'] === 200 && ($r['json']['ok'] ?? false)) ? $r['cookie'] : null;
}

try { db(); } catch (PDOException $e) { fwrite(STDERR, 'Cannot connect to the database: ' . db_error($e) . PHP_EOL); exit(1); }
if (one("SELECT count(*) FROM information_schema.columns WHERE table_name = 'class_session' AND column_name = 'exam_start'") != 1) {
    fwrite(STDERR, "class_session.exam_start is missing: run database/upgrade.sql first.\n");
    exit(1);
}

$admin = db()->query("SELECT user_id AS id, username FROM app_user WHERE role = 'admin' ORDER BY user_id LIMIT 1")->fetch();
[$owner, $other] = db()->query("SELECT user_id AS id, username FROM app_user WHERE role = 'instructor' ORDER BY user_id LIMIT 2")->fetchAll();
[$A, $B, $C, $D, $E] = [987660001, 987660002, 987660003, 987660004, 987660005];
// a weekday on which the owner has no subject, so a 00:00-23:59 test subject cannot clash
$busy = db()->prepare('SELECT day FROM schedule WHERE instructor_id = ?');
$busy->execute([$owner['id']]);
$free = array_values(array_diff(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'], $busy->fetchAll(PDO::FETCH_COLUMN)));
$day = $free[0] ?? null;

function cleanup(): void
{
    run('DELETE FROM student WHERE student_id BETWEEN 987660001 AND 987660005');   // CASCADE: enrollments, attendance
    run("DELETE FROM attendance WHERE session_id IN (SELECT cs.session_id FROM class_session cs
           JOIN schedule s ON s.schedule_id = cs.schedule_id WHERE s.subject_name LIKE 'TEST subj %')");
    run("DELETE FROM class_session WHERE schedule_id IN (SELECT schedule_id FROM schedule WHERE subject_name LIKE 'TEST subj %')");
    run("DELETE FROM schedule WHERE subject_name LIKE 'TEST subj %'");
}

cleanup();   // leftovers of an earlier interrupted run
try {
    foreach ([$A, $B, $C, $D, $E] as $id) {
        run("CALL txn_register_student(?, 'Subject Test Student', NULL, '{}'::int[], NULL)", [$id]);
    }
    if (!$day) throw new RuntimeException("instructor {$owner['username']} has a subject on every weekday; cannot place a test subject");

    // ------------------------------------------------------------ 1. subject ownership
    echo "fn_can_manage_schedule\n";
    $S = (int)one("INSERT INTO schedule (subject_name, day, start_time, end_time, room, instructor_id)
                   VALUES ('TEST subj DB', ?, '00:00', '23:59', 'TEST-DB', ?) RETURNING schedule_id", [$day, $owner['id']]);
    check('owner may manage the subject', yes('SELECT fn_can_manage_schedule(?, ?)', [$owner['id'], $S]));
    check('admin may manage the subject', yes('SELECT fn_can_manage_schedule(?, ?)', [$admin['id'], $S]));
    check('another instructor may not', !yes('SELECT fn_can_manage_schedule(?, ?)', [$other['id'], $S]));
    check('unknown subject: no', !yes('SELECT fn_can_manage_schedule(?, -1)', [$admin['id']]));
    run('INSERT INTO student_schedule (student_id, schedule_id) VALUES (?, ?), (?, ?)', [$A, $S, $B, $S]);

    // ------------------------------------------------------------ 2. exam session
    echo "\nsp_start_session (exam day)\n";
    check('a room without an exam name is refused',
          refused("CALL sp_start_session(?, ?, NULL, NULL, NULL, NULL, NULL, 'Gym')", [$S, $owner['id']], 'exam a name'));
    check('an exam that ends before it starts is refused',
          refused("CALL sp_start_session(?, ?, NULL, NULL, 'Final exam', '10:00', '09:00', NULL)", [$S, $owner['id']], 'must end after'));
    check('ck_session_exam_label: exam without a name is refused',
          refused("INSERT INTO class_session (schedule_id, session_date, instructor_id, session_type) VALUES (?, CURRENT_DATE + 400, ?, 'exam')",
                  [$S, $owner['id']], 'ck_session_exam_label'));
    $now = one("SELECT to_char(LOCALTIME, 'HH24:MI')");
    $st = db()->prepare("CALL sp_start_session(?, ?, NULL, NULL, 'Midterm exam', ?::time, '23:58', 'TEST-HALL')");
    $st->execute([$S, $owner['id'], $now]);
    $r = $st->fetch();
    $X = (int)$r['p_session_id'];
    check('exam started (message names the exam)', str_contains($r['p_message'], 'Midterm exam'), $r['p_message']);
    check('stored as session_type exam with its own room',
          one('SELECT session_type || \'/\' || exam_room FROM class_session WHERE session_id = ?', [$X]) === 'exam/TEST-HALL');

    $tap = json_decode((string)one("CALL sp_process_rfid_tap(?, NULL, 'BARCODE', NULL)", [(string)$A]), true) ?? [];
    check('kiosk check-in goes to the exam', ($tap['action'] ?? '') === 'TIME_IN', json_encode($tap));
    check('kiosk shows the exam name', str_contains($tap['subject'] ?? '', 'Midterm exam'), json_encode($tap));
    if ((int)substr($now, 0, 2) >= 1) {
        check('on time for the exam start, though the class schedule started at 00:00',
              one('SELECT status FROM attendance WHERE student_id = ? AND session_id = ?', [$A, $X]) === 'Present');
    } else {
        skip('Present vs class start', 'run after 01:00 to compare with the 00:00 class start');
    }

    // ------------------------------------------------------------ 3. closing the exam
    echo "\ntxn_close_session (exam end time)\n";
    $res = (string)one('CALL txn_close_session(?, ?, NULL)', [$X, $owner['id']]);
    check('owner closes the exam: COMMIT', str_starts_with($res, 'COMMIT'), $res);
    check('missing time-out = exam end (23:58), not class end (23:59)',
          one("SELECT to_char(time_out, 'HH24:MI') FROM attendance WHERE student_id = ? AND session_id = ?", [$A, $X]) === '23:58');
    check('student who did not check in is Absent',
          one('SELECT status FROM attendance WHERE student_id = ? AND session_id = ?', [$B, $X]) === 'Absent');

    // ------------------------------------------------------------ 4. HTTP endpoints
    echo "\nHTTP endpoints ($BASE)\n";
    // the DB-part subject is all day on $day: unassign it, or the API subject below would clash with it
    run('UPDATE schedule SET instructor_id = NULL WHERE schedule_id = ?', [$S]);
    if (http('GET', '/api/auth/me.php')['code'] === 0) {
        skip('all HTTP tests', "server not reachable at $BASE");
    } else {
        $jar = ['owner' => login($owner['username'], $PASS['instructor']), 'other' => login($other['username'], $PASS['instructor']),
                'admin' => login($admin['username'], $PASS['admin'])];
        $missing = array_keys(array_filter($jar, fn($c) => $c === null));
        if ($missing) {
            skip('all HTTP tests', 'login failed for ' . implode(', ', $missing) . ': set ADMIN_PASS / INSTR_PASS');
        } else {
            $post = fn($who, $path, $body) => http('POST', $path, $body, $jar[$who]);
            $subj = ['subject_name' => 'TEST subj API', 'day' => $day, 'start_time' => '00:00', 'end_time' => '23:59', 'room' => 'TEST-API'];

            $r = $post('owner', '/api/schedules/save.php', $subj);
            $T = (int)($r['json']['data']['schedule_id'] ?? 0);
            check('instructor adds a subject (200)', $r['code'] === 200 && $T > 0, "got {$r['code']} " . ($r['json']['message'] ?? ''));
            check('...and handles it (instructor_id = self)', (int)one('SELECT instructor_id FROM schedule WHERE schedule_id = ?', [$T]) === (int)$owner['id']);
            check('...logged as ADDED', (int)one("SELECT count(*) FROM audit_log WHERE action = 'ADDED' AND details LIKE ?", ["Subject $T %"]) === 1);
            $r = $post('owner', '/api/schedules/save.php', ['subject_name' => 'TEST subj clash'] + $subj);
            check('a 2nd subject at the same time is refused (409 clash)', $r['code'] === 409, "got {$r['code']}");

            $r = $post('other', '/api/schedules/save.php', ['schedule_id' => $T] + $subj);
            check('another instructor cannot edit it (403)', $r['code'] === 403, "got {$r['code']}");
            $r = $post('other', '/api/schedules/delete.php', ['schedule_id' => $T]);
            check('another instructor cannot delete it (403)', $r['code'] === 403, "got {$r['code']}");
            $r = $post('other', '/api/schedules/enroll.php', ['schedule_id' => $T, 'student_ids' => [$C], 'mode' => 'add']);
            check('another instructor cannot enroll students in it (403)', $r['code'] === 403, "got {$r['code']}");

            $list = fn($who) => array_column(http('GET', '/api/schedules/list.php', [], $jar[$who])['json']['data'] ?? [], null, 'schedule_id');
            check('list: can_edit true for the owner', ($list('owner')[$T]['can_edit'] ?? null) === true);
            check('list: can_edit false for another instructor', ($list('other')[$T]['can_edit'] ?? null) === false);

            $r = $post('owner', '/api/schedules/enroll.php', ['schedule_id' => $T, 'student_ids' => [$C, $D], 'mode' => 'add']);
            check('add 2 students at once', ($r['json']['data']['added'] ?? null) === 2, json_encode($r['json']));
            $r = $post('admin', '/api/schedules/enroll.php', ['schedule_id' => $T, 'student_ids' => [$C, $E, $E], 'mode' => 'add']);
            check('admin adds more: 1 new, 1 already enrolled, duplicate ignored',
                  ($r['json']['data']['added'] ?? null) === 1 && ($r['json']['data']['already'] ?? null) === 1, json_encode($r['json']));
            check('add mode keeps everyone (3 enrolled)', (int)one('SELECT count(*) FROM student_schedule WHERE schedule_id = ?', [$T]) === 3);
            $r = $post('admin', '/api/schedules/enroll.php', ['schedule_id' => $T, 'student_ids' => [987669999], 'mode' => 'add']);
            check('unknown student ID is refused (400)', $r['code'] === 400 && str_contains($r['json']['message'] ?? '', 'Unknown'), "got {$r['code']}");

            $r = $post('owner', '/api/sessions/start.php', ['schedule_id' => $T, 'exam' => true, 'exam_label' => 'Final exam',
                                                          'exam_start' => '07:30', 'exam_end' => '09:30', 'exam_room' => 'TEST-GYM']);
            $Y = (int)($r['json']['data']['session_id'] ?? 0);
            check('start an exam through the API', $r['code'] === 200 && $Y > 0, "got {$r['code']} " . ($r['json']['message'] ?? ''));
            $sess = array_column(http('GET', '/api/sessions/list.php', [], $jar['owner'])['json']['data'] ?? [], null, 'session_id')[$Y] ?? [];
            check('sessions/list gives the exam time, room and name',
                  ($sess['session_type'] ?? '') === 'exam' && ($sess['room'] ?? '') === 'TEST-GYM'
                  && ($sess['start_time'] ?? '') === '07:30' && ($sess['exam_label'] ?? '') === 'Final exam', json_encode($sess));
            $r = $post('other', '/api/sessions/close.php', ['session_id' => $Y]);
            check('another instructor cannot close the attendance', $r['code'] === 422 && str_contains($r['json']['message'] ?? '', 'ROLLBACK'), "got {$r['code']}");
            $r = $post('owner', '/api/sessions/close.php', ['session_id' => $Y]);
            check('owner closes the attendance: COMMIT, 3 absent', $r['code'] === 200 && str_contains($r['json']['message'] ?? '', '3 marked absent'),
                  $r['json']['message'] ?? '');
            check('session is closed', one('SELECT status FROM class_session WHERE session_id = ?', [$Y]) === 'closed');
            $r = $post('owner', '/api/schedules/delete.php', ['schedule_id' => $T]);
            check('a subject with sessions cannot be deleted', $r['code'] === 400 && str_contains($r['json']['message'] ?? '', 'RESTRICT'), "got {$r['code']}");
        }
    }
} catch (Throwable $e) {
    check('no unexpected error', false, $e->getMessage());
} finally {
    cleanup();
}

printf("\n%d passed, %d failed, %d skipped\n", $stats['pass'], $stats['fail'], $stats['skip']);
exit($stats['fail'] ? 1 : 0);
