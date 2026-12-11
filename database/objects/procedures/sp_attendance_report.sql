-- =====================================================================
-- PROCEDURE 3: sp_attendance_report(schedule_id, date_from, date_to)
-- CC105 FR: "Generate reports" (Attendance Report output view).
-- Returns one row per enrolled student: counts of Present / Late /
-- Absent, total minutes late and the attendance rate from
-- fn_attendance_rate(); students below 80% are flagged (at_risk = 1).
-- Business rules: the schedule must exist and the date range must be
-- valid (from <= to). NULL dates = no limit.
-- Called from: api/reports/attendance.php (Reports screen).
-- Demo (phpMyAdmin > SQL): CALL sp_attendance_report(1, NULL, NULL);
-- =====================================================================
DROP PROCEDURE IF EXISTS sp_attendance_report;
DELIMITER $$
CREATE PROCEDURE sp_attendance_report(
    IN p_schedule_id INT,
    IN p_date_from   DATE,
    IN p_date_to     DATE)
    READS SQL DATA
BEGIN
    DECLARE v_msg VARCHAR(255);

    IF NOT EXISTS (SELECT 1 FROM schedule WHERE schedule_id = p_schedule_id) THEN
        SET v_msg = CONCAT('Schedule ', COALESCE(p_schedule_id, 'NULL'), ' does not exist');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    IF p_date_from IS NOT NULL AND p_date_to IS NOT NULL AND p_date_from > p_date_to THEN
        SET v_msg = CONCAT('Date "from" (', p_date_from, ') must not be after date "to" (', p_date_to, ')');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    SELECT s.student_id,
           s.student_name,
           COUNT(CASE WHEN a.status = 'Present' THEN a.attendance_id END) AS present,
           COUNT(CASE WHEN a.status = 'Late'    THEN a.attendance_id END) AS late,
           COUNT(CASE WHEN a.status = 'Absent'  THEN a.attendance_id END) AS absent,
           COUNT(CASE WHEN a.status = 'Excused' THEN a.attendance_id END) AS excused,
           CAST(COALESCE(SUM(CASE WHEN a.status = 'Late'
                                  THEN fn_minutes_late(COALESCE(cs.exam_start, sch.start_time), a.time_in) END), 0)
                AS SIGNED) AS minutes_late,
           fn_attendance_rate(s.student_id, p_schedule_id, p_date_from, p_date_to) AS rate,
           fn_attendance_rate(s.student_id, p_schedule_id, p_date_from, p_date_to) < 80 AS at_risk
      FROM student_schedule ss
      JOIN student  s   ON s.student_id = ss.student_id
      JOIN schedule sch ON sch.schedule_id = ss.schedule_id
      LEFT JOIN class_session cs
             ON cs.schedule_id = ss.schedule_id
            AND cs.status = 'closed'
            AND (p_date_from IS NULL OR cs.session_date >= p_date_from)
            AND (p_date_to   IS NULL OR cs.session_date <= p_date_to)
      LEFT JOIN attendance a
             ON a.session_id = cs.session_id
            AND a.student_id = s.student_id
     WHERE ss.schedule_id = p_schedule_id
     GROUP BY s.student_id, s.student_name
     ORDER BY s.student_name;
END$$
DELIMITER ;
