<?php
// One-time move of the data from PostgreSQL (the old Supabase database, or its local
// copy) into MariaDB / MySQL (XAMPP). Command line only.
//
//   set PGPASSWORD=...        (the Postgres password; never put it on the command line)
//   php scripts/import_from_postgres.php --pg-host=127.0.0.1 --pg-port=5432 --pg-db=im101_rfid --pg-user=postgres
//        [--target=rfid_attendance_system] [--replace]
//   For Supabase add --pg-sslmode=require and use the Session pooler host and user.
//
// The MariaDB server, user and password come from includes/config.php (DB_HOST, DB_PORT,
// DB_USER, DB_PASS); --target is the database to fill (default DB_NAME).
// Steps:
//   1. creates the target database if needed; refuses to touch one that already holds
//      data unless --replace is given (then every table is dropped and rebuilt)
//   2. database/schema.sql: tables, keys, CHECKs, indexes (no triggers yet, so the rows
//      come over exactly as they are: statuses, closed sessions, times)
//   3. copies the 8 tables in foreign-key order; times stay Asia/Manila
//   4. AUTO_INCREMENT continues after the old sequences, so ids of deleted rows are never
//      given out again (audit_log rows name them)
//   5. creates the functions, triggers and procedures (database/objects/)
//   6. compares every row of every table on both sides and prints the counts
// Needs the pdo_pgsql and pdo_mysql PHP extensions (both ship with XAMPP's PHP).

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$opt = getopt('', ['pg-host:', 'pg-port:', 'pg-db:', 'pg-user:', 'pg-sslmode:', 'target:', 'replace']);
$root = dirname(__DIR__);
require $root . '/includes/config.php';
require __DIR__ . '/sql_file.php';
foreach (['pdo_pgsql', 'pdo_mysql'] as $ext) {
    if (!extension_loaded($ext)) fail("PHP extension $ext is not loaded (php -d extension=$ext ...)");
}
$pgHost = $opt['pg-host'] ?? '127.0.0.1';
$pgPort = $opt['pg-port'] ?? '5432';
$pgDb   = $opt['pg-db'] ?? 'im101_rfid';
$pgUser = $opt['pg-user'] ?? 'postgres';
$pgSsl  = $opt['pg-sslmode'] ?? 'disable';
$target = $opt['target'] ?? DB_NAME;
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $target)) fail('--target must be letters, digits or _');
$pgPass = getenv('PGPASSWORD');
if ($pgPass === false) fail('Set PGPASSWORD to the Postgres password first');

const TABLES = [   // foreign-key order: parents first
    'app_user'         => ['user_id', ['user_id', 'username', 'password', 'role', 'instructor_name', 'created_at']],
    'section'          => ['section_id', ['section_id', 'section_name', 'program', 'year_level', 'created_at']],
    'student'          => ['student_id', ['student_id', 'student_name', 'rfid_uid', 'created_at', 'section_id']],
    'schedule'         => ['schedule_id', ['schedule_id', 'subject_name', 'day', 'start_time', 'end_time', 'room', 'instructor_id']],
    'student_schedule' => [null, ['student_id', 'schedule_id']],
    'class_session'    => ['session_id', ['session_id', 'schedule_id', 'session_date', 'instructor_id', 'status',
                                          'session_type', 'exam_label', 'exam_start', 'exam_end', 'exam_room']],
    'attendance'       => ['attendance_id', ['attendance_id', 'student_id', 'session_id', 'date', 'time_in', 'time_out',
                                             'status', 'time_in_method']],
    'audit_log'        => ['log_id', ['log_id', 'table_name', 'action', 'details', 'logged_at']],
];
const TIMESTAMPS = ['created_at', 'logged_at'];
const TIMES = ['start_time', 'end_time', 'exam_start', 'exam_end', 'time_in', 'time_out'];
const DATES = ['session_date', 'date'];
const OBJECTS = [  // same order as database/build.sh
    'functions/fn_minutes_late.sql', 'functions/fn_is_late.sql', 'functions/fn_attendance_rate.sql',
    'functions/fn_can_manage_session.sql', 'functions/fn_can_manage_schedule.sql',
    'triggers/*.sql', 'transactions/*.sql', 'procedures/*.sql',
];

function fail(string $msg): never { fwrite(STDERR, "ERROR: $msg\n"); exit(1); }
function say(string $msg): void { echo $msg, PHP_EOL; }

// Same text on both sides: Manila wall-clock time, HH:MM:SS, YYYY-MM-DD.
function pg_expr(string $c): string
{
    if (in_array($c, TIMESTAMPS, true)) return "to_char($c AT TIME ZONE 'Asia/Manila', 'YYYY-MM-DD HH24:MI:SS') AS $c";
    if (in_array($c, TIMES, true)) return "to_char($c, 'HH24:MI:SS') AS $c";
    if (in_array($c, DATES, true)) return "to_char($c, 'YYYY-MM-DD') AS $c";
    return "$c::text AS $c";
}
function my_expr(string $c): string
{
    if (in_array($c, TIMESTAMPS, true)) return "DATE_FORMAT($c, '%Y-%m-%d %H:%i:%s') AS $c";
    if (in_array($c, TIMES, true)) return "TIME_FORMAT($c, '%H:%i:%s') AS $c";
    if (in_array($c, DATES, true)) return "DATE_FORMAT($c, '%Y-%m-%d') AS $c";
    return "CAST($c AS CHAR) AS $c";
}
function rows(PDO $db, string $table, array $cols, callable $expr, string $order): array
{
    return $db->query('SELECT ' . implode(', ', array_map($expr, $cols)) . " FROM $table ORDER BY $order")
              ->fetchAll(PDO::FETCH_NUM);
}

// ---- connect
$pg = new PDO("pgsql:host=$pgHost;port=$pgPort;dbname=$pgDb;sslmode=$pgSsl", $pgUser, $pgPass,
              [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pg->exec("SET TIME ZONE 'Asia/Manila'");
$my = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT), DB_USER, DB_PASS,
              [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$my->exec("SET time_zone = '+08:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
say("From PostgreSQL $pgDb on $pgHost:$pgPort to MariaDB/MySQL $target on " . DB_HOST . ':' . DB_PORT);

// ---- 1. target database: new, empty, or --replace
$my->exec("CREATE DATABASE IF NOT EXISTS `$target` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$my->exec("USE `$target`");
$have = $my->query("SELECT TABLE_NAME, TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()")
           ->fetchAll(PDO::FETCH_KEY_PAIR);
foreach (array_intersect(array_keys(TABLES), array_keys($have)) as $t) {
    if ((int)$my->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() > 0 && !isset($opt['replace'])) {
        fail("$target.$t already has rows. Nothing was changed. Use --replace to drop and rebuild every table.");
    }
}

// ---- 2. tables (drops the 8 tables if they exist)
run_sql_file($my, "$root/database/schema.sql");
say('schema.sql: tables, keys, CHECKs and indexes created');

// ---- 3. rows
$my->beginTransaction();
foreach (TABLES as $t => [$pk, $cols]) {
    $src = $pg->query('SELECT ' . implode(', ', array_map('pg_expr', $cols)) . " FROM $t ORDER BY " . ($pk ?? implode(', ', $cols)));
    $ins = $my->prepare("INSERT INTO $t (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')');
    $n = 0;
    while ($r = $src->fetch(PDO::FETCH_NUM)) { $ins->execute($r); $n++; }
    say(sprintf('  %-17s %5d rows copied', $t, $n));
}
$my->commit();

// ---- 4. AUTO_INCREMENT after the old sequences
foreach (TABLES as $t => [$pk, $cols]) {
    if ($pk === null || $t === 'student') continue;   // student_id is the school ID, not a sequence
    $seq = $pg->query("SELECT last_value FROM pg_sequences WHERE schemaname = 'public' AND sequencename = '{$t}_{$pk}_seq'")->fetchColumn();
    $max = (int)$my->query("SELECT COALESCE(MAX($pk), 0) FROM $t")->fetchColumn();
    $next = max($max, (int)$seq) + 1;
    $my->exec("ALTER TABLE $t AUTO_INCREMENT = $next");
    say(sprintf('  %-17s next id %d', $t, $next));
}

// ---- 5. functions, triggers, procedures
$n = 0;
foreach (OBJECTS as $pattern) {
    foreach (glob("$root/database/objects/$pattern") as $f) { run_sql_file($my, $f); $n++; }
}
say("objects: $n files loaded (functions, triggers, procedures)");

// ---- 6. compare every row
$bad = 0;
foreach (TABLES as $t => [$pk, $cols]) {
    $order = $pk ?? implode(', ', $cols);
    $a = rows($pg, $t, $cols, 'pg_expr', $order);
    $b = rows($my, $t, $cols, 'my_expr', $order);
    $same = $a === $b;
    if (!$same) $bad++;
    say(sprintf('  %-17s Postgres %5d  MariaDB %5d  %s', $t, count($a), count($b), $same ? 'identical' : 'DIFFERENT'));
}
if ($bad) fail("$bad table(s) differ");
say('Done: every row matches.');
