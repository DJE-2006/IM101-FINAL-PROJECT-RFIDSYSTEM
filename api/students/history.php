<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET {q} -> one student's attendance history: q is the student ID or part of the name.
//   Several students match -> {matches: [{student_id, student_name, section_name}]} to pick from.
//   One student          -> {student, subjects: [per subject: counts + fn_attendance_rate], records: [every session]}
// Admins see every subject; instructors only the subjects they handle (fn_can_manage_schedule).
// Only closed sessions count (cancelled classes are left out, an open class is not over yet).
$me = require_role('admin', 'instructor');
$q = str_in('q', 100);
$from = str_in('date_from', 10, false);
$to   = str_in('date_to', 10, false);
foreach ([$from, $to] as $d) {
    if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) json_err('Dates must be YYYY-MM-DD');
}
$pdo = db();
try {
    if (ctype_digit($q)) {
        $st = $pdo->prepare('SELECT s.student_id, s.student_name, sec.section_name FROM student s
                               LEFT JOIN section sec ON sec.section_id = s.section_id WHERE s.student_id = ?');
        $st->execute([(int)$q]);
    } else {
        $st = $pdo->prepare('SELECT s.student_id, s.student_name, sec.section_name FROM student s
                               LEFT JOIN section sec ON sec.section_id = s.section_id
                              WHERE s.student_name LIKE ? ORDER BY s.student_name LIMIT 26');
        $st->execute(['%' . addcslashes($q, '%_\\') . '%']);
    }
    $found = $st->fetchAll();
    if (!$found) json_err('No student matches "' . $q . '"', 404);
    if (count($found) > 1) json_ok(['matches' => array_slice($found, 0, 25), 'more' => count($found) > 25]);
    $stu = $found[0];
    $sid = (int)$stu['student_id'];

    $range = ' AND (? IS NULL OR cs.session_date >= ?) AND (? IS NULL OR cs.session_date <= ?)';
    $rangeArgs = [$from, $from, $to, $to];

    $st = $pdo->prepare("SELECT sch.schedule_id, sch.subject_name, sch.day,
            TIME_FORMAT(sch.start_time, '%H:%i') AS start_time, TIME_FORMAT(sch.end_time, '%H:%i') AS end_time,
            u.instructor_name,
            COUNT(CASE WHEN a.status = 'Present' THEN 1 END) AS present,
            COUNT(CASE WHEN a.status = 'Late'    THEN 1 END) AS late,
            COUNT(CASE WHEN a.status = 'Absent'  THEN 1 END) AS absent,
            COUNT(CASE WHEN a.status = 'Excused' THEN 1 END) AS excused,
            fn_attendance_rate(ss.student_id, sch.schedule_id, ?, ?) AS rate
        FROM student_schedule ss
        JOIN schedule sch ON sch.schedule_id = ss.schedule_id
        LEFT JOIN app_user u ON u.user_id = sch.instructor_id
        LEFT JOIN class_session cs ON cs.schedule_id = sch.schedule_id AND cs.status = 'closed' $range
        LEFT JOIN attendance a ON a.session_id = cs.session_id AND a.student_id = ss.student_id
        WHERE ss.student_id = ? AND fn_can_manage_schedule(?, sch.schedule_id)
        GROUP BY sch.schedule_id, u.instructor_name
        ORDER BY sch.subject_name");
    $st->execute(array_merge([$from, $to], $rangeArgs, [$sid, (int)$me['user_id']]));
    $subjects = $st->fetchAll();
    foreach ($subjects as &$r) {
        $r['rate'] = (float)$r['rate'];
        $r['at_risk'] = $r['rate'] < 80 && ($r['present'] + $r['late'] + $r['absent']) > 0;
    }
    unset($r);

    $st = $pdo->prepare("SELECT cs.session_id, cs.session_date, cs.session_type, cs.exam_label, sch.subject_name,
            a.status, TIME_FORMAT(a.time_in, '%H:%i') AS time_in, TIME_FORMAT(a.time_out, '%H:%i') AS time_out,
            a.time_in_method, a.remarks,
            fn_minutes_late(COALESCE(cs.exam_start, sch.start_time), a.time_in) AS minutes_late
        FROM attendance a
        JOIN class_session cs ON cs.session_id = a.session_id
        JOIN schedule sch ON sch.schedule_id = cs.schedule_id
        WHERE a.student_id = ? AND cs.status = 'closed' AND fn_can_manage_schedule(?, sch.schedule_id) $range
        ORDER BY cs.session_date DESC, COALESCE(cs.exam_start, sch.start_time) DESC");
    $st->execute(array_merge([$sid, (int)$me['user_id']], $rangeArgs));
    $records = $st->fetchAll();
} catch (PDOException $e) { json_err(db_error($e), 500); }
json_ok(['student' => $stu, 'subjects' => $subjects, 'records' => $records]);
