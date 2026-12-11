-- 004_excused_cancel_lockout.sql  -  features found in the 2026-12-11 review. Safe to run more than once.
--   * attendance.status may be 'Excused' (an excused absence or late arrival, with a note in
--     attendance.remarks). Excused is left out of the attendance rate: it counts neither for
--     nor against the student (fn_attendance_rate).
--   * class_session.status may be 'cancelled' (holiday, suspension, no class), with a reason.
--     A cancelled class takes no taps, marks no one absent and is left out of reports and rates.
--   * app_user.failed_logins / locked_until: 5 wrong passwords in a row lock the account for
--     15 minutes (api/auth/login.php).

-- attendance: Excused + remarks
ALTER TABLE attendance DROP CONSTRAINT IF EXISTS ck_attendance_status;
ALTER TABLE attendance ADD CONSTRAINT ck_attendance_status
    CHECK (BINARY status IN ('Present', 'Late', 'Absent', 'Excused'));
ALTER TABLE attendance ADD COLUMN IF NOT EXISTS remarks VARCHAR(255) NULL AFTER time_in_method;

-- class_session: cancelled + reason
ALTER TABLE class_session DROP CONSTRAINT IF EXISTS ck_session_status;
ALTER TABLE class_session ADD CONSTRAINT ck_session_status
    CHECK (BINARY status IN ('open', 'closed', 'cancelled'));
ALTER TABLE class_session ADD COLUMN IF NOT EXISTS cancel_reason VARCHAR(100) NULL AFTER exam_room;

-- app_user: login attempt limit
ALTER TABLE app_user ADD COLUMN IF NOT EXISTS failed_logins SMALLINT NOT NULL DEFAULT 0 AFTER instructor_name;
ALTER TABLE app_user ADD COLUMN IF NOT EXISTS locked_until  DATETIME NULL AFTER failed_logins;
