<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {subject_id?, course_id?, subject_code, title, units, credited?, year_level?, semester?}   (admins only)
// Add (no subject_id; course_id required): puts the subject in the course's list. A subject with the
//   same code and title already in the catalog is reused (shared subjects such as Comm 101).
// Edit (subject_id): changes the subject everywhere; with course_id also its year and semester in
//   that course. Schedules of the subject show the new code and title at once.
// Logged in audit_log.
require_method('POST');
$me = require_role('admin');
$id       = int_in('subject_id', false);
$courseId = int_in('course_id', false);
$code     = preg_replace('/\s+/', ' ', str_in('subject_code', 30));
$title    = preg_replace('/\s+/', ' ', str_in('title', 150));
$unitsIn  = input()['units'] ?? 3;
$credited = filter_var(input()['credited'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
$year     = int_in('year_level', false);
$sem      = str_in('semester', 10, false);
if (mb_strlen($code) < 2) json_err('Enter the subject code, e.g. IM 101');
if (mb_strlen($title) < 2) json_err('Enter the subject title');
if (!is_numeric($unitsIn) || $unitsIn < 0 || $unitsIn > 60) json_err('Units must be a number from 0 to 60');
$units = round((float)$unitsIn, 1);
if ($year !== null && $year > 5) json_err('Year level must be 1 to 5');
if ($sem !== null && !in_array($sem, SEMESTERS, true)) json_err('Semester must be 1st, 2nd or Summer');
if (!$id && !$courseId) json_err('Pick the course to add the subject to');
$pdo = db();
try {
    $pdo->beginTransaction();
    $course = null;
    if ($courseId) {
        $st = $pdo->prepare('SELECT course_code FROM course WHERE course_id = ?');
        $st->execute([$courseId]);
        $course = $st->fetchColumn();
        if ($course === false) { $pdo->rollBack(); json_err('Course not found', 404); }
    }
    $label = subject_label($code, $title);
    if ($id) {
        $was = catalog_subject($pdo, $id);
        if (!$was) { $pdo->rollBack(); json_err('Subject not found', 404); }
        $pdo->prepare('UPDATE subject SET subject_code = ?, title = ?, units = ?, credited = ? WHERE subject_id = ?')
            ->execute([$code, $title, $units, $credited, $id]);
        if ($courseId) {
            $st = $pdo->prepare('UPDATE course_subject SET year_level = ?, semester = ? WHERE course_id = ? AND subject_id = ?');
            $st->execute([$year, $sem, $courseId, $id]);
        }
        $st = $pdo->prepare('UPDATE schedule SET subject_name = ? WHERE subject_id = ?');
        $st->execute([$label, $id]);
        $n = $st->rowCount();
        catalog_audit($pdo, 'subject', 'UPDATED', 'Subject ' . $id . ' ' . subject_label($was['subject_code'], $was['title'])
                      . " changed to $label ({$units} units) by user {$me['user_id']}" . ($n ? "; $n schedule(s) renamed" : ''));
        $pdo->commit();
        json_ok(['subject_id' => $id], "Saved $label" . ($n ? ". $n schedule" . ($n === 1 ? '' : 's') . ' now show the new name.' : ''));
    }
    $st = $pdo->prepare('SELECT subject_id FROM subject WHERE subject_code = ? AND title = ?');
    $st->execute([$code, $title]);
    $id = $st->fetchColumn();
    $reused = $id !== false;
    if (!$reused) {
        $pdo->prepare('INSERT INTO subject (subject_code, title, units, credited) VALUES (?, ?, ?, ?)')
            ->execute([$code, $title, $units, $credited]);
        $id = $pdo->lastInsertId();
    }
    $id = (int)$id;
    $st = $pdo->prepare('SELECT 1 FROM course_subject WHERE course_id = ? AND subject_id = ?');
    $st->execute([$courseId, $id]);
    if ($st->fetchColumn()) { $pdo->rollBack(); json_err("$label is already in $course", 409); }
    $pdo->prepare('INSERT INTO course_subject (course_id, subject_id, year_level, semester) VALUES (?, ?, ?, ?)')
        ->execute([$courseId, $id, $year, $sem]);
    catalog_audit($pdo, 'subject', 'ADDED', "Subject $id $label added to $course by user {$me['user_id']}" . ($reused ? ' (already in the catalog)' : ''));
    $pdo->commit();
    json_ok(['subject_id' => $id, 'reused' => $reused], "Added $label to $course" . ($reused ? ' (it was already in the catalog)' : ''));
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(catalog_error($e), 409);
}
