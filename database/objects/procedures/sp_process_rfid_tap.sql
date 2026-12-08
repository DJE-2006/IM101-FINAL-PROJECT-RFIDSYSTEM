-- =====================================================================
-- PROCEDURE 2: sp_process_rfid_tap(rfid_uid, session_id) -> JSON result
-- CC105 FR: "Read RFID card and identify user", "Record time-in and
-- time-out". This is the kiosk entry point. It CALLS the transaction
-- txn_record_time_in.
--   * unknown card            -> logged in audit_log, rejected
--   * kiosk bound to a room session (p_session_id given): that session is
--     used, so a student tapping into a class they are not enrolled in
--     makes txn_record_time_in ROLL BACK (anti-proxy rule)
--   * otherwise the student's open session today is used; none -> rejected
--   * first tap               -> CALL txn_record_time_in (Present/Late)
--   * tap again within 1 min  -> ignored (double tap)
--   * later tap               -> time_out recorded
--   * after time-out          -> attendance already complete
-- Called from: api/attendance/tap.php (kiosk screen / ESP32 reader).
-- =====================================================================
CREATE OR REPLACE PROCEDURE sp_process_rfid_tap(
    p_rfid_uid     VARCHAR,
    p_session_id   INTEGER DEFAULT NULL,
    INOUT p_result JSON DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_uid        VARCHAR(50) := upper(regexp_replace(coalesce(p_rfid_uid, ''), '[^0-9A-Fa-f]', '', 'g'));
    v_student_id INTEGER;
    v_name       VARCHAR(100);
    v_session_id INTEGER;
    v_subject    VARCHAR(100);
    v_start      TIME;
    v_att_id     INTEGER;
    v_time_in    TIME;
    v_time_out   TIME;
    v_status     VARCHAR(20);
    v_txn        TEXT;
BEGIN
    SELECT student_id, student_name INTO v_student_id, v_name
      FROM student WHERE rfid_uid = v_uid;

    IF NOT FOUND THEN
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'UNKNOWN_CARD', format('Unregistered card %s was tapped', v_uid));
        p_result := json_build_object('ok', false, 'action', 'UNKNOWN',
                    'message', format('Card %s is not registered', v_uid));
        RETURN;
    END IF;

    IF p_session_id IS NOT NULL THEN
        -- kiosk is set to one classroom session
        SELECT cs.session_id, sch.subject_name, sch.start_time
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch ON sch.schedule_id = cs.schedule_id
         WHERE cs.session_id = p_session_id
           AND cs.session_date = CURRENT_DATE
           AND cs.status = 'open';
    ELSE
        -- the student's open class today (closest start time first)
        SELECT cs.session_id, sch.subject_name, sch.start_time
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch          ON sch.schedule_id = cs.schedule_id
          JOIN student_schedule ss   ON ss.schedule_id = cs.schedule_id
         WHERE ss.student_id = v_student_id
           AND cs.session_date = CURRENT_DATE
           AND cs.status = 'open'
         ORDER BY abs(EXTRACT(EPOCH FROM (sch.start_time - LOCALTIME)))
         LIMIT 1;
    END IF;

    IF v_session_id IS NULL THEN
        p_result := json_build_object('ok', false, 'action', 'NO_SESSION', 'student', v_name,
                    'message', 'No open class session for you right now');
        RETURN;
    END IF;

    SELECT attendance_id, time_in, time_out, status
      INTO v_att_id, v_time_in, v_time_out, v_status
      FROM attendance
     WHERE student_id = v_student_id AND session_id = v_session_id;

    IF NOT FOUND THEN
        CALL txn_record_time_in(v_student_id, v_session_id, v_txn);
        IF v_txn LIKE 'ROLLBACK%' THEN
            p_result := json_build_object('ok', false, 'action', 'ERROR', 'student', v_name,
                        'message', v_txn);
            RETURN;
        END IF;
        SELECT time_in, status INTO v_time_in, v_status
          FROM attendance WHERE student_id = v_student_id AND session_id = v_session_id;
        p_result := json_build_object('ok', true, 'action', 'TIME_IN', 'student', v_name,
                    'student_id', v_student_id, 'subject', v_subject, 'status', v_status,
                    'time', to_char(v_time_in, 'HH12:MI AM'),
                    'minutes_late', fn_minutes_late(v_start, v_time_in),
                    'message', format('Time-in recorded (%s)', v_status));
    ELSIF v_status = 'Absent' THEN
        p_result := json_build_object('ok', false, 'action', 'ABSENT', 'student', v_name,
                    'message', 'You were already marked absent for this class');
    ELSIF v_time_out IS NULL AND LOCALTIME - v_time_in < INTERVAL '1 minute' THEN
        p_result := json_build_object('ok', false, 'action', 'DUPLICATE', 'student', v_name,
                    'message', format('Already timed in at %s', to_char(v_time_in, 'HH12:MI AM')));
    ELSIF v_time_out IS NULL THEN
        UPDATE attendance SET time_out = LOCALTIME(0)
         WHERE attendance_id = v_att_id
        RETURNING time_out INTO v_time_out;
        p_result := json_build_object('ok', true, 'action', 'TIME_OUT', 'student', v_name,
                    'student_id', v_student_id, 'subject', v_subject, 'status', v_status,
                    'time', to_char(v_time_out, 'HH12:MI AM'),
                    'message', 'Time-out recorded');
    ELSE
        p_result := json_build_object('ok', false, 'action', 'DONE', 'student', v_name,
                    'message', format('Attendance already complete (out at %s)', to_char(v_time_out, 'HH12:MI AM')));
    END IF;
END;
$$;
