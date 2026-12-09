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
<p>This document continues the CC105 paper "Requirements Specifications and Conceptual Data Model" of the
RFID Attendance Monitoring System. It keeps the requirements and design from CC105, updates them to match what
was actually built, and adds the implementation: the PostgreSQL database, the twelve database objects, the
working web system, test cases and proof that every object runs from the system.</p>
<h3>B. Project Background</h3>
<p>Attendance in many HCDC classrooms is still recorded by roll call or on paper and spreadsheets. This is slow,
error-prone and allows proxy attendance. Records are scattered, so tracking tardiness and absenteeism and producing
reports is hard. The RFID Attendance Monitoring System lets students tap an RFID card; the tap is stored in a
central database and instructors and administrators monitor it on a web dashboard.</p>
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
<p><b>Included:</b> RFID-based attendance recording; student registration and RFID assignment; time-in and time-out
logging; attendance status (Present, Late, Absent); web-based dashboard; report generation; activity (audit) log.</p>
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
<tr><td>Technical</td><td>Reader/ESP32 failure, network issues, bugs</td><td>Kiosk works with any USB RFID reader; Supabase managed backups; test cases (Section VII)</td></tr>
<tr><td>Security</td><td>Unauthorized access, card misuse, data breach</td><td>Login with roles, bcrypt passwords, audit_log via trg_student_after_update and unknown-card logging, SSL connection to Supabase</td></tr></table>

<h2>1.4 User Requirements</h2>
<h3>A. Functional Requirements (status in the built system)</h3>
<table class="grid"><tr><th>#</th><th>The system shall...</th><th>Implemented in</th><th>Status</th></tr>
<tr><td>FR1</td><td>Allow student registration with RFID</td><td>Admin &gt; Students (txn_register_student); the student ID can be scanned from the ID card barcode; the card is optional (added later on Edit)</td><td>Done</td></tr>
<tr><td>FR2</td><td>Read RFID card and identify user</td><td>Kiosk (sp_process_rfid_tap); students without a card press "Scan your school ID" and scan the ID barcode (marked "ID scan" for the instructor; can be turned off with KIOSK_BARCODE_CHECKIN)</td><td>Done</td></tr>
<tr><td>FR3</td><td>Record time-in and time-out</td><td>Kiosk: 1st tap time-in, next tap time-out</td><td>Done</td></tr>
<tr><td>FR4</td><td>Detect late attendance</td><td>trg_attendance_before_insert + fn_is_late (15-minute grace)</td><td>Done</td></tr>
<tr><td>FR5</td><td>Store attendance data</td><td>PostgreSQL on Supabase</td><td>Done</td></tr>
<tr><td>FR6</td><td>Display attendance status</td><td>Kiosk result, Sessions &gt; Attendance screen</td><td>Done</td></tr>
<tr><td>FR7</td><td>Generate reports</td><td>Reports screen (sp_attendance_report, printable)</td><td>Done</td></tr>
<tr><td>FR8</td><td>Allow admin to manage users</td><td>Admin &gt; Users (add, edit, delete)</td><td>Done</td></tr>
<tr><td>FR9</td><td>Let the admin enroll many students in a class at once</td><td>Admin &gt; Students: tick students, "Add to class"; Schedules &gt; Students: "Select all shown" (api/schedules/enroll.php)</td><td>Done</td></tr>
<tr><td>FR10</td><td>Let the instructor close attendance when done</td><td>Attendance screen "Close attendance" and Sessions &gt; Close (txn_close_session)</td><td>Done</td></tr>
<tr><td>FR11</td><td>Let instructors add the subjects they handle</td><td>Instructor &gt; My Subjects (fn_can_manage_schedule: only their own subjects)</td><td>Done</td></tr>
<tr><td>FR12</td><td>Support exam days</td><td>Sessions &gt; Start, "Exam day": exam name, own time and room; late and time-out follow the exam time</td><td>Done</td></tr></table>
<h3>B. Non-Functional Requirements</h3>
<ul><li><b>Performance:</b> a tap is processed by one stored procedure call; measured well under 2 seconds.</li>
<li><b>Security:</b> session login, role checks on every endpoint, bcrypt hashing, parameterized queries.</li>
<li><b>Reliability:</b> managed PostgreSQL (Supabase); every multi-step write is a transaction.</li>
<li><b>Usability:</b> plain, consistent screens; inline error messages; printable report.</li></ul>
"""

SPEC = """
<h1>II. Specification Phase</h1>
<h2>2.1 System Overview of the Proposed System</h2>
<p>Students tap their RFID card on a reader at the classroom kiosk. The reader types the card UID; the kiosk page sends
it to the server, which calls the stored procedure <code>sp_process_rfid_tap</code>. The database identifies the
student, finds the open class session, records time-in or time-out and decides Present or Late. Instructors start and
close sessions; closing marks absent everyone who never tapped. Admins manage students, schedules and users, and both
roles view reports.</p>
<table class="grid"><tr><th>Layer</th><th>CC105 plan</th><th>Built (IM101)</th></tr>
<tr><td>Client</td><td>Web dashboard</td><td>HTML/CSS/vanilla JavaScript pages (Admin, Instructor, Kiosk)</td></tr>
<tr><td>Application</td><td>ESP32 processes RFID input</td><td>PHP 8 JSON API (PDO); USB RFID reader on the kiosk, optional ESP32 + RC522 sketch posting to the same API</td></tr>
<tr><td>Database</td><td>MySQL / Firebase</td><td>PostgreSQL 15 on Supabase (free tier): tables, constraints, indexes, 12 objects</td></tr></table>
<p><b>Major modules:</b> Student Management, RFID Scanning (Kiosk), Attendance Monitoring (Sessions), Reporting,
Security (login, roles, audit log).</p>
<h2>2.2 Capabilities and Limitations</h2>
<p><b>Capabilities:</b> RFID tap attendance; automatic Present/Late/Absent; real-time logging; reports with attendance rate
and at-risk flag; audit trail of card changes and unknown cards; centralized cloud database.</p>
<p><b>Limitations:</b> requires an RFID reader (and a USB barcode scanner for ID check-in); needs internet to reach Supabase;
one card per student. The ID barcode is printed, so it is easier to lend than a card: barcode check-ins are marked "ID scan"
on the attendance page and the option can be switched off.</p>
<h2>2.3 Hardware and Software Specification</h2>
<table class="grid"><tr><th>Hardware</th><th>Use</th></tr>
<tr><td>USB RFID reader (125 kHz/13.56 MHz, keyboard mode)</td><td>Kiosk input (types UID + Enter)</td></tr>
<tr><td>ESP32 + RC522 module, buzzer (optional)</td><td>Stand-alone reader that posts to api/attendance/tap.php</td></tr>
<tr><td>RFID cards</td><td>One per student</td></tr>
<tr><td>Any PC or laptop</td><td>Runs the browser / PHP server</td></tr></table>
<table class="grid"><tr><th>Software</th><th>Version / note</th></tr>
<tr><td>PHP</td><td>8.x with pdo_pgsql (built-in server or XAMPP Apache)</td></tr>
<tr><td>Database</td><td>PostgreSQL 15 on Supabase (changed from MySQL, see 3.2)</td></tr>
<tr><td>Front end</td><td>HTML5, CSS, vanilla JavaScript (fetch)</td></tr>
<tr><td>Browser</td><td>Google Chrome / Microsoft Edge</td></tr>
<tr><td>Arduino IDE</td><td>Only for the optional ESP32 reader</td></tr></table>
<h2>2.4 User Specification</h2>
<table class="grid"><tr><th>User role</th><th>Description</th><th>Access</th></tr>
<tr><td>Administrator</td><td>Manages the system</td><td>Full: students, schedules, enrollment, users, sessions, attendance, reports, audit log</td></tr>
<tr><td>Instructor</td><td>Runs classes</td><td>Limited: start/close own sessions, view and correct attendance, reports</td></tr>
<tr><td>Student</td><td>Uses RFID card</td><td>Restricted: tap at the kiosk only (no login)</td></tr></table>
"""

CHANGES = """
<h2>3.2 Changes from the CC105 Design (and why)</h2>
<table class="grid"><tr><th>#</th><th>CC105</th><th>IM101 (built)</th><th>Reason</th></tr>
<tr><td>1</td><td>MySQL / Firebase</td><td>PostgreSQL on Supabase</td><td>Free managed cloud database (lower cost, no server to maintain); allowed by the project rules.</td></tr>
<tr><td>2</td><td>Table USER</td><td>Table <code>app_user</code></td><td><code>user</code> is a reserved word in PostgreSQL.</td></tr>
<tr><td>3</td><td>USER had two primary keys (user_id and instructor_id)</td><td>Single PK <code>user_id</code>; instructor_name kept</td><td>A table can only have one primary key; instructor_id was the same value as user_id. CLASS_SESSION.instructor_id now references app_user.user_id.</td></tr>
<tr><td>4</td><td>Status, role, day stored as free text</td><td>CHECK constraints on status, role, day, times, RFID format</td><td>Enforce valid values at the database level.</td></tr>
<tr><td>5</td><td>No session status</td><td><code>class_session.status</code> ('open'/'closed')</td><td>Needed so taps are only accepted while a class is open and so absences are finalized when it closes.</td></tr>
<tr><td>6</td><td>-</td><td>New table <code>audit_log</code></td><td>CC105 listed "activity logs" as the solution to security risks; used by triggers and transactions.</td></tr>
<tr><td>7</td><td>-</td><td>UNIQUE(student_id, session_id) on attendance; UNIQUE(schedule_id, session_date) on class_session</td><td>One attendance row per student per class meeting; one meeting per class per day.</td></tr>
<tr><td>8</td><td>Index on User.instructor_id</td><td>Dropped (column removed in change 3)</td><td>-</td></tr></table>
<p>The attendance <code>date</code> column from the CC105 data dictionary is kept; the trigger
<code>trg_attendance_before_insert</code> copies it from the class session so it can never disagree with the session.
All tables are in 3NF: every non-key attribute depends only on the whole key (STUDENT_SCHEDULE has no non-key
attributes; ATTENDANCE attributes depend on attendance_id, and (student_id, session_id) is an alternate key), and
there are no transitive dependencies (subject, day and times live only in SCHEDULE; instructor name only in APP_USER).</p>
"""

ROLES = """
<h1>IX. Members and Roles</h1>
<table class="grid"><tr><th>Member</th><th>Role in IM101</th></tr>
<tr><td>Dhruv Jae E. Guboc (Leader)</td><td>Project lead, database design, transactions and stored procedures, Supabase setup</td></tr>
<tr><td>Joshua Ralph D. Tamparong</td><td>Front end (Admin and Instructor screens, kiosk), triggers</td></tr>
<tr><td>Paulo Gabriel O. Limit</td><td>PHP API, functions, report module</td></tr>
<tr><td>Cesar John Loyd E. Cuito</td><td>Documentation, slides, testing and test cases</td></tr></table>
<p>Every member studied all twelve database objects for the individual Q&amp;A.</p>
"""
