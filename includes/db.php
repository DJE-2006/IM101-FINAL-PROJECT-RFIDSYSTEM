<?php
// PDO connection to MariaDB / MySQL (XAMPP). Manage the database in phpMyAdmin.
$cfg = __DIR__ . '/config.php';
require_once file_exists($cfg) ? $cfg : __DIR__ . '/config.sample.php';

// Strict mode for this connection only (XAMPP's server default is not strict, and other
// databases on the same server may rely on that): bad values are refused, not trimmed.
const DB_SQL_MODE = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements, ints come back as ints
            PDO::MYSQL_ATTR_FOUND_ROWS   => true,    // rowCount() = rows matched, also when unchanged
        ]);
        // Asia/Manila (UTC+8, no daylight saving): CURDATE()/CURTIME()/NOW() and DATETIME columns
        $pdo->exec("SET time_zone = '+08:00', sql_mode = '" . DB_SQL_MODE . "'");
    }
    return $pdo;
}

// Turns a database error into a message for the user.
// MariaDB error codes: 1644 = SIGNAL from a trigger / procedure (the message is ours),
// 1062 = duplicate key, 1451/1452 = foreign key, 4025 = CHECK constraint.
function db_error(PDOException $e): string
{
    $code = (int)($e->errorInfo[1] ?? 0);
    $msg  = (string)($e->errorInfo[2] ?? $e->getMessage());
    return match (true) {
        $code === 1062 => 'That record already exists (duplicate value).',
        in_array($code, [1451, 1452, 1216, 1217], true)
                       => 'This record is still used by other records and cannot be changed or deleted.',
        $code === 4025 => 'Invalid value: ' . $msg,
        default        => $msg,
    };
}

// "?, ?, ?" for an IN (...) list. Pair it with db_ids() for the values.
// An empty list gives one placeholder bound to 0, which matches no row.
function db_in(array $ids): string
{
    return implode(', ', array_fill(0, max(1, count($ids)), '?'));
}

// The values for db_in(): the ids as ints, or [0] when the list is empty.
function db_ids(array $ids): array
{
    $ids = array_values(array_map('intval', $ids));
    return $ids ?: [0];
}

// Comma-separated id list for a procedure parameter: [1,2] -> '1,2'
function db_id_list(array $ids): string
{
    return implode(',', array_map('intval', $ids));
}

// CALLs a procedure that returns its answer in OUT parameters and gives them back by name:
//   db_call('CALL txn_close_session(?, ?, @p_result)', [5, 2])  ->  ['p_result' => 'COMMIT: ...']
// Every @name in the statement is read back after the CALL.
function db_call(string $sql, array $args = []): array
{
    $pdo = db();
    preg_match_all('/@([A-Za-z_][A-Za-z0-9_]*)/', $sql, $m);
    $outs = array_values(array_unique($m[1]));
    if ($outs) {   // start from NULL, so a value from an earlier CALL is never read back
        $pdo->exec('SET ' . implode(', ', array_map(fn($o) => "@$o = NULL", $outs)));
    }
    $st = $pdo->prepare($sql);
    $st->execute($args);
    do {
        if ($st->columnCount() > 0) $st->fetchAll();
    } while ($st->nextRowset());
    $st->closeCursor();
    if (!$outs) return [];
    return $pdo->query('SELECT ' . implode(', ', array_map(fn($o) => "@$o AS `$o`", $outs)))->fetch();
}
