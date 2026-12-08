<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET {schedule_id, date_from?, date_to?} -> CALL sp_attendance_report + FETCH ALL
require_role('admin', 'instructor');
$sid  = int_in('schedule_id');
$from = str_in('date_from', 10, false);
$to   = str_in('date_to', 10, false);
foreach ([$from, $to] as $d) {
    if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) json_err('Dates must be YYYY-MM-DD');
}
$pdo = db();
try {
    $pdo->beginTransaction();               // a cursor only lives inside a transaction
    $st = $pdo->prepare("CALL sp_attendance_report(?, ?::date, ?::date, 'rpt')");
    $st->execute([$sid, $from, $to]);
    $rows = $pdo->query('FETCH ALL FROM rpt')->fetchAll();
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(db_error($e), 422);
}
foreach ($rows as &$r) {
    $r['rate'] = (float)$r['rate'];
    $r['at_risk'] = in_array($r['at_risk'], [true, 't', 1, '1'], true);
}
json_ok($rows);
