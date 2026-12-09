-- =====================================================================
-- PROCEDURE 1: sp_start_session(schedule_id, instructor_id, ..., exam)
-- CC105 Transaction Map: CLASS SESSION MANAGEMENT (start of class).
-- Business rules:
--   * the user must exist and be an instructor or admin
--   * the schedule must exist and have at least one enrolled student
--   * only one session per schedule per day: if today's session is
--     already open it is returned, if it was closed it cannot reopen
--   * exam day: give p_exam_label (e.g. 'Midterm exam') and the session
--     is an exam. It may have its own start/end time and room; NULL keeps
--     the class schedule's. Late and auto time-out then use the exam time.
--     A time or room without an exam name is refused.
-- Returns the session id and a message (OUT through INOUT params).
-- Called from: api/sessions/start.php ("Start session" button).
-- Demo: CALL sp_start_session(1, 3, NULL, NULL, 'Midterm exam', '13:00', '15:00', 'Gym');
-- =====================================================================
DROP PROCEDURE IF EXISTS sp_start_session(INTEGER, INTEGER, INTEGER, TEXT);   -- old signature (before exams)

CREATE OR REPLACE PROCEDURE sp_start_session(
    p_schedule_id   INTEGER,
    p_instructor_id INTEGER,
    INOUT p_session_id INTEGER DEFAULT NULL,
    INOUT p_message    TEXT    DEFAULT NULL,
    p_exam_label    VARCHAR DEFAULT NULL,
    p_exam_start    TIME    DEFAULT NULL,
    p_exam_end      TIME    DEFAULT NULL,
    p_exam_room     VARCHAR DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_role     VARCHAR(20);
    v_day      VARCHAR(20);
    v_subject  VARCHAR(100);
    v_start    TIME;
    v_end      TIME;
    v_room     VARCHAR(50);
    v_status   VARCHAR(10);
    v_type     VARCHAR(10);
    v_enrolled INTEGER;
    v_label    VARCHAR(50) := nullif(trim(p_exam_label), '');
    v_xroom    VARCHAR(50) := nullif(trim(p_exam_room), '');
    v_today    VARCHAR(20) := trim(to_char(CURRENT_DATE, 'Day'));
BEGIN
    SELECT role INTO v_role FROM app_user WHERE user_id = p_instructor_id;
    IF v_role IS NULL THEN
        RAISE EXCEPTION 'User % does not exist', p_instructor_id;
    END IF;

    SELECT day, subject_name, start_time, end_time, room
      INTO v_day, v_subject, v_start, v_end, v_room
      FROM schedule WHERE schedule_id = p_schedule_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Schedule % does not exist', p_schedule_id;
    END IF;

    IF v_label IS NULL AND (p_exam_start IS NOT NULL OR p_exam_end IS NOT NULL OR v_xroom IS NOT NULL) THEN
        RAISE EXCEPTION 'Give the exam a name (e.g. Midterm exam) to set its own time or room';
    END IF;
    IF v_label IS NOT NULL AND coalesce(p_exam_end, v_end) <= coalesce(p_exam_start, v_start) THEN
        RAISE EXCEPTION 'The exam must end after it starts (% to %)',
            to_char(coalesce(p_exam_start, v_start), 'HH24:MI'), to_char(coalesce(p_exam_end, v_end), 'HH24:MI');
    END IF;

    SELECT COUNT(*) INTO v_enrolled FROM student_schedule WHERE schedule_id = p_schedule_id;
    IF v_enrolled = 0 THEN
        RAISE EXCEPTION 'No students are enrolled in % yet', v_subject;
    END IF;

    SELECT session_id, status, session_type INTO p_session_id, v_status, v_type
      FROM class_session
     WHERE schedule_id = p_schedule_id AND session_date = CURRENT_DATE;

    IF FOUND THEN
        IF v_status = 'closed' THEN
            RAISE EXCEPTION 'Today''s session of % is already closed', v_subject;
        END IF;
        p_message := format('%s %s of %s is already open',
                            CASE WHEN v_type = 'exam' THEN 'Exam session' ELSE 'Session' END, p_session_id, v_subject);
        RETURN;
    END IF;

    INSERT INTO class_session (schedule_id, session_date, instructor_id, status,
                               session_type, exam_label, exam_start, exam_end, exam_room)
    VALUES (p_schedule_id, CURRENT_DATE, p_instructor_id, 'open',
            CASE WHEN v_label IS NULL THEN 'class' ELSE 'exam' END,
            v_label, p_exam_start, p_exam_end, v_xroom)
    RETURNING session_id INTO p_session_id;

    IF v_label IS NULL THEN
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('class_session', 'STARTED',
                format('Session %s of %s started by user %s', p_session_id, v_subject, p_instructor_id));
        p_message := format('Session %s of %s started (%s students enrolled)', p_session_id, v_subject, v_enrolled);
    ELSE
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('class_session', 'EXAM_STARTED',
                left(format('Exam session %s (%s) of %s started by user %s, %s-%s in %s',
                            p_session_id, v_label, v_subject, p_instructor_id,
                            to_char(coalesce(p_exam_start, v_start), 'HH24:MI'),
                            to_char(coalesce(p_exam_end, v_end), 'HH24:MI'), coalesce(v_xroom, v_room)), 255));
        p_message := format('Exam session %s of %s started: %s, %s-%s in %s (%s students enrolled)',
                            p_session_id, v_subject, v_label,
                            to_char(coalesce(p_exam_start, v_start), 'HH24:MI'),
                            to_char(coalesce(p_exam_end, v_end), 'HH24:MI'), coalesce(v_xroom, v_room), v_enrolled);
    END IF;
    IF v_day <> v_today THEN
        p_message := p_message || format('. Note: this class is scheduled on %s, today is %s', v_day, v_today);
    END IF;
END;
$$;
