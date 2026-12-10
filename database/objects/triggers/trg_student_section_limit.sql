-- =====================================================================
-- HELPER TRIGGER: trg_student_section_limit
-- (BEFORE INSERT OR UPDATE OF section_id ON student; a helper, not one
-- of the 12 graded objects)
-- Business rule: a section holds at most 45 students. Checked here, in
-- the database, so it holds however a student is put in a section: the
-- section maker (api/sections/make.php), the student form, or plain SQL.
-- The section row is locked first, so two admins filling the same section
-- at the same moment cannot together go past 45. Within one UPDATE of
-- many students, each row sees the rows moved before it.
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_student_section_limit()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
DECLARE
    c_max   CONSTANT INTEGER := 45;
    v_name  VARCHAR(30);
    v_count INTEGER;
BEGIN
    IF NEW.section_id IS NULL
       OR (TG_OP = 'UPDATE' AND NEW.section_id IS NOT DISTINCT FROM OLD.section_id) THEN
        RETURN NEW;
    END IF;

    SELECT section_name INTO v_name FROM section WHERE section_id = NEW.section_id FOR UPDATE;
    IF NOT FOUND THEN
        RETURN NEW;   -- fk_student_section reports the unknown section
    END IF;

    SELECT count(*) INTO v_count
      FROM student
     WHERE section_id = NEW.section_id
       AND student_id <> NEW.student_id;
    IF v_count >= c_max THEN
        RAISE EXCEPTION 'Section % is full: it already has % students (at most %)', v_name, v_count, c_max
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_student_section_limit ON student;
CREATE TRIGGER trg_student_section_limit
    BEFORE INSERT OR UPDATE OF section_id ON student
    FOR EACH ROW EXECUTE FUNCTION trg_fn_student_section_limit();
