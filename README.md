# RFID Attendance Monitoring System (HCDC)
IM101 Final Project · PRX Solid · BSIT 2A

PHP 8 + MariaDB/MySQL (XAMPP) web app for RFID time-in/out with automatic Present/Late/Absent.
Students without a card scan the barcode on their school ID instead. Admins manage students, schedules
and users, hand subjects to instructors, and make sections (blocks such as BSIT 2A, at most 45 students,
alphabetical by surname) that can be enrolled in a subject at once; instructors add the subjects they handle, fill their class lists, start a class or an exam
day, and close attendance. There is a kiosk tap screen and an attendance report.
Subjects come from a catalog of the official HCDC programs and subjects (56 courses, 1,083 subjects, taken from the
prospectus pages of the HCDC student portal): a schedule picks its course and subject from it, and section programs are
its course codes. Admins keep it up to date on the Courses & Subjects page.
All 12 required database objects (3 transactions, 3 procedures, 3 triggers, 3 functions) run from the app,
and every trigger, procedure and function can be seen and run in phpMyAdmin.

## Quick start: one double-click
With XAMPP installed in `C:\xampp`, double-click **`run.bat`**, the only batch file. When the app is not running, it:
1. makes `includes\config.php` from the sample if it is missing, and fills in a random kiosk secret if it has
   none (without one the kiosk refuses every tap),
2. starts MySQL if it is not running,
3. creates the database with the sample data if it does not exist yet. If the database is an older version
   (a migration this copy knows is missing), it saves a backup in `backups\`, checks the backup is not empty,
   and only then runs `database\upgrade.sql`. Your data is kept, and an up-to-date database is left alone.
   An older copy of the app never "upgrades" a newer database back,
4. starts Apache when the folder is in `C:\xampp\htdocs\`. Anywhere else (or if port 80 is taken) it uses
   PHP's built-in server on the first free port from 8000 to 8010. Before using a port it checks
   (`api/health.php`) that the server there really is *this* copy of the app,
5. opens the app in the browser and prints the addresses and demo logins.

When the app is already running, double-clicking `run.bat` shows a menu instead:
**1** open the app, **2** stop it (the web server, then a clean MySQL shutdown; Apache and MySQL serve every
XAMPP site, so other XAMPP projects stop too), **3** put a "RFID Attendance" shortcut on the desktop, **4** close.
From a command prompt the same actions are `run.bat start`, `run.bat stop`, `run.bat shortcut` and `run.bat open`.

XAMPP somewhere else? Run `set XAMPP=D:\xampp` first. MySQL root has a password? Run `set MYSQL_ROOT_PASS=...` first.

## Setup on XAMPP (about 5 minutes)
XAMPP's own PHP (8.2) and MySQL (MariaDB 10.4) run everything, so there's nothing else to install.

1. Put the project folder in `C:\xampp\htdocs\`, so you have `C:\xampp\htdocs\IM101_PRXSolid_RFID\`.
   The folder name is part of the address, so if you rename it, change the links below to match.
2. Open the XAMPP Control Panel and press Start next to **Apache** and next to **MySQL**.
3. Create the database: open http://localhost/phpmyadmin, go to the **Import** tab, choose
   `database\IM101_PRXSolid_Database.sql` and press Import (Go). It creates the database `rfid_attendance_system`
   with its tables, triggers, procedures, functions and the sample data.
   (Command line instead: `C:\xampp\mysql\bin\mysql -u root < database\IM101_PRXSolid_Database.sql`)
4. Copy `includes\config.sample.php` to `includes\config.php`. It is already set for XAMPP
   (user `root`, no password). If you made your own MySQL user, put its name and password there.
5. Go to http://localhost/IM101_PRXSolid_RFID/public/ and log in.
   The kiosk is at http://localhost/IM101_PRXSolid_RFID/kiosk/

Logins: `admin` / `admin123` (admin), `itinstructor` / `instructor123` (IT instructor, handles all 11 subjects).
Other instructors (`mreyes`, `jsantos`, ...) use `instructor123` too.
Demo cards: A1B2C3D4, B2C3D4E5, C3D4E5F6, D4E5F6A7 (type the UID + Enter on the kiosk).

No Apache? Double-click `run.bat`: it serves the app on http://localhost:8000/public/ with PHP's
built-in server (or the next free port, which it prints).

## The database in phpMyAdmin
Open http://localhost/phpmyadmin and click `rfid_attendance_system` on the left.
- **Triggers**: the database's Triggers tab lists all of them; a table's own Triggers tab
  (e.g. `attendance` > Triggers) shows the ones on that table, with Edit to read the code.
- **Procedures and functions**: the database's Routines tab. Execute runs one and asks for its inputs.
- **Running an object by hand**: the SQL tab, for example
  `CALL txn_close_session(12, 1, @r); SELECT @r;` or `SELECT fn_minutes_late('08:00', '08:20');`

| Object | Kind | Table / where it runs |
|---|---|---|
| trg_attendance_before_insert | trigger | attendance, BEFORE INSERT |
| trg_attendance_before_update | trigger | attendance, BEFORE UPDATE |
| trg_student_after_update | trigger | student, AFTER UPDATE |
| trg_student_section_limit_insert / _update (+ procedure chk_student_section_limit) | trigger | student, BEFORE INSERT / BEFORE UPDATE (45-student section limit, extra rule) |
| txn_register_student, txn_record_time_in, txn_close_session | procedure (transaction) | Routines |
| sp_start_session, sp_process_rfid_tap, sp_attendance_report | procedure | Routines |
| fn_minutes_late, fn_is_late, fn_attendance_rate (+ fn_can_manage_session, fn_can_manage_schedule) | function | Routines |

MySQL triggers fire on one event each, so the section limit is one rule written as two triggers
(insert and update) that share the procedure `chk_student_section_limit`.

## Security notes
http://localhost/IM101_PRXSolid_RFID/ on its own answers 403 Forbidden. That's expected.
The `.htaccess` file serves only the website folders and hides the rest, including the database
password in `includes/config.php`. Quick check: open http://localhost/IM101_PRXSolid_RFID/includes/config.php.
You should get 404 Not Found. A blank page instead means Apache is ignoring `.htaccess`
(it needs `AllowOverride All`, which XAMPP already sets for htdocs).

XAMPP's MySQL `root` account has no password. That is fine on your own PC; on a shared or
networked PC make a MySQL user for the app with a password (phpMyAdmin > User accounts > Add user
account, with rights on `rfid_attendance_system` only) and put it in `includes/config.php`.

The kiosk won't accept taps until `KIOSK_SECRET` is set in `includes/config.php` (the file shows how
to make one) and a staff member has logged in on that browser and opened the kiosk page.
It then keeps working until midnight, even after they log out.

Staff logins are protected in four ways:
- **Login attempt limit**: 5 wrong passwords in a row lock that account for 15 minutes (written to the
  Activity Log). The Users page shows a "Locked" tag; an admin who opens the user and presses Save unlocks it.
- **Idle timeout**: staff are logged out after 30 minutes without activity (`IDLE_TIMEOUT_MINUTES` in
  `includes/config.php`; 0 = never). The kiosk is not affected.
- **CSRF token**: every change made through the API needs the page's secret token (header `X-CSRF-Token`,
  sent by `api.js`), so another website open in the same browser cannot act as the logged-in user.
- **Change my password**: the **Password** button next to Log out (needs the current password; at least 8 characters).

When it doesn't work:
- The login page says it cannot connect / "No such file or directory" / "Connection refused":
  MySQL is not running. Start it in the XAMPP Control Panel.
- "Unknown database 'rfid_attendance_system'": do Setup step 3 (import the database).
- "Access denied for user": the user or password in `includes/config.php` is wrong.
- Apache won't start, or stops a second later: something else is using port 80, usually IIS or
  another web server. Close it, or change `Listen 80` to `Listen 8080` in
  `C:\xampp\apache\conf\httpd.conf` and add `:8080` after `localhost` in the links above.
- MySQL won't start: something else is using port 3306 (another MySQL), or XAMPP's MySQL data
  was damaged by a power cut; the XAMPP Control Panel's MySQL "Logs" button shows which.

## Demo script (database objects)
| Object | Do this in the app |
|---|---|
| txn_register_student | Students > Register: new card = COMMIT; card A1B2C3D4 = ROLLBACK |
| sp_start_session | Sessions > Start (pick a class) |
| sp_process_rfid_tap, txn_record_time_in, trg_attendance_before_insert, fn_is_late | Kiosk: tap a card |
| trg_attendance_before_update | Kiosk: tap again after 1 min (time-out) or mark Absent in Attendance |
| txn_close_session | Sessions > Close = COMMIT; Close again = ROLLBACK |
| fn_minutes_late | Attendance screen "Min. late" column |
| sp_attendance_report, fn_attendance_rate | Reports |
| trg_student_after_update | Students > Edit card > Audit Log |

## Folders
- `database/` schema, 12 objects, seed; `build.sh` makes `IM101_PRXSolid_Database.sql` and `upgrade.sql`
- `includes/` DB connection, auth, JSON helpers
- `api/` JSON endpoints called by the pages
- `public/` login, admin and instructor pages; `kiosk/` RFID tap screen
- `hardware/` optional ESP32 + RC522 reader
- `scripts/` documentation and screenshot builders; `import_from_postgres.php` (one-time move of
  the data from the old PostgreSQL/Supabase database); `hcdc_catalog.py` (fetches the HCDC courses and
  subjects into `database/catalog/hcdc_catalog.json` and turns that into `database/migrations/002_hcdc_catalog.sql`)
- `submission/` files for Google Classroom
