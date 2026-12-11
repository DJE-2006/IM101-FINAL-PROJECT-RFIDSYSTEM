-- =====================================================================
-- HELPER TRIGGERS: trg_student_section_limit_insert / _update
-- (BEFORE INSERT and BEFORE UPDATE ON student; helpers, not part of the
-- 12 graded objects. MariaDB needs one trigger per event, so both call
-- the procedure chk_student_section_limit.)
-- Business rule: a section holds at most 45 students. Checked here, in
-- the database, so it holds however a student is put in a section: the
-- section maker (api/sections/make.php), the student form, or plain SQL.
-- The section row is locked first, so two admins filling the same section
-- at the same moment cannot together go past 45. Within one UPDATE of
-- many students, each row sees the rows moved before it.
-- Because of that lock, MariaDB refuses (error 1442) a statement that
-- reads table section while it moves students, e.g.
--   UPDATE student SET section_id = (SELECT section_id FROM section WHERE ...);
-- Look the section id up first (SET @s = (SELECT ...)), then UPDATE.
-- =====================================================================
DROP TRIGGER IF EXISTS trg_student_section_limit_insert;
DROP TRIGGER IF EXISTS trg_student_section_limit_update;
DROP PROCEDURE IF EXISTS chk_student_section_limit;
DELIMITER $$
CREATE PROCEDURE chk_student_section_limit(IN p_student_id INT, IN p_section_id INT)
    MODIFIES SQL DATA
BEGIN
    DECLARE c_max   INT DEFAULT 45;
    DECLARE v_name  VARCHAR(30) DEFAULT NULL;
    DECLARE v_count INT DEFAULT 0;
    DECLARE v_msg   VARCHAR(255);
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_name = NULL;

    SELECT section_name INTO v_name FROM section WHERE section_id = p_section_id FOR UPDATE;
    IF v_name IS NOT NULL THEN   -- unknown section: fk_student_section reports it
        SELECT COUNT(*) INTO v_count
          FROM student
         WHERE section_id = p_section_id
           AND student_id <> p_student_id;
        IF v_count >= c_max THEN
            SET v_msg = CONCAT('Section ', v_name, ' is full: it already has ', v_count,
                               ' students (at most ', c_max, ')');
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_student_section_limit_insert
BEFORE INSERT ON student
FOR EACH ROW
BEGIN
    IF NEW.section_id IS NOT NULL THEN
        CALL chk_student_section_limit(NEW.student_id, NEW.section_id);
    END IF;
END$$

CREATE TRIGGER trg_student_section_limit_update
BEFORE UPDATE ON student
FOR EACH ROW
BEGIN
    IF NEW.section_id IS NOT NULL AND NOT (NEW.section_id <=> OLD.section_id) THEN
        CALL chk_student_section_limit(NEW.student_id, NEW.section_id);
    END IF;
END$$
DELIMITER ;
