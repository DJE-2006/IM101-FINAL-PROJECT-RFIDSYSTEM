<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/kiosk.php';
// POST {rfid_uid, session_id?, kiosk_token | device_key} -> CALL sp_process_rfid_tap (kiosk / ESP32).
// No staff login (the kiosk is a shared device), but the tap must come from an activated
// kiosk (kiosk_token) or the ESP32 reader (device_key): see includes/kiosk.php.
require_method('POST');
$token = input()['kiosk_token'] ?? '';
$key   = input()['device_key'] ?? '';
$fromKiosk = (is_string($token) && kiosk_token_check($token) !== null)
          || (is_string($key) && kiosk_device_key_ok($key));
if (!$fromKiosk) {
    if (kiosk_secret() === null && kiosk_device_key() === null) {
        json_err('Kiosk security is not set up: add KIOSK_SECRET to includes/config.php', 503, ['action' => 'KIOSK_LOCKED']);
    }
    json_err('This kiosk is not activated. A staff member must log in and open the kiosk on this device.', 403, ['action' => 'KIOSK_LOCKED']);
}
$uid = str_in('rfid_uid', 50);
$session = int_in('session_id', false);   // optional: kiosk set to one classroom session
try {
    $st = db()->prepare('CALL sp_process_rfid_tap(?, ?::int, NULL)');
    $st->execute([$uid, $session]);
    $r = json_decode($st->fetchColumn(), true);
} catch (PDOException $e) { json_err(db_error($e), 500); }
if (!$r['ok']) json_err($r['message'], 200, $r);
json_ok($r, $r['message']);
