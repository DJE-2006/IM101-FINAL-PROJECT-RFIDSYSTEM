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
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_attendance_before_insert()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
DECLARE
    v_status      VARCHAR(10);
    v_date        DATE;
    v_schedule_id INTEGER;
BEGIN
    SELECT status, session_date, schedule_id
      INTO v_status, v_date, v_schedule_id
      FROM class_session
     WHERE session_id = NEW.session_id;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Class session % does not exist', NEW.session_id;
    END IF;

    IF v_status = 'closed' THEN
        RAISE EXCEPTION 'Class session % is already closed', NEW.session_id;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM student_schedule
                    WHERE student_id = NEW.student_id
                      AND schedule_id = v_schedule_id) THEN
        RAISE EXCEPTION 'Student % is not enrolled in this class', NEW.student_id;
    END IF;

    NEW.date := v_date;

    IF NEW.time_in IS NULL THEN
        NEW.status         := 'Absent';
        NEW.time_out       := NULL;
        NEW.time_in_method := NULL;
    ELSE
        NEW.time_in_method := coalesce(NEW.time_in_method, 'RFID');
        IF fn_is_late(NEW.session_id, NEW.time_in) THEN
            NEW.status := 'Late';
        ELSE
            NEW.status := 'Present';
        END IF;
    END IF;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_attendance_before_insert ON attendance;
CREATE TRIGGER trg_attendance_before_insert
BEFORE INSERT ON attendance
FOR EACH ROW
EXECUTE FUNCTION trg_fn_attendance_before_insert();
