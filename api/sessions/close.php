<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {session_id} -> CALL txn_close_session
require_method('POST');
$me = require_role('admin', 'instructor');
$sid = int_in('session_id');
try {
    $st = db()->prepare('CALL txn_close_session(?, ?, NULL)');
    $st->execute([$sid, $me['user_id']]);
    $result = $st->fetchColumn();
} catch (PDOException $e) { json_err(db_error($e), 500); }
if (str_starts_with($result, 'ROLLBACK')) json_err($result, 422, ['result' => $result]);
json_ok(['result' => $result], $result);
