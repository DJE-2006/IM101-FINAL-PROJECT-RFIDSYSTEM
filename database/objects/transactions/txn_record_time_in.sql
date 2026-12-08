-- =====================================================================
-- TRANSACTION 2: txn_record_time_in
-- CC105 Transaction Map: RFID ATTENDANCE RECORDING + STATUS DETECTION.
-- All or nothing:
--   1. INSERT the attendance row with the current time as time_in
--      (trg_attendance_before_insert checks enrollment / open session
--       and sets Present or Late through fn_is_late)
--   2. INSERT an audit_log row for the tap
-- If the student is not enrolled or the session is closed, the trigger
-- raises an error and BOTH inserts are rolled back.
-- Called from: sp_process_rfid_tap (kiosk tap).
-- Demo rollback (SQL editor):
--   CALL txn_record_time_in(<student not in class>, <session>, NULL);
-- =====================================================================
CREATE OR REPLACE PROCEDURE txn_record_time_in(
    p_student_id   INTEGER,
    p_session_id   INTEGER,
    INOUT p_result TEXT DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_error   TEXT;
    v_status  VARCHAR(20);
    v_time_in TIME;
BEGIN
    BEGIN
        INSERT INTO attendance (student_id, session_id, time_in)
        VALUES (p_student_id, p_session_id, LOCALTIME(0))
        RETURNING status, time_in INTO v_status, v_time_in;

        INSERT INTO audit_log (table_name, action, details)
        VALUES ('attendance', 'TIME_IN',
                format('Student %s timed in at %s for session %s (%s)',
                       p_student_id, v_time_in, p_session_id, v_status));
    EXCEPTION
        WHEN unique_violation THEN
            v_error := 'Student already has attendance for this session';
        WHEN OTHERS THEN
            v_error := SQLERRM;
    END;

    IF v_error IS NULL THEN
        COMMIT;
        p_result := 'COMMIT: ' || v_status;
    ELSE
        ROLLBACK;
        p_result := 'ROLLBACK: ' || v_error;
    END IF;
END;
$$;
