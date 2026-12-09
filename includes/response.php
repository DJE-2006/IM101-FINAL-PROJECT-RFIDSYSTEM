<?php
// JSON helpers shared by every api/ endpoint.
header('Content-Type: application/json; charset=utf-8');

function json_ok($data = null, string $message = ''): void
{
    echo json_encode(['ok' => true, 'data' => $data, 'message' => $message]);
    exit;
}

function json_err(string $message, int $code = 400, $data = null): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'message' => $message, 'data' => $data]);
    exit;
}

// Request body (JSON or form) merged with query string.
function input(): array
{
    static $in = null;
    if ($in === null) {
        $raw = file_get_contents('php://input');
        $body = json_decode($raw ?: '[]', true);
        if (!is_array($body)) $body = $_POST;
        $in = array_merge($_GET, $body);
    }
    return $in;
}

function str_in(string $key, int $max = 255, bool $required = true): ?string
{
    $v = trim((string)(input()[$key] ?? ''));
    if ($v === '') {
        if ($required) json_err("$key is required");
        return null;
    }
    if (mb_strlen($v) > $max) json_err("$key must be at most $max characters");
    return $v;
}

function int_in(string $key, bool $required = true): ?int
{
    $v = input()[$key] ?? null;
    if ($v === null || $v === '') {
        if ($required) json_err("$key is required");
        return null;
    }
    if (!is_numeric($v) || (int)$v != $v || (int)$v <= 0) json_err("$key must be a positive whole number");
    return (int)$v;
}

// Optional RFID card UID for a student: null = no card yet (the student checks in
// with the ID card barcode). Rejects a UID equal to the student ID, which is what
// lands in the field when the ID barcode is scanned there by mistake.
function rfid_uid_in(int $studentId): ?string
{
    $raw = str_in('rfid_uid', 50, false);
    if ($raw === null) return null;
    $uid = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $raw));
    if (strlen($uid) < 4) json_err('RFID UID must have at least 4 hex characters (0-9, A-F), or be left empty');
    if ($uid === (string)$studentId) {
        json_err('The card UID is the same as the student ID: that is the ID barcode, not the RFID card. Tap the RFID card instead.');
    }
    return $uid;
}

function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) json_err('Method not allowed', 405);
}
