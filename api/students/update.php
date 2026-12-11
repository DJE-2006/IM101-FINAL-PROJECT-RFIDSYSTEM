<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/sections.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {student_id, student_name, rfid_uid?, schedule_ids[]?, section? | section_id?} -> UPDATE (fires trg_student_after_update)
// Empty rfid_uid removes the card (lost card); a UID given later assigns one.
// section, when sent: the section as typed on the student form, e.g. "1A" (BSIT 1A) or
// "BSCS 2B"; empty = no section. A section that does not exist yet is made.
// section_id, when sent instead: an existing section's id (null = none).
// A full section (45) is refused by trg_student_section_limit; a move is logged in audit_log.
require_method('POST');
require_role('admin');
$id   = int_in('student_id');
$name = str_in('student_name', 100);
$uid  = rfid_uid_in($id);
$sched = input()['schedule_ids'] ?? null;
$typed = array_key_exists('section', input());
$setSection = $typed || array_key_exists('section_id', input());
$section = (!$typed && $setSection) ? int_in('section_id', false) : null;
$sec = null;
if ($typed) {
    $secText = str_in('section', 20, false);
    if ($secText !== null && ($sec = section_parse($secText)) === null) {
        json_err('Section must be the year and the letter, e.g. 1A (1st year, section A), or with the program, e.g. BSCS 2B');
    }
}
$pdo = db();
if ($sec !== null && !catalog_course_exists($pdo, $sec[0])) {
    json_err("Program {$sec[0]} is not in the catalog. Pick a program from the list.", 404);
}
if ($section !== null) {
    $st = $pdo->prepare('SELECT 1 FROM section WHERE section_id = ?');
    $st->execute([$section]);
    if (!$st->fetchColumn()) json_err('Section not found', 404);
}
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('UPDATE student SET student_name = ?, rfid_uid = ? WHERE student_id = ?');
    $st->execute([$name, $uid, $id]);
    if ($st->rowCount() === 0) { $pdo->rollBack(); json_err('Student not found', 404); }
    if ($sec !== null) $section = section_get_or_create($pdo, $sec, (int)current_user()['user_id']);
    if ($setSection) {
        $st = $pdo->prepare('SELECT sec.section_name FROM student s LEFT JOIN section sec ON sec.section_id = s.section_id
                              WHERE s.student_id = ?');
        $st->execute([$id]);
        $was = $st->fetchColumn();
        $st = $pdo->prepare('UPDATE student SET section_id = ? WHERE student_id = ? AND NOT (section_id <=> ?)');
        $st->execute([$section, $id, $section]);
        if ($st->rowCount() > 0) {
            $now = null;
            if ($section !== null) {
                $q = $pdo->prepare('SELECT section_name FROM section WHERE section_id = ?');
                $q->execute([$section]);
                $now = $q->fetchColumn();
            }
            $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('student', 'SECTION_CHANGED', ?)")
                ->execute([mb_substr("Student $id moved from " . ($was ?: '(no section)') . ' to ' . ($now ?: '(no section)')
                                     . ' by user ' . current_user()['user_id'], 0, 255)]);
        }
    }
    if (is_array($sched)) {
        $pdo->prepare('DELETE FROM student_schedule WHERE student_id = ?')->execute([$id]);
        $ins = $pdo->prepare('INSERT INTO student_schedule (student_id, schedule_id) VALUES (?, ?)');
        foreach ($sched as $s) $ins->execute([$id, (int)$s]);
    }
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(str_contains($e->getMessage(), 'uq_student_rfid_uid') ? 'That RFID card is already assigned to another student' : db_error($e));
}
json_ok(null, 'Student updated');
