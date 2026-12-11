<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {subject_id, course_id?}   (admins only)
// With course_id: removes the subject from that course's list only (it stays in the catalog).
// Without: deletes the subject from the catalog and every course. A subject used by a schedule
// cannot be deleted (fk_schedule_subject ON DELETE RESTRICT). Logged in audit_log.
require_method('POST');
$me = require_role('admin');
$id = int_in('subject_id');
$courseId = int_in('course_id', false);
$pdo = db();
try {
    $pdo->beginTransaction();
    $s = catalog_subject($pdo, $id);
    if (!$s) { $pdo->rollBack(); json_err('Subject not found', 404); }
    $label = subject_label($s['subject_code'], $s['title']);
    if ($courseId) {
        $st = $pdo->prepare('SELECT c.course_code FROM course_subject cs JOIN course c ON c.course_id = cs.course_id
                              WHERE cs.course_id = ? AND cs.subject_id = ?');
        $st->execute([$courseId, $id]);
        $course = $st->fetchColumn();
        if ($course === false) { $pdo->rollBack(); json_err('That subject is not in this course', 404); }
        $pdo->prepare('DELETE FROM course_subject WHERE course_id = ? AND subject_id = ?')->execute([$courseId, $id]);
        catalog_audit($pdo, 'subject', 'REMOVED', "Subject $id $label removed from $course by user {$me['user_id']}");
        $pdo->commit();
        json_ok(null, "Removed $label from $course. It stays in the catalog.");
    }
    $st = $pdo->prepare('SELECT count(*) FROM schedule WHERE subject_id = ?');
    $st->execute([$id]);
    if (($n = (int)$st->fetchColumn()) > 0) {
        $pdo->rollBack();
        json_err("$label is used by $n schedule" . ($n === 1 ? '' : 's') . '. Change or delete them on the Schedules page first.', 409);
    }
    $pdo->prepare('DELETE FROM subject WHERE subject_id = ?')->execute([$id]);
    catalog_audit($pdo, 'subject', 'DELETED', "Subject $id $label deleted from the catalog by user {$me['user_id']}");
    $pdo->commit();
    json_ok(null, "Deleted $label from the catalog.");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(catalog_error($e), 409);
}
