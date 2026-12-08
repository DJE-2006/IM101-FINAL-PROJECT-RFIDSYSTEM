<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/kiosk.php';
// POST -> {token, expires, by}: a logged-in staff member activates the kiosk on this browser.
// The token lets api/attendance/tap.php accept taps from this device until the end of today,
// even after the staff member logs out.
require_method('POST');
$me = require_role('admin', 'instructor');
if (kiosk_secret() === null) {
    json_err('Kiosk security is not set up: add KIOSK_SECRET (at least 32 characters) to includes/config.php', 503);
}
$t = kiosk_token_issue($me);
$by = $me['instructor_name'] ?: $me['username'];
try {
    db()->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('kiosk', 'ACTIVATED', ?)")
        ->execute([sprintf('Kiosk activated by %s until %s', $me['username'], date('Y-m-d H:i', $t['expires']))]);
} catch (PDOException $e) { json_err(db_error($e), 500); }
json_ok($t + ['by' => $by], 'Kiosk activated');
