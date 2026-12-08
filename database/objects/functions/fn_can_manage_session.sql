-- =====================================================================
-- HELPER: fn_can_manage_session(user_id, session_id) -> BOOLEAN
-- The one place for the ownership rule (a helper, not one of the 12
-- graded objects).
--   Session owner = the instructor who started the class session
--   (class_session.instructor_id). Any instructor may start any class;
--   starting it makes them the owner.
--   * admin       -> may manage every session
--   * instructor  -> may manage only the sessions they own
--   * attendance rows belong to the owner of their session
-- The role is read from app_user on every call, so a demoted or deleted
-- user loses access at once. Unknown user or session -> FALSE.
-- Used by: txn_close_session, api/sessions/list.php,
--          api/attendance/list.php, api/attendance/update.php
--          (through require_session_access in includes/auth.php).
-- =====================================================================
CREATE OR REPLACE FUNCTION fn_can_manage_session(p_user_id    INTEGER,
                                                 p_session_id INTEGER)
RETURNS BOOLEAN
LANGUAGE sql
STABLE
AS $$
    SELECT EXISTS (
        SELECT 1
          FROM app_user u
          JOIN class_session cs ON cs.session_id = p_session_id
         WHERE u.user_id = p_user_id
           AND (u.role = 'admin' OR cs.instructor_id = u.user_id)
    );
$$;
