<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET [status] -> sessions this user may manage (fn_can_manage_session:
// admins see all, instructors only their own)
$me = require_role('admin', 'instructor');
// On an exam day the exam's own time and room (when set) replace the schedule's.
$sql = "SELECT cs.session_id, cs.schedule_id, sch.subject_name, sch.day, coalesce(cs.exam_room, sch.room) AS room,
        TIME_FORMAT(coalesce(cs.exam_start, sch.start_time),'%H:%i') AS start_time,
        TIME_FORMAT(coalesce(cs.exam_end, sch.end_time),'%H:%i') AS end_time,
        cs.session_type, cs.exam_label,
        cs.session_date, cs.status, cs.cancel_reason, cs.instructor_id, u.instructor_name,
        (SELECT COUNT(*) FROM attendance a WHERE a.session_id = cs.session_id AND a.status IN ('Present', 'Late')) AS present_count,
        (SELECT COUNT(*) FROM student_schedule ss WHERE ss.schedule_id = cs.schedule_id) AS enrolled_count
    FROM class_session cs
    JOIN schedule sch ON sch.schedule_id = cs.schedule_id
    JOIN app_user u ON u.user_id = cs.instructor_id
    WHERE fn_can_manage_session(?, cs.session_id)";
$args = [$me['user_id']];
$status = input()['status'] ?? '';
if (in_array($status, ['open', 'closed', 'cancelled'], true)) { $sql .= ' AND cs.status = ?'; $args[] = $status; }
$sql .= ' ORDER BY cs.session_date DESC, coalesce(cs.exam_start, sch.start_time) DESC';
$st = db()->prepare($sql);
$st->execute($args);
json_ok($st->fetchAll());
