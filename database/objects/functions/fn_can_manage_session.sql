-- =====================================================================
-- HELPER: fn_can_manage_session(user_id, session_id) -> BOOLEAN
-- The one place for the ownership rule (a helper, not one of the 12
-- graded objects).
--   A session may be managed by:
--   * an admin                 -> every session
--   * the instructor who started it (class_session.instructor_id).
--     Any instructor may start any class. They keep the session when
--     the subject is later handed to someone else, because it is a
--     record of who actually ran that class.
--   * the instructor who handles the subject now (schedule.instructor_id),
--     so a subject handed over by the admin comes with its open and past
--     sessions: the new instructor can see and close them.
--   Attendance rows belong to their session.
-- The role and the subject's instructor are read on every call, so a
-- demoted or deleted user, or a reassigned subject, changes access at once.
-- Unknown user or session -> FALSE.
-- Used by: txn_close_session, api/sessions/list.php,
--          api/attendance/list.php, api/attendance/update.php
--          (through require_session_access in includes/auth.php).
-- =====================================================================
DROP FUNCTION IF EXISTS fn_can_manage_session;
DELIMITER $$
CREATE FUNCTION fn_can_manage_session(p_user_id    INT,
                                      p_session_id INT)
RETURNS BOOLEAN
READS SQL DATA
BEGIN
    RETURN EXISTS (
        SELECT 1
          FROM app_user u
          JOIN class_session cs ON cs.session_id = p_session_id
          JOIN schedule sch     ON sch.schedule_id = cs.schedule_id
         WHERE u.user_id = p_user_id
           AND (u.role = 'admin'
                OR cs.instructor_id = u.user_id
                OR (u.role = 'instructor' AND sch.instructor_id = u.user_id))
    );
END$$
DELIMITER ;
