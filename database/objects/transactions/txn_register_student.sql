-- =====================================================================
-- TRANSACTION 1: txn_register_student
-- CC105 Transaction Map: STUDENT REGISTRATION + STUDENT ENROLLMENT.
-- All or nothing (START TRANSACTION ... COMMIT / ROLLBACK):
--   1. INSERT the student with the RFID card UID (optional: NULL or ''
--      = no card yet; the student checks in by scanning the ID barcode)
--   2. INSERT one student_schedule row per selected class
--      (p_schedule_ids is a comma-separated list, e.g. '1,2,3'; NULL or
--      '' = no class yet)
--   3. INSERT an audit_log row
-- If ANY step fails (duplicate ID/card, bad card format, a card UID equal
-- to the student ID, a class that does not exist) everything is rolled
-- back: no half-registered student. p_result says COMMIT or ROLLBACK.
-- Called from: api/students/create.php ("Register Student" form).
-- Demo rollback (phpMyAdmin > SQL): register a new student using a card
--   UID that is already assigned -> ROLLBACK, the student is not created:
--   CALL txn_register_student(12345678, 'Test Student', 'A1B2C3D4', '1,2', @r); SELECT @r;
-- =====================================================================
DROP PROCEDURE IF EXISTS txn_register_student;
DELIMITER $$
CREATE PROCEDURE txn_register_student(
    IN  p_student_id   INT,
    IN  p_student_name VARCHAR(255),
    IN  p_rfid_uid     VARCHAR(255),
    IN  p_schedule_ids TEXT,
    OUT p_result       TEXT)
    MODIFIES SQL DATA
BEGIN
    DECLARE v_errno       INT DEFAULT NULL;
    DECLARE v_error       TEXT DEFAULT NULL;
    DECLARE v_constraint  VARCHAR(64);
    DECLARE v_enrolled    INT DEFAULT 0;
    DECLARE v_uid         VARCHAR(255) DEFAULT NULLIF(UPPER(TRIM(p_rfid_uid)), '');
    DECLARE v_list        TEXT DEFAULT TRIM(COALESCE(p_schedule_ids, ''));
    DECLARE v_item        VARCHAR(255);

    START TRANSACTION;
    body: BEGIN
        DECLARE EXIT HANDLER FOR SQLEXCEPTION
            GET DIAGNOSTICS CONDITION 1 v_errno = MYSQL_ERRNO, v_error = MESSAGE_TEXT;

        INSERT INTO student (student_id, student_name, rfid_uid)
        VALUES (p_student_id, TRIM(p_student_name), v_uid);

        WHILE v_list <> '' DO
            SET v_item = TRIM(SUBSTRING_INDEX(v_list, ',', 1));
            SET v_list = IF(LOCATE(',', v_list) > 0, TRIM(SUBSTRING(v_list, LOCATE(',', v_list) + 1)), '');
            IF v_item NOT REGEXP '^[0-9]{1,9}$' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Class IDs must be whole numbers, e.g. 1,2,3';
            END IF;
            INSERT INTO student_schedule (student_id, schedule_id)
            VALUES (p_student_id, CAST(v_item AS UNSIGNED));
            SET v_enrolled = v_enrolled + 1;
        END WHILE;

        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'REGISTERED',
                CONCAT('Student ', p_student_id, ' (', TRIM(p_student_name), ') registered ',
                       IF(v_uid IS NULL, 'without a card (ID barcode only)', CONCAT('with card ', v_uid)),
                       ', enrolled in ', v_enrolled, ' class(es)'));
    END body;

    IF v_errno IS NULL THEN
        COMMIT;
        SET p_result = CONCAT('COMMIT: student ', p_student_id, ' registered and enrolled in ',
                              v_enrolled, ' class(es)');
    ELSE
        ROLLBACK;
        IF v_errno = 4025 THEN   -- CHECK constraint failed: name it in plain words
            SET v_constraint = SUBSTRING_INDEX(SUBSTRING_INDEX(v_error, '`', 2), '`', -1);
        END IF;
        SET v_error = CASE
            WHEN v_errno = 1062 THEN 'Student ID or RFID card is already registered'
            WHEN v_errno IN (1452, 1216) THEN 'One of the selected classes does not exist'
            WHEN v_errno = 1048 THEN 'Student ID and name are required'
            WHEN v_errno = 4025 THEN CASE v_constraint
                WHEN 'ck_student_rfid_not_id' THEN
                    'The card UID is the same as the student ID: that is the ID barcode, not the RFID card'
                WHEN 'ck_student_rfid_format' THEN 'Card UID must be 4-50 hex characters (0-9, A-F)'
                WHEN 'ck_student_id_positive' THEN 'Student ID must be a positive number'
                ELSE CONCAT('Invalid data (', COALESCE(v_constraint, 'check failed'), ')') END
            ELSE v_error END;
        SET p_result = CONCAT('ROLLBACK: ', v_error);
    END IF;
END$$
DELIMITER ;
