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


DICT = {
    "APP_USER": [
        ("user_id", "Unique ID of user", "SERIAL (INTEGER)", "-", "YES", "YES", "NO", ""),
        ("username", "Login username", "VARCHAR", "50", "YES", "NO", "NO", ""),
        ("password", "bcrypt password hash", "VARCHAR", "255", "NO", "NO", "NO", ""),
        ("role", "admin or instructor (CHECK)", "VARCHAR", "20", "NO", "NO", "NO", ""),
        ("instructor_name", "Full name of instructor / admin", "VARCHAR", "100", "NO", "NO", "NO", ""),
        ("created_at", "Date the account was created", "TIMESTAMPTZ", "-", "NO", "NO", "NO", "")],
    "STUDENT": [
        ("student_id", "HCDC ID number of the student (also the ID card barcode)", "INTEGER", "-", "YES", "YES", "NO", ""),
        ("student_name", "Full name of the student", "VARCHAR", "100", "NO", "NO", "NO", ""),
        ("rfid_uid", "Unique RFID card UID (hex, CHECK); NULL = no card yet, checks in with the ID barcode", "VARCHAR", "50", "YES", "NO", "NO", ""),
        ("created_at", "Date registered", "TIMESTAMPTZ", "-", "NO", "NO", "NO", "")],
    "SCHEDULE": [
        ("schedule_id", "Unique ID of schedule", "SERIAL (INTEGER)", "-", "YES", "YES", "NO", ""),
        ("subject_name", "Name of the subject", "VARCHAR", "100", "NO", "NO", "NO", ""),
        ("day", "Day of the week (Monday-Saturday, CHECK)", "VARCHAR", "20", "NO", "NO", "NO", ""),
        ("start_time", "Class start time", "TIME", "-", "NO", "NO", "NO", ""),
        ("end_time", "Class end time (CHECK end &gt; start)", "TIME", "-", "NO", "NO", "NO", ""),
        ("room", "Class location (default TBA)", "VARCHAR", "50", "NO", "NO", "NO", ""),
        ("instructor_id", "Instructor who handles the subject (NULL = not assigned)", "INTEGER", "-", "NO", "NO", "YES", "App_User (SET NULL)")],
    "STUDENT_SCHEDULE": [
        ("student_id", "ID of the student", "INTEGER", "-", "NO", "YES", "YES", "Student (CASCADE)"),
        ("schedule_id", "ID of the schedule", "INTEGER", "-", "NO", "YES", "YES", "Schedule (CASCADE)")],
    "CLASS_SESSION": [
        ("session_id", "Unique ID of class session", "SERIAL (INTEGER)", "-", "YES", "YES", "NO", ""),
        ("schedule_id", "ID of the schedule", "INTEGER", "-", "NO", "NO", "YES", "Schedule (RESTRICT)"),
        ("session_date", "Date of the class session", "DATE", "-", "NO", "NO", "NO", ""),
        ("instructor_id", "ID of the instructor", "INTEGER", "-", "NO", "NO", "YES", "App_User (RESTRICT)"),
        ("status", "open or closed (CHECK, default open)", "VARCHAR", "10", "NO", "NO", "NO", ""),
        ("session_type", "class or exam (CHECK, default class)", "VARCHAR", "10", "NO", "NO", "NO", ""),
        ("exam_label", "Exam name, e.g. Midterm exam (required for an exam)", "VARCHAR", "50", "NO", "NO", "NO", ""),
        ("exam_start", "Exam's own start time (NULL = class start)", "TIME", "-", "NO", "NO", "NO", ""),
        ("exam_end", "Exam's own end time (NULL = class end)", "TIME", "-", "NO", "NO", "NO", ""),
        ("exam_room", "Exam's own room (NULL = class room)", "VARCHAR", "50", "NO", "NO", "NO", "")],
    "ATTENDANCE": [
        ("attendance_id", "Unique ID of attendance record", "SERIAL (INTEGER)", "-", "YES", "YES", "NO", ""),
        ("student_id", "ID of the student", "INTEGER", "-", "NO", "NO", "YES", "Student (CASCADE)"),
        ("session_id", "ID of the class session", "INTEGER", "-", "NO", "NO", "YES", "Class_Session (RESTRICT)"),
        ("date", "Date of attendance (copied from session)", "DATE", "-", "NO", "NO", "NO", ""),
        ("time_in", "Time of arrival", "TIME", "-", "NO", "NO", "NO", ""),
        ("time_out", "Time of departure (CHECK &gt;= time_in)", "TIME", "-", "NO", "NO", "NO", ""),
        ("status", "Present, Late or Absent (CHECK)", "VARCHAR", "20", "NO", "NO", "NO", ""),
        ("time_in_method", "RFID or BARCODE (ID card scan); NULL when Absent (CHECK)", "VARCHAR", "10", "NO", "NO", "NO", "")],
    "AUDIT_LOG (new)": [
        ("log_id", "Unique ID of the log entry", "SERIAL (INTEGER)", "-", "YES", "YES", "NO", ""),
        ("table_name", "Table affected", "VARCHAR", "30", "NO", "NO", "NO", ""),
        ("action", "What happened (e.g. RFID_CHANGED)", "VARCHAR", "30", "NO", "NO", "NO", ""),
        ("details", "Human-readable description", "VARCHAR", "255", "NO", "NO", "NO", ""),
        ("logged_at", "When it happened", "TIMESTAMPTZ", "-", "NO", "NO", "NO", "")],
}

INDEXES = [
    ("Student", "student_id", "student_pkey (PK)"), ("Student", "rfid_uid", "uq_student_rfid_uid (UNIQUE)"),
    ("Student", "student_name", "student_name_index"), ("Attendance", "attendance_id", "attendance_pkey (PK)"),
    ("Attendance", "student_id, session_id", "uq_attendance_student_session (UNIQUE)"),
    ("Attendance", "date", "attendance_date_index"), ("Attendance", "status", "attendance_status_index"),
    ("Attendance", "time_in", "attendance_timein_index"), ("Attendance", "time_out", "attendance_timeout_index"),
    ("Attendance", "session_id", "attendance_session_index"), ("Schedule", "schedule_id", "schedule_pkey (PK)"),
    ("Schedule", "subject_name", "schedule_subject_index"), ("Schedule", "day", "schedule_day_index"),
    ("Schedule", "start_time", "schedule_starttime_index"), ("Schedule", "end_time", "schedule_endtime_index"),
    ("Student_Schedule", "student_id, schedule_id", "pk_student_schedule (PK)"),
    ("Student_Schedule", "schedule_id", "student_schedule_sched_index"),
    ("Class_Session", "session_id", "class_session_pkey (PK)"),
    ("Class_Session", "schedule_id, session_date", "uq_session_schedule_date (UNIQUE)"),
    ("Class_Session", "session_date", "session_date_index"), ("Class_Session", "instructor_id", "session_instructor_index"),
    ("Class_Session", "schedule_id", "session_schedule_index"), ("Class_Session", "session_type", "session_type_index"),
    ("Schedule", "instructor_id", "schedule_instructor_index"), ("App_User", "user_id", "app_user_pkey (PK)"),
    ("App_User", "username", "uq_user_username (UNIQUE)"), ("App_User", "role", "user_role_index"),
    ("Audit_Log", "logged_at", "audit_log_time_index")]

CONSTRAINTS = [
    ("STUDENT &amp; ATTENDANCE", "CASCADE", "Deleting/updating a student deletes/updates their attendance."),
    ("STUDENT &amp; STUDENT_SCHEDULE", "CASCADE", "Deleting/updating a student removes/updates their enrollments."),
    ("SCHEDULE &amp; STUDENT_SCHEDULE", "CASCADE", "Deleting a schedule removes its enrollments."),
    ("SCHEDULE &amp; CLASS_SESSION", "RESTRICT", "A schedule with sessions cannot be deleted (shown in Figure: schedule delete blocked)."),
    ("APP_USER &amp; CLASS_SESSION", "RESTRICT", "An instructor with sessions cannot be deleted."),
    ("APP_USER &amp; SCHEDULE", "SET NULL", "Deleting an instructor leaves their subjects 'Not assigned' for an admin to reassign."),
    ("CLASS_SESSION &amp; ATTENDANCE", "RESTRICT", "A session with attendance cannot be deleted.")]

CHECKS = [
    ("app_user", "ck_user_role", "role IN ('admin','instructor')"),
    ("app_user", "ck_user_username", "length(trim(username)) &gt;= 3"),
    ("student", "ck_student_id_positive", "student_id &gt; 0"),
    ("student", "ck_student_rfid_format", "rfid_uid is 4-50 hex characters (or NULL: no card yet)"),
    ("student", "ck_student_rfid_not_id", "rfid_uid is not the student ID (the ID barcode scanned into the card field)"),
    ("schedule", "ck_schedule_day", "day IN ('Monday',...,'Saturday')"),
    ("schedule", "ck_schedule_time", "end_time &gt; start_time"),
    ("class_session", "ck_session_status", "status IN ('open','closed'), DEFAULT 'open'"),
    ("class_session", "ck_session_type", "session_type IN ('class','exam'), DEFAULT 'class'"),
    ("class_session", "ck_session_exam_label", "an exam has a name"),
    ("class_session", "ck_session_exam_only", "exam name, time and room are set only on an exam"),
    ("class_session", "ck_session_exam_time", "exam_end &gt; exam_start"),
    ("attendance", "ck_attendance_status", "status IN ('Present','Late','Absent')"),
    ("attendance", "ck_attendance_out_after_in", "time_out &gt;= time_in"),
    ("attendance", "ck_attendance_absent_no_time", "an Absent row has no time_in"),
    ("attendance", "ck_attendance_method", "time_in_method IN ('RFID','BARCODE')"),
    ("attendance", "ck_attendance_method_time", "time_in_method is set exactly when time_in is set")]

TXN_MAP = [
    ("User Authentication", "SELECT app_user by username; password_verify()", "api/auth/login.php"),
    ("Student Registration + Enrollment", "INSERT student; INSERT student_schedule (n); INSERT audit_log", "txn_register_student"),
    ("Schedule / Subject Setup", "Time-clash check; INSERT / UPDATE / DELETE schedule; INSERT audit_log. Admins: any subject; instructors add their own subjects and change only those",
     "api/schedules/save.php, delete.php (fn_can_manage_schedule)"),
    ("Student Enrollment (class list)", "Class list: DELETE + INSERT student_schedule in one transaction. Bulk add (many students at once): INSERT ... ON CONFLICT DO NOTHING",
     "api/schedules/enroll.php (mode replace / add)"),
    ("Class Session Start (class or exam)", "SELECT checks; INSERT class_session (exam: name, own time and room); INSERT audit_log", "sp_start_session"),
    ("RFID / ID Barcode Attendance Recording", "SELECT student (by card UID or by ID number), session; INSERT attendance; INSERT audit_log", "sp_process_rfid_tap -&gt; txn_record_time_in"),
    ("Attendance Status Detection", "BEFORE INSERT/UPDATE trigger calls fn_is_late", "trg_attendance_before_insert / _update"),
    ("Class Session Close", "INSERT Absent rows; UPDATE time_out; UPDATE class_session; INSERT audit_log", "txn_close_session"),
    ("View Attendance Records / Report", "SELECT ... fn_minutes_late; CALL sp_attendance_report + FETCH", "attendance/list.php, reports/attendance.php"),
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
     "Closing a class marks every non-tapper Absent, fills missing time-outs and closes the session as one unit.",
     "Instructor &gt; Sessions &gt; Close button (api/sessions/close.php).",
     [("txn3_commit", "Close Session: COMMIT with number of absences"),
      ("txn3_rollback", "Closing a session that is already closed: ROLLBACK"),
      ("txn3_after", "Attendance of the closed session: absentees added by the transaction")]),
    ("sp_start_session", "Stored procedure", "objects/procedures/sp_start_session.sql",
     "Only one session per class per day; the class must have enrolled students. On an exam day the session is an exam: it needs a name (e.g. Midterm exam) and may have its own time and room, which late detection (fn_is_late), auto time-out (txn_close_session) and the kiosk then use.",
     "Instructor &gt; Sessions &gt; Start Session, with the Exam day option (api/sessions/start.php).",
     [("sp1_start", "Start Session: new open session created by sp_start_session")]),
    ("sp_process_rfid_tap", "Stored procedure (calls txn_record_time_in)", "objects/procedures/sp_process_rfid_tap.sql",
     "Identifies the student by card UID (method RFID) or by the ID number scanned from the ID card barcode (method BARCODE; the kiosk always says which, because an 8-digit ID is also a valid UID), finds the open class, records time-in (via the transaction) or time-out, rejects unknown cards/IDs and double taps.",
     "Kiosk page (kiosk/index.php -&gt; api/attendance/tap.php).",
     [("sp2_timeout", "Kiosk: second tap records time-out"), ("sp2_unknown", "Kiosk: unknown card rejected and logged")]),
    ("sp_attendance_report", "Stored procedure", "objects/procedures/sp_attendance_report.sql",
     "Per-student Present/Late/Absent counts and attendance rate for a class and date range; validates the range.",
     "Reports screen (api/reports/attendance.php): CALL then FETCH ALL FROM rpt.",
     [("sp3_report", "Reports: attendance summary from sp_attendance_report")]),
    ("trg_attendance_before_insert", "Trigger (BEFORE INSERT)", "objects/triggers/trg_attendance_before_insert.sql",
     "Session must be open, student must be enrolled; date copied from the session; status set Present/Late/Absent; time_in_method set (RFID unless the ID barcode was used, NULL when absent).",
     "Fires on every kiosk time-in and on every absent row added by txn_close_session.",
     [("trg1_effect", "Attendance list: Present/Late set automatically by the trigger")]),
    ("trg_attendance_before_update", "Trigger (BEFORE UPDATE)", "objects/triggers/trg_attendance_before_update.sql",
     "A time-out cannot be overwritten or be before time-in; a record cannot be moved to another student (but follows a corrected student ID); marking Absent clears times and the check-in method; the method itself cannot be edited; changing time-in recomputes status.",
     "Kiosk second tap, txn_close_session auto time-out, instructor status correction (api/attendance/update.php).",
     [("trg2_effect", "Instructor marks a student Absent: the trigger clears time-in and time-out")]),
    ("trg_student_after_update", "Trigger (AFTER UPDATE)", "objects/triggers/trg_student_after_update.sql",
     "Every card replacement, card assigned later or card removed, and every name change is written to audit_log (card misuse tracking).",
     "Admin &gt; Students &gt; Edit (api/students/update.php); visible on Admin &gt; Audit Log.",
     [("trg3_effect", "Audit Log after changing a student's RFID card")]),
    ("fn_minutes_late", "Function", "objects/functions/fn_minutes_late.sql",
     "Minutes after the scheduled start a student arrived (0 if on time).",
     "Minutes Late column (api/attendance/list.php), kiosk result, report total; used by fn_is_late.",
     [("trg1_effect", "Minutes Late column computed by fn_minutes_late")]),
    ("fn_is_late", "Function", "objects/functions/fn_is_late.sql",
     "Late = more than 15 minutes (grace period) after the class start.",
     "Called by both attendance triggers on every tap.",
     [("txn2_commit", "Kiosk result showing the Late/Present status decided by fn_is_late")]),
    ("fn_attendance_rate", "Function", "objects/functions/fn_attendance_rate.sql",
     "Attendance rate = (Present + Late) / closed sessions x 100; below 80% is flagged at risk.",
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
    ("T13", "Kiosk tap again within 1 minute", "same card", "'Already timed in' (no change)", "Pass"),
    ("T14", "Kiosk tap later", "same card", "Time-out recorded", "Pass"),
    ("T15", "Kiosk unknown card", "FFFFFFFF", "'Card not registered', logged", "Pass"),
    ("T16", "Kiosk tap, no open class", "student with no open session", "'No open class session'", "Pass"),
    ("T17", "Close session", "open session", "COMMIT, absentees added", "Pass"),
    ("T18", "Close session again", "same session", "ROLLBACK 'already closed'", "Pass"),
    ("T19", "Instructor closes another instructor's session", "jsantos closes mreyes' session", "ROLLBACK", "Pass"),
    ("T20", "Report with valid range", "CC105, Nov 1 - Dec 31", "Counts and rate per student", "Pass"),
    ("T21", "Report with from &gt; to", "Dec 31 - Nov 1", "Error from sp_attendance_report", "Pass"),
    ("T22", "API without login", "GET api/students/list.php", "401 'Please log in'", "Pass"),
    ("T23", "Instructor views another instructor's attendance", "jsantos -&gt; attendance of mreyes' session", "403 'This is not your class session', no rows", "Pass"),
    ("T24", "Instructor corrects another instructor's attendance", "jsantos -&gt; attendance row of another class", "403, row unchanged", "Pass"),
    ("T25", "Attendance of a session that does not exist", "unknown session_id", "404 'Class session not found'", "Pass"),
    ("T26", "Register student by scanning the ID barcode", "scanner types *ID* + Enter in Student ID", "Digits kept, cursor moves to the card field, form not submitted", "Pass"),
    ("T27", "Register student without an RFID card", "card field empty", "COMMIT, listed as 'No card'", "Pass"),
    ("T28", "ID barcode scanned into the card field", "card UID = student ID", "Refused: 'that is the ID barcode, not the RFID card'", "Pass"),
    ("T29", "Kiosk: Scan your school ID, enrolled student", "ID barcode, open class", "Time-in recorded, marked 'ID scan' (time_in_method BARCODE)", "Pass"),
    ("T30", "Kiosk: card mode receives an ID number", "student ID sent as a card UID", "'Card not registered': never matched to the student", "Pass"),
    ("T31", "Kiosk: ID scan of an unknown ID", "unregistered number", "'ID not registered', logged UNKNOWN_ID", "Pass"),
    ("T32", "Correct a student's ID number", "UPDATE student_id", "Enrollments and attendance follow the new ID (no orphan rows)", "Pass"),
    ("T33", "Admin adds several students to a class at once", "Students: tick 3, Add to class", "3 added; students already enrolled are kept and counted", "Pass"),
    ("T34", "Instructor adds a subject they handle", "My Subjects &gt; Add subject", "Saved with instructor_id = the instructor, logged ADDED", "Pass"),
    ("T35", "Instructor changes another instructor's subject", "edit / delete / enroll", "403 'handled by another instructor'", "Pass"),
    ("T36", "Subject at a time the instructor or room is already taken", "same day, overlapping time", "409 time clash", "Pass"),
    ("T37", "Instructor closes attendance from the Attendance page", "Close attendance", "COMMIT: non-tappers Absent, session closed", "Pass"),
    ("T38", "Start an exam with its own time and room", "Exam day, Midterm exam, 13:00-15:00, Gym", "Exam session; kiosk shows the exam; late counted from 13:00", "Pass"),
    ("T39", "Exam time or room without an exam name", "room only", "Refused by sp_start_session", "Pass"),
    ("T40", "Close an exam with a student who forgot to tap out", "exam end 23:58", "time_out = exam end, not class end", "Pass")]

SCREENS = [
    ("ui_login", "Login screen"), ("ui_admin_dashboard", "Admin dashboard"),
    ("ui_students", "Students (CRUD and RFID assignment)"), ("ui_schedules", "Schedules and enrollment"),
    ("ui_users", "Users (admin and instructor accounts)"), ("ui_sessions", "Class sessions (start / close)"),
    ("ui_attendance", "Attendance of a session"), ("ui_reports", "Attendance report"),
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
    parts.append(figure("erd", "Final ERD (PostgreSQL implementation, crow's foot notation)"))
    parts.append("<p>Relationships: STUDENT 1-N ATTENDANCE; CLASS_SESSION 1-N ATTENDANCE; SCHEDULE 1-N CLASS_SESSION; "
                 "APP_USER (instructor) 1-N CLASS_SESSION; STUDENT M-N SCHEDULE resolved by STUDENT_SCHEDULE. "
                 "AUDIT_LOG is a stand-alone log table.</p>")
    parts.append(C.CHANGES)
    parts.append("<h2>3.3 Final Data Dictionary</h2>")
    for t, rows in DICT.items():
        parts.append(f"<h3>{esc(t)}</h3>" + table(
            ["Attribute", "Description", "Type", "Size", "Unique", "Part of PK", "FK", "FK Relation"], rows))
    parts.append("<h2>3.4 Final Normalized Tables (SQL)</h2>" + sql_file("schema.sql"))

    parts.append("<h1>IV. Physical Database Design</h1><h2>4.1 Indexes</h2>")
    parts.append(table(["Entity", "Attribute(s)", "Index name"], INDEXES))
    parts.append("<h2>4.2 Integrity Constraints</h2><h3>Referential integrity</h3>")
    parts.append(table(["Relationship", "Rule", "Meaning"], CONSTRAINTS))
    parts.append("<h3>CHECK constraints and defaults</h3>" + table(["Table", "Constraint", "Rule"], CHECKS))
    parts.append(figure("rule_restrict", "Deleting a schedule that has sessions is blocked by ON DELETE RESTRICT"))
    parts.append("<h2>4.3 Transaction Map</h2>" + table(["Transaction", "SQL operations", "Implemented by"], TXN_MAP))

    parts.append("""<h1>V. System Implementation</h1><h2>5.1 Architecture</h2>
<p>Browser pages (public/, kiosk/) call a PHP JSON API (api/) with fetch(). The API checks the session and role,
validates input and calls the database objects through PDO (pdo_pgsql) using parameterized statements. The database is
PostgreSQL hosted on Supabase; the connection uses the Supabase session pooler over SSL.</p>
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
<p><b>Business rule:</b> A class session is managed by the instructor who started it
(<code>class_session.instructor_id</code>) or by any admin. Its attendance rows follow the session.</p>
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

    parts.append("<h1>VII. Test Cases</h1>" + table(["ID", "Test", "Input", "Expected result", "Result"], TESTS))
    parts.append("""<h1>VIII. Installation and Setup</h1>
<ol><li>Create a free project at supabase.com. Open SQL Editor, paste IM101_PRXSolid_Database.sql and run it.</li>
<li>In Supabase: Connect &gt; Session pooler. Copy host, port, user and password.</li>
<li>Copy includes/config.sample.php to includes/config.php and fill in the values.</li>
<li>Run start.bat (PHP built-in server with pdo_pgsql) and open http://localhost:8000/public/</li>
<li>Kiosk: http://localhost:8000/kiosk/ on the PC with the USB RFID reader.</li>
<li>Accounts: admin / admin123 (admin), mreyes / instructor123 (instructor).</li></ol>""")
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
