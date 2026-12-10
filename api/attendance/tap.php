<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/kiosk.php';
// POST {rfid_uid, session_id?, kiosk_token | device_key}                  card tap (kiosk / ESP32)
// POST {method: "BARCODE", student_id, session_id?, kiosk_token}          ID card barcode scan
// POST {method: "MANUAL",  student_id, session_id?, kiosk_token}          ID number typed at the kiosk
//   -> CALL sp_process_rfid_tap(credential, session_id, method)
// No staff login (the kiosk is a shared device), but the tap must come from an activated
// kiosk (kiosk_token) or the ESP32 reader (device_key): see includes/kiosk.php.
// The method is always sent explicitly: an 8-digit student ID is also a valid hex card UID.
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
$method = strtoupper((string)(input()['method'] ?? 'RFID'));
if ($method === 'BARCODE') {
    if (!kiosk_barcode_enabled()) {
        json_err('ID barcode check-in is turned off. Please tap your RFID card.', 403, ['action' => 'BARCODE_OFF']);
    }
    $credential = preg_replace('/\D/', '', str_in('student_id', 50));   // scanners may add start/stop characters
    if (!preg_match('/^[0-9]{1,9}$/', $credential)) {
        json_err('That barcode is not a student ID number. Please scan again.', 200, ['action' => 'UNKNOWN']);
    }
} elseif ($method === 'MANUAL') {
    if (!kiosk_manual_enabled()) {
        json_err('Typing your school ID is turned off. Please tap your RFID card.', 403, ['action' => 'MANUAL_OFF']);
    }
    $credential = preg_replace('/[\s-]/', '', str_in('student_id', 50));   // 5984-2517 is fine, 5984x2517 is not
    if (!preg_match('/^[0-9]{1,9}$/', $credential)) {
        json_err('Type only the digits of your school ID number.', 200, ['action' => 'UNKNOWN']);
    }
} elseif ($method === 'RFID') {
    $credential = str_in('rfid_uid', 50);
} else {
    json_err('method must be RFID, BARCODE or MANUAL');
}
$session = int_in('session_id', false);   // optional: kiosk set to one classroom session
try {
    $st = db()->prepare('CALL sp_process_rfid_tap(?, ?::int, ?, NULL)');
    $st->execute([$credential, $session, $method]);
    $r = json_decode($st->fetchColumn(), true);
} catch (PDOException $e) { json_err(db_error($e), 500); }
if (!$r['ok']) json_err($r['message'], 200, $r);
json_ok($r, $r['message']);
