<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> counts for dashboards
require_role('admin', 'instructor');
json_ok(db()->query("SELECT
    (SELECT COUNT(*) FROM student)::int AS students,
    (SELECT COUNT(*) FROM schedule)::int AS schedules,
    (SELECT COUNT(*) FROM app_user)::int AS users,
    (SELECT COUNT(*) FROM class_session WHERE status = 'open')::int AS open_sessions,
    (SELECT COUNT(*) FROM attendance WHERE date = CURRENT_DATE AND status = 'Present')::int AS present_today,
    (SELECT COUNT(*) FROM attendance WHERE date = CURRENT_DATE AND status = 'Late')::int AS late_today,
    (SELECT COUNT(*) FROM attendance WHERE date = CURRENT_DATE AND status = 'Absent')::int AS absent_today")->fetch());
