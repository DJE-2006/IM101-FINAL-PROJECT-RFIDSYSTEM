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
-- p_method: 'RFID' (card tap), 'BARCODE' (ID card barcode scan) or
-- 'MANUAL' (ID number typed at the kiosk); it is stored in
-- attendance.time_in_method so instructors can see who did not use a card.
-- Called from: sp_process_rfid_tap (kiosk tap / ID scan).
-- Demo rollback (SQL editor):
--   CALL txn_record_time_in(<student not in class>, <session>, 'RFID', NULL);
-- =====================================================================
DROP PROCEDURE IF EXISTS txn_record_time_in(INTEGER, INTEGER, TEXT);   -- old signature (before p_method)

CREATE OR REPLACE PROCEDURE txn_record_time_in(
    p_student_id   INTEGER,
    p_session_id   INTEGER,
    p_method       VARCHAR DEFAULT 'RFID',
    INOUT p_result TEXT DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_error   TEXT;
    v_status  VARCHAR(20);
    v_time_in TIME;
    v_method  VARCHAR(10) := upper(coalesce(p_method, 'RFID'));
BEGIN
    BEGIN
        INSERT INTO attendance (student_id, session_id, time_in, time_in_method)
        VALUES (p_student_id, p_session_id, LOCALTIME(0), v_method)
        RETURNING status, time_in INTO v_status, v_time_in;

        INSERT INTO audit_log (table_name, action, details)
        VALUES ('attendance', 'TIME_IN',
                format('Student %s timed in at %s for session %s (%s, %s)',
                       p_student_id, v_time_in, p_session_id, v_status,
                       CASE v_method WHEN 'BARCODE' THEN 'ID barcode'
                                     WHEN 'MANUAL'  THEN 'typed ID'
                                     ELSE 'RFID card' END));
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
