<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST {schedule_id?, subject_name, day, start_time, end_time, room} -> INSERT or UPDATE
require_method('POST');
require_role('admin');
$id    = int_in('schedule_id', false);
$name  = str_in('subject_name', 100);
$day   = str_in('day', 20);
$start = str_in('start_time', 8);
$end   = str_in('end_time', 8);
$room  = str_in('room', 50, false) ?? 'TBA';
$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
if (!in_array($day, $days, true)) json_err('Day must be Monday to Saturday');
if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $start) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $end)) json_err('Times must be HH:MM');
if ($end <= $start) json_err('End time must be after start time');
try {
    if ($id) {
        $st = db()->prepare('UPDATE schedule SET subject_name=?, day=?, start_time=?, end_time=?, room=? WHERE schedule_id=?');
        $st->execute([$name, $day, $start, $end, $room, $id]);
        if ($st->rowCount() === 0) json_err('Schedule not found', 404);
        json_ok(['schedule_id' => $id], 'Schedule updated');
    }
    $st = db()->prepare('INSERT INTO schedule (subject_name, day, start_time, end_time, room) VALUES (?,?,?,?,?) RETURNING schedule_id');
    $st->execute([$name, $day, $start, $end, $room]);
    json_ok(['schedule_id' => (int)$st->fetchColumn()], 'Schedule added');
} catch (PDOException $e) { json_err(db_error($e)); }
