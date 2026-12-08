<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {student_id} -> DELETE (enrollments and attendance cascade)
require_method('POST');
require_role('admin');
$id = int_in('student_id');
try {
    $st = db()->prepare('DELETE FROM student WHERE student_id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) json_err('Student not found', 404);
    db()->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('student','DELETED', ?)")
        ->execute(["Student $id deleted"]);
} catch (PDOException $e) { json_err(db_error($e)); }
json_ok(null, 'Student deleted');
