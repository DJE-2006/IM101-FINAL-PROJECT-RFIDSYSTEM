<?php
// Sections: blocks of at most 45 students (e.g. BSIT 2A) who take subjects together.
// The limit itself is enforced in the database (trg_student_section_limit); the
// section maker here only plans sections that fit.

const SECTION_MAX = 45;

// Sort key for alphabetical order by surname. Names are typed either as
// "Guboc, Dhruv Jae E." (surname first) or "Dhruv Jae E. Guboc" (surname last);
// a trailing Jr./Sr./II/III/IV is not the surname.
function section_surname_key(string $name): string
{
    $name = trim(preg_replace('/\s+/', ' ', $name));
    if (str_contains($name, ',')) {
        [$last, $rest] = array_map('trim', explode(',', $name, 2));
        return mb_strtolower("$last, $rest");
    }
    $words = explode(' ', $name);
    while (count($words) > 1 && preg_match('/^(jr|sr|ii|iii|iv|v)\.?$/i', end($words))) array_pop($words);
    $last = array_pop($words);
    return mb_strtolower(trim("$last, " . implode(' ', $words)));
}

// Split students (rows with student_id, student_name) into the fewest sections of
// at most SECTION_MAX, alphabetical by surname, sizes as even as possible:
// 100 students -> 34 + 33 + 33 rather than 45 + 45 + 10.
// Returns a list of groups, each a list of rows in order.
function section_plan(array $students): array
{
    usort($students, fn($a, $b) => [section_surname_key($a['student_name']), (int)$a['student_id']]
                                   <=> [section_surname_key($b['student_name']), (int)$b['student_id']]);
    $n = count($students);
    if ($n === 0) return [];
    $k = (int)ceil($n / SECTION_MAX);
    $base = intdiv($n, $k);
    $extra = $n % $k;
    $groups = [];
    $at = 0;
    for ($i = 0; $i < $k; $i++) {
        $size = $base + ($i < $extra ? 1 : 0);
        $groups[] = array_slice($students, $at, $size);
        $at += $size;
    }
    return $groups;
}

// Next free section letters for a program and year: BSIT 2A and 2B exist -> C, D, ...
// Returns null when the alphabet runs out.
function section_letters(PDO $pdo, string $program, int $year, int $count): ?array
{
    $st = $pdo->prepare('SELECT section_name FROM section WHERE program = ? AND year_level = ?');
    $st->execute([$program, $year]);
    $used = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $name) {
        if (preg_match('/([A-Z])$/', $name, $m)) $used = max($used, ord($m[1]) - ord('A') + 1);
    }
    if ($used + $count > 26) return null;
    $letters = [];
    for ($i = 0; $i < $count; $i++) $letters[] = chr(ord('A') + $used + $i);
    return $letters;
}

// The program a section gets when only the year and letter are typed ("1A" -> BSIT 1A).
const SECTION_PROGRAM = 'BSIT';

// Section typed on the student form: the year (1-5) and the section letter, e.g. "1A"
// = 1st year, section A, or with the program in front, e.g. "BSCS 2B". Case and spaces
// do not matter. Returns [program, year, letter, section_name], or null if it is not
// a section.
function section_parse(string $text): ?array
{
    if (!preg_match('/^\s*(?:([A-Za-z]{2,10})\s*)?([1-5])\s*([A-Za-z])\s*$/', $text, $m)) return null;
    $program = $m[1] !== '' ? strtoupper($m[1]) : SECTION_PROGRAM;
    $year = (int)$m[2];
    $letter = strtoupper($m[3]);
    return [$program, $year, $letter, "$program $year$letter"];
}

// The id of a parsed section, made if it does not exist yet (call inside a transaction;
// a new section is logged in audit_log).
function section_get_or_create(PDO $pdo, array $sec, int $userId): int
{
    [$program, $year, , $name] = $sec;
    $find = $pdo->prepare('SELECT section_id FROM section WHERE section_name = ?');
    $find->execute([$name]);
    $id = $find->fetchColumn();
    if ($id !== false) return (int)$id;
    try {
        $pdo->prepare('INSERT INTO section (section_name, program, year_level) VALUES (?, ?, ?)')->execute([$name, $program, $year]);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e;   // another admin made it just now
        $find->execute([$name]);
        return (int)$find->fetchColumn();
    }
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO audit_log (table_name, action, details) VALUES ('section', 'CREATED', ?)")
        ->execute([mb_substr("Section $name made on the student form by user $userId", 0, 255)]);
    return $id;
}

// Number of students in a section, by name (0 if it does not exist).
function section_members(PDO $pdo, string $name): int
{
    $st = $pdo->prepare('SELECT count(*) FROM student s JOIN section sec ON sec.section_id = s.section_id WHERE sec.section_name = ?');
    $st->execute([$name]);
    return (int)$st->fetchColumn();
}
