-- =====================================================================
-- TRIGGER 2: trg_attendance_before_update  (BEFORE UPDATE ON attendance)
-- Business rules when attendance is changed (time-out tap or an
-- instructor correcting a record):
--   1. The attendance date and session can never be changed.
--   2. A recorded time-out cannot be overwritten by another tap.
--   3. Time-out cannot be earlier than time-in.
--   4. Marking a record Absent clears its times; changing time_in
--      re-computes Present/Late with fn_is_late().
-- Fires from: sp_process_rfid_tap (2nd tap = time-out),
--             txn_close_session (auto time-out) and
--             api/attendance/update.php (instructor correction).
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_attendance_before_update()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
BEGIN
    NEW.date       := OLD.date;
    NEW.session_id := OLD.session_id;
    NEW.student_id := OLD.student_id;

    -- instructor marks the student absent
    IF NEW.status = 'Absent' THEN
        NEW.time_in  := NULL;
        NEW.time_out := NULL;
        RETURN NEW;
    END IF;

    IF OLD.time_out IS NOT NULL AND NEW.time_out IS DISTINCT FROM OLD.time_out THEN
        RAISE EXCEPTION 'Time-out was already recorded at %', OLD.time_out;
    END IF;

    IF NEW.time_in IS NULL AND NEW.status <> 'Absent' THEN
        RAISE EXCEPTION 'A Present or Late record needs a time-in';
    END IF;

    IF NEW.time_out IS NOT NULL AND NEW.time_out < NEW.time_in THEN
        RAISE EXCEPTION 'Time-out (%) cannot be earlier than time-in (%)', NEW.time_out, NEW.time_in;
    END IF;

    IF NEW.time_in IS DISTINCT FROM OLD.time_in THEN
        NEW.status := CASE WHEN fn_is_late(NEW.session_id, NEW.time_in) THEN 'Late' ELSE 'Present' END;
    END IF;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_attendance_before_update ON attendance;
CREATE TRIGGER trg_attendance_before_update
BEFORE UPDATE ON attendance
FOR EACH ROW
EXECUTE FUNCTION trg_fn_attendance_before_update();
