-- =====================================================================
-- TRIGGER 2: trg_attendance_before_update  (BEFORE UPDATE ON attendance)
-- Business rules when attendance is changed (time-out tap or an
-- instructor correcting a record):
--   1. The attendance date and session can never be changed, and a
--      record cannot be moved to another student. (When a student's ID
--      number is corrected, student.student_id ON UPDATE CASCADE moves
--      the record with the student; a cascade does not fire triggers.)
--   2. A recorded time-out cannot be overwritten by another tap.
--   3. Time-out cannot be earlier than time-in.
--   4. Marking a record Absent clears its times; changing time_in
--      re-computes Present/Late with fn_is_late().
--   5. How the student checked in (time_in_method) cannot be edited;
--      it is cleared when the record is marked Absent.
-- Fires from: sp_process_rfid_tap (2nd tap = time-out),
--             txn_close_session (auto time-out) and
--             api/attendance/update.php (instructor correction).
-- =====================================================================
DROP TRIGGER IF EXISTS trg_attendance_before_update;
DELIMITER $$
CREATE TRIGGER trg_attendance_before_update
BEFORE UPDATE ON attendance
FOR EACH ROW
trg: BEGIN
    DECLARE v_msg VARCHAR(255);

    SET NEW.date       = OLD.date;
    SET NEW.session_id = OLD.session_id;
    IF NOT (NEW.student_id <=> OLD.student_id)
       AND EXISTS (SELECT 1 FROM student WHERE student_id = OLD.student_id) THEN
        SET NEW.student_id = OLD.student_id;   -- moving a record to another student: refused
    END IF;
    SET NEW.time_in_method = OLD.time_in_method;

    -- instructor marks the student absent
    IF NEW.status = 'Absent' THEN
        SET NEW.time_in        = NULL;
        SET NEW.time_out       = NULL;
        SET NEW.time_in_method = NULL;
        LEAVE trg;
    END IF;

    IF OLD.time_out IS NOT NULL AND NOT (NEW.time_out <=> OLD.time_out) THEN
        SET v_msg = CONCAT('Time-out was already recorded at ', OLD.time_out);
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    -- Excused (an excused absence or late arrival) keeps whatever times were recorded
    IF NEW.time_in IS NULL AND NEW.status NOT IN ('Absent', 'Excused') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A Present or Late record needs a time-in';
    END IF;

    IF NEW.time_out IS NOT NULL AND NEW.time_out < NEW.time_in THEN
        SET v_msg = CONCAT('Time-out (', NEW.time_out, ') cannot be earlier than time-in (', NEW.time_in, ')');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    IF NOT (NEW.time_in <=> OLD.time_in) AND NEW.status <> 'Excused' THEN
        SET NEW.status = IF(fn_is_late(NEW.session_id, NEW.time_in, NULL), 'Late', 'Present');
    END IF;
END$$
DELIMITER ;
