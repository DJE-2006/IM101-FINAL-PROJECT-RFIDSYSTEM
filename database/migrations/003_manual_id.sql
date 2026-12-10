-- =====================================================================
-- Migration 003: check-in by typing the school ID number at the kiosk
-- Adds 'MANUAL' to the allowed attendance.time_in_method values.
-- Safe to run more than once.
-- Do not run this alone: run database/upgrade.sql (built by build.sh),
-- which runs this file and then re-creates the 12 objects.
-- =====================================================================
SET TIME ZONE 'Asia/Manila';

ALTER TABLE attendance DROP CONSTRAINT IF EXISTS ck_attendance_method;
ALTER TABLE attendance ADD CONSTRAINT ck_attendance_method
    CHECK (time_in_method IN ('RFID', 'BARCODE', 'MANUAL'));
