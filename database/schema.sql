-- =====================================================================
-- RFID Attendance Monitoring System (HCDC) - IM101 / PRX Solid
-- Database: MariaDB 10.4+ / MySQL 8 (XAMPP), managed in phpMyAdmin
-- Tables, keys, CHECK constraints, defaults and indexes.
-- Based on the CC105 Final ERD / Data Dictionary, with the changes
-- listed in the documentation (section "Changes from CC105").
-- All times are school time (Asia/Manila, UTC+8): every connection runs
-- SET time_zone = '+08:00', so DATETIME columns hold Manila time.
-- =====================================================================

SET time_zone = '+08:00';
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS class_session;
DROP TABLE IF EXISTS student_schedule;
DROP TABLE IF EXISTS schedule;
DROP TABLE IF EXISTS student;
DROP TABLE IF EXISTS section;
DROP TABLE IF EXISTS course_subject;
DROP TABLE IF EXISTS subject;
DROP TABLE IF EXISTS course;
DROP TABLE IF EXISTS app_user;
DROP TABLE IF EXISTS audit_log;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- USER  (named app_user because "user" is a reserved word in SQL)
-- Usernames are case-sensitive (utf8mb4_bin): "Admin" and "admin" differ.
-- ---------------------------------------------------------------------
CREATE TABLE app_user (
    user_id          INT           NOT NULL AUTO_INCREMENT,
    username         VARCHAR(50)   COLLATE utf8mb4_bin NOT NULL,
    password         VARCHAR(255)  NOT NULL,              -- bcrypt hash, never plain text
    role             VARCHAR(20)   NOT NULL DEFAULT 'instructor',
    instructor_name  VARCHAR(100)  NOT NULL,
    failed_logins    SMALLINT      NOT NULL DEFAULT 0,    -- wrong passwords in a row (5 = locked)
    locked_until     DATETIME      NULL,                  -- login refused until then (15 minutes)
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_app_user      PRIMARY KEY (user_id),
    CONSTRAINT uq_user_username UNIQUE (username),
    CONSTRAINT ck_user_role     CHECK (BINARY role IN ('admin', 'instructor')),
    CONSTRAINT ck_user_username CHECK (CHAR_LENGTH(TRIM(username)) >= 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- COURSE  (an official HCDC program, e.g. BSIT = Bachelor of Science in
-- Information Technology; loaded from the HCDC prospectus pages, edited by
-- the admin). course_code is the short code used in section names (BSIT 2A).
-- ---------------------------------------------------------------------
CREATE TABLE course (
    course_id     INT           NOT NULL AUTO_INCREMENT,
    course_code   VARCHAR(10)   COLLATE utf8mb4_bin NOT NULL,  -- e.g. BSIT (capital letters only)
    course_name   VARCHAR(150)  NOT NULL,
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_course          PRIMARY KEY (course_id),
    CONSTRAINT uq_course_code     UNIQUE (course_code),
    CONSTRAINT uq_course_name     UNIQUE (course_name),
    CONSTRAINT ck_course_code     CHECK (course_code REGEXP '^[A-Z]{2,10}$'),
    CONSTRAINT ck_course_name     CHECK (CHAR_LENGTH(TRIM(course_name)) >= 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- SUBJECT  (an official subject, e.g. IM 101 Database Systems 1, 3 units).
-- The same code can have different titles in different courses (PE 101),
-- so a subject is its code + title. credited = 0 for non-credit units,
-- shown as (3.0) in the prospectus.
-- ---------------------------------------------------------------------
CREATE TABLE subject (
    subject_id    INT           NOT NULL AUTO_INCREMENT,
    subject_code  VARCHAR(30)   NOT NULL,
    title         VARCHAR(150)  NOT NULL,
    units         DECIMAL(4,1)  NOT NULL DEFAULT 3.0,
    credited      TINYINT(1)    NOT NULL DEFAULT 1,
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_subject         PRIMARY KEY (subject_id),
    CONSTRAINT uq_subject         UNIQUE (subject_code, title),
    CONSTRAINT ck_subject_code    CHECK (CHAR_LENGTH(TRIM(subject_code)) >= 2),
    CONSTRAINT ck_subject_title   CHECK (CHAR_LENGTH(TRIM(title)) >= 2),
    CONSTRAINT ck_subject_units   CHECK (units BETWEEN 0 AND 60),
    CONSTRAINT ck_subject_credit  CHECK (credited IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- COURSE_SUBJECT  (associative entity: the subjects of a course, with the
-- year and semester of the prospectus; NULL for graduate programs)
-- ---------------------------------------------------------------------
CREATE TABLE course_subject (
    course_id     INT           NOT NULL,
    subject_id    INT           NOT NULL,
    year_level    SMALLINT      NULL,
    semester      VARCHAR(10)   NULL,
    CONSTRAINT pk_course_subject  PRIMARY KEY (course_id, subject_id),
    CONSTRAINT fk_cs_course       FOREIGN KEY (course_id)  REFERENCES course(course_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_cs_subject      FOREIGN KEY (subject_id) REFERENCES subject(subject_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT ck_cs_year         CHECK (year_level BETWEEN 1 AND 5),
    CONSTRAINT ck_cs_semester     CHECK (BINARY semester IN ('1st', '2nd', 'Summer'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- SECTION  (a block of students who take their subjects together, e.g.
-- BSIT 2A; at most 45 students: trg_student_section_limit)
-- ---------------------------------------------------------------------
CREATE TABLE section (
    section_id    INT           NOT NULL AUTO_INCREMENT,
    section_name  VARCHAR(30)   NOT NULL,                  -- program + year + letter, e.g. BSIT 2A
    program       VARCHAR(10)   COLLATE utf8mb4_bin NOT NULL,  -- course code, e.g. BSIT
    year_level    SMALLINT      NOT NULL,
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_section         PRIMARY KEY (section_id),
    CONSTRAINT uq_section_name    UNIQUE (section_name),
    CONSTRAINT ck_section_program CHECK (program REGEXP '^[A-Z]{2,10}$'),
    CONSTRAINT ck_section_year    CHECK (year_level BETWEEN 1 AND 5),
    CONSTRAINT fk_section_course  FOREIGN KEY (program) REFERENCES course(course_code)
        ON DELETE RESTRICT ON UPDATE RESTRICT       -- a course with sections keeps its code
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- STUDENT
-- rfid_uid is compared exactly (utf8mb4_bin): card UIDs are upper-case hex.
-- ---------------------------------------------------------------------
CREATE TABLE student (
    student_id    INT           NOT NULL,                  -- HCDC ID number (= the ID card barcode)
    student_name  VARCHAR(100)  NOT NULL,
    rfid_uid      VARCHAR(50)   COLLATE utf8mb4_bin NULL,  -- NULL = no RFID card yet (checks in with the ID barcode)
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    section_id    INT           NULL,                      -- NULL = not in a section yet
    CONSTRAINT pk_student             PRIMARY KEY (student_id),
    CONSTRAINT ck_student_id_positive CHECK (student_id > 0),
    CONSTRAINT uq_student_rfid_uid    UNIQUE (rfid_uid),   -- many NULLs allowed, each card only once
    CONSTRAINT ck_student_rfid_format CHECK (rfid_uid REGEXP '^[0-9A-F]{4,50}$'),
    -- an ID barcode scanned into the card field by mistake would look like a valid UID
    CONSTRAINT ck_student_rfid_not_id CHECK (rfid_uid IS NULL OR rfid_uid <> CAST(student_id AS CHAR)),
    -- deleting a section keeps its students, now without a section
    CONSTRAINT fk_student_section FOREIGN KEY (section_id) REFERENCES section(section_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- SCHEDULE
-- ---------------------------------------------------------------------
CREATE TABLE schedule (
    schedule_id   INT           NOT NULL AUTO_INCREMENT,
    subject_id    INT           NULL,      -- the catalog subject (NULL = typed before the catalog existed)
    subject_name  VARCHAR(200)  NOT NULL,  -- shown everywhere: subject code + title, e.g. IM 101 Database Systems 1
    day           VARCHAR(20)   NOT NULL,
    start_time    TIME          NOT NULL,
    end_time      TIME          NOT NULL,
    room          VARCHAR(50)   NOT NULL DEFAULT 'TBA',
    instructor_id INT           NULL,      -- who handles the subject (NULL = not assigned)
    CONSTRAINT pk_schedule      PRIMARY KEY (schedule_id),
    CONSTRAINT ck_schedule_day  CHECK (BINARY day IN ('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday')),
    CONSTRAINT ck_schedule_time CHECK (end_time > start_time),
    CONSTRAINT fk_schedule_instructor FOREIGN KEY (instructor_id) REFERENCES app_user(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_schedule_subject FOREIGN KEY (subject_id) REFERENCES subject(subject_id)
        ON DELETE RESTRICT ON UPDATE CASCADE        -- a subject used by a schedule cannot be deleted
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- STUDENT_SCHEDULE  (enrollment; associative entity)
-- ---------------------------------------------------------------------
CREATE TABLE student_schedule (
    student_id   INT  NOT NULL,
    schedule_id  INT  NOT NULL,
    CONSTRAINT pk_student_schedule PRIMARY KEY (student_id, schedule_id),
    CONSTRAINT fk_ss_student  FOREIGN KEY (student_id)  REFERENCES student(student_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ss_schedule FOREIGN KEY (schedule_id) REFERENCES schedule(schedule_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- CLASS_SESSION  (one meeting of a schedule on one date)
-- ---------------------------------------------------------------------
CREATE TABLE class_session (
    session_id     INT          NOT NULL AUTO_INCREMENT,
    schedule_id    INT          NOT NULL,
    session_date   DATE         NOT NULL DEFAULT (CURRENT_DATE),
    instructor_id  INT          NOT NULL,
    status         VARCHAR(10)  NOT NULL DEFAULT 'open',
    session_type   VARCHAR(10)  NOT NULL DEFAULT 'class',   -- 'class' or 'exam'
    exam_label     VARCHAR(50)  NULL,                       -- e.g. Midterm exam
    exam_start     TIME         NULL,   -- exam's own time and room; NULL = as scheduled
    exam_end       TIME         NULL,
    exam_room      VARCHAR(50)  NULL,
    cancel_reason  VARCHAR(100) NULL,   -- why a cancelled class did not happen (holiday, suspension)
    CONSTRAINT pk_class_session  PRIMARY KEY (session_id),
    CONSTRAINT ck_session_status CHECK (BINARY status IN ('open', 'closed', 'cancelled')),
    CONSTRAINT ck_session_type   CHECK (BINARY session_type IN ('class', 'exam')),
    CONSTRAINT ck_session_exam_label CHECK (session_type <> 'exam' OR COALESCE(CHAR_LENGTH(TRIM(exam_label)), 0) > 0),
    CONSTRAINT ck_session_exam_only  CHECK (session_type = 'exam'
        OR (exam_label IS NULL AND exam_start IS NULL AND exam_end IS NULL AND exam_room IS NULL)),
    CONSTRAINT ck_session_exam_time  CHECK (exam_start IS NULL OR exam_end IS NULL OR exam_end > exam_start),
    CONSTRAINT uq_session_schedule_date UNIQUE (schedule_id, session_date),
    CONSTRAINT fk_session_schedule   FOREIGN KEY (schedule_id)   REFERENCES schedule(schedule_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_session_instructor FOREIGN KEY (instructor_id) REFERENCES app_user(user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- ATTENDANCE
-- ---------------------------------------------------------------------
CREATE TABLE attendance (
    attendance_id  INT          NOT NULL AUTO_INCREMENT,
    student_id     INT          NOT NULL,
    session_id     INT          NOT NULL,
    date           DATE         NOT NULL DEFAULT (CURRENT_DATE),
    time_in        TIME         NULL,
    time_out       TIME         NULL,
    status         VARCHAR(20)  NOT NULL DEFAULT 'Present',
    time_in_method VARCHAR(10)  NULL,                       -- RFID card, ID barcode or typed ID; NULL when absent
    remarks        VARCHAR(255) NULL,                       -- instructor's note, e.g. medical certificate
    CONSTRAINT pk_attendance                PRIMARY KEY (attendance_id),
    CONSTRAINT ck_attendance_status         CHECK (BINARY status IN ('Present', 'Late', 'Absent', 'Excused')),
    CONSTRAINT ck_attendance_method         CHECK (BINARY time_in_method IN ('RFID', 'BARCODE', 'MANUAL')),
    CONSTRAINT ck_attendance_method_time    CHECK ((time_in IS NULL) = (time_in_method IS NULL)),
    CONSTRAINT ck_attendance_out_after_in   CHECK (time_out IS NULL OR time_in IS NULL OR time_out >= time_in),
    CONSTRAINT ck_attendance_absent_no_time CHECK (status <> 'Absent' OR time_in IS NULL),
    CONSTRAINT uq_attendance_student_session UNIQUE (student_id, session_id),
    CONSTRAINT fk_attendance_student FOREIGN KEY (student_id) REFERENCES student(student_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_attendance_session FOREIGN KEY (session_id) REFERENCES class_session(session_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- AUDIT_LOG  (new in IM101: the activity log promised in CC105 1.1.3 C)
-- ---------------------------------------------------------------------
CREATE TABLE audit_log (
    log_id      INT           NOT NULL AUTO_INCREMENT,
    table_name  VARCHAR(30)   NOT NULL,
    action      VARCHAR(30)   NOT NULL,
    details     VARCHAR(255)  NOT NULL,
    logged_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_audit_log PRIMARY KEY (log_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
CREATE INDEX course_subject_subject_index ON course_subject (subject_id);
CREATE INDEX subject_title_index         ON subject (title);
