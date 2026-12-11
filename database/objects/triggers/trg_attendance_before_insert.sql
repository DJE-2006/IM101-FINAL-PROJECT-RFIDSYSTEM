-- =====================================================================
-- TRIGGER 1: trg_attendance_before_insert  (BEFORE INSERT ON attendance)
-- Business rules enforced on every RFID tap / absent marking:
--   1. The class session must exist and still be OPEN.
--   2. The student must be enrolled in the schedule of that session
--      (stops proxy taps into classes the student does not have).
--   3. attendance.date is copied from the session date (cannot be faked).
--   4. Status is set automatically: no time_in -> Absent,
--      otherwise fn_is_late() decides Late or Present.
--   5. time_in_method: NULL when absent, otherwise RFID unless the
--      kiosk said the student scanned or typed the school ID.
-- Fires from: txn_record_time_in (kiosk tap) and txn_close_session.
-- See it in phpMyAdmin: database rfid_attendance_system > table attendance > Triggers.
-- =====================================================================
DROP TRIGGER IF EXISTS trg_attendance_before_insert;
DELIMITER $$
CREATE TRIGGER trg_attendance_before_insert
BEFORE INSERT ON attendance
FOR EACH ROW
BEGIN
    DECLARE v_status      VARCHAR(10) DEFAULT NULL;
    DECLARE v_date        DATE;
    DECLARE v_schedule_id INT;
    DECLARE v_msg         VARCHAR(255);
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;

    SELECT status, session_date, schedule_id
      INTO v_status, v_date, v_schedule_id
      FROM class_session
     WHERE session_id = NEW.session_id;

    IF v_status IS NULL THEN
        SET v_msg = CONCAT('Class session ', COALESCE(NEW.session_id, 'NULL'), ' does not exist');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    IF v_status <> 'open' THEN
        SET v_msg = CONCAT('Class session ', NEW.session_id,
                           IF(v_status = 'cancelled', ' was cancelled', ' is already closed'));
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM student_schedule
                    WHERE student_id = NEW.student_id
                      AND schedule_id = v_schedule_id) THEN
        SET v_msg = CONCAT('Student ', COALESCE(NEW.student_id, 'NULL'), ' is not enrolled in this class');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    SET NEW.date = v_date;

    IF NEW.time_in IS NULL THEN
        SET NEW.status         = 'Absent';
        SET NEW.time_out       = NULL;
        SET NEW.time_in_method = NULL;
    ELSE
        SET NEW.time_in_method = COALESCE(NEW.time_in_method, 'RFID');
        IF fn_is_late(NEW.session_id, NEW.time_in, NULL) THEN
            SET NEW.status = 'Late';
        ELSE
            SET NEW.status = 'Present';
        END IF;
    END IF;
END$$
DELIMITER ;
