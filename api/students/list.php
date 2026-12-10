<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET [q] -> students with their enrolled schedule ids and their section (null = none)
require_role('admin', 'instructor');
$q = '%' . (input()['q'] ?? '') . '%';
$st = db()->prepare("SELECT s.student_id, s.student_name, s.rfid_uid, s.section_id, sec.section_name,
        COALESCE(array_to_json(array_agg(ss.schedule_id ORDER BY ss.schedule_id) FILTER (WHERE ss.schedule_id IS NOT NULL)), '[]') AS schedule_ids
    FROM student s LEFT JOIN student_schedule ss ON ss.student_id = s.student_id
    LEFT JOIN section sec ON sec.section_id = s.section_id
    WHERE s.student_name ILIKE ? OR s.student_id::text LIKE ? OR s.rfid_uid ILIKE ?
    GROUP BY s.student_id, sec.section_id ORDER BY s.student_name");
$st->execute([$q, $q, $q]);
$rows = $st->fetchAll();
foreach ($rows as &$r) {
    $r['schedule_ids'] = json_decode($r['schedule_ids']);
    $r['section_id'] = $r['section_id'] === null ? null : (int)$r['section_id'];
}
json_ok($rows);
