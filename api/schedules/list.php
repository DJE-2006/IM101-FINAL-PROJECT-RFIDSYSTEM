<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> schedules with number of enrolled students, who handles each one, and
// can_edit (fn_can_manage_schedule: admins all, instructors the ones they handle)
$me = require_role('admin', 'instructor');
$st = db()->prepare("SELECT sch.schedule_id, sch.subject_name, sch.day,
        to_char(sch.start_time, 'HH24:MI') AS start_time, to_char(sch.end_time, 'HH24:MI') AS end_time,
        sch.room, sch.instructor_id, u.instructor_name,
        fn_can_manage_schedule(?, sch.schedule_id) AS can_edit,
        COUNT(ss.student_id)::int AS enrolled_count
    FROM schedule sch
    LEFT JOIN app_user u ON u.user_id = sch.instructor_id
    LEFT JOIN student_schedule ss ON ss.schedule_id = sch.schedule_id
    GROUP BY sch.schedule_id, u.instructor_name
    ORDER BY array_position(ARRAY['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday']::varchar[], sch.day), sch.start_time");
$st->execute([(int)$me['user_id']]);
$rows = $st->fetchAll();
foreach ($rows as &$r) {
    $r['can_edit'] = in_array($r['can_edit'], [true, 't', 1, '1'], true);
    $r['instructor_id'] = $r['instructor_id'] === null ? null : (int)$r['instructor_id'];
}
unset($r);
json_ok($rows);
