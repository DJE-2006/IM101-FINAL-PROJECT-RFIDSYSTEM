<?php
// Section tests: the section maker (api/sections/make.php), the 45-student limit
// (trg_student_section_limit), moving a student on the student form
// (api/students/update.php), the lists and deleting a section.
// Runs against the database in includes/config.php.
//
// Run (from the project folder, with the web server running):
//   php -d extension=pdo_pgsql tests/sections_test.php
// Options (environment variables): BASE_URL (default http://localhost:8000),
//   ADMIN_PASS (default admin123), INSTRUCTOR_USER / INSTRUCTOR_PASS
//   (default itinstructor / instructor123, the seed demo instructor; only logs in).
//
// Creates up to 160 temporary students (IDs 970000001-970000160, names '... Tsec...') and
// sections of the made-up programs TSTSEC and TSTSEX, and deletes them at the end (also
// when a test fails). Real students and sections are never changed. The audit_log rows
// the tests cause are kept: the audit log is never deleted from.
// Exit code 0 = all passed, 1 = a test failed.

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // php -S serves this folder too

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/sections.php';

$BASE  = rtrim(getenv('BASE_URL') ?: 'http://localhost:8000', '/');
$APASS = getenv('ADMIN_PASS') ?: 'admin123';
$IUSER = getenv('INSTRUCTOR_USER') ?: 'itinstructor';
$IPASS = getenv('INSTRUCTOR_PASS') ?: 'instructor123';
$stats = ['pass' => 0, 'fail' => 0, 'skip' => 0];
const FIRST_ID = 970000001;
const HOW_MANY = 160;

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

function http(string $method, string $path, array $data = [], ?string $cookie = null): array
{
    global $BASE;
    $headers = ['Accept: application/json', 'Content-Type: application/json'];
    if ($cookie) $headers[] = "Cookie: $cookie";
    $opts = ['method' => $method, 'ignore_errors' => true, 'timeout' => 30, 'header' => ''];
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

function ids(int $from, int $count): array { return range(FIRST_ID + $from, FIRST_ID + $from + $count - 1); }
function sectionOf(int $student): ?string
{
    $v = one('SELECT sec.section_name FROM student s LEFT JOIN section sec ON sec.section_id = s.section_id WHERE s.student_id = ?', [$student]);
    return $v === null ? null : (string)$v;
}
function sectionId(string $name): ?int { $v = one('SELECT section_id FROM section WHERE section_name = ?', [$name]); return $v === null ? null : (int)$v; }
function members(string $name): int
{
    return (int)one('SELECT count(*) FROM student s JOIN section sec ON sec.section_id = s.section_id WHERE sec.section_name = ?', [$name]);
}
function testSections(): int { return (int)one("SELECT count(*) FROM section WHERE program IN ('TSTSEC', 'TSTSEX')"); }
function audits(): int { return (int)one('SELECT COALESCE(max(log_id), 0) FROM audit_log'); }
function auditsSince(int $from, string $action, string $like): int
{
    return (int)one('SELECT count(*) FROM audit_log WHERE log_id > ? AND action = ? AND details LIKE ?', [$from, $action, $like]);
}

try { db(); } catch (PDOException $e) { fwrite(STDERR, 'Cannot connect to the database: ' . db_error($e) . PHP_EOL); exit(1); }
if (http('GET', '/api/auth/me.php')['code'] === 0) { fwrite(STDERR, "Server not reachable at $BASE: start it first.\n"); exit(1); }
try { one('SELECT 1 FROM section LIMIT 1'); }
catch (PDOException $e) { fwrite(STDERR, "The section table is missing: run database/upgrade.sql first (migration 004).\n"); exit(1); }

function cleanup(): void
{
    run('DELETE FROM student WHERE student_id BETWEEN ? AND ?', [FIRST_ID, FIRST_ID + HOW_MANY - 1]);
    run("DELETE FROM section WHERE program IN ('TSTSEC', 'TSTSEX')");
}

echo "Section planning (includes/sections.php)\n";
check('surname key: "Dhruv Jae E. Guboc" sorts as guboc', str_starts_with(section_surname_key('Dhruv Jae E. Guboc'), 'guboc,'));
check('surname key: "Dela Cruz, Juan" sorts as dela cruz', str_starts_with(section_surname_key('Dela Cruz, Juan'), 'dela cruz,'));
check('surname key: "Jose P. Rizal Jr." sorts as rizal', str_starts_with(section_surname_key('Jose P. Rizal Jr.'), 'rizal,'));
$fake = fn($n) => array_map(fn($i) => ['student_id' => $i, 'student_name' => "Name Sur$i"], range(1, $n));
$sizes = fn($n) => array_map('count', section_plan($fake($n)));
check('45 students -> one section of 45', $sizes(45) === [45]);
check('46 students -> 23 + 23', $sizes(46) === [23, 23]);
check('90 students -> 45 + 45', $sizes(90) === [45, 45]);
check('100 students -> 34 + 33 + 33 (fewest sections, even sizes)', $sizes(100) === [34, 33, 33]);
check('no section is ever over 45 (1 to 300 students)', (function () use ($sizes) {
    for ($n = 1; $n <= 300; $n++) if (max($sizes($n)) > SECTION_MAX || count($sizes($n)) !== (int)ceil($n / SECTION_MAX)) return false;
    return true;
})());
$plan = section_plan([['student_id' => 1, 'student_name' => 'Ana Zamora'], ['student_id' => 2, 'student_name' => 'Zed Abad'],
                      ['student_id' => 3, 'student_name' => 'Mia Lim']]);
check('alphabetical by surname: Abad, Lim, Zamora', array_column($plan[0], 'student_id') === [2, 3, 1]);

$taken = (int)one('SELECT count(*) FROM student WHERE student_id BETWEEN ? AND ?', [FIRST_ID, FIRST_ID + HOW_MANY - 1]);
if ($taken > 0 || testSections() > 0) {
    fwrite(STDERR, "Test IDs 970000001-970000160 or TSTSEC/TSTSEX sections already exist: remove them first.\n");
    exit(1);
}

try {
    // 159 students whose surnames are in a different order from their IDs (the 160th ID is
    // kept free for the insert test below)
    $ins = db()->prepare('INSERT INTO student (student_id, student_name) VALUES (?, ?)');
    for ($i = 0; $i < HOW_MANY - 1; $i++) $ins->execute([FIRST_ID + $i, sprintf('Juan T. Tsec%03d', ($i * 37) % HOW_MANY)]);

    $jar = ['admin' => login('admin', $APASS), 'inst' => login($IUSER, $IPASS)];
    if (!$jar['admin']) throw new RuntimeException('admin login failed: check ADMIN_PASS');
    $make = fn(array $body, string $who = 'admin') => http('POST', '/api/sections/make.php', $body, $jar[$who]);
    $first100 = ids(0, 100);

    echo "\nMaking sections (api/sections/make.php)\n";
    $r = $make(['program' => 'TSTSEC', 'year_level' => 5, 'student_ids' => $first100, 'preview' => true]);
    $plan = $r['json']['data']['sections'] ?? [];
    check('preview: 100 students -> TSTSEC 5A, 5B, 5C with 34/33/33', $r['code'] === 200
          && array_column($plan, 'section_name') === ['TSTSEC 5A', 'TSTSEC 5B', 'TSTSEC 5C']
          && array_column($plan, 'student_count') === [34, 33, 33], $r['body']);
    check('preview saves nothing', testSections() === 0 && sectionOf(FIRST_ID) === null);

    if (!$jar['inst']) { $stats['skip']++; echo "  SKIP instructor refused (could not log in as $IUSER)\n"; }
    else {
        $r = $make(['program' => 'TSTSEC', 'year_level' => 5, 'student_ids' => $first100], 'inst');
        check('an instructor cannot make sections: 403', $r['code'] === 403 && testSections() === 0, $r['body']);
    }
    $r = $make(['program' => 'BS-IT', 'year_level' => 5, 'student_ids' => $first100]);
    check('program with a dash refused: 400', $r['code'] === 400 && testSections() === 0, $r['body']);
    $r = $make(['program' => 'TSTSEC', 'year_level' => 6, 'student_ids' => $first100]);
    check('year level 6 refused: 400', $r['code'] === 400 && testSections() === 0, $r['body']);
    $r = $make(['program' => 'TSTSEC', 'year_level' => 5, 'student_ids' => array_merge($first100, [FIRST_ID + HOW_MANY + 5000])]);
    check('an unknown student refuses the whole batch: 404, nothing made', $r['code'] === 404 && testSections() === 0, $r['body']);

    $before = audits();
    $r = $make(['program' => 'tstsec', 'year_level' => 5, 'student_ids' => $first100]);
    check('make: 200 (program in lower case is accepted as TSTSEC)', $r['code'] === 200, $r['body']);
    check('three sections of 34, 33, 33', members('TSTSEC 5A') === 34 && members('TSTSEC 5B') === 33 && members('TSTSEC 5C') === 33);
    check('every picked student is in one of them', (int)one('SELECT count(*) FROM student WHERE student_id = ANY(?::int[]) AND section_id IS NOT NULL', [pg_int_array($first100)]) === 100);
    $keys = fn($sec) => array_map('section_surname_key', db()->query("SELECT s.student_name FROM student s JOIN section sec ON sec.section_id = s.section_id
                                                                         WHERE sec.section_name = '$sec'")->fetchAll(PDO::FETCH_COLUMN));
    [$a, $b, $c] = [$keys('TSTSEC 5A'), $keys('TSTSEC 5B'), $keys('TSTSEC 5C')];
    check('alphabetical: all of 5A before 5B before 5C', max($a) < min($b) && max($b) < min($c));
    check('SECTIONS_MADE logged in audit_log', auditsSince($before, 'SECTIONS_MADE', '%TSTSEC 5A, TSTSEC 5B, TSTSEC 5C made with 100 students%') === 1);

    $r = $make(['program' => 'TSTSEC', 'year_level' => 5, 'student_ids' => array_merge(ids(100, 10), [FIRST_ID])]);
    check('a student already in a section refuses the batch: 409, nothing changed', $r['code'] === 409
          && testSections() === 3 && sectionOf(FIRST_ID + 100) === null, $r['body']);
    $r = $make(['program' => 'TSTSEC', 'year_level' => 5, 'student_ids' => ids(100, 10)]);
    check('letters continue: 10 more students -> TSTSEC 5D', $r['code'] === 200 && members('TSTSEC 5D') === 10, $r['body']);

    echo "\nThe 45-student limit (trg_student_section_limit)\n";
    run("INSERT INTO section (section_name, program, year_level) VALUES ('TSTSEX 1A', 'TSTSEX', 1), ('TSTSEX 1B', 'TSTSEX', 1)");
    $full = sectionId('TSTSEX 1A');
    $refused = function (string $sql, array $args) {
        try { run($sql, $args); return ''; } catch (PDOException $e) { return $e->getMessage(); }
    };
    $err = $refused('UPDATE student SET section_id = ? WHERE student_id = ANY(?::int[])', [$full, pg_int_array(ids(110, 46))]);
    check('46 students into an empty section in one UPDATE: refused', str_contains($err, 'is full'), $err);
    check('... and none of the 46 moved (all or nothing)', members('TSTSEX 1A') === 0);
    run('UPDATE student SET section_id = ? WHERE student_id = ANY(?::int[])', [$full, pg_int_array(ids(110, 45))]);
    check('45 students fit exactly', members('TSTSEX 1A') === 45);
    $err = $refused('UPDATE student SET section_id = ? WHERE student_id = ?', [$full, FIRST_ID + 155]);
    check('the 46th is refused with "Section TSTSEX 1A is full"', str_contains($err, 'Section TSTSEX 1A is full'), $err);
    $err = $refused('INSERT INTO student (student_id, student_name, section_id) VALUES (?, ?, ?)', [FIRST_ID + 159, 'Juan T. Tsec999', $full]);
    check('a new student straight into the full section is refused too', str_contains($err, 'is full'), $err);
    $err = $refused('UPDATE student SET student_name = student_name WHERE student_id = ?', [FIRST_ID + 110]);
    check('a member of the full section can still be edited', $err === '', $err);
    $err = $refused('UPDATE student SET section_id = NULL WHERE student_id = ?', [FIRST_ID + 110]);
    check('and can leave it; then one more fits', $err === '' && $refused('UPDATE student SET section_id = ? WHERE student_id = ?', [$full, FIRST_ID + 155]) === '');

    echo "\nMoving one student (api/students/update.php)\n";
    $upd = fn(int $id, $sec) => http('POST', '/api/students/update.php',
        ['student_id' => $id, 'student_name' => 'Juan T. Tsec' . ($id - FIRST_ID), 'rfid_uid' => '', 'section_id' => $sec], $jar['admin']);
    $other = sectionId('TSTSEX 1B');
    $before = audits();
    $r = $upd(FIRST_ID + 110, $other);
    check('move to TSTSEX 1B: 200', $r['code'] === 200 && sectionOf(FIRST_ID + 110) === 'TSTSEX 1B', $r['body']);
    check('SECTION_CHANGED logged', auditsSince($before, 'SECTION_CHANGED', 'Student ' . (FIRST_ID + 110) . ' moved from (no section) to TSTSEX 1B%') === 1);
    $r = $upd(FIRST_ID + 110, $full);
    check('move into the full TSTSEX 1A: refused, still in 1B', $r['code'] !== 200 && str_contains((string)($r['json']['message'] ?? ''), 'full')
          && sectionOf(FIRST_ID + 110) === 'TSTSEX 1B', $r['body']);
    $r = $upd(FIRST_ID + 110, 999999999);
    check('unknown section: 404', $r['code'] === 404 && sectionOf(FIRST_ID + 110) === 'TSTSEX 1B', $r['body']);
    $before = audits();
    $r = $upd(FIRST_ID + 110, $other);
    check('saving without a change logs nothing', $r['code'] === 200 && audits() === $before, $r['body']);
    $r = $upd(FIRST_ID + 110, null);
    check('section_id null removes the section', $r['code'] === 200 && sectionOf(FIRST_ID + 110) === null, $r['body']);
    $r = http('POST', '/api/students/update.php', ['student_id' => FIRST_ID, 'student_name' => 'Juan T. Tsec000', 'rfid_uid' => ''], $jar['admin']);
    check('an update without section_id keeps the section', $r['code'] === 200 && sectionOf(FIRST_ID) !== null, $r['body']);

    echo "\nLists\n";
    $r = http('GET', '/api/sections/list.php', [], $jar['admin']);
    $byName = array_column($r['json']['data'] ?? [], null, 'section_name');
    check('sections/list: counts and the limit of 45', ($byName['TSTSEC 5A']['student_count'] ?? -1) === 34
          && ($byName['TSTSEX 1A']['student_count'] ?? -1) === 45 && ($byName['TSTSEX 1A']['max'] ?? 0) === 45, $r['body']);
    if ($jar['inst']) check('instructors can read sections/list', http('GET', '/api/sections/list.php', [], $jar['inst'])['code'] === 200);
    $r = http('GET', '/api/students/list.php', [], $jar['admin']);
    $st = array_column($r['json']['data'] ?? [], null, 'student_id');
    check('students/list gives section_id and section_name', isset($st[FIRST_ID]) && is_int($st[FIRST_ID]['section_id'])
          && str_starts_with((string)$st[FIRST_ID]['section_name'], 'TSTSEC 5')
          && isset($st[FIRST_ID + 110]) && $st[FIRST_ID + 110]['section_id'] === null && $st[FIRST_ID + 110]['section_name'] === null);

    echo "\nDeleting a section (api/sections/delete.php)\n";
    $sid = sectionId('TSTSEC 5D');
    if ($jar['inst']) {
        $r = http('POST', '/api/sections/delete.php', ['section_id' => $sid], $jar['inst']);
        check('an instructor cannot delete it: 403', $r['code'] === 403 && sectionId('TSTSEC 5D') === $sid, $r['body']);
    }
    $before = audits();
    $r = http('POST', '/api/sections/delete.php', ['section_id' => $sid], $jar['admin']);
    check('admin deletes TSTSEC 5D: 200', $r['code'] === 200 && sectionId('TSTSEC 5D') === null, $r['body']);
    check('its 10 students stay, now without a section (ON DELETE SET NULL)',
          (int)one('SELECT count(*) FROM student WHERE student_id = ANY(?::int[]) AND section_id IS NULL', [pg_int_array(ids(100, 10))]) === 10);
    check('DELETED logged', auditsSince($before, 'DELETED', '%TSTSEC 5D deleted%its 10 students%') === 1);
    $r = http('POST', '/api/sections/delete.php', ['section_id' => $sid], $jar['admin']);
    check('deleting it again: 404', $r['code'] === 404, $r['body']);
} catch (Throwable $e) {
    check('test run', false, $e->getMessage());
} finally {
    cleanup();
    check('temporary data removed', testSections() === 0
          && (int)one('SELECT count(*) FROM student WHERE student_id BETWEEN ? AND ?', [FIRST_ID, FIRST_ID + HOW_MANY - 1]) === 0);
}

echo "\n{$stats['pass']} passed, {$stats['fail']} failed, {$stats['skip']} skipped\n";
exit($stats['fail'] ? 1 : 0);
