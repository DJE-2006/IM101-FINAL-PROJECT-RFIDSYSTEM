<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/assign.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {schedule_id?, subject_id, day, start_time, end_time, room, instructor_id?} -> INSERT or UPDATE
// subject_id: the subject from the catalog of official HCDC subjects (no free typing); the schedule
//   shows its code + title (subject_name). Required for a new schedule. Left out when editing, the
//   schedule keeps its subject (also one typed before the catalog existed).
// Admin: any subject; instructor_id picks who handles it (empty = not assigned).
//   A change of instructor is logged (ASSIGNED / UNASSIGNED), like api/schedules/assign.php.
// Instructor: adds subjects they handle themselves; edits only those (fn_can_manage_schedule).
require_method('POST');
$me = require_role('admin', 'instructor');
$isAdmin = $me['role'] === 'admin';
$id    = int_in('schedule_id', false);
$subjectId = int_in('subject_id', false);
$day   = str_in('day', 20);
$start = str_in('start_time', 8);
$end   = str_in('end_time', 8);
$room  = str_in('room', 50, false) ?? 'TBA';
$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
if (!$id && !$subjectId) json_err('Pick the subject from the catalog (course, then subject)');
if (!in_array($day, $days, true)) json_err('Day must be Monday to Saturday');
$hhmm = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';
if (!preg_match($hhmm, $start) || !preg_match($hhmm, $end)) json_err('Times must be HH:MM');
if ($end <= $start) json_err('End time must be after start time');
if ($id) require_schedule_access($me, $id);
if ($subjectId) {
    $subj = catalog_subject(db(), $subjectId);
    if (!$subj) json_err('That subject is not in the catalog', 404);
    $name = subject_label($subj['subject_code'], $subj['title']);
} else {
    $st = db()->prepare('SELECT subject_name FROM schedule WHERE schedule_id = ?');
    $st->execute([$id]);
    $name = (string)$st->fetchColumn();
}

if ($isAdmin) {
    $owner = int_in('instructor_id', false);
    if (!assign_instructor_ok(db(), $owner)) json_err('Choose an instructor account to handle this subject');
} else {
    $owner = (int)$me['user_id'];
}

$pdo = db();
try {
    // Same day, overlapping time: one instructor cannot teach two classes at once,
    // and one room cannot hold two classes ('TBA' rooms are not checked).
    $st = $pdo->prepare("SELECT subject_name, TIME_FORMAT(start_time,'%H:%i') AS s, TIME_FORMAT(end_time,'%H:%i') AS e, room,
                                (instructor_id = ?) AS same_owner
                           FROM schedule
                          WHERE day = ? AND start_time < CAST(? AS TIME) AND end_time > CAST(? AS TIME)
                            AND NOT (schedule_id <=> ?)
                            AND (instructor_id = ? OR (UPPER(room) = UPPER(?) AND UPPER(room) <> 'TBA'))
                          ORDER BY start_time LIMIT 1");
    $st->execute([$owner, $day, $end, $start, $id, $owner, $room]);
    if ($c = $st->fetch()) {
        $who = in_array($c['same_owner'], [true, 't', 1, '1'], true)
            ? ($isAdmin ? 'that instructor already has ' : 'you already have ') . $c['subject_name']
            : $c['room'] . ' is already used by ' . $c['subject_name'];
        json_err("Time clash on $day: $who ({$c['s']}-{$c['e']}).", 409);
    }

    if ($id) {
        // an instructor keeps the subject; only an admin can hand it to someone else
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT instructor_id FROM schedule WHERE schedule_id = ? FOR UPDATE');
        $st->execute([$id]);
        $was = $st->fetchColumn();
        $was = ($was === null || $was === false) ? null : (int)$was;
        $args = [$name, $subjectId, $day, $start, $end, $room];
        if ($isAdmin) $args[] = $owner;
        $args[] = $id;
        $st = $pdo->prepare('UPDATE schedule SET subject_name=?, subject_id=COALESCE(?, subject_id), day=?, start_time=?, end_time=?, room=?'
                            . ($isAdmin ? ', instructor_id=?' : '') . ' WHERE schedule_id=?');
        $st->execute($args);
        if ($isAdmin) assign_audit($pdo, $id, $name, $was, $owner, (int)$me['user_id']);
        $pdo->commit();
        json_ok(['schedule_id' => $id], 'Schedule updated');
    }
    $pdo->beginTransaction();
    $st = $pdo->prepare('INSERT INTO schedule (subject_id, subject_name, day, start_time, end_time, room, instructor_id)
                         VALUES (?,?,?,?,?,?,?)');
    $st->execute([$subjectId, $name, $day, $start, $end, $room, $owner]);
    $newId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('schedule', 'ADDED', ?)")
        ->execute([mb_substr("Subject $newId $name ($day $start-$end, $room) added by user {$me['user_id']}", 0, 255)]);
    $pdo->commit();
    json_ok(['schedule_id' => $newId], $isAdmin ? 'Schedule added' : 'Subject added. Now add your students with the Students button.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(db_error($e));
}
