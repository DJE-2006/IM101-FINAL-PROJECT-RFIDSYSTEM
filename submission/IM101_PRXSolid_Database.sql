-- IM101_PRXSolid_Database.sql  -  RFID Attendance Monitoring System (HCDC)
-- PostgreSQL / Supabase. Run in the Supabase SQL editor or with psql.

-- =====================================================================
-- RFID Attendance Monitoring System (HCDC) - IM101 / PRX Solid
-- Database: PostgreSQL 15+ (Supabase)
-- Tables, keys, CHECK constraints, defaults and indexes.
-- Based on the CC105 Final ERD / Data Dictionary, with the changes
-- listed in the documentation (section "Changes from CC105").
-- =====================================================================

SET TIME ZONE 'Asia/Manila';

DROP TABLE IF EXISTS attendance        CASCADE;
DROP TABLE IF EXISTS class_session     CASCADE;
DROP TABLE IF EXISTS student_schedule  CASCADE;
DROP TABLE IF EXISTS schedule          CASCADE;
DROP TABLE IF EXISTS student           CASCADE;
DROP TABLE IF EXISTS section           CASCADE;
DROP TABLE IF EXISTS app_user          CASCADE;
DROP TABLE IF EXISTS audit_log         CASCADE;

-- ---------------------------------------------------------------------
-- USER  (named app_user because "user" is a reserved word in PostgreSQL)
-- ---------------------------------------------------------------------
CREATE TABLE app_user (
    user_id          SERIAL        PRIMARY KEY,
    username         VARCHAR(50)   NOT NULL,
    password         VARCHAR(255)  NOT NULL,              -- bcrypt hash, never plain text
    role             VARCHAR(20)   NOT NULL DEFAULT 'instructor',
    instructor_name  VARCHAR(100)  NOT NULL,
    created_at       TIMESTAMPTZ   NOT NULL DEFAULT now(),
    CONSTRAINT uq_user_username UNIQUE (username),
    CONSTRAINT ck_user_role     CHECK (role IN ('admin', 'instructor')),
    CONSTRAINT ck_user_username CHECK (length(trim(username)) >= 3)
);

-- ---------------------------------------------------------------------
-- SECTION  (a block of students who take their subjects together, e.g.
-- BSIT 2A; at most 45 students: trg_student_section_limit)
-- ---------------------------------------------------------------------
CREATE TABLE section (
    section_id    SERIAL        PRIMARY KEY,
    section_name  VARCHAR(30)   NOT NULL,                  -- program + year + letter, e.g. BSIT 2A
    program       VARCHAR(10)   NOT NULL,                  -- e.g. BSIT
    year_level    SMALLINT      NOT NULL,
    created_at    TIMESTAMPTZ   NOT NULL DEFAULT now(),
    CONSTRAINT uq_section_name    UNIQUE (section_name),
    CONSTRAINT ck_section_program CHECK (program ~ '^[A-Z]{2,10}$'),
    CONSTRAINT ck_section_year    CHECK (year_level BETWEEN 1 AND 5)
);

-- ---------------------------------------------------------------------
-- STUDENT
-- ---------------------------------------------------------------------
CREATE TABLE student (
    student_id    INTEGER       PRIMARY KEY,               -- HCDC ID number (= the ID card barcode)
    student_name  VARCHAR(100)  NOT NULL,
    rfid_uid      VARCHAR(50),                             -- NULL = no RFID card yet (checks in with the ID barcode)
    created_at    TIMESTAMPTZ   NOT NULL DEFAULT now(),
    section_id    INTEGER,                                 -- NULL = not in a section yet
    CONSTRAINT ck_student_id_positive CHECK (student_id > 0),
    CONSTRAINT uq_student_rfid_uid    UNIQUE (rfid_uid),   -- many NULLs allowed, each card only once
    CONSTRAINT ck_student_rfid_format CHECK (rfid_uid ~ '^[0-9A-F]{4,50}$'),
    -- an ID barcode scanned into the card field by mistake would look like a valid UID
    CONSTRAINT ck_student_rfid_not_id CHECK (rfid_uid IS DISTINCT FROM student_id::text),
    -- deleting a section keeps its students, now without a section
    CONSTRAINT fk_student_section FOREIGN KEY (section_id) REFERENCES section(section_id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ---------------------------------------------------------------------
-- SCHEDULE
-- ---------------------------------------------------------------------
CREATE TABLE schedule (
    schedule_id   SERIAL        PRIMARY KEY,
    subject_name  VARCHAR(100)  NOT NULL,
    day           VARCHAR(20)   NOT NULL,
    start_time    TIME          NOT NULL,
    end_time      TIME          NOT NULL,
    room          VARCHAR(50)   NOT NULL DEFAULT 'TBA',
    instructor_id INTEGER,      -- who handles the subject (NULL = not assigned)
    CONSTRAINT ck_schedule_day  CHECK (day IN ('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday')),
    CONSTRAINT ck_schedule_time CHECK (end_time > start_time),
    CONSTRAINT fk_schedule_instructor FOREIGN KEY (instructor_id) REFERENCES app_user(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ---------------------------------------------------------------------
-- STUDENT_SCHEDULE  (enrollment; associative entity)
-- ---------------------------------------------------------------------
CREATE TABLE student_schedule (
    student_id   INTEGER  NOT NULL,
    schedule_id  INTEGER  NOT NULL,
    CONSTRAINT pk_student_schedule PRIMARY KEY (student_id, schedule_id),
    CONSTRAINT fk_ss_student  FOREIGN KEY (student_id)  REFERENCES student(student_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ss_schedule FOREIGN KEY (schedule_id) REFERENCES schedule(schedule_id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

-- ---------------------------------------------------------------------
-- CLASS_SESSION  (one meeting of a schedule on one date)
-- ---------------------------------------------------------------------
CREATE TABLE class_session (
    session_id     SERIAL       PRIMARY KEY,
    schedule_id    INTEGER      NOT NULL,
    session_date   DATE         NOT NULL DEFAULT CURRENT_DATE,
    instructor_id  INTEGER      NOT NULL,
    status         VARCHAR(10)  NOT NULL DEFAULT 'open',
    session_type   VARCHAR(10)  NOT NULL DEFAULT 'class',   -- 'class' or 'exam'
    exam_label     VARCHAR(50),                             -- e.g. Midterm exam
    exam_start     TIME,        -- exam's own time and room; NULL = as scheduled
    exam_end       TIME,
    exam_room      VARCHAR(50),
    CONSTRAINT ck_session_status CHECK (status IN ('open', 'closed')),
    CONSTRAINT ck_session_type   CHECK (session_type IN ('class', 'exam')),
    CONSTRAINT ck_session_exam_label CHECK (session_type <> 'exam' OR coalesce(length(trim(exam_label)), 0) > 0),
    CONSTRAINT ck_session_exam_only  CHECK (session_type = 'exam'
        OR (exam_label IS NULL AND exam_start IS NULL AND exam_end IS NULL AND exam_room IS NULL)),
    CONSTRAINT ck_session_exam_time  CHECK (exam_start IS NULL OR exam_end IS NULL OR exam_end > exam_start),
    CONSTRAINT uq_session_schedule_date UNIQUE (schedule_id, session_date),
    CONSTRAINT fk_session_schedule   FOREIGN KEY (schedule_id)   REFERENCES schedule(schedule_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_session_instructor FOREIGN KEY (instructor_id) REFERENCES app_user(user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
);

-- ---------------------------------------------------------------------
-- ATTENDANCE
-- ---------------------------------------------------------------------
CREATE TABLE attendance (
    attendance_id  SERIAL       PRIMARY KEY,
    student_id     INTEGER      NOT NULL,
    session_id     INTEGER      NOT NULL,
    date           DATE         NOT NULL DEFAULT CURRENT_DATE,
    time_in        TIME,
    time_out       TIME,
    status         VARCHAR(20)  NOT NULL DEFAULT 'Present',
    time_in_method VARCHAR(10),                             -- RFID card, ID barcode or typed ID; NULL when absent
    CONSTRAINT ck_attendance_status         CHECK (status IN ('Present', 'Late', 'Absent')),
    CONSTRAINT ck_attendance_method         CHECK (time_in_method IN ('RFID', 'BARCODE', 'MANUAL')),
    CONSTRAINT ck_attendance_method_time    CHECK ((time_in IS NULL) = (time_in_method IS NULL)),
    CONSTRAINT ck_attendance_out_after_in   CHECK (time_out IS NULL OR time_in IS NULL OR time_out >= time_in),
    CONSTRAINT ck_attendance_absent_no_time CHECK (status <> 'Absent' OR time_in IS NULL),
    CONSTRAINT uq_attendance_student_session UNIQUE (student_id, session_id),
    CONSTRAINT fk_attendance_student FOREIGN KEY (student_id) REFERENCES student(student_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_attendance_session FOREIGN KEY (session_id) REFERENCES class_session(session_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
);

-- ---------------------------------------------------------------------
-- AUDIT_LOG  (new in IM101: the activity log promised in CC105 1.1.3 C)
-- ---------------------------------------------------------------------
CREATE TABLE audit_log (
    log_id      SERIAL        PRIMARY KEY,
    table_name  VARCHAR(30)   NOT NULL,
    action      VARCHAR(30)   NOT NULL,
    details     VARCHAR(255)  NOT NULL,
    logged_at   TIMESTAMPTZ   NOT NULL DEFAULT now()
);

-- ---------------------------------------------------------------------
-- INDEXES (CC105 Physical Design: non-key indexes)
-- Primary keys and UNIQUE constraints (student.rfid_uid, app_user.username)
-- already get unique B-tree indexes automatically.
-- ---------------------------------------------------------------------
CREATE INDEX student_name_index           ON student (student_name);
CREATE INDEX student_section_index        ON student (section_id);
CREATE INDEX attendance_date_index        ON attendance (date);
CREATE INDEX attendance_status_index      ON attendance (status);
CREATE INDEX attendance_timein_index      ON attendance (time_in);
CREATE INDEX attendance_timeout_index     ON attendance (time_out);
CREATE INDEX attendance_session_index     ON attendance (session_id);
CREATE INDEX schedule_subject_index       ON schedule (subject_name);
CREATE INDEX schedule_day_index           ON schedule (day);
CREATE INDEX schedule_starttime_index     ON schedule (start_time);
CREATE INDEX schedule_endtime_index       ON schedule (end_time);
CREATE INDEX session_date_index           ON class_session (session_date);
CREATE INDEX session_instructor_index     ON class_session (instructor_id);
CREATE INDEX session_schedule_index       ON class_session (schedule_id);
CREATE INDEX session_type_index           ON class_session (session_type);
CREATE INDEX schedule_instructor_index    ON schedule (instructor_id);
CREATE INDEX user_role_index              ON app_user (role);
CREATE INDEX student_schedule_sched_index ON student_schedule (schedule_id);
CREATE INDEX audit_log_time_index         ON audit_log (logged_at);

-- ---- objects/functions/fn_minutes_late.sql
-- =====================================================================
-- FUNCTION 1: fn_minutes_late(start_time, time_in) -> INTEGER
-- Business rule: how many minutes a student arrived after the class
-- started (0 if on time or early, 0 if no time-in / absent).
-- Used by: fn_is_late (late rule), api/attendance/list.php (Minutes Late
--          column on the Attendance screen) and the kiosk result.
-- =====================================================================
CREATE OR REPLACE FUNCTION fn_minutes_late(p_start_time TIME, p_time_in TIME)
RETURNS INTEGER
LANGUAGE plpgsql
IMMUTABLE
AS $$
BEGIN
    IF p_start_time IS NULL OR p_time_in IS NULL THEN
        RETURN 0;
    END IF;
    RETURN GREATEST(0, FLOOR(EXTRACT(EPOCH FROM (p_time_in - p_start_time)) / 60))::INTEGER;
END;
$$;

-- ---- objects/functions/fn_is_late.sql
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

-- ---- objects/functions/fn_attendance_rate.sql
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

-- ---- objects/functions/fn_can_manage_session.sql
-- =====================================================================
-- HELPER: fn_can_manage_session(user_id, session_id) -> BOOLEAN
-- The one place for the ownership rule (a helper, not one of the 12
-- graded objects).
--   A session may be managed by:
--   * an admin                 -> every session
--   * the instructor who started it (class_session.instructor_id).
--     Any instructor may start any class. They keep the session when
--     the subject is later handed to someone else, because it is a
--     record of who actually ran that class.
--   * the instructor who handles the subject now (schedule.instructor_id),
--     so a subject handed over by the admin comes with its open and past
--     sessions: the new instructor can see and close them.
--   Attendance rows belong to their session.
-- The role and the subject's instructor are read on every call, so a
-- demoted or deleted user, or a reassigned subject, changes access at once.
-- Unknown user or session -> FALSE.
-- Used by: txn_close_session, api/sessions/list.php,
--          api/attendance/list.php, api/attendance/update.php
--          (through require_session_access in includes/auth.php).
-- =====================================================================
CREATE OR REPLACE FUNCTION fn_can_manage_session(p_user_id    INTEGER,
                                                 p_session_id INTEGER)
RETURNS BOOLEAN
LANGUAGE sql
STABLE
AS $$
    SELECT EXISTS (
        SELECT 1
          FROM app_user u
          JOIN class_session cs ON cs.session_id = p_session_id
          JOIN schedule sch     ON sch.schedule_id = cs.schedule_id
         WHERE u.user_id = p_user_id
           AND (u.role = 'admin'
                OR cs.instructor_id = u.user_id
                OR (u.role = 'instructor' AND sch.instructor_id = u.user_id))
    );
$$;

-- ---- objects/functions/fn_can_manage_schedule.sql
-- =====================================================================
-- HELPER: fn_can_manage_schedule(user_id, schedule_id) -> BOOLEAN
-- The one place for the subject ownership rule (a helper, not one of
-- the 12 graded objects).
--   Subject owner = the instructor who handles it (schedule.instructor_id).
--   * admin       -> may edit, delete and enroll students in every subject
--   * instructor  -> only in the subjects they handle (the ones they added
--                    themselves, or that an admin assigned to them)
-- Starting a class session is not limited by this: any instructor may
-- start any class (e.g. a substitute), see fn_can_manage_session.
-- The role is read from app_user on every call. Unknown user or
-- schedule -> FALSE.
-- Used by: api/schedules/list.php (can_edit), save.php, delete.php,
--          enroll.php.
-- =====================================================================
CREATE OR REPLACE FUNCTION fn_can_manage_schedule(p_user_id     INTEGER,
                                                  p_schedule_id INTEGER)
RETURNS BOOLEAN
LANGUAGE sql
STABLE
AS $$
    SELECT EXISTS (
        SELECT 1
          FROM app_user u
          JOIN schedule sch ON sch.schedule_id = p_schedule_id
         WHERE u.user_id = p_user_id
           AND (u.role = 'admin' OR sch.instructor_id = u.user_id)
    );
$$;

-- ---- objects/triggers/trg_attendance_before_insert.sql
-- =====================================================================
-- TRIGGER 1: trg_attendance_before_insert  (BEFORE INSERT ON attendance)
-- Business rules enforced on every RFID tap / absent marking:
--   1. The class session must exist and still be OPEN.
--   2. The student must be enrolled in the schedule of that session
--      (stops proxy taps into classes the student does not have).
--   3. attendance.date is copied from the session date (cannot be faked).
--   4. Status is set automatically: no time_in -> Absent,
--      otherwise fn_is_late() decides Late or Present.
--   5. time_in_method: NULL when absent, otherwise RFID unless the
--      kiosk said the student scanned or typed the school ID.
-- Fires from: txn_record_time_in (kiosk tap) and txn_close_session.
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_attendance_before_insert()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
DECLARE
    v_status      VARCHAR(10);
    v_date        DATE;
    v_schedule_id INTEGER;
BEGIN
    SELECT status, session_date, schedule_id
      INTO v_status, v_date, v_schedule_id
      FROM class_session
     WHERE session_id = NEW.session_id;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Class session % does not exist', NEW.session_id;
    END IF;

    IF v_status = 'closed' THEN
        RAISE EXCEPTION 'Class session % is already closed', NEW.session_id;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM student_schedule
                    WHERE student_id = NEW.student_id
                      AND schedule_id = v_schedule_id) THEN
        RAISE EXCEPTION 'Student % is not enrolled in this class', NEW.student_id;
    END IF;

    NEW.date := v_date;

    IF NEW.time_in IS NULL THEN
        NEW.status         := 'Absent';
        NEW.time_out       := NULL;
        NEW.time_in_method := NULL;
    ELSE
        NEW.time_in_method := coalesce(NEW.time_in_method, 'RFID');
        IF fn_is_late(NEW.session_id, NEW.time_in) THEN
            NEW.status := 'Late';
        ELSE
            NEW.status := 'Present';
        END IF;
    END IF;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_attendance_before_insert ON attendance;
CREATE TRIGGER trg_attendance_before_insert
BEFORE INSERT ON attendance
FOR EACH ROW
EXECUTE FUNCTION trg_fn_attendance_before_insert();

-- ---- objects/triggers/trg_attendance_before_update.sql
-- =====================================================================
-- TRIGGER 2: trg_attendance_before_update  (BEFORE UPDATE ON attendance)
-- Business rules when attendance is changed (time-out tap or an
-- instructor correcting a record):
--   1. The attendance date and session can never be changed, and a
--      record cannot be moved to another student. Exception: when a
--      student's ID number is corrected (student.student_id updated,
--      ON UPDATE CASCADE) the old ID no longer exists, so the record
--      follows the student instead of pointing at a deleted ID.
--   2. A recorded time-out cannot be overwritten by another tap.
--   3. Time-out cannot be earlier than time-in.
--   4. Marking a record Absent clears its times; changing time_in
--      re-computes Present/Late with fn_is_late().
--   5. How the student checked in (time_in_method) cannot be edited;
--      it is cleared when the record is marked Absent.
-- Fires from: sp_process_rfid_tap (2nd tap = time-out),
--             txn_close_session (auto time-out) and
--             api/attendance/update.php (instructor correction).
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_attendance_before_update()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
BEGIN
    NEW.date       := OLD.date;
    NEW.session_id := OLD.session_id;
    IF NEW.student_id IS DISTINCT FROM OLD.student_id
       AND EXISTS (SELECT 1 FROM student WHERE student_id = OLD.student_id) THEN
        NEW.student_id := OLD.student_id;   -- moving a record to another student: refused
    END IF;
    NEW.time_in_method := OLD.time_in_method;

    -- instructor marks the student absent
    IF NEW.status = 'Absent' THEN
        NEW.time_in        := NULL;
        NEW.time_out       := NULL;
        NEW.time_in_method := NULL;
        RETURN NEW;
    END IF;

    IF OLD.time_out IS NOT NULL AND NEW.time_out IS DISTINCT FROM OLD.time_out THEN
        RAISE EXCEPTION 'Time-out was already recorded at %', OLD.time_out;
    END IF;

    IF NEW.time_in IS NULL AND NEW.status <> 'Absent' THEN
        RAISE EXCEPTION 'A Present or Late record needs a time-in';
    END IF;

    IF NEW.time_out IS NOT NULL AND NEW.time_out < NEW.time_in THEN
        RAISE EXCEPTION 'Time-out (%) cannot be earlier than time-in (%)', NEW.time_out, NEW.time_in;
    END IF;

    IF NEW.time_in IS DISTINCT FROM OLD.time_in THEN
        NEW.status := CASE WHEN fn_is_late(NEW.session_id, NEW.time_in) THEN 'Late' ELSE 'Present' END;
    END IF;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_attendance_before_update ON attendance;
CREATE TRIGGER trg_attendance_before_update
BEFORE UPDATE ON attendance
FOR EACH ROW
EXECUTE FUNCTION trg_fn_attendance_before_update();

-- ---- objects/triggers/trg_student_after_update.sql
-- =====================================================================
-- TRIGGER 3: trg_student_after_update  (AFTER UPDATE ON student)
-- Business rule (CC105 Security Risks: "RFID card misuse" -> activity
-- logs): every time a student's RFID card or name is changed, a row is
-- written to audit_log so lost/replaced cards can be traced.
-- Fires from: api/students/update.php (Edit Student form).
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_student_after_update()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
BEGIN
    IF NEW.rfid_uid IS DISTINCT FROM OLD.rfid_uid THEN
        -- NULL = no card: a card assigned later, or a lost card removed
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'RFID_CHANGED',
                format('Student %s (%s): card %s replaced by %s',
                       NEW.student_id, NEW.student_name,
                       coalesce(OLD.rfid_uid, '(none)'), coalesce(NEW.rfid_uid, '(none)')));
    END IF;

    IF NEW.student_name IS DISTINCT FROM OLD.student_name THEN
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'NAME_CHANGED',
                format('Student %s: name "%s" changed to "%s"',
                       NEW.student_id, OLD.student_name, NEW.student_name));
    END IF;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_student_after_update ON student;
CREATE TRIGGER trg_student_after_update
AFTER UPDATE ON student
FOR EACH ROW
EXECUTE FUNCTION trg_fn_student_after_update();

-- ---- objects/triggers/trg_student_section_limit.sql
-- =====================================================================
-- HELPER TRIGGER: trg_student_section_limit
-- (BEFORE INSERT OR UPDATE OF section_id ON student; a helper, not one
-- of the 12 graded objects)
-- Business rule: a section holds at most 45 students. Checked here, in
-- the database, so it holds however a student is put in a section: the
-- section maker (api/sections/make.php), the student form, or plain SQL.
-- The section row is locked first, so two admins filling the same section
-- at the same moment cannot together go past 45. Within one UPDATE of
-- many students, each row sees the rows moved before it.
-- =====================================================================
CREATE OR REPLACE FUNCTION trg_fn_student_section_limit()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
DECLARE
    c_max   CONSTANT INTEGER := 45;
    v_name  VARCHAR(30);
    v_count INTEGER;
BEGIN
    IF NEW.section_id IS NULL
       OR (TG_OP = 'UPDATE' AND NEW.section_id IS NOT DISTINCT FROM OLD.section_id) THEN
        RETURN NEW;
    END IF;

    SELECT section_name INTO v_name FROM section WHERE section_id = NEW.section_id FOR UPDATE;
    IF NOT FOUND THEN
        RETURN NEW;   -- fk_student_section reports the unknown section
    END IF;

    SELECT count(*) INTO v_count
      FROM student
     WHERE section_id = NEW.section_id
       AND student_id <> NEW.student_id;
    IF v_count >= c_max THEN
        RAISE EXCEPTION 'Section % is full: it already has % students (at most %)', v_name, v_count, c_max
            USING ERRCODE = 'check_violation';
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_student_section_limit ON student;
CREATE TRIGGER trg_student_section_limit
    BEFORE INSERT OR UPDATE OF section_id ON student
    FOR EACH ROW EXECUTE FUNCTION trg_fn_student_section_limit();

-- ---- objects/transactions/txn_close_session.sql
-- =====================================================================
-- TRANSACTION 3: txn_close_session
-- CC105 Transaction Map: CLASS SESSION MANAGEMENT (end of class).
-- All or nothing:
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
--                session, or a session that is already closed.
-- =====================================================================
CREATE OR REPLACE PROCEDURE txn_close_session(
    p_session_id   INTEGER,
    p_user_id      INTEGER,
    INOUT p_result TEXT DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_error       TEXT;
    v_status      VARCHAR(10);
    v_end_time    TIME;
    v_absent      INTEGER := 0;
    v_auto_out    INTEGER := 0;
BEGIN
    BEGIN
        -- class end time, or the exam's own end time on an exam day
        SELECT cs.status, coalesce(cs.exam_end, sch.end_time)
          INTO v_status, v_end_time
          FROM class_session cs
          JOIN schedule sch ON sch.schedule_id = cs.schedule_id
         WHERE cs.session_id = p_session_id
           FOR UPDATE OF cs;

        IF NOT FOUND THEN
            RAISE EXCEPTION 'Class session % does not exist', p_session_id;
        END IF;

        IF NOT fn_can_manage_session(p_user_id, p_session_id) THEN
            RAISE EXCEPTION 'Only the assigned instructor or an admin can close this session';
        END IF;

        IF v_status = 'closed' THEN
            RAISE EXCEPTION 'Class session % is already closed', p_session_id;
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
        GET DIAGNOSTICS v_absent = ROW_COUNT;

        -- 3. students who forgot to tap out get the class end time
        UPDATE attendance
           SET time_out = GREATEST(time_in, v_end_time)
         WHERE session_id = p_session_id
           AND time_in IS NOT NULL
           AND time_out IS NULL;
        GET DIAGNOSTICS v_auto_out = ROW_COUNT;

        -- 4. close the session
        UPDATE class_session SET status = 'closed' WHERE session_id = p_session_id;

        -- 5. log it
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('class_session', 'CLOSED',
                format('Session %s closed by user %s: %s absent, %s auto time-out',
                       p_session_id, p_user_id, v_absent, v_auto_out));
    EXCEPTION
        WHEN OTHERS THEN
            v_error := SQLERRM;
    END;

    IF v_error IS NULL THEN
        COMMIT;
        p_result := format('COMMIT: session %s closed, %s marked absent, %s auto time-out',
                           p_session_id, v_absent, v_auto_out);
    ELSE
        ROLLBACK;
        p_result := 'ROLLBACK: ' || v_error;
    END IF;
END;
$$;

-- ---- objects/transactions/txn_record_time_in.sql
-- =====================================================================
-- TRANSACTION 2: txn_record_time_in
-- CC105 Transaction Map: RFID ATTENDANCE RECORDING + STATUS DETECTION.
-- All or nothing:
--   1. INSERT the attendance row with the current time as time_in
--      (trg_attendance_before_insert checks enrollment / open session
--       and sets Present or Late through fn_is_late)
--   2. INSERT an audit_log row for the tap
-- If the student is not enrolled or the session is closed, the trigger
-- raises an error and BOTH inserts are rolled back.
-- p_method: 'RFID' (card tap), 'BARCODE' (ID card barcode scan) or
-- 'MANUAL' (ID number typed at the kiosk); it is stored in
-- attendance.time_in_method so instructors can see who did not use a card.
-- Called from: sp_process_rfid_tap (kiosk tap / ID scan).
-- Demo rollback (SQL editor):
--   CALL txn_record_time_in(<student not in class>, <session>, 'RFID', NULL);
-- =====================================================================
DROP PROCEDURE IF EXISTS txn_record_time_in(INTEGER, INTEGER, TEXT);   -- old signature (before p_method)

CREATE OR REPLACE PROCEDURE txn_record_time_in(
    p_student_id   INTEGER,
    p_session_id   INTEGER,
    p_method       VARCHAR DEFAULT 'RFID',
    INOUT p_result TEXT DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_error   TEXT;
    v_status  VARCHAR(20);
    v_time_in TIME;
    v_method  VARCHAR(10) := upper(coalesce(p_method, 'RFID'));
BEGIN
    BEGIN
        INSERT INTO attendance (student_id, session_id, time_in, time_in_method)
        VALUES (p_student_id, p_session_id, LOCALTIME(0), v_method)
        RETURNING status, time_in INTO v_status, v_time_in;

        INSERT INTO audit_log (table_name, action, details)
        VALUES ('attendance', 'TIME_IN',
                format('Student %s timed in at %s for session %s (%s, %s)',
                       p_student_id, v_time_in, p_session_id, v_status,
                       CASE v_method WHEN 'BARCODE' THEN 'ID barcode'
                                     WHEN 'MANUAL'  THEN 'typed ID'
                                     ELSE 'RFID card' END));
    EXCEPTION
        WHEN unique_violation THEN
            v_error := 'Student already has attendance for this session';
        WHEN OTHERS THEN
            v_error := SQLERRM;
    END;

    IF v_error IS NULL THEN
        COMMIT;
        p_result := 'COMMIT: ' || v_status;
    ELSE
        ROLLBACK;
        p_result := 'ROLLBACK: ' || v_error;
    END IF;
END;
$$;

-- ---- objects/transactions/txn_register_student.sql
-- =====================================================================
-- TRANSACTION 1: txn_register_student
-- CC105 Transaction Map: STUDENT REGISTRATION + STUDENT ENROLLMENT.
-- All or nothing:
--   1. INSERT the student with the RFID card UID (optional: NULL or ''
--      = no card yet; the student checks in by scanning the ID barcode)
--   2. INSERT one student_schedule row per selected class
--   3. INSERT an audit_log row
-- If ANY step fails (duplicate ID/card, bad card format, a card UID equal
-- to the student ID, a class that does not exist) everything is rolled
-- back: no half-registered student.
-- Called from: api/students/create.php ("Register Student" form).
-- Demo rollback: register a new student using a card UID that is
--                already assigned -> ROLLBACK, student is not created.
-- =====================================================================
CREATE OR REPLACE PROCEDURE txn_register_student(
    p_student_id   INTEGER,
    p_student_name VARCHAR,
    p_rfid_uid     VARCHAR,
    p_schedule_ids INTEGER[],
    INOUT p_result TEXT DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_error       TEXT;
    v_constraint  TEXT;
    v_schedule_id INTEGER;
    v_enrolled    INTEGER := 0;
    v_uid         VARCHAR(50) := nullif(upper(trim(p_rfid_uid)), '');
BEGIN
    -- START TRANSACTION (the CALL opens it; the block below is atomic)
    BEGIN
        INSERT INTO student (student_id, student_name, rfid_uid)
        VALUES (p_student_id, trim(p_student_name), v_uid);

        IF p_schedule_ids IS NOT NULL THEN
            FOREACH v_schedule_id IN ARRAY p_schedule_ids LOOP
                INSERT INTO student_schedule (student_id, schedule_id)
                VALUES (p_student_id, v_schedule_id);
                v_enrolled := v_enrolled + 1;
            END LOOP;
        END IF;

        INSERT INTO audit_log (table_name, action, details)
        VALUES ('student', 'REGISTERED',
                format('Student %s (%s) registered %s, enrolled in %s class(es)',
                       p_student_id, trim(p_student_name),
                       CASE WHEN v_uid IS NULL THEN 'without a card (ID barcode only)'
                            ELSE 'with card ' || v_uid END,
                       v_enrolled));
    EXCEPTION
        WHEN unique_violation THEN
            v_error := 'Student ID or RFID card is already registered';
        WHEN foreign_key_violation THEN
            v_error := 'One of the selected classes does not exist';
        WHEN check_violation THEN
            GET STACKED DIAGNOSTICS v_constraint = CONSTRAINT_NAME;
            v_error := CASE v_constraint
                WHEN 'ck_student_rfid_not_id' THEN
                    'The card UID is the same as the student ID: that is the ID barcode, not the RFID card'
                WHEN 'ck_student_rfid_format' THEN 'Card UID must be 4-50 hex characters (0-9, A-F)'
                WHEN 'ck_student_id_positive' THEN 'Student ID must be a positive number'
                ELSE 'Invalid data (' || coalesce(v_constraint, 'check failed') || ')' END;
        WHEN not_null_violation THEN
            v_error := 'Student ID and name are required';
        WHEN OTHERS THEN
            v_error := SQLERRM;
    END;

    IF v_error IS NULL THEN
        COMMIT;
        p_result := format('COMMIT: student %s registered and enrolled in %s class(es)',
                           p_student_id, v_enrolled);
    ELSE
        ROLLBACK;
        p_result := 'ROLLBACK: ' || v_error;
    END IF;
END;
$$;

-- ---- objects/procedures/sp_attendance_report.sql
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

-- ---- objects/procedures/sp_process_rfid_tap.sql
-- =====================================================================
-- PROCEDURE 2: sp_process_rfid_tap(credential, session_id, method) -> JSON
-- CC105 FR: "Read RFID card and identify user", "Record time-in and
-- time-out". This is the kiosk entry point. It CALLS the transaction
-- txn_record_time_in.
--   * p_method 'RFID'    (default): p_credential is a card UID,
--                                    looked up in student.rfid_uid
--   * p_method 'BARCODE':           p_credential is the student ID number
--                                    scanned from the ID card barcode,
--                                    looked up in student.student_id
--   * p_method 'MANUAL':            same as BARCODE, but the student typed
--                                    the ID number at the kiosk
--     The caller always says which one it sent. An 8-digit ID number is
--     also a valid hex UID, so the value alone cannot tell them apart.
--   * unknown card / ID       -> logged in audit_log, rejected
--   * kiosk bound to a room session (p_session_id given): that session is
--     used, so a student tapping into a class they are not enrolled in
--     makes txn_record_time_in ROLL BACK (anti-proxy rule)
--   * otherwise the student's open session today is used; none -> rejected
--   * first tap               -> CALL txn_record_time_in (Present/Late)
--   * tap again within 1 min  -> ignored (double tap)
--   * later tap               -> time_out recorded
--   * after time-out          -> attendance already complete
-- Called from: api/attendance/tap.php (kiosk screen / ESP32 reader).
-- Demo (SQL editor): CALL sp_process_rfid_tap('59841389', NULL, 'BARCODE', NULL);
-- =====================================================================
DROP PROCEDURE IF EXISTS sp_process_rfid_tap(VARCHAR, INTEGER, JSON);   -- old signature (before p_method)

CREATE OR REPLACE PROCEDURE sp_process_rfid_tap(
    p_credential   VARCHAR,
    p_session_id   INTEGER DEFAULT NULL,
    p_method       VARCHAR DEFAULT 'RFID',
    INOUT p_result JSON DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_method     VARCHAR(10) := upper(coalesce(p_method, 'RFID'));
    v_uid        VARCHAR(50) := upper(regexp_replace(coalesce(p_credential, ''), '[^0-9A-Fa-f]', '', 'g'));
    v_digits     VARCHAR(50) := regexp_replace(coalesce(p_credential, ''), '[^0-9]', '', 'g');
    v_student_id INTEGER;
    v_name       VARCHAR(100);
    v_session_id INTEGER;
    v_subject    VARCHAR(100);
    v_start      TIME;
    v_att_id     INTEGER;
    v_time_in    TIME;
    v_time_out   TIME;
    v_status     VARCHAR(20);
    v_txn        TEXT;
BEGIN
    IF v_method IN ('BARCODE', 'MANUAL') THEN
        -- ID card barcode / typed ID = student ID number (at most 9 digits fit in INTEGER safely)
        IF v_digits ~ '^[0-9]{1,9}$' THEN
            SELECT student_id, student_name INTO v_student_id, v_name
              FROM student WHERE student_id = v_digits::INTEGER;
        END IF;
        IF v_student_id IS NULL THEN
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('student', 'UNKNOWN_ID', format('Unregistered ID %s was %s', left(v_digits, 20),
                    CASE v_method WHEN 'MANUAL' THEN 'typed' ELSE 'scanned' END));
            p_result := json_build_object('ok', false, 'action', 'UNKNOWN',
                        'message', format('ID %s is not registered', left(v_digits, 20)));
            RETURN;
        END IF;
    ELSIF v_method = 'RFID' THEN
        SELECT student_id, student_name INTO v_student_id, v_name
          FROM student WHERE rfid_uid = v_uid;

        IF NOT FOUND THEN
            INSERT INTO audit_log (table_name, action, details)
            VALUES ('student', 'UNKNOWN_CARD', format('Unregistered card %s was tapped', v_uid));
            p_result := json_build_object('ok', false, 'action', 'UNKNOWN',
                        'message', format('Card %s is not registered', v_uid));
            RETURN;
        END IF;
    ELSE
        p_result := json_build_object('ok', false, 'action', 'ERROR',
                    'message', 'Check-in method must be RFID, BARCODE or MANUAL');
        RETURN;
    END IF;

    IF p_session_id IS NOT NULL THEN
        -- kiosk is set to one classroom session
        -- (on an exam day: the exam's start time, and its name after the subject)
        SELECT cs.session_id,
               left(sch.subject_name || coalesce(' - ' || cs.exam_label, ''), 100),
               coalesce(cs.exam_start, sch.start_time)
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch ON sch.schedule_id = cs.schedule_id
         WHERE cs.session_id = p_session_id
           AND cs.session_date = CURRENT_DATE
           AND cs.status = 'open';
    ELSE
        -- the student's open class today (closest start time first)
        SELECT cs.session_id,
               left(sch.subject_name || coalesce(' - ' || cs.exam_label, ''), 100),
               coalesce(cs.exam_start, sch.start_time)
          INTO v_session_id, v_subject, v_start
          FROM class_session cs
          JOIN schedule sch          ON sch.schedule_id = cs.schedule_id
          JOIN student_schedule ss   ON ss.schedule_id = cs.schedule_id
         WHERE ss.student_id = v_student_id
           AND cs.session_date = CURRENT_DATE
           AND cs.status = 'open'
         ORDER BY abs(EXTRACT(EPOCH FROM (coalesce(cs.exam_start, sch.start_time) - LOCALTIME)))
         LIMIT 1;
    END IF;

    IF v_session_id IS NULL THEN
        p_result := json_build_object('ok', false, 'action', 'NO_SESSION', 'student', v_name,
                    'message', 'No open class session for you right now');
        RETURN;
    END IF;

    SELECT attendance_id, time_in, time_out, status
      INTO v_att_id, v_time_in, v_time_out, v_status
      FROM attendance
     WHERE student_id = v_student_id AND session_id = v_session_id;

    IF NOT FOUND THEN
        CALL txn_record_time_in(v_student_id, v_session_id, v_method, v_txn);
        IF v_txn LIKE 'ROLLBACK%' THEN
            p_result := json_build_object('ok', false, 'action', 'ERROR', 'student', v_name,
                        'message', v_txn);
            RETURN;
        END IF;
        SELECT time_in, status INTO v_time_in, v_status
          FROM attendance WHERE student_id = v_student_id AND session_id = v_session_id;
        p_result := json_build_object('ok', true, 'action', 'TIME_IN', 'student', v_name,
                    'student_id', v_student_id, 'subject', v_subject, 'status', v_status,
                    'time', to_char(v_time_in, 'HH12:MI AM'), 'method', v_method,
                    'minutes_late', fn_minutes_late(v_start, v_time_in),
                    'message', format('Time-in recorded (%s)', v_status));
    ELSIF v_status = 'Absent' THEN
        p_result := json_build_object('ok', false, 'action', 'ABSENT', 'student', v_name,
                    'message', 'You were already marked absent for this class');
    ELSIF v_time_out IS NULL AND LOCALTIME - v_time_in < INTERVAL '1 minute' THEN
        p_result := json_build_object('ok', false, 'action', 'DUPLICATE', 'student', v_name,
                    'message', format('Already timed in at %s', to_char(v_time_in, 'HH12:MI AM')));
    ELSIF v_time_out IS NULL THEN
        UPDATE attendance SET time_out = LOCALTIME(0)
         WHERE attendance_id = v_att_id
        RETURNING time_out INTO v_time_out;
        p_result := json_build_object('ok', true, 'action', 'TIME_OUT', 'student', v_name,
                    'student_id', v_student_id, 'subject', v_subject, 'status', v_status,
                    'time', to_char(v_time_out, 'HH12:MI AM'),
                    'message', 'Time-out recorded');
    ELSE
        p_result := json_build_object('ok', false, 'action', 'DONE', 'student', v_name,
                    'message', format('Attendance already complete (out at %s)', to_char(v_time_out, 'HH12:MI AM')));
    END IF;
END;
$$;

-- ---- objects/procedures/sp_start_session.sql
-- =====================================================================
-- PROCEDURE 1: sp_start_session(schedule_id, instructor_id, ..., exam)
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
-- Returns the session id and a message (OUT through INOUT params).
-- Called from: api/sessions/start.php ("Start session" button).
-- Demo: CALL sp_start_session(1, 3, NULL, NULL, 'Midterm exam', '13:00', '15:00', 'Gym');
-- =====================================================================
DROP PROCEDURE IF EXISTS sp_start_session(INTEGER, INTEGER, INTEGER, TEXT);   -- old signature (before exams)

CREATE OR REPLACE PROCEDURE sp_start_session(
    p_schedule_id   INTEGER,
    p_instructor_id INTEGER,
    INOUT p_session_id INTEGER DEFAULT NULL,
    INOUT p_message    TEXT    DEFAULT NULL,
    p_exam_label    VARCHAR DEFAULT NULL,
    p_exam_start    TIME    DEFAULT NULL,
    p_exam_end      TIME    DEFAULT NULL,
    p_exam_room     VARCHAR DEFAULT NULL)
LANGUAGE plpgsql
AS $$
DECLARE
    v_role     VARCHAR(20);
    v_day      VARCHAR(20);
    v_subject  VARCHAR(100);
    v_start    TIME;
    v_end      TIME;
    v_room     VARCHAR(50);
    v_status   VARCHAR(10);
    v_type     VARCHAR(10);
    v_enrolled INTEGER;
    v_label    VARCHAR(50) := nullif(trim(p_exam_label), '');
    v_xroom    VARCHAR(50) := nullif(trim(p_exam_room), '');
    v_today    VARCHAR(20) := trim(to_char(CURRENT_DATE, 'Day'));
BEGIN
    SELECT role INTO v_role FROM app_user WHERE user_id = p_instructor_id;
    IF v_role IS NULL THEN
        RAISE EXCEPTION 'User % does not exist', p_instructor_id;
    END IF;

    SELECT day, subject_name, start_time, end_time, room
      INTO v_day, v_subject, v_start, v_end, v_room
      FROM schedule WHERE schedule_id = p_schedule_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Schedule % does not exist', p_schedule_id;
    END IF;

    IF v_label IS NULL AND (p_exam_start IS NOT NULL OR p_exam_end IS NOT NULL OR v_xroom IS NOT NULL) THEN
        RAISE EXCEPTION 'Give the exam a name (e.g. Midterm exam) to set its own time or room';
    END IF;
    IF v_label IS NOT NULL AND coalesce(p_exam_end, v_end) <= coalesce(p_exam_start, v_start) THEN
        RAISE EXCEPTION 'The exam must end after it starts (% to %)',
            to_char(coalesce(p_exam_start, v_start), 'HH24:MI'), to_char(coalesce(p_exam_end, v_end), 'HH24:MI');
    END IF;

    SELECT COUNT(*) INTO v_enrolled FROM student_schedule WHERE schedule_id = p_schedule_id;
    IF v_enrolled = 0 THEN
        RAISE EXCEPTION 'No students are enrolled in % yet', v_subject;
    END IF;

    SELECT session_id, status, session_type INTO p_session_id, v_status, v_type
      FROM class_session
     WHERE schedule_id = p_schedule_id AND session_date = CURRENT_DATE;

    IF FOUND THEN
        IF v_status = 'closed' THEN
            RAISE EXCEPTION 'Today''s session of % is already closed', v_subject;
        END IF;
        p_message := format('%s %s of %s is already open',
                            CASE WHEN v_type = 'exam' THEN 'Exam session' ELSE 'Session' END, p_session_id, v_subject);
        RETURN;
    END IF;

    INSERT INTO class_session (schedule_id, session_date, instructor_id, status,
                               session_type, exam_label, exam_start, exam_end, exam_room)
    VALUES (p_schedule_id, CURRENT_DATE, p_instructor_id, 'open',
            CASE WHEN v_label IS NULL THEN 'class' ELSE 'exam' END,
            v_label, p_exam_start, p_exam_end, v_xroom)
    RETURNING session_id INTO p_session_id;

    IF v_label IS NULL THEN
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('class_session', 'STARTED',
                format('Session %s of %s started by user %s', p_session_id, v_subject, p_instructor_id));
        p_message := format('Session %s of %s started (%s students enrolled)', p_session_id, v_subject, v_enrolled);
    ELSE
        INSERT INTO audit_log (table_name, action, details)
        VALUES ('class_session', 'EXAM_STARTED',
                left(format('Exam session %s (%s) of %s started by user %s, %s-%s in %s',
                            p_session_id, v_label, v_subject, p_instructor_id,
                            to_char(coalesce(p_exam_start, v_start), 'HH24:MI'),
                            to_char(coalesce(p_exam_end, v_end), 'HH24:MI'), coalesce(v_xroom, v_room)), 255));
        p_message := format('Exam session %s of %s started: %s, %s-%s in %s (%s students enrolled)',
                            p_session_id, v_subject, v_label,
                            to_char(coalesce(p_exam_start, v_start), 'HH24:MI'),
                            to_char(coalesce(p_exam_end, v_end), 'HH24:MI'), coalesce(v_xroom, v_room), v_enrolled);
    END IF;
    IF v_day <> v_today THEN
        p_message := p_message || format('. Note: this class is scheduled on %s, today is %s', v_day, v_today);
    END IF;
END;
$$;

-- =====================================================================
-- Sample data (at least 10 rows in every main table)
-- Passwords: admins = admin123, instructors = instructor123 (bcrypt)
-- itinstructor (user 11) is the IT demo instructor: handles all 11 subjects
-- =====================================================================
SET TIME ZONE 'Asia/Manila';

INSERT INTO app_user (username, password, role, instructor_name) VALUES
('admin',     '$2y$12$SP2qHNNjN4cps7irFEtLkej25rxlySKhc/FIWAArJA3x.T3BnP.V6', 'admin',      'System Administrator'),
('registrar', '$2y$12$SP2qHNNjN4cps7irFEtLkej25rxlySKhc/FIWAArJA3x.T3BnP.V6', 'admin',      'Registrar Office'),
('mreyes',    '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Maria L. Reyes'),
('jsantos',   '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Jose P. Santos'),
('agarcia',   '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Ana C. Garcia'),
('rcruz',     '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Ramon D. Cruz'),
('lmendoza',  '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Liza M. Mendoza'),
('fvillanueva','$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Felix R. Villanueva'),
('cbautista', '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Carmela S. Bautista'),
('edelacruz', '$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'Eduardo T. Dela Cruz'),
('itinstructor','$2y$12$E29WhzKp5Mpp22iGm4d7eumIxoglcLYvRbZNeStnARGDU6ilJCgL.', 'instructor', 'IT Instructor');

INSERT INTO student (student_id, student_name, rfid_uid) VALUES
(59842517, 'Dhruv Jae E. Guboc',            'A1B2C3D4'),
(59841389, 'Joshua Ralph D. Tamparong',    'B2C3D4E5'),
(59838395, 'Paulo Gabriel O. Limit',       'C3D4E5F6'),
(59838652, 'Cesar John Loyd E. Cuito',     'D4E5F6A7'),
(59840101, 'Andrea Mae P. Lopez',          'E5F6A7B8'),
(59840102, 'Bryan Kyle S. Navarro',        'F6A7B8C9'),
(59840103, 'Christine Joy A. Ramos',       '0A1B2C3D'),
(59840104, 'Daniel Luis M. Torres',        '1B2C3D4E'),
(59840105, 'Erika Faith D. Aquino',        '2C3D4E5F'),
(59840106, 'Francis Miguel R. Castillo',   '3D4E5F60'),
(59840107, 'Gwyneth Anne L. Flores',       '4E5F6071'),
(59840108, 'Harold James B. Morales',      '5F607182');

-- the 12 sample students form one block, BSIT 2A (at most 45 per section)
INSERT INTO section (section_name, program, year_level) VALUES ('BSIT 2A', 'BSIT', 2);
UPDATE student SET section_id = (SELECT section_id FROM section WHERE section_name = 'BSIT 2A');

-- instructor_id = the instructor who handles the subject: the IT demo instructor (user 11)
INSERT INTO schedule (subject_name, day, start_time, end_time, room, instructor_id) VALUES
('CC105 Information Management',          'Monday',    '08:00', '09:30', 'Room 301', 11),
('IM101 Advanced Database Systems',       'Monday',    '10:00', '11:30', 'CL-2',     11),
('IT211 Data Structures and Algorithms',  'Tuesday',   '08:00', '09:30', 'CL-1',     11),
('IT212 Object-Oriented Programming',     'Tuesday',   '13:00', '14:30', 'CL-3',     11),
('NET201 Networking 1',                   'Wednesday', '08:00', '09:30', 'Net Lab',  11),
('WEB201 Web Systems and Technologies',   'Wednesday', '13:00', '14:30', 'CL-2',     11),
('GE105 Purposive Communication',         'Thursday',  '09:00', '10:30', 'Room 204', 11),
('PE3 Physical Education 3',              'Thursday',  '15:00', '17:00', 'Gym',      11),
('IT213 Discrete Mathematics',            'Friday',    '08:00', '09:30', 'Room 305', 11),
('RE103 Christian Morality',              'Friday',    '10:00', '11:30', 'Room 210', 11),
('IT214 Human Computer Interaction',      'Saturday',  '08:00', '11:00', 'CL-4',     11);

-- every student takes schedules 1-10; the first six also take schedule 11
INSERT INTO student_schedule (student_id, schedule_id)
SELECT s.student_id, sch.schedule_id
  FROM student s CROSS JOIN schedule sch
 WHERE sch.schedule_id <= 10;
INSERT INTO student_schedule (student_id, schedule_id)
SELECT student_id, 11 FROM student ORDER BY student_id LIMIT 6;

-- past class sessions (opened, attendance taken, then closed)
INSERT INTO class_session (schedule_id, session_date, instructor_id, status) VALUES
(1,  '2026-11-23', 3,  'open'),
(1,  '2026-11-30', 3,  'open'),
(2,  '2026-11-23', 4,  'open'),
(2,  '2026-11-30', 4,  'open'),
(3,  '2026-11-24', 5,  'open'),
(3,  '2026-12-01', 5,  'open'),
(5,  '2026-12-02', 6,  'open'),
(6,  '2026-12-02', 7,  'open'),
(7,  '2026-12-03', 8,  'open'),
(9,  '2026-12-04', 9,  'open'),
(10, '2026-12-04', 10, 'open');

-- taps: most students tap between 5 min early and 19 min late;
-- trg_attendance_before_insert sets date and Present/Late automatically
INSERT INTO attendance (student_id, session_id, time_in, time_out)
SELECT ss.student_id, cs.session_id,
       sch.start_time + make_interval(mins => ((ss.student_id::bigint * 7 + cs.session_id * 3) % 25)::int - 5),
       sch.end_time
  FROM class_session cs
  JOIN schedule sch        ON sch.schedule_id = cs.schedule_id
  JOIN student_schedule ss ON ss.schedule_id = cs.schedule_id
 WHERE (ss.student_id + cs.session_id) % 6 <> 0;

-- everybody else is absent
INSERT INTO attendance (student_id, session_id, time_in)
SELECT ss.student_id, cs.session_id, NULL
  FROM class_session cs
  JOIN student_schedule ss ON ss.schedule_id = cs.schedule_id
 WHERE NOT EXISTS (SELECT 1 FROM attendance a
                    WHERE a.session_id = cs.session_id AND a.student_id = ss.student_id);

UPDATE class_session SET status = 'closed';

INSERT INTO audit_log (table_name, action, details) VALUES
('app_user', 'SEED', 'Initial users loaded'),
('student',  'SEED', 'Initial students loaded'),
('section',  'SEED', 'Section BSIT 2A loaded with the 12 sample students'),
('schedule', 'SEED', 'Initial schedules loaded'),
('class_session', 'SEED', 'Past sessions loaded and closed');
