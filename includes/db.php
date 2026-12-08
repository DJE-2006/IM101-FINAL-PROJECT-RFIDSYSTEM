<?php
// PDO connection to PostgreSQL (Supabase).
$cfg = __DIR__ . '/config.php';
require_once file_exists($cfg) ? $cfg : __DIR__ . '/config.sample.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s', DB_HOST, DB_PORT, DB_NAME, DB_SSLMODE);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // simple-query protocol: lets CALL'ed procedures run COMMIT/ROLLBACK
            // and works with the Supabase pooler
            PDO::ATTR_EMULATE_PREPARES   => true,
        ]);
        $pdo->exec("SET TIME ZONE 'Asia/Manila'");
    }
    return $pdo;
}

// Turns "SQLSTATE[P0001]: Raise exception: 7 ERROR:  message\nCONTEXT..." into "message"
function db_error(PDOException $e): string
{
    $msg = $e->getMessage();
    if (preg_match('/ERROR:\s+(.*?)(\n|$)/s', $msg, $m)) {
        $msg = $m[1];
    }
    if (str_contains($msg, 'duplicate key')) return 'That record already exists (duplicate value).';
    if (str_contains($msg, 'violates foreign key')) return 'This record is still used by other records and cannot be changed or deleted.';
    if (str_contains($msg, 'violates check constraint')) return 'Invalid value: ' . $msg;
    return $msg;
}

// PostgreSQL int array literal from a PHP list: [1,2] -> '{1,2}'
function pg_int_array(array $ids): string
{
    return '{' . implode(',', array_map('intval', $ids)) . '}';
}
