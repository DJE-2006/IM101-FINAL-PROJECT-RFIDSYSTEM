<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {student_id, student_name, rfid_uid?, schedule_ids[]?} -> UPDATE (fires trg_student_after_update)
// Empty rfid_uid removes the card (lost card); a UID given later assigns one.
require_method('POST');
require_role('admin');
$id   = int_in('student_id');
$name = str_in('student_name', 100);
$uid  = rfid_uid_in($id);
$sched = input()['schedule_ids'] ?? null;
$pdo = db();
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('UPDATE student SET student_name = ?, rfid_uid = ? WHERE student_id = ?');
    $st->execute([$name, $uid, $id]);
    if ($st->rowCount() === 0) { $pdo->rollBack(); json_err('Student not found', 404); }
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
