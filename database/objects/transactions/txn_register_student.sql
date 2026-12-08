-- =====================================================================
-- TRANSACTION 1: txn_register_student
-- CC105 Transaction Map: STUDENT REGISTRATION + STUDENT ENROLLMENT.
-- All or nothing:
--   1. INSERT the student with the RFID card UID
--   2. INSERT one student_schedule row per selected class
--   3. INSERT an audit_log row
-- If ANY step fails (duplicate ID/card, bad card format, a class that
-- does not exist) everything is rolled back: no half-registered student.
-- Called from: api/students/create.php ("Register Student" form).
-- Demo rollback: register a new student using a card UID that is
--                already assigned -> ROLLBACK, student is not created.
-- =====================================================================
CREATE OR REPLACE PROCEDURE txn_register_student(
    p_student_id   INTEGER,
    p_student_name VARCHAR,
    p_rfid_uid     VARCHAR,
    p_schedule_ids INTEGER[],
    INOUT p_result TEXT DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_error       TEXT;
    v_schedule_id INTEGER;
    v_enrolled    INTEGER := 0;
BEGIN
    -- START TRANSACTION (the CALL opens it; the block below is atomic)
    BEGIN
        INSERT INTO student (student_id, student_name, rfid_uid)
        VALUES (p_student_id, trim(p_student_name), upper(trim(p_rfid_uid)));

        IF p_schedule_ids IS NOT NULL THEN
            FOREACH v_schedule_id IN ARRAY p_schedule_ids LOOP
                INSERT INTO student_schedule (student_id, schedule_id)
                VALUES (p_student_id, v_schedule_id);
                v_enrolled := v_enrolled + 1;
            END LOOP;
        END IF;

        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'REGISTERED',
                format('Student %s (%s) registered with card %s, enrolled in %s class(es)',
                       p_student_id, trim(p_student_name), upper(trim(p_rfid_uid)), v_enrolled));
    EXCEPTION
        WHEN unique_violation THEN
            v_error := 'Student ID or RFID card is already registered';
        WHEN foreign_key_violation THEN
            v_error := 'One of the selected classes does not exist';
        WHEN check_violation THEN
            v_error := 'Invalid data (ID must be positive, card UID must be hex characters)';
        WHEN not_null_violation THEN
            v_error := 'Student ID, name and RFID card are required';
        WHEN OTHERS THEN
            v_error := SQLERRM;
    END;

    IF v_error IS NULL THEN
        COMMIT;
        p_result := format('COMMIT: student %s registered and enrolled in %s class(es)',
                           p_student_id, v_enrolled);
    ELSE
        ROLLBACK;
        p_result := 'ROLLBACK: ' || v_error;
    END IF;
END;
$$;
