<?php
// Kiosk tokens: proof that a tap comes from a kiosk a staff member activated,
// not from any phone on the network that knows a card UID.
//   * Browser kiosk: a logged-in staff member opens the kiosk -> api/kiosk/activate.php
//     issues a token signed with KIOSK_SECRET, valid until the end of today.
//   * ESP32 reader: cannot log in, so it sends the fixed KIOSK_DEVICE_KEY instead.
// Both values live in includes/config.php. No database table: the HMAC signature
// is the proof. Changing KIOSK_SECRET cancels every token issued so far.
// Token format: base64url(JSON payload) . "." . base64url(HMAC-SHA256 of the payload)

function kiosk_b64(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function kiosk_secret(): ?string
{
    $s = defined('KIOSK_SECRET') ? (string)KIOSK_SECRET : '';
    return strlen($s) >= 32 ? $s : null;
}

function kiosk_device_key(): ?string
{
    $k = defined('KIOSK_DEVICE_KEY') ? (string)KIOSK_DEVICE_KEY : '';
    return strlen($k) >= 16 ? $k : null;
}

// New token for the given staff user, valid until 23:59:59 today (school time zone).
function kiosk_token_issue(array $user): array
{
    $secret = kiosk_secret() ?? throw new RuntimeException('KIOSK_SECRET is not set');
    $exp = (new DateTimeImmutable('tomorrow'))->getTimestamp() - 1;
    $payload = kiosk_b64(json_encode([
        'uid' => (int)$user['user_id'],
        'exp' => $exp,
        'n'   => bin2hex(random_bytes(8)),
    ]));
    $sig = kiosk_b64(hash_hmac('sha256', $payload, $secret, true));
    return ['token' => "$payload.$sig", 'expires' => $exp];
}

// Payload of a valid, unexpired token, or null.
function kiosk_token_check(string $token): ?array
{
    $secret = kiosk_secret();
    if ($secret === null || strlen($token) > 512 || substr_count($token, '.') !== 1) return null;
    [$payload, $sig] = explode('.', $token);
    $want = kiosk_b64(hash_hmac('sha256', $payload, $secret, true));
    if (!hash_equals($want, $sig)) return null;
    $data = json_decode((string)base64_decode(strtr($payload, '-_', '+/'), true), true);
    if (!is_array($data) || (int)($data['exp'] ?? 0) < time()) return null;
    return $data;
}

// ID barcode check-in at the kiosk (KIOSK_BARCODE_CHECKIN in config.php).
// Off unless switched on: a printed barcode is easier to copy than an RFID card.
function kiosk_barcode_enabled(): bool
{
    return defined('KIOSK_BARCODE_CHECKIN') && KIOSK_BARCODE_CHECKIN === true;
}

// Typing the school ID number at the kiosk (KIOSK_MANUAL_ID in config.php).
// Easiest of all to misuse (only the number is needed), so off unless switched on.
function kiosk_manual_enabled(): bool
{
    return defined('KIOSK_MANUAL_ID') && KIOSK_MANUAL_ID === true;
}

function kiosk_device_key_ok(string $key): bool
{
    $want = kiosk_device_key();
    return $want !== null && hash_equals($want, $key);
}
