-- =====================================================================
-- FUNCTION 1: fn_minutes_late(start_time, time_in) -> INT
-- Business rule: how many minutes a student arrived after the class
-- started (0 if on time or early, 0 if no time-in / absent).
-- Used by: fn_is_late (late rule), api/attendance/list.php (Minutes Late
--          column on the Attendance screen) and the kiosk result.
-- Try it (phpMyAdmin > SQL): SELECT fn_minutes_late('08:00', '08:17');  -- 17
-- =====================================================================
DROP FUNCTION IF EXISTS fn_minutes_late;
DELIMITER $$
CREATE FUNCTION fn_minutes_late(p_start_time TIME, p_time_in TIME)
RETURNS INT
DETERMINISTIC
NO SQL
BEGIN
    IF p_start_time IS NULL OR p_time_in IS NULL THEN
        RETURN 0;
    END IF;
    RETURN GREATEST(0, FLOOR(TIME_TO_SEC(TIMEDIFF(p_time_in, p_start_time)) / 60));
END$$
DELIMITER ;
