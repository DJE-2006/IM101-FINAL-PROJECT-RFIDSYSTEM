-- =====================================================================
-- TRIGGER 3: trg_student_after_update  (AFTER UPDATE ON student)
-- Business rule (CC105 Security Risks: "RFID card misuse" -> activity
-- logs): every time a student's RFID card or name is changed, a row is
-- written to audit_log so lost/replaced cards can be traced.
-- Fires from: api/students/update.php (Edit Student form).
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_student_after_update()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
BEGIN
    IF NEW.rfid_uid IS DISTINCT FROM OLD.rfid_uid THEN
        -- NULL = no card: a card assigned later, or a lost card removed
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'RFID_CHANGED',
                format('Student %s (%s): card %s replaced by %s',
                       NEW.student_id, NEW.student_name,
                       coalesce(OLD.rfid_uid, '(none)'), coalesce(NEW.rfid_uid, '(none)')));
    END IF;

    IF NEW.student_name IS DISTINCT FROM OLD.student_name THEN
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'NAME_CHANGED',
                format('Student %s: name "%s" changed to "%s"',
                       NEW.student_id, OLD.student_name, NEW.student_name));
    END IF;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_student_after_update ON student;
CREATE TRIGGER trg_student_after_update
AFTER UPDATE ON student
FOR EACH ROW
EXECUTE FUNCTION trg_fn_student_after_update();
