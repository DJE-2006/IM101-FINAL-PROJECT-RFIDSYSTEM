-- =====================================================================
-- IT demo instructor for an existing database (fresh installs get it
-- from seed/seed.sql). Run once in the Supabase SQL editor or with psql.
--   * adds the account itinstructor / instructor123 (if it is missing)
--   * makes it the instructor who handles these 11 subjects:
--     CC105 IM101 IT211 IT212 NET201 WEB201 GE105 PE3 IT213 RE103 IT214
-- Each subject has one instructor, so the subjects are taken from the
-- instructors who had them. Past class sessions keep the instructor who
-- ran them. Not part of upgrade.sql on purpose: running it again would
-- undo any later change of instructor made on the Schedules page.
-- =====================================================================
BEGIN;
SET LOCAL TIME ZONE 'Asia/Manila';

INSERT INTO app_user (username, password, role, instructor_name)
VALUES ('itinstructor', '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'IT Instructor')
ON CONFLICT (username) DO NOTHING;

WITH it AS (
    SELECT user_id FROM app_user WHERE username = 'itinstructor' AND role = 'instructor'
), moved AS (
    UPDATE schedule sch
       SET instructor_id = it.user_id
      FROM it
     WHERE split_part(sch.subject_name, ' ', 1) IN
           ('CC105', 'IM101', 'IT211', 'IT212', 'NET201', 'WEB201',
            'GE105', 'PE3', 'IT213', 'RE103', 'IT214')
       AND sch.instructor_id IS DISTINCT FROM it.user_id
    RETURNING sch.schedule_id, sch.subject_name, it.user_id
)
INSERT INTO audit_log (table_name, action, details)
SELECT 'schedule', 'REASSIGNED',
       left(format('Subject %s %s now handled by user %s (IT demo instructor)', schedule_id, subject_name, user_id), 255)
  FROM moved;

-- every listed subject must now belong to the IT instructor
DO $$
DECLARE
    v_left INTEGER;
BEGIN
    SELECT count(*) INTO v_left
      FROM schedule sch
     WHERE split_part(sch.subject_name, ' ', 1) IN
           ('CC105', 'IM101', 'IT211', 'IT212', 'NET201', 'WEB201',
            'GE105', 'PE3', 'IT213', 'RE103', 'IT214')
       AND sch.instructor_id IS DISTINCT FROM
           (SELECT user_id FROM app_user WHERE username = 'itinstructor' AND role = 'instructor');
    IF v_left > 0 THEN
        RAISE EXCEPTION '% subject(s) were not moved to itinstructor', v_left;
    END IF;
END $$;

COMMIT;
