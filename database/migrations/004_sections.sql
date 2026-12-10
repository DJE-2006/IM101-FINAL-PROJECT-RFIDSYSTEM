-- =====================================================================
-- Migration 004: sections (blocks of at most 45 students, e.g. BSIT 2A)
-- Brings an existing database up to schema.sql without losing data.
-- Every student starts without a section; the admin makes sections on
-- the Students page. Safe to run more than once.
-- Do not run this alone: run database/upgrade.sql (built by build.sh),
-- which runs every migration and then re-creates the objects
-- (including trg_student_section_limit, the 45-student limit).
-- =====================================================================
SET TIME ZONE 'Asia/Manila';

CREATE TABLE IF NOT EXISTS section (
    section_id    SERIAL        PRIMARY KEY,
    section_name  VARCHAR(30)   NOT NULL,
    program       VARCHAR(10)   NOT NULL,
    year_level    SMALLINT      NOT NULL,
    created_at    TIMESTAMPTZ   NOT NULL DEFAULT now(),
    CONSTRAINT uq_section_name    UNIQUE (section_name),
    CONSTRAINT ck_section_program CHECK (program ~ '^[A-Z]{2,10}$'),
    CONSTRAINT ck_section_year    CHECK (year_level BETWEEN 1 AND 5)
);

ALTER TABLE student ADD COLUMN IF NOT EXISTS section_id INTEGER;
ALTER TABLE student DROP CONSTRAINT IF EXISTS fk_student_section;
ALTER TABLE student ADD CONSTRAINT fk_student_section
    FOREIGN KEY (section_id) REFERENCES section(section_id)
    ON DELETE SET NULL ON UPDATE CASCADE;
CREATE INDEX IF NOT EXISTS student_section_index ON student (section_id);
