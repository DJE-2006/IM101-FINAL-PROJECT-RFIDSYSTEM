-- =====================================================================
-- PROCEDURE 3: sp_attendance_report(schedule_id, date_from, date_to, cursor)
-- CC105 FR: "Generate reports" (Attendance Report output view).
-- Opens a cursor with one row per enrolled student: counts of
-- Present / Late / Absent, total minutes late and the attendance rate
-- from fn_attendance_rate(); students below 80% are flagged.
-- Business rules: the schedule must exist and the date range must be
-- valid (from <= to).
-- Called from: api/reports/attendance.php (Reports screen), which runs
--   CALL sp_attendance_report(...,'rpt'); FETCH ALL FROM rpt;
-- =====================================================================
CREATE OR REPLACE PROCEDURE sp_attendance_report(
    p_schedule_id  INTEGER,
    p_date_from    DATE,
    p_date_to      DATE,
    INOUT p_cursor REFCURSOR DEFAULT 'rpt')
LANGUAGE plpgsql
AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM schedule WHERE schedule_id = p_schedule_id) THEN
        RAISE EXCEPTION 'Schedule % does not exist', p_schedule_id;
    END IF;

    IF p_date_from IS NOT NULL AND p_date_to IS NOT NULL AND p_date_from > p_date_to THEN
        RAISE EXCEPTION 'Date "from" (%) must not be after date "to" (%)', p_date_from, p_date_to;
    END IF;

    OPEN p_cursor FOR
        SELECT s.student_id,
               s.student_name,
               COUNT(a.attendance_id) FILTER (WHERE a.status = 'Present') AS present,
               COUNT(a.attendance_id) FILTER (WHERE a.status = 'Late')    AS late,
               COUNT(a.attendance_id) FILTER (WHERE a.status = 'Absent')  AS absent,
               COALESCE(SUM(fn_minutes_late(coalesce(cs.exam_start, sch.start_time), a.time_in))
                        FILTER (WHERE a.status = 'Late'), 0)              AS minutes_late,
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
END;
$$;
