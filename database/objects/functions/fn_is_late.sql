-- =====================================================================
-- FUNCTION 2: fn_is_late(session_id, time_in, grace_minutes) -> BOOLEAN
-- Business rule (CC105 FR "Detect late attendance"): a student is LATE
-- when they tap more than the grace period (default 15 minutes) after
-- the scheduled start time of the class session. On an exam day the
-- exam's own start time is used when it has one (class_session.exam_start).
-- Used by: trg_attendance_before_insert / trg_attendance_before_update
--          to set attendance.status automatically on every RFID tap.
-- =====================================================================
CREATE OR REPLACE FUNCTION fn_is_late(p_session_id INTEGER,
                                      p_time_in    TIME,
                                      p_grace_minutes INTEGER DEFAULT 15)
RETURNS BOOLEAN
LANGUAGE plpgsql
STABLE
AS $$
DECLARE
    v_start TIME;
BEGIN
    SELECT coalesce(cs.exam_start, sch.start_time) INTO v_start
      FROM class_session cs
      JOIN schedule sch ON sch.schedule_id = cs.schedule_id
     WHERE cs.session_id = p_session_id;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Class session % does not exist', p_session_id;
    END IF;

    RETURN fn_minutes_late(v_start, p_time_in) > p_grace_minutes;
END;
$$;
