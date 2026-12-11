<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> counts for dashboards
require_role('admin', 'instructor');
json_ok(db()->query("SELECT
    (SELECT COUNT(*) FROM student) AS students,
    (SELECT COUNT(*) FROM schedule) AS schedules,
    (SELECT COUNT(*) FROM app_user) AS users,
    (SELECT COUNT(*) FROM class_session WHERE status = 'open') AS open_sessions,
    (SELECT COUNT(*) FROM attendance WHERE date = CURDATE() AND status = 'Present') AS present_today,
    (SELECT COUNT(*) FROM attendance WHERE date = CURDATE() AND status = 'Late') AS late_today,
    (SELECT COUNT(*) FROM attendance WHERE date = CURDATE() AND status = 'Absent') AS absent_today")->fetch());
