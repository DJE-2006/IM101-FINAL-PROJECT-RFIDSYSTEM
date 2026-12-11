<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET {schedule_id, date_from?, date_to?} -> CALL sp_attendance_report (returns the rows)
require_role('admin', 'instructor');
$sid  = int_in('schedule_id');
$from = str_in('date_from', 10, false);
$to   = str_in('date_to', 10, false);
foreach ([$from, $to] as $d) {
    if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) json_err('Dates must be YYYY-MM-DD');
}
try {
    $st = db()->prepare('CALL sp_attendance_report(?, ?, ?)');
    $st->execute([$sid, $from, $to]);
    $rows = $st->fetchAll();
    $st->closeCursor();
} catch (PDOException $e) {
    json_err(db_error($e), 422);
}
foreach ($rows as &$r) {
    $r['rate'] = (float)$r['rate'];
    $r['at_risk'] = in_array($r['at_risk'], [true, 't', 1, '1'], true);
}
json_ok($rows);
