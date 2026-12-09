<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {schedule_id, exam?, exam_label?, exam_start?, exam_end?, exam_room?} -> CALL sp_start_session
// exam = true starts an exam-day session: exam_label is required, the time and
// room are optional (empty = the class schedule's).
require_method('POST');
$me = require_role('admin', 'instructor');
$sid = int_in('schedule_id');
$exam = filter_var(input()['exam'] ?? false, FILTER_VALIDATE_BOOLEAN);
$label = $xStart = $xEnd = $xRoom = null;
if ($exam) {
    $label  = str_in('exam_label', 50);
    $xRoom  = str_in('exam_room', 50, false);
    $xStart = str_in('exam_start', 8, false);
    $xEnd   = str_in('exam_end', 8, false);
    foreach (['exam_start' => $xStart, 'exam_end' => $xEnd] as $k => $v) {
        if ($v !== null && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v)) json_err("$k must be HH:MM");
    }
}
try {
    $st = db()->prepare('CALL sp_start_session(?, ?, NULL, NULL, ?, ?::time, ?::time, ?)');
    $st->execute([$sid, $me['user_id'], $label, $xStart, $xEnd, $xRoom]);
    $r = $st->fetch();
} catch (PDOException $e) { json_err(db_error($e), 422); }
json_ok(['session_id' => (int)$r['p_session_id'], 'message' => $r['p_message']], $r['p_message']);
