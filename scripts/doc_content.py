"""Narrative sections of the IM101 documentation (continues the CC105 paper)."""

COVER = """
<div class="cover">
  <p class="cv-sys">SYSTEM INFORMATION</p>
  <table class="cover-t">
    <tr><th>System</th><td>RFID Attendance Monitoring System</td></tr>
    <tr><th>Company/Office</th><td>Holy Cross of Davao College</td></tr>
    <tr><th>Project Stage</th><td>Implementation</td></tr>
    <tr><th>Class &amp; Section</th><td>IM101 / BSIT 2A</td></tr>
    <tr><th>Group Name</th><td>PRX Solid</td></tr>
    <tr><th>Group Members</th><td>
      Dhruv Jae E. Guboc - 59842517 - <b>Team Leader</b><br>
      Joshua Ralph D. Tamparong - 59841389<br>
      Paulo Gabriel O. Limit - 59838395<br>
      Cesar John Loyd E. Cuito - 59838652</td></tr>
    <tr><th>Date of Submission</th><td>{date}</td></tr>
  </table>
</div>
"""

INTRO = """
<h1>I. Requirement Specification</h1>
<h2>1.1 Introduction</h2>
<h3>A. Purpose of the Document</h3>
<p>This document continues our CC105 paper, "Requirements Specifications and Conceptual Data Model", for the
RFID Attendance Monitoring System. The CC105 requirements and design are kept. Where the built system ended up
different, the text says so and section 3.2 explains why. The new parts are the implementation itself: the
MySQL (MariaDB) database, the twelve database objects, the web system, the test cases, and screenshots of each object
running from a screen of the system.</p>
<h3>B. Project Background</h3>
<p>In many HCDC classrooms attendance is still taken by roll call or on a paper sheet, then copied into a
spreadsheet. It eats class time, mistakes creep in, and a friend can answer for an absent student. Because the
records are scattered, it is hard to see who is often late or absent. With this system a student taps an RFID card
at the classroom kiosk, or scans the barcode on their school ID if they have no card yet. Each tap goes to one
central database, and instructors and administrators follow attendance on a web dashboard.</p>
<h3>C. Objectives of the System</h3>
<p><b>General objective:</b> automate attendance tracking using RFID technology to improve accuracy, efficiency and
data management.</p>
<ul><li>Allow students to record attendance using RFID cards</li>
<li>Store attendance records in a centralized database</li>
<li>Automatically detect late or absent students</li>
<li>Generate attendance reports</li>
<li>Minimize manual errors and proxy attendance</li>
<li>Improve monitoring of student attendance</li></ul>
<h3>D. Scope of the System</h3>
<p><b>Included:</b> RFID attendance recording, with ID barcode check-in for students who have no card yet; student
registration and card assignment; time-in and time-out; automatic Present, Late and Absent status; subjects and
class lists managed by the instructors who handle them; exam days with their own time and room; excused absences
with the instructor's note; cancelled classes (holiday, class suspension); a web dashboard; reports and each student's
attendance history; and an activity (audit) log.</p>
<p><b>Excluded:</b> biometric authentication; mobile application; online grading system integration.</p>

<h2>1.2 Current System Overview</h2>
<p>Instructors call names or pass an attendance sheet. Attendance is kept on paper or in spreadsheets and reports are
computed by hand. There is no central database, which makes history and reports hard to retrieve.</p>
<table class="grid"><tr><th>Problem</th><th>Impact</th></tr>
<tr><td>Manual attendance recording</td><td>Time-consuming and inefficient</td></tr>
<tr><td>No centralized database</td><td>Difficult to retrieve records</td></tr>
<tr><td>Proxy attendance</td><td>Inaccurate data</td></tr>
<tr><td>Manual computation</td><td>Error-prone</td></tr>
<tr><td>No analytics</td><td>Hard to monitor trends</td></tr></table>

<h2>1.3 Identified Risks</h2>
<table class="grid"><tr><th>Risk</th><th>Examples</th><th>How the built system addresses it</th></tr>
<tr><td>Operational</td><td>Resistance, lack of technical knowledge, wrong card use</td><td>Simple screens, one-step kiosk tap with clear on-screen messages</td></tr>
<tr><td>Technical</td><td>Reader/ESP32 failure, network issues, bugs</td><td>The kiosk takes any keyboard-mode USB reader, and a student whose card fails can scan their ID barcode instead. The whole database can be rebuilt from IM101_PRXSolid_Database.sql, and upgrade.sql applies schema changes without losing data. run.bat starts everything with one double-click and backs the database up before any upgrade. Test cases in Section VII.</td></tr>
<tr><td>Security</td><td>Unauthorized access, card misuse, data breach</td><td>Login with roles; bcrypt passwords; card changes logged by trg_student_after_update; unknown cards and IDs logged; check-ins by ID barcode marked "ID scan"; an account is locked for 15 minutes after 5 wrong passwords; every change needs the page's security token (CSRF); an idle login ends after 30 minutes; users change their own password; the database password and the backups stay in folders Apache never serves (.htaccess)</td></tr></table>

<h2>1.4 User Requirements</h2>
<h3>A. Functional Requirements (status in the built system)</h3>
<table class="grid"><tr><th>#</th><th>The system shall...</th><th>Implemented in</th><th>Status</th></tr>
<tr><td>FR1</td><td>Allow student registration with RFID</td><td>Admin &gt; Students (txn_register_student); the student ID can be scanned from the ID card barcode; the card is optional (added later on Edit)</td><td>Done</td></tr>
<tr><td>FR2</td><td>Read RFID card and identify user</td><td>Kiosk (sp_process_rfid_tap); students without a card press "Scan your school ID" and scan the ID barcode (marked "ID scan" for the instructor; can be turned off with KIOSK_BARCODE_CHECKIN), or press "Type your school ID" and type the number (marked "Typed ID"; KIOSK_MANUAL_ID)</td><td>Done</td></tr>
<tr><td>FR3</td><td>Record time-in and time-out</td><td>Kiosk: 1st tap time-in, next tap time-out</td><td>Done</td></tr>
<tr><td>FR4</td><td>Detect late attendance</td><td>trg_attendance_before_insert + fn_is_late (15-minute grace)</td><td>Done</td></tr>
<tr><td>FR5</td><td>Store attendance data</td><td>MySQL (MariaDB) on XAMPP</td><td>Done</td></tr>
<tr><td>FR6</td><td>Display attendance status</td><td>Kiosk result, Sessions &gt; Attendance screen</td><td>Done</td></tr>
<tr><td>FR7</td><td>Generate reports</td><td>Reports screen (sp_attendance_report, printable)</td><td>Done</td></tr>
<tr><td>FR8</td><td>Allow admin to manage users</td><td>Admin &gt; Users (add, edit, delete)</td><td>Done</td></tr>
<tr><td>FR9</td><td>Let the admin enroll many students in a class at once</td><td>Admin &gt; Students: tick students, "Add to class"; Schedules &gt; Students: "Select all shown" (api/schedules/enroll.php)</td><td>Done</td></tr>
<tr><td>FR10</td><td>Let the instructor close attendance when done</td><td>Attendance screen "Close attendance" and Sessions &gt; Close (txn_close_session)</td><td>Done</td></tr>
<tr><td>FR11</td><td>Let instructors add the subjects they handle</td><td>Instructor &gt; My Subjects (fn_can_manage_schedule: only their own subjects)</td><td>Done</td></tr>
<tr><td>FR12</td><td>Support exam days</td><td>Sessions &gt; Start, "Exam day": exam name, own time and room; late and time-out follow the exam time</td><td>Done</td></tr>
<tr><td>FR13</td><td>Let the instructor excuse an absence or late arrival with a reason</td><td>Attendance screen: status Excused and a Remarks note (e.g. medical certificate); Excused is not counted against the student (fn_attendance_rate)</td><td>Done</td></tr>
<tr><td>FR14</td><td>Let the instructor cancel a class that did not happen</td><td>Attendance screen "Cancel class" with a reason (holiday, suspension): no taps, nobody marked Absent, left out of reports (api/sessions/cancel.php)</td><td>Done</td></tr>
<tr><td>FR15</td><td>Show one student's attendance across all subjects</td><td>Reports &gt; Student attendance history (search by ID or name; per-subject counts and rate, every class; CSV)</td><td>Done</td></tr>
<tr><td>FR16</td><td>Let users change their own password</td><td>Password button in the top bar (current password required, at least 8 characters)</td><td>Done</td></tr></table>
<h3>B. Non-Functional Requirements</h3>
<table class="grid"><tr><th>Requirement</th><th>How the built system meets it</th></tr>
<tr><td>Performance</td><td>The server makes one stored procedure call per tap (sp_process_rfid_tap); the lookups and the insert happen inside the database.</td></tr>
<tr><td>Security</td><td>Staff log in, and every staff API endpoint checks the role. The tap endpoint only accepts a kiosk that a staff member activated (signed kiosk token) or the ESP32 device key. Passwords are stored as bcrypt hashes; all SQL uses parameters. Five wrong passwords lock the account for 15 minutes; every change sends a per-login security token (CSRF protection); a login idle for 30 minutes ends.</td></tr>
<tr><td>Reliability</td><td>MariaDB with InnoDB tables (transactions and foreign keys). Writes that touch more than one row run in a transaction, so a failure leaves nothing half saved. phpMyAdmin Export makes a full backup, and run.bat saves one automatically before upgrading the database.</td></tr>
<tr><td>Usability</td><td>The same layout on every screen, error messages next to the form, a printable report and CSV export. The whole system starts with one double-click (run.bat).</td></tr></table>
"""

SPEC = """
<h1>II. Specification Phase</h1>
<h2>2.1 System Overview of the Proposed System</h2>
<p>A student taps their RFID card on the reader at the classroom kiosk. The reader types the card UID like a
keyboard, and the kiosk page sends it to the server, which calls the stored procedure <code>sp_process_rfid_tap</code>.
A student with no card presses "Scan your school ID" and scans the barcode, or "Type your school ID" and types the
number; the same procedure then looks the student up by ID number. Inside the database the procedure finds the student and their open class session, records
time-in or time-out, and the trigger decides Present or Late. Instructors add the subjects they handle, fill their
class lists, start sessions (a regular class or an exam) and close attendance when class ends; closing marks everyone
who never tapped Absent. An absence with a valid reason can be marked Excused with a note, and a class that did not
happen (holiday, suspension) can be cancelled. Admins manage students, all schedules and the user accounts. Both roles
see reports and each student's attendance history.</p>
<table class="grid"><tr><th>Layer</th><th>CC105 plan</th><th>Built (IM101)</th></tr>
<tr><td>Client</td><td>Web dashboard</td><td>HTML/CSS/vanilla JavaScript pages (Admin, Instructor, Kiosk)</td></tr>
<tr><td>Application</td><td>ESP32 processes RFID input</td><td>PHP 8 JSON API (PDO); USB RFID reader on the kiosk, optional ESP32 + RC522 sketch posting to the same API</td></tr>
<tr><td>Database</td><td>MySQL / Firebase</td><td>MySQL (MariaDB 10.4, part of XAMPP), managed in phpMyAdmin: tables, constraints, indexes, 12 objects</td></tr></table>
<p><b>Major modules:</b> Student Management, RFID Scanning (Kiosk), Attendance Monitoring (Sessions), Reporting,
Security (login, roles, audit log).</p>
<h2>2.2 Capabilities and Limitations</h2>
<p><b>Capabilities:</b> attendance by RFID tap or ID barcode; Present, Late and Absent decided by the database;
every tap saved the moment it happens; reports with an attendance rate and an at-risk flag (below 80%); an audit trail
of card changes and unknown cards; exam days with their own time and room; excused absences that do not lower the rate;
cancelled classes that count for nobody; one database on the XAMPP server for every classroom kiosk on the school network.</p>
<p><b>Limitations:</b> requires an RFID reader (and a USB barcode scanner for ID check-in); the kiosks need a network connection to the PC that runs XAMPP;
one card per student. The ID barcode is printed, so it is easier to lend than a card: barcode check-ins are marked "ID scan"
on the attendance page. A typed ID needs only the number, so typed check-ins are marked "Typed ID". Both options can be switched off.</p>
<h2>2.3 Hardware and Software Specification</h2>
<table class="grid"><tr><th>Hardware</th><th>Use</th></tr>
<tr><td>USB RFID reader (125 kHz/13.56 MHz, keyboard mode)</td><td>Kiosk input (types UID + Enter)</td></tr>
<tr><td>ESP32 + RC522 module, buzzer (optional)</td><td>Stand-alone reader that posts to api/attendance/tap.php</td></tr>
<tr><td>RFID cards</td><td>One per student</td></tr>
<tr><td>Any PC or laptop</td><td>Runs the browser / PHP server</td></tr></table>
<table class="grid"><tr><th>Software</th><th>Version / note</th></tr>
<tr><td>XAMPP</td><td>8.2 (Apache, PHP 8.2 with pdo_mysql, MariaDB 10.4, phpMyAdmin)</td></tr>
<tr><td>Database</td><td>MySQL (MariaDB 10.4), as planned in CC105 (see 3.2)</td></tr>
<tr><td>Front end</td><td>HTML5, CSS, vanilla JavaScript (fetch)</td></tr>
<tr><td>Browser</td><td>Google Chrome / Microsoft Edge</td></tr>
<tr><td>Arduino IDE</td><td>Only for the optional ESP32 reader</td></tr></table>
<h2>2.4 User Specification</h2>
<table class="grid"><tr><th>User role</th><th>Description</th><th>Access</th></tr>
<tr><td>Administrator</td><td>Manages the system</td><td>Full: students, schedules, enrollment, users, sessions, attendance, reports, audit log</td></tr>
<tr><td>Instructor</td><td>Runs classes</td><td>Limited: adds the subjects they handle and edits or deletes only those; fills those subjects' class lists; starts sessions for any class (a regular class or an exam) and closes or cancels the ones they started; views and corrects attendance of their own sessions, including Excused with a note; reports and student history for their subjects</td></tr>
<tr><td>Student</td><td>Uses RFID card</td><td>Restricted: tap at the kiosk only (no login)</td></tr></table>
"""

CHANGES = """
<h2>3.2 Changes from the CC105 Design (and why)</h2>
<table class="grid"><tr><th>#</th><th>CC105</th><th>IM101 (built)</th><th>Reason</th></tr>
<tr><td>1</td><td>MySQL / Firebase</td><td>MySQL (MariaDB 10.4, the server in XAMPP)</td><td>MySQL kept; Firebase dropped because the project needs SQL transactions, stored procedures, triggers and functions. During development the database ran on PostgreSQL (Supabase); it was moved to MariaDB so the whole system runs on XAMPP and every trigger, procedure and function can be inspected and run in phpMyAdmin.</td></tr>
<tr><td>2</td><td>Table USER</td><td>Table <code>app_user</code></td><td><code>USER</code> is an SQL keyword (MySQL's USER() function and its own <code>mysql.user</code> account table), so <code>app_user</code> keeps the name unambiguous.</td></tr>
<tr><td>3</td><td>USER had two primary keys (user_id and instructor_id)</td><td>Single PK <code>user_id</code>; instructor_name kept</td><td>A table can only have one primary key; instructor_id was the same value as user_id. CLASS_SESSION.instructor_id now references app_user.user_id.</td></tr>
<tr><td>4</td><td>Status, role, day stored as free text</td><td>CHECK constraints on status, role, day, times, RFID format</td><td>Enforce valid values at the database level.</td></tr>
<tr><td>5</td><td>No session status</td><td><code>class_session.status</code> ('open'/'closed', and 'cancelled': see change 15)</td><td>Needed so taps are only accepted while a class is open and so absences are finalized when it closes.</td></tr>
<tr><td>6</td><td>-</td><td>New table <code>audit_log</code></td><td>CC105 listed "activity logs" as the solution to security risks; used by triggers and transactions.</td></tr>
<tr><td>7</td><td>-</td><td>UNIQUE(student_id, session_id) on attendance; UNIQUE(schedule_id, session_date) on class_session</td><td>One attendance row per student per class meeting; one meeting per class per day.</td></tr>
<tr><td>8</td><td>Index on User.instructor_id</td><td>Dropped (column removed in change 3)</td><td>-</td></tr>
<tr><td>9</td><td>-</td><td><code>schedule.instructor_id</code>, FK to app_user, ON DELETE SET NULL</td><td>Instructors add and manage the subjects they handle. If an instructor account is deleted, the subject stays and shows "Not assigned" until an admin reassigns it.</td></tr>
<tr><td>10</td><td>-</td><td><code>class_session.session_type</code>, <code>exam_label</code>, <code>exam_start</code>, <code>exam_end</code>, <code>exam_room</code></td><td>An exam often runs at a different time or in a different room from the class. Late detection and the automatic time-out follow the exam's time.</td></tr>
<tr><td>11</td><td>-</td><td><code>student.rfid_uid</code> may be NULL; CHECK that it is not the student ID</td><td>A student without a card yet can still be registered and checks in with the ID barcode. The CHECK stops the ID barcode being saved as the card.</td></tr>
<tr><td>12</td><td>-</td><td><code>attendance.time_in_method</code> ('RFID', 'BARCODE' or 'MANUAL')</td><td>A printed barcode is easier to lend than a card, and a typed ID needs only the number, so the instructor can see which check-ins were ID scans or typed IDs.</td></tr>
<tr><td>13</td><td>-</td><td>New table <code>section</code> (e.g. BSIT 2A) and <code>student.section_id</code>, FK ON DELETE SET NULL</td><td>Students move through their subjects in blocks. The admin makes sections of at most 45 students (enforced by the helper triggers <code>trg_student_section_limit_insert</code> and <code>_update</code>) and enrolls a whole section in a subject at once. Deleting a section keeps its students.</td></tr>
<tr><td>14</td><td>Subject typed as free text in SCHEDULE</td><td>New tables <code>course</code>, <code>subject</code> and <code>course_subject</code> (the official HCDC programs and subjects, from the prospectus pages of the HCDC student portal); <code>schedule.subject_id</code> FK; <code>section.program</code> FK to <code>course.course_code</code></td><td>Typed subject names were spelled differently from the official ones (e.g. "IT213 Discrete Mathematics" for MS 101). Schedules now pick the subject from the catalog and keep its code and title in <code>subject_name</code>, so reports and the kiosk show official names. The admin keeps the catalog up to date on the Courses &amp; Subjects page; a subject or course in use cannot be deleted.</td></tr>
<tr><td>15</td><td>Status Present / Late / Absent; every meeting counts</td><td><code>attendance.status</code> may be 'Excused', with <code>attendance.remarks</code>; <code>class_session.status</code> may be 'cancelled', with <code>cancel_reason</code></td><td>A student with a medical certificate should not be counted absent, and a class suspended for a holiday or typhoon did not happen. Excused rows are left out of the attendance rate (neither for nor against); a cancelled session takes no taps, marks nobody Absent and is left out of reports.</td></tr>
<tr><td>16</td><td>-</td><td><code>app_user.failed_logins</code>, <code>locked_until</code></td><td>CC105 listed unauthorized access as a security risk: after 5 wrong passwords in a row the account is locked for 15 minutes; an admin saving the account unlocks it.</td></tr></table>
<p>The attendance <code>date</code> column from the CC105 data dictionary is kept; the trigger
<code>trg_attendance_before_insert</code> copies it from the class session so it can never disagree with the session.
All tables are in 3NF: every non-key attribute depends only on the whole key (STUDENT_SCHEDULE has no non-key
attributes; ATTENDANCE attributes depend on attendance_id, and (student_id, session_id) is an alternate key), and
there are no transitive dependencies (day and times live only in SCHEDULE; instructor name only in APP_USER; a subject's
code, title and units only in SUBJECT; its year and semester in a course only in COURSE_SUBJECT). One deliberate copy:
<code>schedule.subject_name</code> keeps the subject's code and title, so the procedures, the kiosk and the schedules made
before the catalog (with no <code>subject_id</code> yet) have a name to show. The application rewrites it whenever the
catalog subject is renamed, so it never disagrees with SUBJECT.</p>
"""

ROLES = """
<h1>IX. Members and Roles</h1>
<table class="grid"><tr><th>Member</th><th>Role in IM101</th></tr>
<tr><td>Dhruv Jae E. Guboc (Leader)</td><td>Project lead, database design, transactions and stored procedures, database server setup (XAMPP / MariaDB)</td></tr>
<tr><td>Joshua Ralph D. Tamparong</td><td>Front end (Admin and Instructor screens, kiosk), triggers</td></tr>
<tr><td>Paulo Gabriel O. Limit</td><td>PHP API, functions, report module</td></tr>
<tr><td>Cesar John Loyd E. Cuito</td><td>Documentation, slides, testing and test cases</td></tr></table>
<p>Every member studied all twelve database objects for the individual Q&amp;A.</p>
"""
