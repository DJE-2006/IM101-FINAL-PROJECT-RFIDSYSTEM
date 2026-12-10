-- =====================================================================
-- Migration 001: ID barcode check-in and students without an RFID card
-- Brings an existing database (built before 2026-12-09) up to schema.sql
-- without losing data. Safe to run more than once.
-- Do not run this alone: run database/upgrade.sql (built by build.sh),
-- which runs this file and then re-creates the 12 objects.
-- =====================================================================
SET TIME ZONE 'Asia/Manila';

-- student.rfid_uid becomes optional (NULL = no card yet)
ALTER TABLE student ALTER COLUMN rfid_uid DROP NOT NULL;
ALTER TABLE student DROP CONSTRAINT IF EXISTS ck_student_rfid_not_id;
ALTER TABLE student ADD CONSTRAINT ck_student_rfid_not_id
    CHECK (rfid_uid IS DISTINCT FROM student_id::text);

-- attendance.time_in_method: how the student checked in
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS time_in_method VARCHAR(10);
-- every earlier check-in was a card tap; the trigger is paused because its
-- new version (rule 5) does not let time_in_method be changed by an UPDATE
ALTER TABLE attendance DISABLE TRIGGER trg_attendance_before_update;
UPDATE attendance SET time_in_method = 'RFID'
 WHERE time_in IS NOT NULL AND time_in_method IS NULL;
ALTER TABLE attendance ENABLE TRIGGER trg_attendance_before_update;
-- 'MANUAL' comes from migration 003. It is listed here too: upgrade.sql runs
-- every migration again, and a narrower CHECK would fail on typed-ID rows.
ALTER TABLE attendance DROP CONSTRAINT IF EXISTS ck_attendance_method;
ALTER TABLE attendance ADD CONSTRAINT ck_attendance_method
    CHECK (time_in_method IN ('RFID', 'BARCODE', 'MANUAL'));
ALTER TABLE attendance DROP CONSTRAINT IF EXISTS ck_attendance_method_time;
ALTER TABLE attendance ADD CONSTRAINT ck_attendance_method_time
    CHECK ((time_in IS NULL) = (time_in_method IS NULL));
