-- =====================================================================
-- PROCEDURE 2: sp_process_rfid_tap(credential, session_id, method) -> JSON
-- CC105 FR: "Read RFID card and identify user", "Record time-in and
-- time-out". This is the kiosk entry point. It CALLS the transaction
-- txn_record_time_in.
--   * p_method 'RFID'    (default): p_credential is a card UID,
--                                    looked up in student.rfid_uid
--   * p_method 'BARCODE':           p_credential is the student ID number
--                                    scanned from the ID card barcode,
--                                    looked up in student.student_id
--   * p_method 'MANUAL':            same as BARCODE, but the student typed
--                                    the ID number at the kiosk
--     The caller always says which one it sent. An 8-digit ID number is
--     also a valid hex UID, so the value alone cannot tell them apart.
--   * unknown card / ID       -> logged in audit_log, rejected
--   * kiosk bound to a room session (p_session_id given): that session is
--     used, so a student tapping into a class they are not enrolled in
--     makes txn_record_time_in ROLL BACK (anti-proxy rule)
--   * otherwise the student's open session today is used; none -> rejected
--   * first tap               -> CALL txn_record_time_in (Present/Late)
--   * tap again within 1 min  -> ignored (double tap)
--   * later tap               -> time_out recorded
--   * after time-out          -> attendance already complete
-- Called from: api/attendance/tap.php (kiosk screen / ESP32 reader).
-- Demo (SQL editor): CALL sp_process_rfid_tap('59841389', NULL, 'BARCODE', NULL);
-- =====================================================================
DROP PROCEDURE IF EXISTS sp_process_rfid_tap(VARCHAR, INTEGER, JSON);   -- old signature (before p_method)

CREATE OR REPLACE PROCEDURE sp_process_rfid_tap(
    p_credential   VARCHAR,
    p_session_id   INTEGER DEFAULT NULL,
    p_method       VARCHAR DEFAULT 'RFID',
    INOUT p_result JSON DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_method     VARCHAR(10) := upper(coalesce(p_method, 'RFID'));
    v_uid        VARCHAR(50) := upper(regexp_replace(coalesce(p_credential, ''), '[^0-9A-Fa-f]', '', 'g'));
    v_digits     VARCHAR(50) := regexp_replace(coalesce(p_credential, ''), '[^0-9]', '', 'g');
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
    IF v_method IN ('BARCODE', 'MANUAL') THEN
        -- ID card barcode / typed ID = student ID number (at most 9 digits fit in INTEGER safely)
        IF v_digits ~ '^[0-9]{1,9}$' THEN
            SELECT student_id, student_name INTO v_student_id, v_name
              FROM student WHERE student_id = v_digits::INTEGER;
        END IF;
        IF v_student_id IS NULL THEN
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('student', 'UNKNOWN_ID', format('Unregistered ID %s was %s', left(v_digits, 20),
                    CASE v_method WHEN 'MANUAL' THEN 'typed' ELSE 'scanned' END));
            p_result := json_build_object('ok', false, 'action', 'UNKNOWN',
                        'message', format('ID %s is not registered', left(v_digits, 20)));
            RETURN;
        END IF;
    ELSIF v_method = 'RFID' THEN
        SELECT student_id, student_name INTO v_student_id, v_name
          FROM student WHERE rfid_uid = v_uid;

        IF NOT FOUND THEN
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('student', 'UNKNOWN_CARD', format('Unregistered card %s was tapped', v_uid));
            p_result := json_build_object('ok', false, 'action', 'UNKNOWN',
                        'message', format('Card %s is not registered', v_uid));
            RETURN;
        END IF;
    ELSE
        p_result := json_build_object('ok', false, 'action', 'ERROR',
                    'message', 'Check-in method must be RFID, BARCODE or MANUAL');
        RETURN;
    END IF;

    IF p_session_id IS NOT NULL THEN
        -- kiosk is set to one classroom session
        -- (on an exam day: the exam's start time, and its name after the subject)
        SELECT cs.session_id,
               left(sch.subject_name || coalesce(' - ' || cs.exam_label, ''), 100),
               coalesce(cs.exam_start, sch.start_time)
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch ON sch.schedule_id = cs.schedule_id
         WHERE cs.session_id = p_session_id
           AND cs.session_date = CURRENT_DATE
           AND cs.status = 'open';
    ELSE
        -- the student's open class today (closest start time first)
        SELECT cs.session_id,
               left(sch.subject_name || coalesce(' - ' || cs.exam_label, ''), 100),
               coalesce(cs.exam_start, sch.start_time)
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch          ON sch.schedule_id = cs.schedule_id
          JOIN student_schedule ss   ON ss.schedule_id = cs.schedule_id
         WHERE ss.student_id = v_student_id
           AND cs.session_date = CURRENT_DATE
           AND cs.status = 'open'
         ORDER BY abs(EXTRACT(EPOCH FROM (coalesce(cs.exam_start, sch.start_time) - LOCALTIME)))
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
        CALL txn_record_time_in(v_student_id, v_session_id, v_method, v_txn);
        IF v_txn LIKE 'ROLLBACK%' THEN
            p_result := json_build_object('ok', false, 'action', 'ERROR', 'student', v_name,
                        'message', v_txn);
            RETURN;
        END IF;
        SELECT time_in, status INTO v_time_in, v_status
          FROM attendance WHERE student_id = v_student_id AND session_id = v_session_id;
        p_result := json_build_object('ok', true, 'action', 'TIME_IN', 'student', v_name,
                    'student_id', v_student_id, 'subject', v_subject, 'status', v_status,
                    'time', to_char(v_time_in, 'HH12:MI AM'), 'method', v_method,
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
