<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {session_id, reason} -> cancels an open class session (holiday, class suspension, no class).
// A cancelled class takes no more taps (sp_process_rfid_tap looks for open sessions only), marks
// nobody absent (txn_close_session refuses it) and is left out of reports and attendance rates.
// Taps already recorded stay in the table but do not count. It cannot be reopened that day.
// Only the session's owner or an admin (fn_can_manage_session).
require_method('POST');
$me = require_role('admin', 'instructor');
$sid = int_in('session_id');
$reason = str_in('reason', 100);
require_session_access($me, $sid);
$pdo = db();
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT status FROM class_session WHERE session_id = ? FOR UPDATE');
    $st->execute([$sid]);
    $status = $st->fetchColumn();
    if ($status !== 'open') {
        $pdo->rollBack();
        json_err($status === 'cancelled' ? 'This class was already cancelled'
                                         : 'Only an open class can be cancelled; this one is already closed', 422);
    }
    $pdo->prepare("UPDATE class_session SET status = 'cancelled', cancel_reason = ? WHERE session_id = ?")
        ->execute([$reason, $sid]);
    $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('class_session', 'CANCELLED', ?)")
        ->execute([mb_substr("Session $sid cancelled by " . $me['username'] . ": $reason", 0, 255)]);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(db_error($e), 422);
}
json_ok(['session_id' => $sid], 'Class cancelled. Nobody is marked absent and it is left out of the reports.');
