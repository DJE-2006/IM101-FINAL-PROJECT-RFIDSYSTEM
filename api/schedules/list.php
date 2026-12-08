<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> schedules with number of enrolled students
require_role('admin', 'instructor');
$rows = db()->query("SELECT sch.schedule_id, sch.subject_name, sch.day,
        to_char(sch.start_time, 'HH24:MI') AS start_time, to_char(sch.end_time, 'HH24:MI') AS end_time,
        sch.room, COUNT(ss.student_id)::int AS enrolled_count
    FROM schedule sch LEFT JOIN student_schedule ss ON ss.schedule_id = sch.schedule_id
    GROUP BY sch.schedule_id
    ORDER BY array_position(ARRAY['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday']::varchar[], sch.day), sch.start_time")->fetchAll();
json_ok($rows);
