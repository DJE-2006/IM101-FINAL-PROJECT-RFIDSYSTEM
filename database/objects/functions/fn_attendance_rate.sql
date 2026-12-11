-- =====================================================================
-- FUNCTION 3: fn_attendance_rate(student_id, schedule_id, from, to) -> DECIMAL
-- Business rule: attendance rate = (Present + Late) / closed sessions
-- of the class x 100, optionally inside a date range (NULL = no limit).
-- Excused sessions are left out of both counts (neither for nor against
-- the student); cancelled sessions are not 'closed', so they never count.
-- Used to flag students with poor attendance (below 80%).
-- Used by: sp_attendance_report (Rate column on the Reports screen).
-- Try it: SELECT fn_attendance_rate(59842517, 1, NULL, NULL);
-- =====================================================================
DROP FUNCTION IF EXISTS fn_attendance_rate;
DELIMITER $$
CREATE FUNCTION fn_attendance_rate(p_student_id  INT,
                                   p_schedule_id INT,
                                   p_date_from   DATE,
                                   p_date_to     DATE)
RETURNS DECIMAL(5,2)
READS SQL DATA
BEGIN
    DECLARE v_total    INT DEFAULT 0;
    DECLARE v_attended INT DEFAULT 0;
    DECLARE v_excused  INT DEFAULT 0;

    SELECT COUNT(*) INTO v_total
      FROM class_session cs
     WHERE cs.schedule_id = p_schedule_id
       AND cs.status = 'closed'
       AND (p_date_from IS NULL OR cs.session_date >= p_date_from)
       AND (p_date_to   IS NULL OR cs.session_date <= p_date_to);

    SELECT COUNT(*) INTO v_excused
      FROM attendance a
      JOIN class_session cs ON cs.session_id = a.session_id
     WHERE a.student_id = p_student_id
       AND cs.schedule_id = p_schedule_id
       AND cs.status = 'closed'
       AND a.status = 'Excused'
       AND (p_date_from IS NULL OR cs.session_date >= p_date_from)
       AND (p_date_to   IS NULL OR cs.session_date <= p_date_to);
    SET v_total = v_total - v_excused;

    IF v_total <= 0 THEN
        RETURN 0;
    END IF;

    SELECT COUNT(*) INTO v_attended
      FROM attendance a
      JOIN class_session cs ON cs.session_id = a.session_id
     WHERE a.student_id = p_student_id
       AND cs.schedule_id = p_schedule_id
       AND cs.status = 'closed'
       AND a.status IN ('Present', 'Late')
       AND (p_date_from IS NULL OR cs.session_date >= p_date_from)
       AND (p_date_to   IS NULL OR cs.session_date <= p_date_to);

    RETURN ROUND(v_attended * 100.0 / v_total, 2);
END$$
DELIMITER ;
