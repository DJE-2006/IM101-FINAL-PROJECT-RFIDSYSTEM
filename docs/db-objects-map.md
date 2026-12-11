| Object | Type | Called from |
|---|---|---|
| txn_register_student | Transaction (procedure, COMMIT/ROLLBACK); card optional | api/students/create.php |
| txn_record_time_in | Transaction (procedure, COMMIT/ROLLBACK); stores time_in_method | sp_process_rfid_tap <- api/attendance/tap.php |
| txn_close_session | Transaction (procedure, COMMIT/ROLLBACK) | api/sessions/close.php |
| sp_start_session | Procedure; regular class or exam (name, own time and room) | api/sessions/start.php |
| sp_process_rfid_tap | Procedure (CALLs txn_record_time_in); method RFID (card UID), BARCODE (scanned ID number) or MANUAL (typed ID number) | api/attendance/tap.php (kiosk card tap, "Scan your school ID" or "Type your school ID", ESP32) |
| sp_attendance_report | Procedure (returns a result set) | api/reports/attendance.php |
| trg_attendance_before_insert | Trigger BEFORE INSERT | every time-in and absent row |
| trg_attendance_before_update | Trigger BEFORE UPDATE | time-out tap, close session, api/attendance/update.php |
| trg_student_after_update | Trigger AFTER UPDATE | api/students/update.php |
| fn_minutes_late | Function | api/attendance/list.php, sp_process_rfid_tap, sp_attendance_report, fn_is_late |
| fn_is_late | Function | both attendance triggers |
| fn_attendance_rate | Function | sp_attendance_report |

Helpers (not among the 12 graded objects): each ownership rule in one place.

| Object | Type | Called from |
|---|---|---|
| fn_can_manage_session | Function (admin = all sessions, instructor = sessions they started or whose subject they handle now) | txn_close_session, api/sessions/list.php, api/attendance/list.php, api/attendance/update.php |
| fn_can_manage_schedule | Function (admin = all subjects, instructor = subjects they handle) | api/schedules/list.php, save.php, delete.php, enroll.php |
| trg_student_section_limit_insert / _update | Triggers BEFORE INSERT and BEFORE UPDATE ON student, sharing procedure chk_student_section_limit (a section holds at most 45 students) | api/sections/make.php, api/students/update.php, any SQL |

On an exam day, `fn_is_late`, `txn_close_session`, `sp_process_rfid_tap` and `sp_attendance_report` use the exam's own start/end time (`class_session.exam_start` / `exam_end`) when it has one.

All objects live in the MariaDB database `rfid_attendance_system`; phpMyAdmin shows the triggers on the Triggers tab and the procedures and functions on the Routines tab.
