-- =====================================================================
-- Migration 002: instructors handle subjects; exam-day sessions
-- Brings an existing database (built before 2026-12-10) up to schema.sql
-- without losing data. Safe to run more than once.
-- Do not run this alone: run database/upgrade.sql (built by build.sh),
-- which runs every migration and then re-creates the objects.
-- =====================================================================
SET TIME ZONE 'Asia/Manila';

-- schedule.instructor_id: the instructor who handles the subject
-- (NULL = not assigned yet). Instructors may add and edit their own subjects.
ALTER TABLE schedule ADD COLUMN IF NOT EXISTS instructor_id INTEGER;
ALTER TABLE schedule DROP CONSTRAINT IF EXISTS fk_schedule_instructor;
ALTER TABLE schedule ADD CONSTRAINT fk_schedule_instructor
    FOREIGN KEY (instructor_id) REFERENCES app_user(user_id)
    ON DELETE SET NULL ON UPDATE CASCADE;
CREATE INDEX IF NOT EXISTS schedule_instructor_index ON schedule (instructor_id);

-- existing subjects go to the instructor who ran most of their sessions
UPDATE schedule sch
   SET instructor_id = x.instructor_id
  FROM (SELECT DISTINCT ON (cs.schedule_id) cs.schedule_id, cs.instructor_id
          FROM class_session cs
          JOIN app_user u ON u.user_id = cs.instructor_id AND u.role = 'instructor'
         GROUP BY cs.schedule_id, cs.instructor_id
         ORDER BY cs.schedule_id, COUNT(*) DESC, cs.instructor_id) x
 WHERE sch.schedule_id = x.schedule_id
   AND sch.instructor_id IS NULL;

-- class_session: a meeting is a regular class or an exam. An exam may have
-- its own time and room; NULL means "same as the class schedule".
ALTER TABLE class_session ADD COLUMN IF NOT EXISTS session_type VARCHAR(10) NOT NULL DEFAULT 'class';
ALTER TABLE class_session ADD COLUMN IF NOT EXISTS exam_label   VARCHAR(50);
ALTER TABLE class_session ADD COLUMN IF NOT EXISTS exam_start   TIME;
ALTER TABLE class_session ADD COLUMN IF NOT EXISTS exam_end     TIME;
ALTER TABLE class_session ADD COLUMN IF NOT EXISTS exam_room    VARCHAR(50);

ALTER TABLE class_session DROP CONSTRAINT IF EXISTS ck_session_type;
ALTER TABLE class_session ADD CONSTRAINT ck_session_type
    CHECK (session_type IN ('class', 'exam'));
ALTER TABLE class_session DROP CONSTRAINT IF EXISTS ck_session_exam_label;
ALTER TABLE class_session ADD CONSTRAINT ck_session_exam_label
    CHECK (session_type <> 'exam' OR coalesce(length(trim(exam_label)), 0) > 0);
ALTER TABLE class_session DROP CONSTRAINT IF EXISTS ck_session_exam_only;
ALTER TABLE class_session ADD CONSTRAINT ck_session_exam_only
    CHECK (session_type = 'exam'
           OR (exam_label IS NULL AND exam_start IS NULL AND exam_end IS NULL AND exam_room IS NULL));
ALTER TABLE class_session DROP CONSTRAINT IF EXISTS ck_session_exam_time;
ALTER TABLE class_session ADD CONSTRAINT ck_session_exam_time
    CHECK (exam_start IS NULL OR exam_end IS NULL OR exam_end > exam_start);
CREATE INDEX IF NOT EXISTS session_type_index ON class_session (session_type);
-- sp_start_session gains exam parameters: its object file drops the old signature.
