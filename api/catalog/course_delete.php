<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {course_id}   (admins only) -> deletes a course and its subject list (course_subject,
// ON DELETE CASCADE). The subjects stay in the catalog. A course that has sections cannot be
// deleted (fk_section_course ON DELETE RESTRICT). Logged in audit_log.
require_method('POST');
$me = require_role('admin');
$id = int_in('course_id');
$pdo = db();
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT course_code, course_name FROM course WHERE course_id = ? FOR UPDATE');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) { $pdo->rollBack(); json_err('Course not found', 404); }
    $st = $pdo->prepare('SELECT count(*) FROM section WHERE program = ?');
    $st->execute([$c['course_code']]);
    if (($n = (int)$st->fetchColumn()) > 0) {
        $pdo->rollBack();
        json_err("{$c['course_code']} has $n section" . ($n === 1 ? '' : 's') . '. Delete or empty them on the Sections page first.', 409);
    }
    $pdo->prepare('DELETE FROM course WHERE course_id = ?')->execute([$id]);
    catalog_audit($pdo, 'course', 'DELETED', "Course $id {$c['course_code']} ({$c['course_name']}) deleted by user {$me['user_id']}");
    $pdo->commit();
    json_ok(null, "Deleted {$c['course_code']}. Its subjects stay in the catalog.");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(catalog_error($e), 409);
}
