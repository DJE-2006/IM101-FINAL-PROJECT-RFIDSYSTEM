-- =====================================================================
-- HELPER: fn_can_manage_schedule(user_id, schedule_id) -> BOOLEAN
-- The one place for the subject ownership rule (a helper, not one of
-- the 12 graded objects).
--   Subject owner = the instructor who handles it (schedule.instructor_id).
--   * admin       -> may edit, delete and enroll students in every subject
--   * instructor  -> only in the subjects they handle (the ones they added
--                    themselves, or that an admin assigned to them)
-- Starting a class session is not limited by this: any instructor may
-- start any class (e.g. a substitute), see fn_can_manage_session.
-- The role is read from app_user on every call. Unknown user or
-- schedule -> FALSE.
-- Used by: api/schedules/list.php (can_edit), save.php, delete.php,
--          enroll.php.
-- =====================================================================
DROP FUNCTION IF EXISTS fn_can_manage_schedule;
DELIMITER $$
CREATE FUNCTION fn_can_manage_schedule(p_user_id     INT,
                                       p_schedule_id INT)
RETURNS BOOLEAN
READS SQL DATA
BEGIN
    RETURN EXISTS (
        SELECT 1
          FROM app_user u
          JOIN schedule sch ON sch.schedule_id = p_schedule_id
         WHERE u.user_id = p_user_id
           AND (u.role = 'admin' OR sch.instructor_id = u.user_id)
    );
END$$
DELIMITER ;
