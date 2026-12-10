<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {section_id}   (admins only)
// Deletes the section. Its students stay, without a section (fk_student_section
// ON DELETE SET NULL), and keep every subject they are enrolled in.
require_method('POST');
$me = require_role('admin');
$id = int_in('section_id');
$pdo = db();
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT sec.section_name, count(s.student_id) AS n
                           FROM section sec LEFT JOIN student s ON s.section_id = sec.section_id
                          WHERE sec.section_id = ? GROUP BY sec.section_id');
    $st->execute([$id]);
    $sec = $st->fetch();
    if (!$sec) { $pdo->rollBack(); json_err('Section not found', 404); }
    $pdo->prepare('DELETE FROM section WHERE section_id = ?')->execute([$id]);
    $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('section', 'DELETED', ?)")
        ->execute([mb_substr("Section $id {$sec['section_name']} deleted by user {$me['user_id']}; its {$sec['n']} students now have no section", 0, 255)]);
    $pdo->commit();
    json_ok(null, "Deleted {$sec['section_name']}. Its {$sec['n']} students now have no section.");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(db_error($e));
}
