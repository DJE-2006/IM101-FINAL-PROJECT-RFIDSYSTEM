<?php
// Runs a .sql file through PDO the way phpMyAdmin and the mysql client do, including
// DELIMITER lines (used around triggers, procedures and functions).
// A statement ends at a line that ends with the current delimiter (outside -- comments).

function run_sql_file(PDO $db, string $file, ?callable $edit = null): int
{
    $sql = file_get_contents($file);
    if ($sql === false) throw new RuntimeException("Cannot read $file");
    if ($edit) $sql = $edit($sql);
    $delim = ';';
    $buf = '';
    $n = 0;
    foreach (preg_split('/\R/', $sql) as $line) {
        if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $line, $m)) { $delim = $m[1]; continue; }
        $buf .= $line . "\n";
        $t = rtrim($line);
        if (!str_starts_with(ltrim($t), '--') && str_ends_with($t, $delim)) {
            $stmt = trim(substr(rtrim($buf), 0, -strlen($delim)));
            if ($stmt !== '') { $db->exec($stmt); $n++; }
            $buf = '';
        }
    }
    if (trim(preg_replace('/^\s*--.*$/m', '', $buf)) !== '') {
        throw new RuntimeException("$file: last statement has no closing $delim");
    }
    return $n;
}
