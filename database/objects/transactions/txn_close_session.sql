-- =====================================================================
-- TRANSACTION 3: txn_close_session
-- CC105 Transaction Map: CLASS SESSION MANAGEMENT (end of class).
-- All or nothing (START TRANSACTION ... COMMIT / ROLLBACK):
--   1. Lock the session row and check it is open and that the user may
--      manage it (fn_can_manage_session: the instructor who started it,
--      the instructor who handles the subject now, or an admin)
--   2. INSERT an 'Absent' attendance row for every enrolled student who
--      never tapped
--   3. UPDATE time_out = class end time for students who forgot to tap out
--   4. UPDATE class_session.status = 'closed'
--   5. INSERT an audit_log row
-- Any failure rolls everything back, so a session is never half-closed
-- (absences recorded but session still open, or the reverse).
-- Called from: api/sessions/close.php ("Close Session" button).
-- Demo rollback: an instructor tries to close another instructor's
--   session, or a session that is already closed:
--   CALL txn_close_session(1, 3, @r); SELECT @r;
-- =====================================================================
DROP PROCEDURE IF EXISTS txn_close_session;
DELIMITER $$
CREATE PROCEDURE txn_close_session(
    IN  p_session_id INT,
    IN  p_user_id    INT,
    OUT p_result     TEXT)
    MODIFIES SQL DATA
BEGIN
    DECLARE v_errno    INT DEFAULT NULL;
    DECLARE v_error    TEXT DEFAULT NULL;
    DECLARE v_status   VARCHAR(10) DEFAULT NULL;
    DECLARE v_end_time TIME;
    DECLARE v_absent   INT DEFAULT 0;
    DECLARE v_auto_out INT DEFAULT 0;
    DECLARE v_msg      VARCHAR(255);

    START TRANSACTION;
    body: BEGIN
        DECLARE EXIT HANDLER FOR SQLEXCEPTION
            GET DIAGNOSTICS CONDITION 1 v_errno = MYSQL_ERRNO, v_error = MESSAGE_TEXT;
        DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status = NULL;

        -- 1. class end time, or the exam's own end time on an exam day
        SELECT cs.status, COALESCE(cs.exam_end, sch.end_time)
          INTO v_status, v_end_time
          FROM class_session cs
          JOIN schedule sch ON sch.schedule_id = cs.schedule_id
         WHERE cs.session_id = p_session_id
           FOR UPDATE;

        IF v_status IS NULL THEN
            SET v_msg = CONCAT('Class session ', COALESCE(p_session_id, 'NULL'), ' does not exist');
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;

        IF NOT fn_can_manage_session(p_user_id, p_session_id) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only the assigned instructor or an admin can close this session';
        END IF;

        IF v_status <> 'open' THEN
            SET v_msg = CONCAT('Class session ', p_session_id,
                               IF(v_status = 'cancelled', ' was cancelled, so nobody is marked absent',
                                  ' is already closed'));
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
        END IF;

        -- 2. students who never tapped become Absent
        INSERT INTO attendance (student_id, session_id, time_in, status)
        SELECT ss.student_id, p_session_id, NULL, 'Absent'
          FROM student_schedule ss
          JOIN class_session cs ON cs.schedule_id = ss.schedule_id
         WHERE cs.session_id = p_session_id
           AND NOT EXISTS (SELECT 1 FROM attendance a
                            WHERE a.session_id = p_session_id
                              AND a.student_id = ss.student_id);
        SET v_absent = ROW_COUNT();

        -- 3. students who forgot to tap out get the class end time
        UPDATE attendance
           SET time_out = GREATEST(time_in, v_end_time)
         WHERE session_id = p_session_id
           AND time_in IS NOT NULL
           AND time_out IS NULL;
        SET v_auto_out = ROW_COUNT();

        -- 4. close the session
        UPDATE class_session SET status = 'closed' WHERE session_id = p_session_id;

        -- 5. log it
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('class_session', 'CLOSED',
                CONCAT('Session ', p_session_id, ' closed by user ', p_user_id, ': ',
                       v_absent, ' absent, ', v_auto_out, ' auto time-out'));
    END body;

    IF v_errno IS NULL THEN
        COMMIT;
        SET p_result = CONCAT('COMMIT: session ', p_session_id, ' closed, ', v_absent,
                              ' marked absent, ', v_auto_out, ' auto time-out');
    ELSE
        ROLLBACK;
        SET p_result = CONCAT('ROLLBACK: ', v_error);
    END IF;
END$$
DELIMITER ;
