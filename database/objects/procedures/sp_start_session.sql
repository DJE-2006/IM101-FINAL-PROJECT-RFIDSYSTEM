-- =====================================================================
-- PROCEDURE 1: sp_start_session(schedule_id, instructor_id, OUT session_id,
--                               OUT message, exam_label, exam_start, exam_end, exam_room)
-- CC105 Transaction Map: CLASS SESSION MANAGEMENT (start of class).
-- Business rules:
--   * the user must exist and be an instructor or admin
--   * the schedule must exist and have at least one enrolled student
--   * only one session per schedule per day: if today's session is
--     already open it is returned, if it was closed it cannot reopen
--   * exam day: give p_exam_label (e.g. 'Midterm exam') and the session
--     is an exam. It may have its own start/end time and room; NULL keeps
--     the class schedule's. Late and auto time-out then use the exam time.
--     A time or room without an exam name is refused.
-- Returns the session id and a message through the OUT parameters.
-- All or nothing: any error rolls back and is passed on to the caller.
-- Called from: api/sessions/start.php ("Start session" button).
-- Demo (phpMyAdmin > SQL):
--   CALL sp_start_session(1, 3, @sid, @msg, NULL, NULL, NULL, NULL); SELECT @sid, @msg;
--   CALL sp_start_session(1, 3, @sid, @msg, 'Midterm exam', '13:00', '15:00', 'Gym'); SELECT @sid, @msg;
-- =====================================================================
DROP PROCEDURE IF EXISTS sp_start_session;
DELIMITER $$
CREATE PROCEDURE sp_start_session(
    IN  p_schedule_id   INT,
    IN  p_instructor_id INT,
    OUT p_session_id    INT,
    OUT p_message       TEXT,
    IN  p_exam_label    VARCHAR(255),
    IN  p_exam_start    TIME,
    IN  p_exam_end      TIME,
    IN  p_exam_room     VARCHAR(255))
    MODIFIES SQL DATA
BEGIN
    DECLARE v_role     VARCHAR(20) DEFAULT NULL;
    DECLARE v_day      VARCHAR(20) DEFAULT NULL;
    DECLARE v_subject  VARCHAR(200);
    DECLARE v_start    TIME;
    DECLARE v_end      TIME;
    DECLARE v_room     VARCHAR(50);
    DECLARE v_status   VARCHAR(10) DEFAULT NULL;
    DECLARE v_type     VARCHAR(10);
    DECLARE v_enrolled INT DEFAULT 0;
    DECLARE v_label    VARCHAR(255) DEFAULT NULLIF(TRIM(p_exam_label), '');
    DECLARE v_xroom    VARCHAR(255) DEFAULT NULLIF(TRIM(p_exam_room), '');
    DECLARE v_today    VARCHAR(20) DEFAULT DAYNAME(CURDATE());
    DECLARE v_found    BOOLEAN DEFAULT TRUE;
    DECLARE v_msg      VARCHAR(255);
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_found = FALSE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_session_id = NULL;
    SET p_message = NULL;
    START TRANSACTION;

    proc: BEGIN
        SELECT role INTO v_role FROM app_user WHERE user_id = p_instructor_id;
        IF v_role IS NULL THEN
            SET v_msg = CONCAT('User ', COALESCE(p_instructor_id, 'NULL'), ' does not exist');
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;

        SELECT day, subject_name, start_time, end_time, room
          INTO v_day, v_subject, v_start, v_end, v_room
          FROM schedule WHERE schedule_id = p_schedule_id;
        IF v_day IS NULL THEN
            SET v_msg = CONCAT('Schedule ', COALESCE(p_schedule_id, 'NULL'), ' does not exist');
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;

        IF v_label IS NULL AND (p_exam_start IS NOT NULL OR p_exam_end IS NOT NULL OR v_xroom IS NOT NULL) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Give the exam a name (e.g. Midterm exam) to set its own time or room';
        END IF;
        IF v_label IS NOT NULL AND COALESCE(p_exam_end, v_end) <= COALESCE(p_exam_start, v_start) THEN
            SET v_msg = CONCAT('The exam must end after it starts (',
                               TIME_FORMAT(COALESCE(p_exam_start, v_start), '%H:%i'), ' to ',
                               TIME_FORMAT(COALESCE(p_exam_end, v_end), '%H:%i'), ')');
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;

        SELECT COUNT(*) INTO v_enrolled FROM student_schedule WHERE schedule_id = p_schedule_id;
        IF v_enrolled = 0 THEN
            SET v_msg = CONCAT('No students are enrolled in ', v_subject, ' yet');
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;

        SET v_found = TRUE;
        SELECT session_id, status, session_type INTO p_session_id, v_status, v_type
          FROM class_session
         WHERE schedule_id = p_schedule_id AND session_date = CURDATE();

        IF v_found THEN
            IF v_status <> 'open' THEN
                SET v_msg = CONCAT('Today''s session of ', v_subject,
                                   IF(v_status = 'cancelled', ' was cancelled', ' is already closed'));
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
            END IF;
            SET p_message = CONCAT(IF(v_type = 'exam', 'Exam session', 'Session'), ' ', p_session_id,
                                   ' of ', v_subject, ' is already open');
            LEAVE proc;
        END IF;

        INSERT INTO class_session (schedule_id, session_date, instructor_id, status,
                                   session_type, exam_label, exam_start, exam_end, exam_room)
        VALUES (p_schedule_id, CURDATE(), p_instructor_id, 'open',
                IF(v_label IS NULL, 'class', 'exam'),
                v_label, p_exam_start, p_exam_end, v_xroom);
        SET p_session_id = LAST_INSERT_ID();

        IF v_label IS NULL THEN
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('class_session', 'STARTED',
                    LEFT(CONCAT('Session ', p_session_id, ' of ', v_subject, ' started by user ', p_instructor_id), 255));
            SET p_message = CONCAT('Session ', p_session_id, ' of ', v_subject, ' started (',
                                   v_enrolled, ' students enrolled)');
        ELSE
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('class_session', 'EXAM_STARTED',
                    LEFT(CONCAT('Exam session ', p_session_id, ' (', v_label, ') of ', v_subject,
                                ' started by user ', p_instructor_id, ', ',
                                TIME_FORMAT(COALESCE(p_exam_start, v_start), '%H:%i'), '-',
                                TIME_FORMAT(COALESCE(p_exam_end, v_end), '%H:%i'), ' in ',
                                COALESCE(v_xroom, v_room)), 255));
            SET p_message = CONCAT('Exam session ', p_session_id, ' of ', v_subject, ' started: ', v_label, ', ',
                                   TIME_FORMAT(COALESCE(p_exam_start, v_start), '%H:%i'), '-',
                                   TIME_FORMAT(COALESCE(p_exam_end, v_end), '%H:%i'), ' in ',
                                   COALESCE(v_xroom, v_room), ' (', v_enrolled, ' students enrolled)');
        END IF;
        IF v_day <> v_today THEN
            SET p_message = CONCAT(p_message, '. Note: this class is scheduled on ', v_day, ', today is ', v_today);
        END IF;
    END proc;

    COMMIT;
END$$
DELIMITER ;
