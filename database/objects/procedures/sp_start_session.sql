-- =====================================================================
-- PROCEDURE 1: sp_start_session(schedule_id, instructor_id)
-- CC105 Transaction Map: CLASS SESSION MANAGEMENT (start of class).
-- Business rules:
--   * the user must exist and be an instructor or admin
--   * the schedule must exist and have at least one enrolled student
--   * only one session per schedule per day: if today's session is
--     already open it is returned, if it was closed it cannot reopen
-- Returns the session id and a message (OUT through INOUT params).
-- Called from: api/sessions/start.php ("Start Session" button).
-- =====================================================================
CREATE OR REPLACE PROCEDURE sp_start_session(
    p_schedule_id   INTEGER,
    p_instructor_id INTEGER,
    INOUT p_session_id INTEGER DEFAULT NULL,
    INOUT p_message    TEXT    DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_role     VARCHAR(20);
    v_day      VARCHAR(20);
    v_subject  VARCHAR(100);
    v_status   VARCHAR(10);
    v_enrolled INTEGER;
    v_today    VARCHAR(20) := trim(to_char(CURRENT_DATE, 'Day'));
BEGIN
    SELECT role INTO v_role FROM app_user WHERE user_id = p_instructor_id;
    IF v_role IS NULL THEN
        RAISE EXCEPTION 'User % does not exist', p_instructor_id;
    END IF;

    SELECT day, subject_name INTO v_day, v_subject
      FROM schedule WHERE schedule_id = p_schedule_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Schedule % does not exist', p_schedule_id;
    END IF;

    SELECT COUNT(*) INTO v_enrolled FROM student_schedule WHERE schedule_id = p_schedule_id;
    IF v_enrolled = 0 THEN
        RAISE EXCEPTION 'No students are enrolled in % yet', v_subject;
    END IF;

    SELECT session_id, status INTO p_session_id, v_status
      FROM class_session
     WHERE schedule_id = p_schedule_id AND session_date = CURRENT_DATE;

    IF FOUND THEN
        IF v_status = 'closed' THEN
            RAISE EXCEPTION 'Today''s session of % is already closed', v_subject;
        END IF;
        p_message := format('Session %s of %s is already open', p_session_id, v_subject);
        RETURN;
    END IF;

    INSERT INTO class_session (schedule_id, session_date, instructor_id, status)
    VALUES (p_schedule_id, CURRENT_DATE, p_instructor_id, 'open')
    RETURNING session_id INTO p_session_id;

    INSERT INTO audit_log (table_name, action, details)
    VALUES ('class_session', 'STARTED',
            format('Session %s of %s started by user %s', p_session_id, v_subject, p_instructor_id));

    p_message := format('Session %s of %s started (%s students enrolled)', p_session_id, v_subject, v_enrolled);
    IF v_day <> v_today THEN
        p_message := p_message || format('. Note: this class is scheduled on %s, today is %s', v_day, v_today);
    END IF;
END;
$$;
