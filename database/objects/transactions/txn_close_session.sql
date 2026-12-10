-- =====================================================================
-- TRANSACTION 3: txn_close_session
-- CC105 Transaction Map: CLASS SESSION MANAGEMENT (end of class).
-- All or nothing:
--   1. Lock the session row and check it is open and that the user may
--      manage it (fn_can_manage_session: the instructor who started it,
--      the instructor who handles the subject now, or an admin)
--   2. INSERT an 'Absent' attendance row for every enrolled student who
--      never tapped
--   3. UPDATE time_out = class end time for students who forgot to tap out
--   4. UPDATE class_session.status = 'closed'
--   5. INSERT an audit_log row
-- Any failure rolls everything back, so a session is never half-closed
-- (absences recorded but session still open, or the reverse).
-- Called from: api/sessions/close.php ("Close Session" button).
-- Demo rollback: an instructor tries to close another instructor's
--                session, or a session that is already closed.
-- =====================================================================
CREATE OR REPLACE PROCEDURE txn_close_session(
    p_session_id   INTEGER,
    p_user_id      INTEGER,
    INOUT p_result TEXT DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_error       TEXT;
    v_status      VARCHAR(10);
    v_end_time    TIME;
    v_absent      INTEGER := 0;
    v_auto_out    INTEGER := 0;
BEGIN
    BEGIN
        -- class end time, or the exam's own end time on an exam day
        SELECT cs.status, coalesce(cs.exam_end, sch.end_time)
          INTO v_status, v_end_time
          FROM class_session cs
          JOIN schedule sch ON sch.schedule_id = cs.schedule_id
         WHERE cs.session_id = p_session_id
           FOR UPDATE OF cs;

        IF NOT FOUND THEN
            RAISE EXCEPTION 'Class session % does not exist', p_session_id;
        END IF;

        IF NOT fn_can_manage_session(p_user_id, p_session_id) THEN
            RAISE EXCEPTION 'Only the assigned instructor or an admin can close this session';
        END IF;

        IF v_status = 'closed' THEN
            RAISE EXCEPTION 'Class session % is already closed', p_session_id;
        END IF;

        -- 2. students who never tapped become Absent
        INSERT INTO attendance (student_id, session_id, time_in, status)
        SELECT ss.student_id, p_session_id, NULL, 'Absent'
          FROM student_schedule ss
          JOIN class_session cs ON cs.schedule_id = ss.schedule_id
         WHERE cs.session_id = p_session_id
           AND NOT EXISTS (SELECT 1 FROM attendance a
                            WHERE a.session_id = p_session_id
                              AND a.student_id = ss.student_id);
        GET DIAGNOSTICS v_absent = ROW_COUNT;

        -- 3. students who forgot to tap out get the class end time
        UPDATE attendance
           SET time_out = GREATEST(time_in, v_end_time)
         WHERE session_id = p_session_id
           AND time_in IS NOT NULL
           AND time_out IS NULL;
        GET DIAGNOSTICS v_auto_out = ROW_COUNT;

        -- 4. close the session
        UPDATE class_session SET status = 'closed' WHERE session_id = p_session_id;

        -- 5. log it
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('class_session', 'CLOSED',
                format('Session %s closed by user %s: %s absent, %s auto time-out',
                       p_session_id, p_user_id, v_absent, v_auto_out));
    EXCEPTION
        WHEN OTHERS THEN
            v_error := SQLERRM;
    END;

    IF v_error IS NULL THEN
        COMMIT;
        p_result := format('COMMIT: session %s closed, %s marked absent, %s auto time-out',
                           p_session_id, v_absent, v_auto_out);
    ELSE
        ROLLBACK;
        p_result := 'ROLLBACK: ' || v_error;
    END IF;
END;
$$;
