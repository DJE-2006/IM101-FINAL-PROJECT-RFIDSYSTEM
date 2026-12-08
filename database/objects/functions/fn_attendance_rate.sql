-- =====================================================================
-- FUNCTION 3: fn_attendance_rate(student_id, schedule_id, from, to) -> NUMERIC
-- Business rule: attendance rate = (Present + Late) / closed sessions
-- of the class x 100, optionally inside a date range. Used to flag
-- students with poor attendance (below 80%).
-- Used by: sp_attendance_report (Rate column on the Reports screen).
-- =====================================================================
CREATE OR REPLACE FUNCTION fn_attendance_rate(p_student_id  INTEGER,
                                              p_schedule_id INTEGER,
                                              p_date_from   DATE DEFAULT NULL,
                                              p_date_to     DATE DEFAULT NULL)
RETURNS NUMERIC(5,2)
LANGUAGE plpgsql
STABLE
AS $$
DECLARE
    v_total    INTEGER;
    v_attended INTEGER;
BEGIN
    SELECT COUNT(*) INTO v_total
      FROM class_session cs
     WHERE cs.schedule_id = p_schedule_id
       AND cs.status = 'closed'
       AND (p_date_from IS NULL OR cs.session_date >= p_date_from)
       AND (p_date_to   IS NULL OR cs.session_date <= p_date_to);

    IF v_total = 0 THEN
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
END;
$$;
