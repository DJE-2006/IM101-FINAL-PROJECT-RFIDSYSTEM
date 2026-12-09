| Object | Type | Called from |
|---|---|---|
| txn_register_student | Transaction (procedure, COMMIT/ROLLBACK); card optional | api/students/create.php |
| txn_record_time_in | Transaction (procedure, COMMIT/ROLLBACK); stores time_in_method | sp_process_rfid_tap <- api/attendance/tap.php |
| txn_close_session | Transaction (procedure, COMMIT/ROLLBACK) | api/sessions/close.php |
| sp_start_session | Procedure | api/sessions/start.php |
| sp_process_rfid_tap | Procedure (CALLs txn_record_time_in); method RFID (card UID) or BARCODE (ID number) | api/attendance/tap.php (kiosk card tap or "Scan your school ID", ESP32) |
| sp_attendance_report | Procedure (refcursor) | api/reports/attendance.php |
| trg_attendance_before_insert | Trigger BEFORE INSERT | every time-in and absent row |
| trg_attendance_before_update | Trigger BEFORE UPDATE | time-out tap, close session, api/attendance/update.php |
| trg_student_after_update | Trigger AFTER UPDATE | api/students/update.php |
| fn_minutes_late | Function | api/attendance/list.php, sp_process_rfid_tap, sp_attendance_report, fn_is_late |
| fn_is_late | Function | both attendance triggers |
| fn_attendance_rate | Function | sp_attendance_report |

Helper (not one of the 12 graded objects): the ownership rule in one place.

| Object | Type | Called from |
|---|---|---|
| fn_can_manage_session | Function (admin = all sessions, instructor = sessions they started) | txn_close_session, api/sessions/list.php, api/attendance/list.php, api/attendance/update.php |
