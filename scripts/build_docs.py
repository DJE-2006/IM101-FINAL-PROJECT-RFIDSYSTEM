"""Builds docs/IM101_PRXSolid_Documentation.html and prints it to PDF with Edge/Chrome.
Usage:  python scripts/build_docs.py [submission-date]
"""
import html, os, re, subprocess, sys, datetime
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import doc_content as C  # noqa: E402

ROOT = Path(__file__).resolve().parent.parent
DB = ROOT / "database"
SHOTS = ROOT / "docs" / "screenshots"
OUT_HTML = ROOT / "docs" / "IM101_PRXSolid_Documentation.html"
OUT_PDF = ROOT / "submission" / "IM101_PRXSolid_Documentation.pdf"
fig_no = 0

CSS = """
@page { size: 8.5in 11in; margin: 1in; }
body { font-family: Arial, sans-serif; font-size: 11pt; line-height: 1.5; color: #000; }
h1 { font-size: 15pt; margin: 0 0 8pt; page-break-before: always; border-bottom: 1px solid #000; }
h2 { font-size: 13pt; margin: 14pt 0 4pt; }
h3 { font-size: 11.5pt; margin: 10pt 0 2pt; }
p { margin: 0 0 6pt; text-align: justify; }
code { font-family: Consolas, 'Courier New', monospace; font-size: 10pt; }
pre { font-family: Consolas, 'Courier New', monospace; font-size: 10pt; line-height: 1.25;
      border: 1px solid #999; padding: 6pt; white-space: pre-wrap; word-break: break-word; margin: 4pt 0 8pt; }
table { border-collapse: collapse; width: 100%; margin: 4pt 0 10pt; page-break-inside: auto; }
tr { page-break-inside: avoid; }
table.grid th, table.grid td { border: 1px solid #000; padding: 2pt 5pt; vertical-align: top; font-size: 10pt; line-height: 1.3; }
table.grid th { background: #e6e6e6; text-align: left; }
figure { margin: 6pt 0 12pt; text-align: center; page-break-inside: avoid; }
figure img { max-width: 100%; max-height: 4.6in; border: 1px solid #999; }
figcaption { font-size: 10pt; font-style: italic; margin-top: 3pt; }
.cover { text-align: center; padding-top: 1.2in; }
.cv-sys { font-size: 16pt; font-weight: bold; margin-bottom: 24pt; }
.cover-t { width: 85%; margin: 0 auto; }
.cover-t th { text-align: left; width: 34%; padding: 6pt; vertical-align: top; border-bottom: 1px solid #999; }
.cover-t td { text-align: left; padding: 6pt; border-bottom: 1px solid #999; }
.toc p { margin: 0; }
.result { font-family: Consolas, monospace; font-size: 10pt; border-left: 3px solid #000; padding-left: 6pt; }
.cv h3 { margin-top: 14pt; } .cv p { margin: 0; text-align: left; }
"""


def esc(s):
    return html.escape(str(s))


def figure(name, caption):
    """Embeds docs/screenshots/<name>.png if it exists, numbering captions."""
    global fig_no
    path = SHOTS / f"{name}.png"
    if not path.exists():
        return f"<p><i>[Screenshot {esc(name)} not captured yet]</i></p>"
    fig_no += 1
    return (f'<figure><img src="screenshots/{name}.png" alt="{esc(caption)}">'
            f"<figcaption>Figure {fig_no}. {esc(caption)}</figcaption></figure>")


def sql_file(rel):
    return f"<pre>{esc((DB / rel).read_text(encoding='utf8').strip())}</pre>"


def table(head, rows):
    h = "".join(f"<th>{esc(x)}</th>" for x in head)
    b = "".join("<tr>" + "".join(f"<td>{x}</td>" for x in r) + "</tr>" for r in rows)
    return f'<table class="grid"><tr>{h}</tr>{b}</table>'


# (attribute, description, type, size, NOT NULL, unique, part of PK, FK, FK relation)
DICT = {
    "APP_USER": [
        ("user_id", "Unique ID of the user", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("username", "Login name, at least 3 characters (CHECK)", "VARCHAR", "50", "YES", "YES", "NO", "NO", ""),
        ("password", "bcrypt hash of the password", "VARCHAR", "255", "YES", "NO", "NO", "NO", ""),
        ("role", "admin or instructor (CHECK, default instructor)", "VARCHAR", "20", "YES", "NO", "NO", "NO", ""),
        ("instructor_name", "Full name of the instructor or admin", "VARCHAR", "100", "YES", "NO", "NO", "NO", ""),
        ("failed_logins", "Wrong passwords in a row (default 0; reset by a good login)", "SMALLINT", "-", "YES", "NO", "NO", "NO", ""),
        ("locked_until", "Login refused until this time (15 minutes after the 5th wrong password). NULL = not locked", "DATETIME", "-", "NO", "NO", "NO", "NO", ""),
        ("created_at", "When the account was created (default CURRENT_TIMESTAMP, Manila time)", "DATETIME", "-", "YES", "NO", "NO", "NO", "")],
    "STUDENT": [
        ("student_id", "HCDC ID number, also printed as the ID card barcode (CHECK &gt; 0)", "INTEGER", "-", "YES", "YES", "YES", "NO", ""),
        ("student_name", "Full name of the student", "VARCHAR", "100", "YES", "NO", "NO", "NO", ""),
        ("rfid_uid", "RFID card UID, uppercase hex (CHECK). NULL = no card yet: the student checks in with the ID barcode", "VARCHAR", "50", "NO", "YES", "NO", "NO", ""),
        ("section_id", "The student's section (block), e.g. BSIT 2A. NULL = no section yet. At most 45 students per section (trg_student_section_limit)",
         "INTEGER", "-", "NO", "NO", "NO", "YES", "Section (delete SET NULL, update CASCADE)"),
        ("created_at", "When the student was registered (default CURRENT_TIMESTAMP, Manila time)", "DATETIME", "-", "YES", "NO", "NO", "NO", "")],
    "SECTION (new)": [
        ("section_id", "Unique ID of the section", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("section_name", "Block name: program, year level and letter, e.g. BSIT 2A", "VARCHAR", "30", "YES", "YES", "NO", "NO", ""),
        ("program", "Program code, e.g. BSIT: a course code of the catalog", "VARCHAR", "10", "YES", "NO", "NO", "YES",
         "Course.course_code (delete RESTRICT, update RESTRICT)"),
        ("year_level", "Year level 1 to 5 (CHECK)", "SMALLINT", "-", "YES", "NO", "NO", "NO", ""),
        ("created_at", "When the section was made (default CURRENT_TIMESTAMP, Manila time)", "DATETIME", "-", "YES", "NO", "NO", "NO", "")],
    "COURSE (new)": [
        ("course_id", "Unique ID of the course (program)", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("course_code", "Short code, 2 to 10 capital letters, e.g. BSIT (CHECK); section names start with it", "VARCHAR", "10", "YES", "YES", "NO", "NO", ""),
        ("course_name", "Official name, e.g. Bachelor of Science in Information Technology", "VARCHAR", "150", "YES", "YES", "NO", "NO", ""),
        ("created_at", "When the course was added (default CURRENT_TIMESTAMP, Manila time)", "DATETIME", "-", "YES", "NO", "NO", "NO", "")],
    "SUBJECT (new)": [
        ("subject_id", "Unique ID of the subject", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("subject_code", "Code from the prospectus, e.g. IM 101 (UNIQUE with title)", "VARCHAR", "30", "YES", "YES", "NO", "NO", ""),
        ("title", "Descriptive title, e.g. Database Systems 1 (UNIQUE with subject_code)", "VARCHAR", "150", "YES", "YES", "NO", "NO", ""),
        ("units", "Units, 0 to 60 (CHECK, default 3.0)", "DECIMAL(4,1)", "-", "YES", "NO", "NO", "NO", ""),
        ("credited", "1 = credit units; 0 = non-credit, shown as (3.0) in the prospectus (default 1)", "TINYINT(1)", "-", "YES", "NO", "NO", "NO", "")],
    "COURSE_SUBJECT (new)": [
        ("course_id", "The course", "INTEGER", "-", "YES", "NO", "YES", "YES", "Course (CASCADE)"),
        ("subject_id", "A subject of that course (a GE subject is in many courses)", "INTEGER", "-", "YES", "NO", "YES", "YES", "Subject (CASCADE)"),
        ("year_level", "Year it is taken in this course, 1 to 5 (CHECK). NULL = not set", "SMALLINT", "-", "NO", "NO", "NO", "NO", ""),
        ("semester", "1st, 2nd or Summer (CHECK). NULL = not set", "VARCHAR", "10", "NO", "NO", "NO", "NO", "")],
    "SCHEDULE": [
        ("schedule_id", "Unique ID of the schedule (subject)", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("subject_id", "The catalog subject. NULL only for schedules made before the catalog that are not matched yet",
         "INTEGER", "-", "NO", "NO", "NO", "YES", "Subject (delete RESTRICT, update CASCADE)"),
        ("subject_name", "Subject as shown everywhere: code and title from the catalog, e.g. IM 101 Database Systems 1", "VARCHAR", "200", "YES", "NO", "NO", "NO", ""),
        ("day", "Day of the week, Monday to Saturday (CHECK)", "VARCHAR", "20", "YES", "NO", "NO", "NO", ""),
        ("start_time", "Class start time", "TIME", "-", "YES", "NO", "NO", "NO", ""),
        ("end_time", "Class end time (CHECK end_time &gt; start_time)", "TIME", "-", "YES", "NO", "NO", "NO", ""),
        ("room", "Where the class meets (default TBA)", "VARCHAR", "50", "YES", "NO", "NO", "NO", ""),
        ("instructor_id", "Instructor who handles the subject. NULL = not assigned", "INTEGER", "-", "NO", "NO", "NO", "YES",
         "App_User (delete SET NULL, update CASCADE)")],
    "STUDENT_SCHEDULE": [
        ("student_id", "ID of the student", "INTEGER", "-", "YES", "NO", "YES", "YES", "Student (CASCADE)"),
        ("schedule_id", "ID of the schedule", "INTEGER", "-", "YES", "NO", "YES", "YES", "Schedule (CASCADE)")],
    "CLASS_SESSION": [
        ("session_id", "Unique ID of the class session", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("schedule_id", "ID of the schedule", "INTEGER", "-", "YES", "NO", "NO", "YES", "Schedule (RESTRICT)"),
        ("session_date", "Date of the meeting (default CURDATE())", "DATE", "-", "YES", "NO", "NO", "NO", ""),
        ("instructor_id", "Instructor who started the session", "INTEGER", "-", "YES", "NO", "NO", "YES", "App_User (RESTRICT)"),
        ("status", "open, closed or cancelled (CHECK, default open)", "VARCHAR", "10", "YES", "NO", "NO", "NO", ""),
        ("session_type", "class or exam (CHECK, default class)", "VARCHAR", "10", "YES", "NO", "NO", "NO", ""),
        ("exam_label", "Name of the exam, e.g. Midterm exam. Required for an exam, NULL for a class", "VARCHAR", "50", "NO", "NO", "NO", "NO", ""),
        ("exam_start", "Exam start time. NULL = the class start time", "TIME", "-", "NO", "NO", "NO", "NO", ""),
        ("exam_end", "Exam end time. NULL = the class end time", "TIME", "-", "NO", "NO", "NO", "NO", ""),
        ("exam_room", "Exam room. NULL = the class room", "VARCHAR", "50", "NO", "NO", "NO", "NO", ""),
        ("cancel_reason", "Why a cancelled class did not happen, e.g. holiday or class suspension. NULL otherwise", "VARCHAR", "100", "NO", "NO", "NO", "NO", "")],
    "ATTENDANCE": [
        ("attendance_id", "Unique ID of the attendance record", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("student_id", "ID of the student", "INTEGER", "-", "YES", "NO", "NO", "YES", "Student (CASCADE)"),
        ("session_id", "ID of the class session", "INTEGER", "-", "YES", "NO", "NO", "YES", "Class_Session (RESTRICT)"),
        ("date", "Date of the record; the insert trigger copies it from the session", "DATE", "-", "YES", "NO", "NO", "NO", ""),
        ("time_in", "Time of arrival. NULL when Absent", "TIME", "-", "NO", "NO", "NO", "NO", ""),
        ("time_out", "Time of leaving (CHECK not before time_in)", "TIME", "-", "NO", "NO", "NO", "NO", ""),
        ("status", "Present, Late or Absent (set by the triggers), or Excused (set by the instructor) (CHECK, default Present)", "VARCHAR", "20", "YES", "NO", "NO", "NO", ""),
        ("time_in_method", "RFID (card), BARCODE (ID card scan) or MANUAL (typed ID) (CHECK). NULL exactly when time_in is NULL", "VARCHAR", "10", "NO", "NO", "NO", "NO", ""),
        ("remarks", "Instructor's note, e.g. the reason for Excused (medical certificate). NULL = none", "VARCHAR", "255", "NO", "NO", "NO", "NO", "")],
    "AUDIT_LOG (new)": [
        ("log_id", "Unique ID of the log entry", "INT AUTO_INCREMENT", "-", "YES", "YES", "YES", "NO", ""),
        ("table_name", "Table the entry is about", "VARCHAR", "30", "YES", "NO", "NO", "NO", ""),
        ("action", "What happened, e.g. RFID_CHANGED, UNKNOWN_CARD", "VARCHAR", "30", "YES", "NO", "NO", "NO", ""),
        ("details", "Readable description", "VARCHAR", "255", "YES", "NO", "NO", "NO", ""),
        ("logged_at", "When it happened (default CURRENT_TIMESTAMP, Manila time)", "DATETIME", "-", "YES", "NO", "NO", "NO", "")],
}

# (entity, attribute(s), index name, kind); same 42 indexes as information_schema.STATISTICS on the database
INDEXES = [
    ("App_User", "user_id", "PRIMARY", "Primary key"),
    ("App_User", "username", "uq_user_username", "Unique"),
    ("App_User", "role", "user_role_index", "Non-key"),
    ("Student", "student_id", "PRIMARY", "Primary key"),
    ("Student", "rfid_uid", "uq_student_rfid_uid", "Unique"),
    ("Student", "student_name", "student_name_index", "Non-key"),
    ("Student", "section_id", "student_section_index", "Non-key"),
    ("Section", "section_id", "PRIMARY", "Primary key"),
    ("Section", "section_name", "uq_section_name", "Unique"),
    ("Section", "program", "fk_section_course", "Non-key (foreign key)"),
    ("Course", "course_id", "PRIMARY", "Primary key"),
    ("Course", "course_code", "uq_course_code", "Unique"),
    ("Course", "course_name", "uq_course_name", "Unique"),
    ("Subject", "subject_id", "PRIMARY", "Primary key"),
    ("Subject", "subject_code, title", "uq_subject", "Unique"),
    ("Subject", "title", "subject_title_index", "Non-key"),
    ("Course_Subject", "course_id, subject_id", "PRIMARY", "Primary key"),
    ("Course_Subject", "subject_id", "course_subject_subject_index", "Non-key"),
    ("Schedule", "schedule_id", "PRIMARY", "Primary key"),
    ("Schedule", "subject_id", "fk_schedule_subject", "Non-key (foreign key)"),
    ("Schedule", "subject_name", "schedule_subject_index", "Non-key"),
    ("Schedule", "day", "schedule_day_index", "Non-key"),
    ("Schedule", "start_time", "schedule_starttime_index", "Non-key"),
    ("Schedule", "end_time", "schedule_endtime_index", "Non-key"),
    ("Schedule", "instructor_id", "schedule_instructor_index", "Non-key"),
    ("Student_Schedule", "student_id, schedule_id", "PRIMARY", "Primary key"),
    ("Student_Schedule", "schedule_id", "student_schedule_sched_index", "Non-key"),
    ("Class_Session", "session_id", "PRIMARY", "Primary key"),
    ("Class_Session", "schedule_id, session_date", "uq_session_schedule_date", "Unique"),
    ("Class_Session", "schedule_id", "session_schedule_index", "Non-key"),
    ("Class_Session", "session_date", "session_date_index", "Non-key"),
    ("Class_Session", "instructor_id", "session_instructor_index", "Non-key"),
    ("Class_Session", "session_type", "session_type_index", "Non-key"),
    ("Attendance", "attendance_id", "PRIMARY", "Primary key"),
    ("Attendance", "student_id, session_id", "uq_attendance_student_session", "Unique"),
    ("Attendance", "session_id", "attendance_session_index", "Non-key"),
    ("Attendance", "date", "attendance_date_index", "Non-key"),
    ("Attendance", "status", "attendance_status_index", "Non-key"),
    ("Attendance", "time_in", "attendance_timein_index", "Non-key"),
    ("Attendance", "time_out", "attendance_timeout_index", "Non-key"),
    ("Audit_Log", "log_id", "PRIMARY", "Primary key"),
    ("Audit_Log", "logged_at", "audit_log_time_index", "Non-key")]

# (parent -> child, foreign key, ON DELETE, ON UPDATE, meaning)
CONSTRAINTS = [
    ("STUDENT -&gt; ATTENDANCE", "fk_attendance_student", "CASCADE", "CASCADE",
     "Deleting a student deletes their attendance. Correcting a student ID updates their attendance rows."),
    ("SECTION -&gt; STUDENT", "fk_student_section", "SET NULL", "CASCADE",
     "Deleting a section keeps its students, now without a section, and every subject they are enrolled in."),
    ("COURSE -&gt; SECTION", "fk_section_course", "RESTRICT", "RESTRICT",
     "Every section's program is a catalog course. A course with sections cannot be deleted or have its code changed."),
    ("COURSE -&gt; COURSE_SUBJECT", "fk_cs_course", "CASCADE", "CASCADE",
     "Deleting a course removes its subject list; the subjects stay in the catalog."),
    ("SUBJECT -&gt; COURSE_SUBJECT", "fk_cs_subject", "CASCADE", "CASCADE",
     "Deleting a subject removes it from every course."),
    ("SUBJECT -&gt; SCHEDULE", "fk_schedule_subject", "RESTRICT", "CASCADE",
     "A subject that a schedule uses cannot be deleted."),
    ("STUDENT -&gt; STUDENT_SCHEDULE", "fk_ss_student", "CASCADE", "CASCADE",
     "Deleting a student removes their enrollments. A corrected student ID carries over."),
    ("SCHEDULE -&gt; STUDENT_SCHEDULE", "fk_ss_schedule", "CASCADE", "CASCADE",
     "Deleting a schedule removes its class list."),
    ("SCHEDULE -&gt; CLASS_SESSION", "fk_session_schedule", "RESTRICT", "RESTRICT",
     "A schedule that already has sessions cannot be deleted (see the figure below)."),
    ("APP_USER -&gt; CLASS_SESSION", "fk_session_instructor", "RESTRICT", "RESTRICT",
     "An instructor who has started sessions cannot be deleted."),
    ("APP_USER -&gt; SCHEDULE", "fk_schedule_instructor", "SET NULL", "CASCADE",
     "Deleting an instructor keeps their subjects, marked 'Not assigned', for an admin to reassign."),
    ("CLASS_SESSION -&gt; ATTENDANCE", "fk_attendance_session", "RESTRICT", "RESTRICT",
     "A session that has attendance cannot be deleted.")]

CHECKS = [
    ("app_user", "ck_user_role", "BINARY role IN ('admin','instructor') (BINARY: exact case, as in the design)"),
    ("app_user", "ck_user_username", "CHAR_LENGTH(TRIM(username)) &gt;= 3"),
    ("student", "ck_student_id_positive", "student_id &gt; 0"),
    ("student", "ck_student_rfid_format", "rfid_uid REGEXP '^[0-9A-F]{4,50}$': 4 to 50 uppercase hex characters (the column's binary collation makes it case-sensitive; NULL passes: no card yet)"),
    ("student", "ck_student_rfid_not_id", "rfid_uid IS NULL OR rfid_uid &lt;&gt; CAST(student_id AS CHAR): the ID barcode typed into the card field is refused"),
    ("section", "ck_section_program", "program REGEXP '^[A-Z]{2,10}$': 2 to 10 capital letters (binary collation, case-sensitive)"),
    ("section", "ck_section_year", "year_level BETWEEN 1 AND 5"),
    ("course", "ck_course_code", "course_code REGEXP '^[A-Z]{2,10}$' (binary collation, case-sensitive)"),
    ("course", "ck_course_name", "CHAR_LENGTH(TRIM(course_name)) &gt;= 3"),
    ("subject", "ck_subject_code, ck_subject_title", "code and title at least 2 characters"),
    ("subject", "ck_subject_units", "units BETWEEN 0 AND 60 (one HCDC subject, OBT Onboard Training, has 40)"),
    ("subject", "ck_subject_credit", "credited IN (0,1)"),
    ("course_subject", "ck_cs_year", "year_level BETWEEN 1 AND 5"),
    ("course_subject", "ck_cs_semester", "semester IN ('1st','2nd','Summer') (exact case)"),
    ("schedule", "ck_schedule_day", "day IN ('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday')"),
    ("schedule", "ck_schedule_time", "end_time &gt; start_time"),
    ("class_session", "ck_session_status", "BINARY status IN ('open','closed','cancelled') (exact case)"),
    ("class_session", "ck_session_type", "session_type IN ('class','exam')"),
    ("class_session", "ck_session_exam_label", "an exam has a non-blank exam_label"),
    ("class_session", "ck_session_exam_only", "exam_label, exam_start, exam_end and exam_room stay NULL unless session_type = 'exam'"),
    ("class_session", "ck_session_exam_time", "exam_end &gt; exam_start when both are set"),
    ("attendance", "ck_attendance_status", "BINARY status IN ('Present','Late','Absent','Excused') (exact case)"),
    ("attendance", "ck_attendance_out_after_in", "time_out &gt;= time_in when both are set"),
    ("attendance", "ck_attendance_absent_no_time", "an Absent row has no time_in"),
    ("attendance", "ck_attendance_method", "time_in_method IN ('RFID','BARCODE','MANUAL')"),
    ("attendance", "ck_attendance_method_time", "time_in_method is NULL exactly when time_in is NULL")]

DEFAULTS = [
    ("app_user", "role", "'instructor'"), ("app_user", "failed_logins", "0"), ("app_user", "created_at", "CURRENT_TIMESTAMP"),
    ("student", "created_at", "CURRENT_TIMESTAMP"), ("section", "created_at", "CURRENT_TIMESTAMP"), ("schedule", "room", "'TBA'"),
    ("course", "created_at", "CURRENT_TIMESTAMP"), ("subject", "units", "3.0"), ("subject", "credited", "1"),
    ("class_session", "session_date", "(CURRENT_DATE)"), ("class_session", "status", "'open'"),
    ("class_session", "session_type", "'class'"), ("attendance", "date", "(CURRENT_DATE)"),
    ("attendance", "status", "'Present'"), ("audit_log", "logged_at", "CURRENT_TIMESTAMP")]

TXN_MAP = [
    ("User Authentication", "SELECT app_user by username; refused while locked_until is in the future; password_verify(); "
     "wrong password: UPDATE failed_logins (the 5th sets locked_until and INSERT audit_log LOCKED); good password: reset both",
     "api/auth/login.php"),
    ("Change Own Password", "SELECT the hash; password_verify(current); UPDATE app_user SET password; INSERT audit_log PASSWORD_CHANGED",
     "api/auth/password.php"),
    ("Student Registration + Enrollment", "INSERT student; INSERT student_schedule (n); INSERT audit_log", "txn_register_student"),
    ("Schedule / Subject Setup", "Time-clash check (same instructor, or same room); INSERT or UPDATE schedule; DELETE schedule. "
     "Adding and deleting also INSERT audit_log in the same transaction. Admins: any subject; instructors add their own subjects and change only those",
     "api/schedules/save.php, delete.php (fn_can_manage_schedule)"),
    ("Student Enrollment (class list)", "One transaction. Saving a class list: DELETE the old list, then INSERT the new one. "
     "Bulk add (many students at once): INSERT ... SELECT ... WHERE NOT EXISTS, so students already enrolled are kept",
     "api/schedules/enroll.php (mode replace / add)"),
    ("Class Session Start (class or exam)", "SELECT checks; INSERT class_session (exam: name, own time and room); INSERT audit_log", "sp_start_session"),
    ("RFID / ID Barcode Attendance Recording", "SELECT student (by card UID or by ID number), session; INSERT attendance; INSERT audit_log", "sp_process_rfid_tap -&gt; txn_record_time_in"),
    ("Attendance Status Detection", "BEFORE INSERT/UPDATE trigger calls fn_is_late", "trg_attendance_before_insert / _update"),
    ("Class Session Close", "INSERT Absent rows; UPDATE time_out; UPDATE class_session; INSERT audit_log", "txn_close_session"),
    ("Class Cancellation", "One transaction: SELECT class_session FOR UPDATE (must be open); UPDATE status = 'cancelled', cancel_reason; "
     "INSERT audit_log CANCELLED. No Absent rows are added", "api/sessions/cancel.php (fn_can_manage_session)"),
    ("Excuse an Absence", "UPDATE attendance SET status = 'Excused', remarks (the update trigger keeps any recorded times)",
     "api/attendance/update.php"),
    ("Student Attendance History", "SELECT the student; per subject: COUNT by status and fn_attendance_rate over closed sessions; every record. "
     "Instructors see only their own subjects (fn_can_manage_schedule)", "api/students/history.php"),
    ("View Attendance Records / Report", "SELECT ... fn_minutes_late; CALL sp_attendance_report (returns the rows)", "attendance/list.php, reports/attendance.php"),
    ("Section Maker", "One transaction: lock the students; INSERT section (n); UPDATE student SET section_id; INSERT audit_log. "
     "At most 45 per section, alphabetical by surname, even sizes; all or nothing. A trigger refuses a 46th student however it is added",
     "api/sections/make.php (trg_student_section_limit_insert / _update)"),
    ("Session Ownership Check", "SELECT fn_can_manage_session(user, session) before reading or changing a session's attendance",
     "attendance/list.php, attendance/update.php, sessions/list.php, txn_close_session"),
    ("Subject Ownership Check", "SELECT fn_can_manage_schedule(user, schedule) before changing a subject or its class list",
     "schedules/list.php, save.php, delete.php, enroll.php")]

# (name, type, file, business rule, where used in the system, [(figure, caption)])
OBJECTS = [
    ("txn_register_student", "Transaction", "objects/transactions/txn_register_student.sql",
     "A student is registered together with the card (optional: no card = ID barcode check-in) and class enrollments, or not at all. A card UID equal to the student ID is refused.",
     "Admin &gt; Students &gt; Register Student form (api/students/create.php).",
     [("txn1_commit", "Register Student: COMMIT, student and 2 enrollments saved"),
      ("txn1_rollback", "Register Student with a card that is already used: ROLLBACK, nothing saved"),
      ("txn1_after", "Students list after the rollback: the second student does not exist")]),
    ("txn_record_time_in", "Transaction", "objects/transactions/txn_record_time_in.sql",
     "A time-in, how it was made (RFID card or ID barcode) and its audit entry are saved together; a tap for a class the student is not enrolled in, or a closed session, saves nothing.",
     "Kiosk tap, called inside sp_process_rfid_tap (api/attendance/tap.php).",
     [("txn2_commit", "Kiosk: first tap, time-in COMMIT (status decided by fn_is_late)"),
      ("txn2_rollback", "Kiosk: tap into a closed session, ROLLBACK message")]),
    ("txn_close_session", "Transaction", "objects/transactions/txn_close_session.sql",
     "Closing a class marks every non-tapper Absent, fills missing time-outs and closes the session as one unit. A closed or cancelled session cannot be closed (a cancelled class marks nobody absent).",
     "Instructor &gt; Sessions &gt; Close button (api/sessions/close.php).",
     [("txn3_commit", "Close Session: COMMIT with number of absences"),
      ("txn3_rollback", "Closing a session that is already closed: ROLLBACK"),
      ("txn3_after", "Attendance of the closed session: absentees added by the transaction")]),
    ("sp_start_session", "Stored procedure", "objects/procedures/sp_start_session.sql",
     "Only one session per class per day, so a closed or cancelled class cannot be started again that day; the class must have enrolled students. On an exam day the session is an exam: it needs a name (e.g. Midterm exam) and may have its own time and room, which late detection (fn_is_late), auto time-out (txn_close_session) and the kiosk then use.",
     "Instructor &gt; Sessions &gt; Start Session, with the Exam day option (api/sessions/start.php).",
     [("sp1_start", "Start Session: new open session created by sp_start_session")]),
    ("sp_process_rfid_tap", "Stored procedure (calls txn_record_time_in)", "objects/procedures/sp_process_rfid_tap.sql",
     "Identifies the student by card UID (method RFID) or by the ID number scanned from the ID card barcode (method BARCODE; the kiosk always says which, because an 8-digit ID is also a valid UID), finds the open class, records time-in (via the transaction) or time-out, rejects unknown cards/IDs and double taps. A student the instructor already marked Absent or Excused without a time-in is told so; no time-out is recorded.",
     "Kiosk page (kiosk/index.php -&gt; api/attendance/tap.php).",
     [("sp2_timeout", "Kiosk: second tap records time-out"), ("sp2_unknown", "Kiosk: unknown card rejected and logged")]),
    ("sp_attendance_report", "Stored procedure", "objects/procedures/sp_attendance_report.sql",
     "Per-student Present/Late/Absent/Excused counts and attendance rate for a class and date range, over closed sessions only (cancelled classes are left out); validates the range.",
     "Reports screen (api/reports/attendance.php): the CALL returns the report rows.",
     [("sp3_report", "Reports: attendance summary from sp_attendance_report")]),
    ("trg_attendance_before_insert", "Trigger (BEFORE INSERT)", "objects/triggers/trg_attendance_before_insert.sql",
     "Session must be open (a closed or cancelled one is refused), student must be enrolled; date copied from the session; status set Present/Late/Absent; time_in_method set (RFID unless the ID was scanned or typed, NULL when absent).",
     "Fires on every kiosk time-in and on every absent row added by txn_close_session.",
     [("trg1_effect", "Attendance list: Present/Late set automatically by the trigger")]),
    ("trg_attendance_before_update", "Trigger (BEFORE UPDATE)", "objects/triggers/trg_attendance_before_update.sql",
     "A time-out cannot be overwritten or be before time-in; a record cannot be moved to another student (but follows a corrected student ID); marking Absent clears times and the check-in method; Excused keeps any recorded times (no time-in is allowed only for Absent and Excused); the method itself cannot be edited; changing time-in recomputes status unless the row is Excused.",
     "Kiosk second tap, txn_close_session auto time-out, instructor status correction (api/attendance/update.php).",
     [("trg2_effect", "Instructor marks a student Absent: the trigger clears time-in and time-out")]),
    ("trg_student_after_update", "Trigger (AFTER UPDATE)", "objects/triggers/trg_student_after_update.sql",
     "Every card replacement, card assigned later or card removed, and every name change is written to audit_log (card misuse tracking).",
     "Admin &gt; Students &gt; Edit (api/students/update.php); visible on Admin &gt; Audit Log.",
     [("trg3_effect", "Audit Log after changing a student's RFID card")]),
    ("fn_minutes_late", "Function", "objects/functions/fn_minutes_late.sql",
     "Whole minutes between the start time and the time-in; 0 when on time, early or with no time-in. Callers pass the class start, or the exam's own start on an exam day.",
     "Minutes Late column (api/attendance/list.php), kiosk result, report total; used by fn_is_late.",
     [("trg1_effect", "Minutes Late column computed by fn_minutes_late")]),
    ("fn_is_late", "Function", "objects/functions/fn_is_late.sql",
     "Late = more than 15 minutes (the grace period, a parameter; NULL means the default 15) after the class start, or after the exam's own start when the exam has one.",
     "Called by both attendance triggers on every tap.",
     [("txn2_commit", "Kiosk result showing the Late/Present status decided by fn_is_late")]),
    ("fn_attendance_rate", "Function", "objects/functions/fn_attendance_rate.sql",
     "Attendance rate = (Present + Late) / (closed sessions - Excused) x 100: an excused class counts neither for nor against the student, and cancelled classes are not 'closed', so they never count. 0 when nothing is left to count; below 80% is flagged at risk.",
     "Rate and At Risk columns of the Reports screen (inside sp_attendance_report).",
     [("sp3_report", "Rate column computed by fn_attendance_rate")]),
]

TESTS = [
    ("T01", "Login with wrong password", "admin / wrong", "Error 'Wrong username or password'", "Pass"),
    ("T02", "Login as admin", "admin / admin123", "Admin dashboard opens", "Pass"),
    ("T03", "Instructor opens admin page", "mreyes -&gt; admin/users.php", "Redirected to instructor dashboard", "Pass"),
    ("T04", "Register student (valid)", "new ID, new card, 2 classes", "COMMIT, student listed with 2 classes", "Pass"),
    ("T05", "Register student, card already used", "card A1B2C3D4", "ROLLBACK, student not created", "Pass"),
    ("T06", "Edit student card to one already used", "card of another student", "Error, nothing changed", "Pass"),
    ("T07", "Edit student card (valid)", "new card UID", "Saved; RFID_CHANGED in audit log", "Pass"),
    ("T08", "Add schedule with end before start", "10:00 - 09:00", "Error 'End time must be after start time'", "Pass"),
    ("T09", "Delete schedule that has sessions", "CC105 schedule", "Blocked (ON DELETE RESTRICT)", "Pass"),
    ("T10", "Delete instructor with sessions", "mreyes", "Blocked (ON DELETE RESTRICT)", "Pass"),
    ("T11", "Start session", "class with students", "Session opened (sp_start_session)", "Pass"),
    ("T12", "Kiosk tap, enrolled student", "registered card", "Time-in, Present or Late", "Pass"),
    ("T13", "Kiosk tap again within 1 minute", "same card", "'Already timed in at ...' (no change)", "Pass"),
    ("T14", "Kiosk tap later", "same card", "Time-out recorded", "Pass"),
    ("T15", "Kiosk unknown card", "FFFFFFFF", "'Card FFFFFFFF is not registered', logged UNKNOWN_CARD", "Pass"),
    ("T16", "Kiosk tap, no open class", "student with no open session", "'No open class session for you right now'", "Pass"),
    ("T17", "Close session", "open session", "COMMIT, absentees added", "Pass"),
    ("T18", "Close session again", "same session", "ROLLBACK 'Class session ... is already closed'", "Pass"),
    ("T19", "Instructor closes another instructor's session", "jsantos closes mreyes' session",
     "ROLLBACK 'Only the assigned instructor or an admin can close this session'", "Pass"),
    ("T20", "Report with valid range", "CC105, Nov 1 - Dec 31", "Counts and rate per student", "Pass"),
    ("T21", "Report with from &gt; to", "Dec 31 - Nov 1", "Error from sp_attendance_report: 'Date &quot;from&quot; ... must not be after date &quot;to&quot;'", "Pass"),
    ("T22", "API without login", "GET api/students/list.php", "401 'Please log in'", "Pass"),
    ("T23", "Instructor views another instructor's attendance", "jsantos -&gt; attendance of mreyes' session", "403 'This is not your class session', no rows", "Pass"),
    ("T24", "Instructor corrects another instructor's attendance", "jsantos -&gt; attendance row of another class", "403, row unchanged", "Pass"),
    ("T25", "Attendance of a session that does not exist", "unknown session_id", "404 'Class session not found'", "Pass"),
    ("T26", "Register student by scanning the ID barcode", "scanner types *ID* + Enter in Student ID", "Digits kept, cursor moves to the card field, form not submitted", "Pass"),
    ("T27", "Register student without an RFID card", "card field empty", "COMMIT, listed as 'No card'", "Pass"),
    ("T28", "ID barcode scanned into the card field", "card UID = student ID", "Refused: 'that is the ID barcode, not the RFID card'", "Pass"),
    ("T29", "Kiosk: Scan your school ID, enrolled student", "ID barcode, open class", "Time-in recorded, marked 'ID scan' (time_in_method BARCODE)", "Pass"),
    ("T30", "Kiosk: card mode receives an ID number", "student ID sent as a card UID", "'Card ... is not registered': never matched to the student", "Pass"),
    ("T31", "Kiosk: ID scan of an unknown ID", "unregistered number", "'ID ... is not registered', logged UNKNOWN_ID", "Pass"),
    ("T32", "Correct a student's ID number", "UPDATE student_id", "Enrollments and attendance follow the new ID (no orphan rows)", "Pass"),
    ("T33", "Admin adds several students to a class at once", "Students: tick 3, Add to class", "3 added; students already enrolled are kept and counted", "Pass"),
    ("T34", "Instructor adds a subject they handle", "My Subjects &gt; Add subject", "Saved with instructor_id = the instructor, logged ADDED", "Pass"),
    ("T35", "Instructor changes another instructor's subject", "edit / delete / enroll", "403 'handled by another instructor'", "Pass"),
    ("T36", "Subject at a time the instructor or room is already taken", "same day, overlapping time", "409 'Time clash on ...'", "Pass"),
    ("T37", "Instructor closes attendance from the Attendance page", "Close attendance", "COMMIT: non-tappers Absent, session closed", "Pass"),
    ("T38", "Start an exam with its own time and room", "Exam day, Midterm exam, 13:00-15:00, Gym", "Exam session; kiosk shows the exam; late counted from 13:00", "Pass"),
    ("T39", "Exam time or room without an exam name", "room only",
     "Refused by sp_start_session: 'Give the exam a name (e.g. Midterm exam) to set its own time or room'", "Pass"),
    ("T40", "Close an exam with a student who forgot to tap out", "exam end 23:58", "time_out = exam end, not class end", "Pass"),
    ("T41", "Kiosk: Type your school ID, enrolled student", "ID number typed + Enter, open class", "Time-in recorded, marked 'Typed ID' (time_in_method MANUAL)", "Pass"),
    ("T42", "Kiosk: typed ID with letters", "5984x2517", "'Not an ID number', nothing recorded", "Pass"),
    ("T43", "Admin hands several subjects to another instructor", "3 subjects, one clashing with the new instructor's",
     "409 'Time clash', nothing assigned; without the clash all 3 move, each logged ASSIGNED", "Pass"),
    ("T44", "New instructor closes the open session of a subject handed over", "admin assigns, then Close attendance",
     "COMMIT; the instructor who started it keeps access, others get 403", "Pass"),
    ("T45", "Section maker with 100 students", "BSIT, year 2, 100 students",
     "BSIT 2A, 2B, 2C with 34 / 33 / 33, alphabetical by surname; preview saves nothing", "Pass"),
    ("T46", "A 46th student into a full section", "student form or SQL UPDATE", "'Section ... is full', nothing changed", "Pass"),
    ("T47", "Add a student with the section dropdowns", "BSIT, 3rd year, B; then API with section 7A",
     "Student saved in BSIT 3B (made, shown as 3B (1/45) on Edit); 7A: refused, nothing saved", "Pass"),
    ("T48", "Official HCDC catalog loaded", "fresh install and upgrade.sql run twice",
     "56 courses, 1,083 subjects, 2,006 course-subject rows, loaded once; BSIT 3rd year 1st sem has IM 101 Database Systems 1", "Pass"),
    ("T49", "Add a schedule", "typed name only; then BSIT, IM 101 picked",
     "Typed name refused (400); with the catalog subject saved as 'IM 101 Database Systems 1'", "Pass"),
    ("T50", "Rename or delete a catalog subject a schedule uses", "rename title; delete",
     "Rename shows in the schedule at once; delete refused (409, and fk_schedule_subject in SQL)", "Pass"),
    ("T51", "Section of a program not in the catalog", "ZZQXT 1A on the student form, Make sections and SQL",
     "Refused (404 / fk_section_course), nothing saved", "Pass"),
    ("T52", "Mark a student Excused with a note", "Status Excused, reason 'Medical certificate'",
     "Saved; the note shows under Remarks; the report counts it as Excused and leaves it out of the rate", "Pass"),
    ("T53", "Cancel a class", "open session, reason 'Typhoon - classes suspended'",
     "'Class cancelled. Nobody is marked absent and it is left out of the reports.'; logged CANCELLED", "Pass"),
    ("T54", "Kiosk tap into a cancelled class", "enrolled card", "Refused: the session 'was cancelled', nothing saved", "Pass"),
    ("T55", "Close or cancel a cancelled class", "same session", "Refused ('was cancelled, so nobody is marked absent' / 'already cancelled')", "Pass"),
    ("T56", "Start the cancelled class again the same day", "same subject, same date", "Refused by sp_start_session: the session 'was cancelled'", "Pass"),
    ("T57", "Five wrong passwords", "mreyes / wrong x5", "429 'Too many wrong passwords. This account is locked for 15 minutes.'; logged; an admin saving the user unlocks it", "Pass"),
    ("T58", "Change without the page's security token", "POST from another site (no X-CSRF-Token)",
     "403 'Security check failed (missing or old page token)', nothing changed", "Pass"),
    ("T59", "Login idle for 30 minutes", "any page after 30 minutes", "Back to the login page: 'You were logged out after being idle'", "Pass"),
    ("T60", "Change own password", "wrong current; 6 characters; then valid",
     "'The current password is wrong'; 'at least 8 characters'; then 'Password changed', logged PASSWORD_CHANGED", "Pass"),
    ("T61", "Student attendance history", "search 'Lopez', then 59840101",
     "Several matches listed; one student: counts and rate per subject and every class; instructors see only their subjects", "Pass"),
    ("T62", "CSV export of a cell starting with =", "name '=1+1'", "Written as '=1+1 so a spreadsheet shows text, not a formula", "Pass"),
    ("T63", "Start with run.bat", "double-click on an up-to-date database; port 8000 used by another copy",
     "Nothing imported or upgraded; the next free port is used; the app opens", "Pass")]

SCREENS = [
    ("ui_login", "Login screen"), ("ui_admin_dashboard", "Admin dashboard"),
    ("ui_students", "Students (CRUD and RFID assignment)"), ("ui_schedules", "Schedules: the subject is picked from the catalog (course, then subject)"),
    ("ui_catalog", "Courses & Subjects (the official HCDC catalog, admin)"),
    ("ui_users", "Users (admin and instructor accounts)"), ("ui_sessions", "Class sessions (start / close)"),
    ("ui_attendance", "Attendance of a session: Excused count and the Remarks note"), ("ui_reports", "Attendance report with the Excused column"),
    ("ui_history", "Student attendance history: every subject and every class of one student"),
    ("ui_audit", "Audit log"), ("ui_kiosk", "Kiosk (RFID tap screen)"), ("ui_instructor_dashboard", "Instructor dashboard")]


def cv_section():
    lines = (ROOT / "docs" / "cv.txt").read_text(encoding="utf8").splitlines()
    out, names = [], {"DHRUV JAE E. GUBOC", "JOSHUA RALPH D. TAMPARONG", "PAULO GABRIEL O. LIMIT", "CESAR JOHN LOYD E. CUITO"}
    heads = ("OBJECTIVE", "SUMMARY OF QUALIFICATIONS", "EDUCATIONAL BACKGROUND", "HONORS AND AWARDS",
             "HONOR AND AWARDS", "TRAININGS ATTENDED", "SKILLS AND ACCOMPLISHMENTS", "IMMERSION")
    for ln in lines:
        if ln in names:
            out.append(f"<h3>{esc(ln)}</h3>")
        elif ln.upper().startswith(heads):
            out.append(f"<p><b>{esc(ln)}</b></p>")
        else:
            out.append(f"<p>{esc(ln)}</p>")
    return '<h1>X. Curriculum Vitae</h1><div class="cv">' + "\n".join(out) + "</div>"


def build(date):
    parts = [C.COVER.format(date=esc(date))]
    parts.append("""<h1>Table of Contents</h1><div class="toc">
<p>I. Requirement Specification</p><p>II. Specification Phase</p>
<p>III. Logical Database Design (ERD, changes from CC105, data dictionary, normalized tables)</p>
<p>IV. Physical Database Design (indexes, integrity constraints, transaction map)</p>
<p>V. System Implementation (architecture, screens)</p><p>VI. Database Objects (12)</p>
<p>VII. Test Cases</p><p>VIII. Installation and Setup</p><p>IX. Members and Roles</p><p>X. Curriculum Vitae</p></div>""")
    parts += [C.INTRO, C.SPEC]

    parts.append("<h1>III. Logical Database Design</h1><h2>3.1 Final ERD</h2>")
    parts.append(figure("erd", "Final ERD (MySQL / MariaDB implementation, crow's foot notation)"))
    parts.append("<p>Relationships: STUDENT 1-N ATTENDANCE; CLASS_SESSION 1-N ATTENDANCE; SCHEDULE 1-N CLASS_SESSION; "
                 "APP_USER (instructor) 1-N CLASS_SESSION (conducts); APP_USER (instructor) 0..1-N SCHEDULE (handles; "
                 "a subject may have no instructor yet); STUDENT M-N SCHEDULE, resolved by STUDENT_SCHEDULE; "
                 "SECTION 1-N STUDENT (a section holds at most 45 students; a student may have no section yet). "
                 "AUDIT_LOG has no foreign keys, so its rows outlive the records they describe.</p>")
    parts.append(C.CHANGES)
    parts.append("<h2>3.3 Final Data Dictionary</h2>")
    for t, rows in DICT.items():
        parts.append(f"<h3>{esc(t)}</h3>" + table(
            ["Attribute", "Description", "Type", "Size", "Not null", "Unique", "Part of PK", "FK", "FK Relation"], rows))
    parts.append("<h2>3.4 Final Normalized Tables (SQL)</h2>" + sql_file("schema.sql"))

    parts.append("<h1>IV. Physical Database Design</h1><h2>4.1 Indexes</h2>")
    parts.append("<p>42 indexes: 11 primary keys, 8 UNIQUE constraints and 23 non-key B-tree indexes. "
                 "MariaDB (InnoDB) builds 19 from the PRIMARY KEY and UNIQUE constraints and 2 for foreign keys that had no index "
                 "(fk_section_course, fk_schedule_subject); schema.sql creates the other 21. Every primary key index is named PRIMARY in MySQL.</p>")
    parts.append(table(["Entity", "Attribute(s)", "Index name", "Kind"], INDEXES))
    parts.append("<h2>4.2 Integrity Constraints</h2><h3>Referential integrity</h3>")
    parts.append(table(["Parent -&gt; child", "Foreign key", "ON DELETE", "ON UPDATE", "Meaning"], CONSTRAINTS))
    parts.append("<h3>CHECK constraints</h3>" + table(["Table", "Constraint", "Rule"], CHECKS))
    parts.append("<h3>Defaults</h3>" + table(["Table", "Column", "Default"], DEFAULTS))
    parts.append(figure("rule_restrict", "Deleting a schedule that has sessions is blocked by ON DELETE RESTRICT"))
    parts.append("<h2>4.3 Transaction Map</h2>" + table(["Transaction", "SQL operations", "Implemented by"], TXN_MAP))

    parts.append("""<h1>V. System Implementation</h1><h2>5.1 Architecture</h2>
<p>Browser pages (public/, kiosk/) call a PHP JSON API (api/) with fetch(). The API checks the session and role,
validates input and calls the database objects through PDO (pdo_mysql) using real prepared statements. The database is
MySQL (MariaDB 10.4) on XAMPP, managed in phpMyAdmin. Every connection sets strict SQL mode and the Asia/Manila time zone
(+08:00) for itself, so the server's own settings, which other databases on the same XAMPP may rely on, are not changed.</p>
<h2>5.2 Screens</h2>""")
    for name, cap in SCREENS:
        parts.append(figure(name, cap))

    parts.append("<h1>VI. Database Objects</h1>")
    parts.append(table(["#", "Object", "Type", "Used by the system"],
                       [(i + 1, f"<code>{o[0]}</code>", o[1], o[4]) for i, o in enumerate(OBJECTS)]))
    for i, (name, typ, f, rule, used, figs) in enumerate(OBJECTS, 1):
        parts.append(f"<h2>6.{i} {esc(name)} ({esc(typ)})</h2>")
        parts.append(f"<p><b>Business rule:</b> {rule}</p><p><b>Where it runs:</b> {used}</p>")
        parts.append("<p><b>Code:</b></p>" + sql_file(f))
        parts.append("<p><b>Proof (before/after, run from the system):</b></p>")
        parts += [figure(n, c) for n, c in figs]
    parts.append("""<h2>Helper function (not one of the 12 objects): fn_can_manage_session</h2>
<p><b>Business rule:</b> A class session is managed by any admin, by the instructor who started it
(<code>class_session.instructor_id</code>), or by the instructor who handles the subject now
(<code>schedule.instructor_id</code>). So when an admin hands a subject to another instructor, the new instructor
can close its open session and correct its attendance, and the one who started it keeps access.
Its attendance rows follow the session.</p>
<p><b>Where it runs:</b> txn_close_session (who may close), and the API before showing or correcting attendance
(attendance/list.php and attendance/update.php return 403 for someone else's class, 404 for an unknown one) and when
listing sessions (sessions/list.php). The rule is written once here, so every screen applies the same check.</p>
<p><b>Code:</b></p>""" + sql_file("objects/functions/fn_can_manage_session.sql"))
    parts.append("""<h2>Helper function (not one of the 12 objects): fn_can_manage_schedule</h2>
<p><b>Business rule:</b> A subject (schedule) and its class list are managed by the instructor who handles it
(<code>schedule.instructor_id</code>: the instructor who added it, or the one an admin assigned) or by any admin.
Starting a class session is not limited by it: any instructor may start any class, for example as a substitute.</p>
<p><b>Where it runs:</b> schedules/list.php (which subjects show Edit / Students buttons), and before saving, deleting or
enrolling students (schedules/save.php, delete.php and enroll.php return 403 for another instructor's subject).</p>
<p><b>Code:</b></p>""" + sql_file("objects/functions/fn_can_manage_schedule.sql"))
    parts.append("""<h2>Helper triggers (not one of the 12 objects): trg_student_section_limit_insert / _update</h2>
<p><b>Business rule:</b> A section (block such as BSIT 2A) holds at most 45 students. The trigger runs before a
student is added or moved into a section, locks the section row and counts its students, so the limit holds however a
student gets there: the section maker, the student form or plain SQL, and also when two admins fill the same section
at the same moment. A 46th student is refused with "Section ... is full".</p>
<p><b>Where it runs:</b> BEFORE INSERT ON student and BEFORE UPDATE ON student (only when section_id changes).
A MySQL trigger fires on one event, so the rule is two triggers sharing the procedure chk_student_section_limit.
The section maker (api/sections/make.php)
plans sections that fit: the fewest sections of at most 45, alphabetical by surname, with even sizes
(100 students: 34 + 33 + 33), lettered after the existing ones. On the student form (add or edit) the section is
picked from three dropdowns, program, year and letter: BSIT, 1st year, A is section BSIT 1A. Each letter shows its
number of students, a full section cannot be picked, and a section that does not exist yet is made when the student is
saved (the API also refuses a full one before anything is saved).</p>
<p><b>Code:</b></p>""" + sql_file("objects/triggers/trg_student_section_limit.sql"))

    parts.append("<h1>VII. Test Cases</h1>" + table(["ID", "Test", "Input", "Expected result", "Result"], TESTS))
    parts.append("""<h1>VIII. Installation and Setup</h1>
<ol><li>Install XAMPP and put the project folder in C:\\xampp\\htdocs\\ (C:\\xampp\\htdocs\\IM101_PRXSolid_RFID\\).
Quickest way: double-click <b>run.bat</b>. It does steps 2 to 5 by itself (it starts MySQL and Apache, creates the database or
backs it up and upgrades it, makes config.php with a kiosk secret) and opens the app. Double-clicked while the app is running, it shows a menu instead: open the app, stop it (clean MySQL
shutdown) or put a shortcut on the desktop. It is the only batch file. The manual steps follow.</li>
<li>In the XAMPP Control Panel, start Apache and MySQL.</li>
<li>Open http://localhost/phpmyadmin, Import tab, choose IM101_PRXSolid_Database.sql and press Import. It creates the
database rfid_attendance_system with its tables, triggers, procedures, functions and sample data. A database that already has
data gets database/upgrade.sql instead, which keeps the data.</li>
<li>Copy includes/config.sample.php to includes/config.php. It is already set for XAMPP (user root, no password);
with your own MySQL user, put its name and password there.</li>
<li>Open http://localhost/IM101_PRXSolid_RFID/public/ (or just double-click run.bat: it starts MySQL and a web server, creates or upgrades the database, and opens the app).</li>
<li>In phpMyAdmin, database rfid_attendance_system: the Triggers tab lists the triggers and the Routines tab the procedures and
functions; each can be opened, and the procedures and functions run with Execute.</li>
<li>Open the kiosk (/kiosk/ on the same server) on the PC with the USB RFID reader.</li>
<li>Sample accounts: admin / admin123 (admin) and itinstructor / instructor123 (IT instructor who handles all 11 subjects). The login page also shows
one-click demo buttons for these two while DEMO_LOGIN is on in config.php; switch it off before real use.</li></ol>""")
    parts.append(C.ROLES)
    parts.append(cv_section())

    doc = (f"<!DOCTYPE html><html><head><meta charset='utf-8'><title>IM101_PRXSolid_Documentation</title>"
           f"<style>{CSS}</style></head><body>{''.join(parts)}</body></html>")
    OUT_HTML.write_text(doc, encoding="utf8")
    print("wrote", OUT_HTML, "figures:", fig_no)


def to_pdf(src, dst):
    browsers = [r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe",
                r"C:\Program Files\Google\Chrome\Application\chrome.exe"]
    exe = next(b for b in browsers if os.path.exists(b))
    dst.parent.mkdir(exist_ok=True)
    subprocess.run([exe, "--headless", "--disable-gpu", "--no-pdf-header-footer",
                    f"--print-to-pdf={dst}", Path(src).as_uri()], check=True, timeout=180)
    print("wrote", dst)


if __name__ == "__main__":
    build(sys.argv[1] if len(sys.argv) > 1 else datetime.date.today().strftime("%B %d, %Y"))
    to_pdf(OUT_HTML, OUT_PDF)
