-- =====================================================================
-- TRIGGER 3: trg_student_after_update  (AFTER UPDATE ON student)
-- Business rule (CC105 Security Risks: "RFID card misuse" -> activity
-- logs): every time a student's RFID card or name is changed, a row is
-- written to audit_log so lost/replaced cards can be traced.
-- Fires from: api/students/update.php (Edit Student form).
-- =====================================================================
DROP TRIGGER IF EXISTS trg_student_after_update;
DELIMITER $$
CREATE TRIGGER trg_student_after_update
AFTER UPDATE ON student
FOR EACH ROW
BEGIN
    IF NOT (NEW.rfid_uid <=> OLD.rfid_uid) THEN
        -- NULL = no card: a card assigned later, or a lost card removed
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'RFID_CHANGED',
                CONCAT('Student ', NEW.student_id, ' (', NEW.student_name, '): card ',
                       COALESCE(OLD.rfid_uid, '(none)'), ' replaced by ', COALESCE(NEW.rfid_uid, '(none)')));
    END IF;

    -- BINARY: a change of capital letters only ("dela cruz" -> "Dela Cruz") is logged too
    IF NOT (BINARY NEW.student_name <=> BINARY OLD.student_name) THEN
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'NAME_CHANGED',
                CONCAT('Student ', NEW.student_id, ': name "', OLD.student_name,
                       '" changed to "', NEW.student_name, '"'));
    END IF;
END$$
DELIMITER ;
