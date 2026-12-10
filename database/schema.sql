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
