-- =====================================================================
-- IT demo instructor for an existing database (fresh installs get it
-- from seed/seed.sql). Run once in phpMyAdmin (database rfid_attendance_system >
-- SQL tab, or Import) or with the mysql command line.
--   * adds the account itinstructor / instructor123 (if it is missing)
--   * makes it the instructor who handles these 11 subjects:
--     CC105 IM101 IT211 IT212 NET201 WEB201 GE105 PE3 IT213 RE103 IT214
-- Each subject has one instructor, so the subjects are taken from the
-- instructors who had them. Past class sessions keep the instructor who
-- ran them. Not part of upgrade.sql on purpose: running it again would
-- undo any later change of instructor made on the Schedules page.
-- The database imported from Supabase already has this change.
-- =====================================================================
SET time_zone = '+08:00';
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

START TRANSACTION;

INSERT IGNORE INTO app_user (username, password, role, instructor_name)
VALUES ('itinstructor', '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'IT Instructor');

SET @it = (SELECT user_id FROM app_user WHERE username = 'itinstructor' AND role = 'instructor');

-- log first (the rows still show who had them), then move the subjects
INSERT INTO audit_log (table_name, action, details)
SELECT 'schedule', 'REASSIGNED',
       LEFT(CONCAT('Subject ', schedule_id, ' ', subject_name, ' now handled by user ', @it, ' (IT demo instructor)'), 255)
  FROM schedule
 WHERE SUBSTRING_INDEX(subject_name, ' ', 1) IN
       ('CC105', 'IM101', 'IT211', 'IT212', 'NET201', 'WEB201',
        'GE105', 'PE3', 'IT213', 'RE103', 'IT214')
   AND NOT (instructor_id <=> @it)
   AND @it IS NOT NULL;

UPDATE schedule
   SET instructor_id = @it
 WHERE SUBSTRING_INDEX(subject_name, ' ', 1) IN
       ('CC105', 'IM101', 'IT211', 'IT212', 'NET201', 'WEB201',
        'GE105', 'PE3', 'IT213', 'RE103', 'IT214')
   AND @it IS NOT NULL;

COMMIT;

-- check: every listed subject now belongs to the IT instructor (expect 0)
SELECT COUNT(*) AS subjects_not_moved
  FROM schedule
 WHERE SUBSTRING_INDEX(subject_name, ' ', 1) IN
       ('CC105', 'IM101', 'IT211', 'IT212', 'NET201', 'WEB201',
        'GE105', 'PE3', 'IT213', 'RE103', 'IT214')
   AND NOT (instructor_id <=> (SELECT user_id FROM app_user WHERE username = 'itinstructor' AND role = 'instructor'));
