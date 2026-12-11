<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET {session_id} -> attendance of one session (uses fn_minutes_late)
// Only the session's owner or an admin (fn_can_manage_session).
$me = require_role('admin', 'instructor');
$sid = int_in('session_id');
require_session_access($me, $sid);
$st = db()->prepare("SELECT a.attendance_id, a.student_id, s.student_name, a.date,
        TIME_FORMAT(a.time_in,'%H:%i:%s') AS time_in, TIME_FORMAT(a.time_out,'%H:%i:%s') AS time_out,
        a.status, a.time_in_method, a.remarks, sch.subject_name,
        fn_minutes_late(coalesce(cs.exam_start, sch.start_time), a.time_in) AS minutes_late
    FROM attendance a
    JOIN student s        ON s.student_id = a.student_id
    JOIN class_session cs ON cs.session_id = a.session_id
    JOIN schedule sch     ON sch.schedule_id = cs.schedule_id
    WHERE a.session_id = ?
    ORDER BY a.time_in IS NULL, a.time_in, s.student_name");
$st->execute([$sid]);
json_ok($st->fetchAll());
