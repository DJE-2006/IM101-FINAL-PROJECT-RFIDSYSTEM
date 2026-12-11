-- =====================================================================
-- PROCEDURE 2: sp_process_rfid_tap(credential, session_id, method, OUT result JSON)
-- CC105 FR: "Read RFID card and identify user", "Record time-in and
-- time-out". This is the kiosk entry point. It CALLS the transaction
-- txn_record_time_in.
--   * p_method 'RFID' (or NULL):     p_credential is a card UID,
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
-- Demo (phpMyAdmin > SQL):
--   CALL sp_process_rfid_tap('59841389', NULL, 'BARCODE', @r); SELECT @r;
-- =====================================================================
DROP PROCEDURE IF EXISTS sp_process_rfid_tap;
DELIMITER $$
CREATE PROCEDURE sp_process_rfid_tap(
    IN  p_credential VARCHAR(255),
    IN  p_session_id INT,
    IN  p_method     VARCHAR(20),
    OUT p_result     JSON)
    MODIFIES SQL DATA
proc: BEGIN
    DECLARE v_method     VARCHAR(20)  DEFAULT UPPER(COALESCE(p_method, 'RFID'));
    DECLARE v_uid        VARCHAR(255) DEFAULT UPPER(REGEXP_REPLACE(COALESCE(p_credential, ''), '[^0-9A-Fa-f]', ''));
    DECLARE v_digits     VARCHAR(255) DEFAULT REGEXP_REPLACE(COALESCE(p_credential, ''), '[^0-9]', '');
    DECLARE v_student_id INT DEFAULT NULL;
    DECLARE v_name       VARCHAR(100) DEFAULT NULL;
    DECLARE v_session_id INT DEFAULT NULL;
    DECLARE v_subject    VARCHAR(200);
    DECLARE v_start      TIME;
    DECLARE v_att_id     INT DEFAULT NULL;
    DECLARE v_time_in    TIME;
    DECLARE v_time_out   TIME;
    DECLARE v_status     VARCHAR(20);
    DECLARE v_txn        TEXT;
    DECLARE v_found      BOOLEAN DEFAULT TRUE;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_found = FALSE;

    SET p_result = NULL;

    IF v_method IN ('BARCODE', 'MANUAL') THEN
        -- ID card barcode / typed ID = student ID number (at most 9 digits fit in INT safely)
        IF v_digits REGEXP '^[0-9]{1,9}$' THEN
            SELECT student_id, student_name INTO v_student_id, v_name
              FROM student WHERE student_id = CAST(v_digits AS UNSIGNED);
        END IF;
        IF v_student_id IS NULL THEN
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('student', 'UNKNOWN_ID', CONCAT('Unregistered ID ', LEFT(v_digits, 20), ' was ',
                    IF(v_method = 'MANUAL', 'typed', 'scanned')));
            SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'UNKNOWN',
                           'message', CONCAT('ID ', LEFT(v_digits, 20), ' is not registered'));
            LEAVE proc;
        END IF;
    ELSEIF v_method = 'RFID' THEN
        SELECT student_id, student_name INTO v_student_id, v_name
          FROM student WHERE rfid_uid = v_uid COLLATE utf8mb4_bin;

        IF v_student_id IS NULL THEN
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('student', 'UNKNOWN_CARD', LEFT(CONCAT('Unregistered card ', v_uid, ' was tapped'), 255));
            SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'UNKNOWN',
                           'message', CONCAT('Card ', v_uid, ' is not registered'));
            LEAVE proc;
        END IF;
    ELSE
        SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'ERROR',
                       'message', 'Check-in method must be RFID, BARCODE or MANUAL');
        LEAVE proc;
    END IF;

    IF p_session_id IS NOT NULL THEN
        -- kiosk is set to one classroom session
        -- (on an exam day: the exam's start time, and its name after the subject)
        SELECT cs.session_id,
               LEFT(CONCAT(sch.subject_name, COALESCE(CONCAT(' - ', cs.exam_label), '')), 100),
               COALESCE(cs.exam_start, sch.start_time)
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch ON sch.schedule_id = cs.schedule_id
         WHERE cs.session_id = p_session_id
           AND cs.session_date = CURDATE()
           AND cs.status = 'open';
    ELSE
        -- the student's open class today (closest start time first)
        SELECT cs.session_id,
               LEFT(CONCAT(sch.subject_name, COALESCE(CONCAT(' - ', cs.exam_label), '')), 100),
               COALESCE(cs.exam_start, sch.start_time)
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch          ON sch.schedule_id = cs.schedule_id
          JOIN student_schedule ss   ON ss.schedule_id = cs.schedule_id
         WHERE ss.student_id = v_student_id
           AND cs.session_date = CURDATE()
           AND cs.status = 'open'
         ORDER BY ABS(TIME_TO_SEC(TIMEDIFF(COALESCE(cs.exam_start, sch.start_time), CURTIME())))
         LIMIT 1;
    END IF;

    IF v_session_id IS NULL THEN
        SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'NO_SESSION', 'student', v_name,
                       'message', 'No open class session for you right now');
        LEAVE proc;
    END IF;

    SELECT attendance_id, time_in, time_out, status
      INTO v_att_id, v_time_in, v_time_out, v_status
      FROM attendance
     WHERE student_id = v_student_id AND session_id = v_session_id;

    IF v_att_id IS NULL THEN
        CALL txn_record_time_in(v_student_id, v_session_id, v_method, v_txn);
        IF v_txn LIKE 'ROLLBACK%' THEN
            SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'ERROR', 'student', v_name,
                           'message', v_txn);
            LEAVE proc;
        END IF;
        SELECT time_in, status INTO v_time_in, v_status
          FROM attendance WHERE student_id = v_student_id AND session_id = v_session_id;
        SET p_result = JSON_OBJECT('ok', TRUE, 'action', 'TIME_IN', 'student', v_name,
                       'student_id', v_student_id, 'subject', v_subject, 'status', v_status,
                       'time', TIME_FORMAT(v_time_in, '%h:%i %p'), 'method', v_method,
                       'minutes_late', fn_minutes_late(v_start, v_time_in),
                       'message', CONCAT('Time-in recorded (', v_status, ')'));
    ELSEIF v_time_in IS NULL THEN
        -- marked Absent (or Excused without a time-in) by the instructor: no time-out to record
        SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'ABSENT', 'student', v_name,
                       'message', CONCAT('You were already marked ', LOWER(v_status), ' for this class'));
    ELSEIF v_time_out IS NULL AND TIME_TO_SEC(TIMEDIFF(CURTIME(), v_time_in)) < 60 THEN
        SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'DUPLICATE', 'student', v_name,
                       'message', CONCAT('Already timed in at ', TIME_FORMAT(v_time_in, '%h:%i %p')));
    ELSEIF v_time_out IS NULL THEN
        UPDATE attendance SET time_out = CURTIME()
         WHERE attendance_id = v_att_id;
        SELECT time_out INTO v_time_out FROM attendance WHERE attendance_id = v_att_id;
        SET p_result = JSON_OBJECT('ok', TRUE, 'action', 'TIME_OUT', 'student', v_name,
                       'student_id', v_student_id, 'subject', v_subject, 'status', v_status,
                       'time', TIME_FORMAT(v_time_out, '%h:%i %p'),
                       'message', 'Time-out recorded');
    ELSE
        SET p_result = JSON_OBJECT('ok', FALSE, 'action', 'DONE', 'student', v_name,
                       'message', CONCAT('Attendance already complete (out at ',
                                         TIME_FORMAT(v_time_out, '%h:%i %p'), ')'));
    END IF;
END$$
DELIMITER ;
