-- 001_catalog.sql  -  catalog of official HCDC courses and subjects (tables), and schedule.subject_id.
-- Safe to run more than once. The data follows in 002_hcdc_catalog.sql; 003 links sections to courses.
-- ---------------------------------------------------------------------
-- COURSE  (an official HCDC program, e.g. BSIT = Bachelor of Science in
-- Information Technology; loaded from the HCDC prospectus pages, edited by
-- the admin). course_code is the short code used in section names (BSIT 2A).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS course (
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
CREATE TABLE IF NOT EXISTS subject (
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
CREATE TABLE IF NOT EXISTS course_subject (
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

-- a schedule now points at its catalog subject; subject_name stays (it is what every screen shows) and
-- is widened to hold the longest official code + title
ALTER TABLE schedule MODIFY subject_name VARCHAR(200) NOT NULL;
ALTER TABLE schedule ADD COLUMN IF NOT EXISTS subject_id INT NULL AFTER schedule_id;
ALTER TABLE schedule ADD CONSTRAINT fk_schedule_subject FOREIGN KEY IF NOT EXISTS (subject_id)
    REFERENCES subject(subject_id) ON DELETE RESTRICT ON UPDATE CASCADE;
CREATE INDEX IF NOT EXISTS course_subject_subject_index ON course_subject (subject_id);
CREATE INDEX IF NOT EXISTS subject_title_index         ON subject (title);
