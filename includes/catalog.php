<?php
// Catalog of official HCDC courses and subjects (tables course, subject, course_subject).
// Loaded from the HCDC prospectus pages (database/migrations/002_hcdc_catalog.sql) and kept by the
// admin on the Courses & Subjects page. Schedules pick their subject from it; section programs are
// course codes.

const SEMESTERS = ['1st', '2nd', 'Summer'];

// What a schedule shows for its subject: code + title, e.g. "IM 101 Database Systems 1".
function subject_label(string $code, string $title): string
{
    return mb_substr(trim($code) . ' ' . trim($title), 0, 200);
}

// A catalog subject by id, or null.
function catalog_subject(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT subject_id, subject_code, title FROM subject WHERE subject_id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Is this a course code in the catalog?
function catalog_course_exists(PDO $pdo, string $code): bool
{
    $st = $pdo->prepare('SELECT 1 FROM course WHERE course_code = ?');
    $st->execute([$code]);
    return (bool)$st->fetchColumn();
}

// Readable message for a failed catalog change.
function catalog_error(PDOException $e): string
{
    $msg = (string)($e->errorInfo[2] ?? $e->getMessage());
    return match (true) {
        str_contains($msg, 'uq_course_code') => 'Another course already has that code.',
        str_contains($msg, 'uq_course_name') => 'Another course already has that name.',
        str_contains($msg, 'uq_subject')     => 'That subject (same code and title) is already in the catalog.',
        str_contains($msg, 'ck_course_code') => 'Course code must be 2 to 10 capital letters, e.g. BSIT.',
        str_contains($msg, 'ck_subject_units') => 'Units must be 0 to 60.',
        default => db_error($e),
    };
}

function catalog_audit(PDO $pdo, string $table, string $action, string $details): void
{
    $pdo->prepare('INSERT INTO audit_log (table_name, action, details) VALUES (?, ?, ?)')
        ->execute([$table, $action, mb_substr($details, 0, 255)]);
}
