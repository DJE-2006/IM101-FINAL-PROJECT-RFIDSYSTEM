<?php
// Helper for run.bat (command line only). The fiddly parts live here, in PHP,
// instead of in cmd quoting:
//
//   php scripts\launcher.php config        makes includes\config.php from config.sample.php if it
//                                          is missing, and fills an empty KIOSK_SECRET with a random
//                                          value (otherwise the kiosk refuses every tap)
//   php scripts\launcher.php dbstate       exit 0 = database up to date, 10 = no database yet,
//                                          11 = older version (run upgrade.sql), 2 = cannot connect
//   php scripts\launcher.php health URL    exit 0 = URL is THIS copy of the app (api/health.php),
//                                          1 = something else answers there, 2 = nothing answers
//
// Schema version: each migration leaves a marker that this copy checks for. upgrade.sql only runs
// when one of THIS copy's markers is missing, so an older copy of the app (which knows fewer
// markers) never "upgrades" a newer database back to its old triggers and procedures.
// New migration? Add its marker to MARKERS below ({db} = the database name, ? = the same name as a value).
// Every marker query must return a count: 0 = that migration is missing.

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }   // php -S serves this folder too

const ROOT = __DIR__ . '/..';
const MARKERS = [
    '001 course catalog'          => "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'course'",
    '002 HCDC courses loaded'     => "SELECT COUNT(*) FROM {db}.audit_log WHERE table_name = 'catalog' AND action = 'LOADED' AND ? <> ''",
    '003 section course key'      => "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND CONSTRAINT_NAME = 'fk_section_course'",
    '004 excused/cancel/lockout'  => "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'app_user' AND COLUMN_NAME = 'locked_until'",
];

// Same look as run.bat: one leading space, coloured tags when the console supports it.
function out(string $line): void {
    static $color = null;
    if ($color === null) $color = function_exists('sapi_windows_vt100_support') && @sapi_windows_vt100_support(STDOUT, true);
    $line = ' ' . ltrim($line);
    if ($color) $line = strtr($line, ['[ok]' => "\e[92m[ok]\e[0m", '[+]' => "\e[96m[+]\e[0m",
                                     '[..]' => "\e[93m[..]\e[0m", '[X]' => "\e[91m[X]\e[0m"]);
    echo $line, PHP_EOL;
}

$cmd = $argv[1] ?? '';

if ($cmd === 'config') {
    $cfg = ROOT . '/includes/config.php';
    $made = false;
    if (!is_file($cfg)) {
        if (!copy(ROOT . '/includes/config.sample.php', $cfg)) { out('  [X] Could not create includes\config.php'); exit(1); }
        $made = true;
    }
    $text = (string)file_get_contents($cfg);
    // define('KIOSK_SECRET', getenv('KIOSK_SECRET') ?: '');   or   define('KIOSK_SECRET', '');
    $re = "/define\\(\\s*'KIOSK_SECRET'\\s*,\\s*(getenv\\('KIOSK_SECRET'\\)\\s*\\?:\\s*)?''\\s*\\)/";
    $filled = false;
    if (preg_match($re, $text)) {
        $secret = bin2hex(random_bytes(32));
        $text = preg_replace($re, "define('KIOSK_SECRET', getenv('KIOSK_SECRET') ?: '$secret')", $text, 1);
        if (file_put_contents($cfg, $text) === false) { out('  [X] Could not write includes\config.php'); exit(1); }
        $filled = true;
    }
    out($made ? '  [+] Made includes\config.php (XAMPP defaults: user root, no password).'
              : '  [ok] includes\config.php found.');
    if ($filled) out('  [+] Made a kiosk secret, so the kiosk can be activated.');
    exit(0);
}

if ($cmd === 'dbstate') {
    require ROOT . '/includes/config.php';
    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT), DB_USER, DB_PASS,
                       [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    } catch (PDOException $e) { out('  [X] Cannot connect to MySQL: ' . $e->getMessage()); exit(2); }
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
    $st->execute([DB_NAME]);
    if (!(int)$st->fetchColumn()) exit(10);
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', DB_NAME)) { out('  [X] Odd database name in config.php: ' . DB_NAME); exit(2); }
    $missing = [];
    foreach (MARKERS as $name => $sql) {
        try {
            $st = $pdo->prepare(str_replace('{db}', '`' . DB_NAME . '`', $sql));
            $st->execute([DB_NAME]);
            if (!(int)$st->fetchColumn()) $missing[] = $name;
        } catch (PDOException $e) { $missing[] = $name; }   // e.g. a table that does not exist yet
    }
    if ($missing) { out('  [..] Database ' . DB_NAME . ' is missing: ' . implode(', ', $missing)); exit(11); }
    exit(0);
}

if ($cmd === 'health') {
    $url = rtrim($argv[2] ?? '', '/') . '/api/health.php';
    $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => true]]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) exit(2);
    $j = json_decode($body, true);
    $mine = sha1(strtolower((string)realpath(ROOT)));
    exit(is_array($j) && ($j['app'] ?? '') === 'rfid-attendance' && ($j['dir'] ?? '') === $mine ? 0 : 1);
}

out('Usage: php scripts\launcher.php config | dbstate | health URL');
exit(64);
