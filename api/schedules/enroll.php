<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET  {schedule_id}                         -> enrolled student ids
// POST {schedule_id, student_ids[], mode?}   -> mode 'replace' (default): the class list becomes exactly these
//                                               mode 'add': add these students, keep everyone already enrolled
// Admins: any subject. Instructors: only subjects they handle (fn_can_manage_schedule).
$me = require_role('admin', 'instructor');
$id = int_in('schedule_id');
require_schedule_access($me, $id);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $st = db()->prepare('SELECT student_id FROM student_schedule WHERE schedule_id = ? ORDER BY student_id');
    $st->execute([$id]);
    json_ok(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
}
require_method('POST');

$mode = input()['mode'] ?? 'replace';
if (!in_array($mode, ['replace', 'add'], true)) json_err("mode must be 'replace' or 'add'");
$raw = input()['student_ids'] ?? [];
if (!is_array($raw)) json_err('student_ids must be a list');
$ids = [];
foreach ($raw as $s) {
    if (!is_numeric($s) || (int)$s != $s || (int)$s <= 0) json_err('student_ids must be positive whole numbers');
    $ids[(int)$s] = true;
}
$ids = array_keys($ids);                 // duplicates removed
if ($mode === 'add' && !$ids) json_err('Select at least one student');

$pdo = db();
try {
    if ($ids) {
        $st = $pdo->prepare('SELECT student_id FROM student WHERE student_id IN (' . db_in($ids) . ')');
        $st->execute(db_ids($ids));
        $unknown = array_diff($ids, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
        if ($unknown) json_err('Unknown student ID(s): ' . implode(', ', array_slice($unknown, 0, 10)));
    }
    $pdo->beginTransaction();
    if ($mode === 'replace') $pdo->prepare('DELETE FROM student_schedule WHERE schedule_id = ?')->execute([$id]);
    // add only the ones not enrolled yet (the others are left as they are)
    $ins = $pdo->prepare('INSERT INTO student_schedule (student_id, schedule_id)
                          SELECT ?, ? FROM DUAL
                           WHERE NOT EXISTS (SELECT 1 FROM student_schedule WHERE student_id = ? AND schedule_id = ?)');
    $added = 0;
    foreach ($ids as $s) { $ins->execute([$s, $id, $s, $id]); $added += $ins->rowCount(); }
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(db_error($e));
}
if ($mode === 'replace') json_ok(['added' => $added], count($ids) . ' student(s) enrolled');
$already = count($ids) - $added;
json_ok(['added' => $added, 'already' => $already],
        "$added student(s) added to the class" . ($already ? ", $already already enrolled" : ''));
