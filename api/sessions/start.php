<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {schedule_id} -> CALL sp_start_session
require_method('POST');
$me = require_role('admin', 'instructor');
$sid = int_in('schedule_id');
try {
    $st = db()->prepare('CALL sp_start_session(?, ?, NULL, NULL)');
    $st->execute([$sid, $me['user_id']]);
    $r = $st->fetch();
} catch (PDOException $e) { json_err(db_error($e), 422); }
json_ok(['session_id' => (int)$r['p_session_id'], 'message' => $r['p_message']], $r['p_message']);
