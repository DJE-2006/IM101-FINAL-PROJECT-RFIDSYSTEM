<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/catalog.php';
// GET            -> {courses: [{course_id, course_code, course_name, subject_count, section_count}]}
// GET ?course_id -> also {subjects: [...]} of that course, in prospectus order (year, semester, code),
//                   each with label, units, credited, year_level, semester, schedule_count
// Admins and instructors (instructors pick subjects when they add their own classes).
require_role('admin', 'instructor');
$pdo = db();
$courseId = isset($_GET['course_id']) && $_GET['course_id'] !== '' ? (int)$_GET['course_id'] : null;
try {
    $courses = $pdo->query('SELECT c.course_id, c.course_code, c.course_name,
                                   (SELECT count(*) FROM course_subject cs WHERE cs.course_id = c.course_id) AS subject_count,
                                   (SELECT count(*) FROM section s WHERE s.program = c.course_code) AS section_count
                              FROM course c ORDER BY c.course_code')->fetchAll();
    foreach ($courses as &$c) {
        foreach (['course_id', 'subject_count', 'section_count'] as $k) $c[$k] = (int)$c[$k];
    }
    unset($c);
    $out = ['courses' => $courses];
    if ($courseId !== null) {
        $st = $pdo->prepare("SELECT s.subject_id, s.subject_code, s.title, s.units, s.credited, cs.year_level, cs.semester,
                                    (SELECT count(*) FROM schedule sc WHERE sc.subject_id = s.subject_id) AS schedule_count
                               FROM course_subject cs JOIN subject s ON s.subject_id = cs.subject_id
                              WHERE cs.course_id = ?
                              ORDER BY cs.year_level IS NULL, cs.year_level, FIELD(cs.semester, '1st', '2nd', 'Summer'), s.subject_code, s.title");
        $st->execute([$courseId]);
        $subjects = $st->fetchAll();
        foreach ($subjects as &$s) {
            $s['subject_id'] = (int)$s['subject_id'];
            $s['units'] = (float)$s['units'];
            $s['credited'] = (bool)(int)$s['credited'];
            $s['year_level'] = $s['year_level'] === null ? null : (int)$s['year_level'];
            $s['schedule_count'] = (int)$s['schedule_count'];
            $s['label'] = subject_label($s['subject_code'], $s['title']);
        }
        unset($s);
        $out['subjects'] = $subjects;
    }
} catch (PDOException $e) { json_err(db_error($e), 500); }
json_ok($out);
