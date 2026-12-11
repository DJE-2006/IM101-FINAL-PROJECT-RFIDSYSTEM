-- =====================================================================
-- TRANSACTION 2: txn_record_time_in
-- CC105 Transaction Map: RFID ATTENDANCE RECORDING + STATUS DETECTION.
-- All or nothing (START TRANSACTION ... COMMIT / ROLLBACK):
--   1. INSERT the attendance row with the current time as time_in
--      (trg_attendance_before_insert checks enrollment / open session
--       and sets Present or Late through fn_is_late)
--   2. INSERT an audit_log row for the tap
-- If the student is not enrolled or the session is closed, the trigger
-- raises an error and BOTH inserts are rolled back.
-- p_method: 'RFID' (card tap), 'BARCODE' (ID card barcode scan) or
-- 'MANUAL' (ID number typed at the kiosk; NULL = RFID); it is stored in
-- attendance.time_in_method so instructors can see who did not use a card.
-- Called from: sp_process_rfid_tap (kiosk tap / ID scan).
-- Demo rollback (phpMyAdmin > SQL):
--   CALL txn_record_time_in(<student not in class>, <session>, 'RFID', @r); SELECT @r;
-- =====================================================================
DROP PROCEDURE IF EXISTS txn_record_time_in;
DELIMITER $$
CREATE PROCEDURE txn_record_time_in(
    IN  p_student_id INT,
    IN  p_session_id INT,
    IN  p_method     VARCHAR(20),
    OUT p_result     TEXT)
    MODIFIES SQL DATA
BEGIN
    DECLARE v_errno   INT DEFAULT NULL;
    DECLARE v_error   TEXT DEFAULT NULL;
    DECLARE v_att_id  INT;
    DECLARE v_status  VARCHAR(20);
    DECLARE v_time_in TIME;
    DECLARE v_method  VARCHAR(20) DEFAULT UPPER(COALESCE(p_method, 'RFID'));

    START TRANSACTION;
    body: BEGIN
        DECLARE EXIT HANDLER FOR SQLEXCEPTION
            GET DIAGNOSTICS CONDITION 1 v_errno = MYSQL_ERRNO, v_error = MESSAGE_TEXT;

        INSERT INTO attendance (student_id, session_id, time_in, time_in_method)
        VALUES (p_student_id, p_session_id, CURTIME(), v_method);
        SET v_att_id = LAST_INSERT_ID();

        SELECT status, time_in INTO v_status, v_time_in
          FROM attendance WHERE attendance_id = v_att_id;

        INSERT INTO audit_log (table_name, action, details)
        VALUES ('attendance', 'TIME_IN',
                CONCAT('Student ', p_student_id, ' timed in at ', v_time_in, ' for session ', p_session_id,
                       ' (', v_status, ', ',
                       CASE v_method WHEN 'BARCODE' THEN 'ID barcode'
                                     WHEN 'MANUAL'  THEN 'typed ID'
                                     ELSE 'RFID card' END, ')'));
    END body;

    IF v_errno IS NULL THEN
        COMMIT;
        SET p_result = CONCAT('COMMIT: ', v_status);
    ELSE
        ROLLBACK;
        IF v_errno = 1062 THEN
            SET v_error = 'Student already has attendance for this session';
        END IF;
        SET p_result = CONCAT('ROLLBACK: ', v_error);
    END IF;
END$$
DELIMITER ;
