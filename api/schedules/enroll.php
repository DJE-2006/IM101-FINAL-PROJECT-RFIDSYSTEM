<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET {schedule_id} -> enrolled student ids; POST {schedule_id, student_ids[]} -> replace class list
require_role('admin');
$id = int_in('schedule_id');
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $st = db()->prepare('SELECT student_id FROM student_schedule WHERE schedule_id = ? ORDER BY student_id');
    $st->execute([$id]);
    json_ok(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
}
$ids = input()['student_ids'] ?? [];
if (!is_array($ids)) json_err('student_ids must be a list');
$pdo = db();
try {
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM student_schedule WHERE schedule_id = ?')->execute([$id]);
    $ins = $pdo->prepare('INSERT INTO student_schedule (student_id, schedule_id) VALUES (?, ?)');
    foreach ($ids as $s) $ins->execute([(int)$s, $id]);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(db_error($e));
}
json_ok(null, count($ids) . ' student(s) enrolled');
