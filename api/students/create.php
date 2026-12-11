<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/sections.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {student_id, student_name, rfid_uid?, schedule_ids[], section?} -> CALL txn_register_student
// rfid_uid may be empty: the student has no card yet and checks in with the ID barcode.
// section (optional): year and letter, e.g. "1A" (BSIT 1A), or "BSCS 2B". A section that
// does not exist yet is made; a full one (45) is refused before anything is saved.
require_method('POST');
$me = require_role('admin');
$id   = int_in('student_id');
$name = str_in('student_name', 100);
$uid  = rfid_uid_in($id);
$sched = input()['schedule_ids'] ?? [];
if (!is_array($sched)) json_err('schedule_ids must be a list');
$secText = str_in('section', 20, false);
$sec = null;
if ($secText !== null) {
    $sec = section_parse($secText);
    if ($sec === null) json_err('Section must be the year and the letter, e.g. 1A (1st year, section A), or with the program, e.g. BSCS 2B');
}
$pdo = db();
if ($sec !== null && !catalog_course_exists($pdo, $sec[0])) {
    json_err("Program {$sec[0]} is not in the catalog. Pick a program from the list.", 404);
}
try {
    if ($sec !== null && section_members($pdo, $sec[3]) >= SECTION_MAX) {
        json_err("Section {$sec[3]} is full (" . SECTION_MAX . ' students). Nothing was saved.', 409);
    }
    $result = (string)db_call('CALL txn_register_student(?, ?, ?, ?, @p_result)',
                              [$id, $name, $uid, db_id_list($sched)])['p_result'];
} catch (PDOException $e) { json_err(db_error($e), 500); }
if (str_starts_with($result, 'ROLLBACK')) json_err($result, 422, ['result' => $result]);

if ($sec !== null) {
    try {
        $pdo->beginTransaction();
        $sid = section_get_or_create($pdo, $sec, (int)$me['user_id']);
        $pdo->prepare('UPDATE student SET section_id = ? WHERE student_id = ?')->execute([$sid, $id]);
        $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('student', 'SECTION_CHANGED', ?)")
            ->execute([mb_substr("Student $id moved from (no section) to {$sec[3]} by user {$me['user_id']}", 0, 255)]);
        $pdo->commit();
    } catch (PDOException $e) {
        // the student is saved; only the section failed (e.g. it filled up a moment ago)
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_ok(['result' => $result, 'section' => null], "$result. The section was NOT set: " . db_error($e) . ' Edit the student to pick another section.');
    }
    $result .= "; section {$sec[3]}";
}
json_ok(['result' => $result, 'section' => $sec[3] ?? null], $result);
