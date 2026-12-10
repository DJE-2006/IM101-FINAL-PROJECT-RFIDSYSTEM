<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/sections.php';
// GET -> every section with its number of students. Instructors read it too: the class
// list dialog ticks a whole section at once. Members: api/students/list.php (section_id).
require_role('admin', 'instructor');
try {
    $rows = db()->query('SELECT sec.section_id, sec.section_name, sec.program, sec.year_level,
                                count(s.student_id)::int AS student_count
                           FROM section sec LEFT JOIN student s ON s.section_id = sec.section_id
                          GROUP BY sec.section_id
                          ORDER BY sec.program, sec.year_level, sec.section_name')->fetchAll();
} catch (PDOException $e) { json_err(db_error($e), 500); }
foreach ($rows as &$r) {
    $r['section_id'] = (int)$r['section_id'];
    $r['year_level'] = (int)$r['year_level'];
    $r['max'] = SECTION_MAX;
}
json_ok($rows);
