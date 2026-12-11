<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {course_id?, course_code, course_name}   (admins only) -> add or edit a course.
// The code of a course that has sections cannot change (section names are built from it:
// fk_section_course ON UPDATE RESTRICT). Logged in audit_log.
require_method('POST');
$me = require_role('admin');
$id   = int_in('course_id', false);
$code = strtoupper(str_in('course_code', 10));
$name = str_in('course_name', 150);
if (!preg_match('/^[A-Z]{2,10}$/', $code)) json_err('Course code must be 2 to 10 capital letters, e.g. BSIT');
if (mb_strlen($name) < 3) json_err('Enter the course name');
$pdo = db();
try {
    $pdo->beginTransaction();
    if ($id) {
        $st = $pdo->prepare('SELECT course_code, course_name FROM course WHERE course_id = ? FOR UPDATE');
        $st->execute([$id]);
        $was = $st->fetch();
        if (!$was) { $pdo->rollBack(); json_err('Course not found', 404); }
        if ($was['course_code'] !== $code) {
            $st = $pdo->prepare('SELECT count(*) FROM section WHERE program = ?');
            $st->execute([$was['course_code']]);
            if ((int)$st->fetchColumn() > 0) {
                $pdo->rollBack();
                json_err("The code {$was['course_code']} is used by sections (e.g. {$was['course_code']} 1A), so it cannot change. You can still change the name.", 409);
            }
        }
        $pdo->prepare('UPDATE course SET course_code = ?, course_name = ? WHERE course_id = ?')->execute([$code, $name, $id]);
        catalog_audit($pdo, 'course', 'UPDATED', "Course $id {$was['course_code']} ({$was['course_name']}) changed to $code ($name) by user {$me['user_id']}");
        $pdo->commit();
        json_ok(['course_id' => $id], "Course $code saved");
    }
    $pdo->prepare('INSERT INTO course (course_code, course_name) VALUES (?, ?)')->execute([$code, $name]);
    $id = (int)$pdo->lastInsertId();
    catalog_audit($pdo, 'course', 'ADDED', "Course $id $code ($name) added by user {$me['user_id']}");
    $pdo->commit();
    json_ok(['course_id' => $id], "Course $code added");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(catalog_error($e), 409);
}
