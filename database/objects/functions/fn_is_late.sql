-- =====================================================================
-- FUNCTION 2: fn_is_late(session_id, time_in, grace_minutes) -> BOOLEAN
-- Business rule (CC105 FR "Detect late attendance"): a student is LATE
-- when they tap more than the grace period (15 minutes; pass NULL for
-- the default) after the scheduled start time of the class session. On
-- an exam day the exam's own start time is used when it has one
-- (class_session.exam_start).
-- Used by: trg_attendance_before_insert / trg_attendance_before_update
--          to set attendance.status automatically on every RFID tap.
-- Try it: SELECT fn_is_late(1, '08:20', NULL);   -- 1 (late) if session 1 starts at 08:00
-- =====================================================================
DROP FUNCTION IF EXISTS fn_is_late;
DELIMITER $$
CREATE FUNCTION fn_is_late(p_session_id INT, p_time_in TIME, p_grace_minutes INT)
RETURNS BOOLEAN
READS SQL DATA
BEGIN
    DECLARE v_start TIME DEFAULT NULL;
    DECLARE v_msg   VARCHAR(255);

    SET v_start = (SELECT COALESCE(cs.exam_start, sch.start_time)
                     FROM class_session cs
                     JOIN schedule sch ON sch.schedule_id = cs.schedule_id
                    WHERE cs.session_id = p_session_id);

    IF v_start IS NULL THEN
        SET v_msg = CONCAT('Class session ', COALESCE(p_session_id, 'NULL'), ' does not exist');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    RETURN fn_minutes_late(v_start, p_time_in) > COALESCE(p_grace_minutes, 15);
END$$
DELIMITER ;
