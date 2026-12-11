<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/sections.php';
require_once __DIR__ . '/../../includes/catalog.php';
// POST {program, year_level, student_ids: [int, ...], preview?: bool}   (admins only)
// Section maker: puts the students into new sections of at most 45, alphabetical by
// surname, as few sections as possible with even sizes, lettered after the existing
// ones (BSIT 2A exists -> BSIT 2B, 2C, ...). All or nothing. Students already in a
// section are refused (move them on the student form instead).
// preview: true returns the same plan and saves nothing.
require_method('POST');
$me = require_role('admin');

$program = strtoupper(str_in('program', 10));
if (!preg_match('/^[A-Z]{2,10}$/', $program)) json_err('Program must be 2 to 10 letters, e.g. BSIT');
if (!catalog_course_exists(db(), $program)) json_err("Program $program is not in the catalog. Add it on the Courses & Subjects page first.", 404);
$year = int_in('year_level');
if ($year > 5) json_err('Year level must be 1 to 5');
$raw = input()['student_ids'] ?? null;
if (!is_array($raw) || !$raw) json_err('Pick the students to put in sections');
if (count($raw) > 2000) json_err('At most 2000 students at a time');
$ids = [];
foreach ($raw as $v) {
    if (!is_numeric($v) || (int)$v != $v || (int)$v <= 0) json_err('student_ids must be positive whole numbers');
    $ids[(int)$v] = true;
}
$ids = array_keys($ids);
$preview = filter_var(input()['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);

$pdo = db();
try {
    $pdo->beginTransaction();
    // one maker at a time per program and year, so two admins never take the same letters
    // (a named lock; MariaDB releases it when this request's connection closes)
    $lock = $pdo->prepare("SELECT GET_LOCK(CONCAT(DATABASE(), ':section:', ?), 10)");
    $lock->execute(["$program:$year"]);
    if ((int)$lock->fetchColumn() !== 1) {
        $pdo->rollBack();
        json_err('Another admin is making sections for this program and year. Try again in a moment.', 409);
    }
    $st = $pdo->prepare('SELECT s.student_id, s.student_name, sec.section_name
                           FROM student s LEFT JOIN section sec ON sec.section_id = s.section_id
                          WHERE s.student_id IN (' . db_in($ids) . ') FOR UPDATE');
    $st->execute(db_ids($ids));
    $rows = $st->fetchAll();
    if (count($rows) !== count($ids)) {
        $missing = array_diff($ids, array_map(fn($r) => (int)$r['student_id'], $rows));
        $pdo->rollBack();
        json_err('Unknown student ID: ' . implode(', ', array_slice($missing, 0, 5)) . (count($missing) > 5 ? ', ...' : ''), 404);
    }
    $taken = array_values(array_filter($rows, fn($r) => $r['section_name'] !== null));
    if ($taken) {
        $pdo->rollBack();
        $eg = $taken[0]['student_name'] . ' is in ' . $taken[0]['section_name'];
        json_err(count($taken) . ' of the picked students are already in a section (' . $eg . '). ' .
                 'Untick them, or move them on the student form. Nothing was changed.', 409);
    }

    $groups = section_plan($rows);
    $letters = section_letters($pdo, $program, $year, count($groups));
    if ($letters === null) {
        $pdo->rollBack();
        json_err("$program $year already has too many sections to add " . count($groups) . ' more (A to Z).', 409);
    }

    $made = [];
    $newSec = $pdo->prepare('INSERT INTO section (section_name, program, year_level) VALUES (?, ?, ?)');
    foreach ($groups as $i => $g) {
        $name = "$program $year{$letters[$i]}";
        $first = $g[0]['student_name'];
        $last = $g[count($g) - 1]['student_name'];
        $item = ['section_name' => $name, 'student_count' => count($g), 'first' => $first, 'last' => $last];
        if (!$preview) {
            $newSec->execute([$name, $program, $year]);
            $item['section_id'] = (int)$pdo->lastInsertId();
            $gIds = array_column($g, 'student_id');
            $pdo->prepare('UPDATE student SET section_id = ? WHERE student_id IN (' . db_in($gIds) . ')')
                ->execute(array_merge([$item['section_id']], db_ids($gIds)));
        }
        $made[] = $item;
    }
    $names = implode(', ', array_column($made, 'section_name'));
    if ($preview) {
        $pdo->rollBack();
        json_ok(['sections' => $made, 'preview' => true], count($ids) . " students -> $names");
    }
    $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('section', 'SECTIONS_MADE', ?)")
        ->execute([mb_substr("Sections $names made with " . count($ids) . " students by user {$me['user_id']}", 0, 255)]);
    $pdo->commit();
    json_ok(['sections' => $made, 'preview' => false], 'Made ' . count($made) . ' section' . (count($made) === 1 ? '' : 's') . ": $names");
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_err(db_error($e));
}
