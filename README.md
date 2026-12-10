# RFID Attendance Monitoring System (HCDC)
IM101 Final Project · PRX Solid · BSIT 2A

PHP 8 + PostgreSQL (Supabase) web app for RFID time-in/out with automatic Present/Late/Absent.
Students without a card scan the barcode on their school ID instead. Admins manage students, schedules
and users, hand subjects to instructors, and make sections (blocks such as BSIT 2A, at most 45 students,
alphabetical by surname) that can be enrolled in a subject at once; instructors add the subjects they handle, fill their class lists, start a class or an exam
day, and close attendance. There is a kiosk tap screen and an attendance report.
All 12 required database objects (3 transactions, 3 procedures, 3 triggers, 3 functions) run from the app.

## Setup (about 5 minutes)
1. Create a free project on https://supabase.com.
2. Supabase > SQL Editor > paste `database/IM101_PRXSolid_Database.sql` > Run.
3. Supabase > Connect > **Session pooler**: note host, port (5432), user (`postgres.<ref>`), password.
4. Copy `includes/config.sample.php` to `includes/config.php` and fill those in.
5. Double-click `start.bat` (or run `php -d extension=pdo_pgsql -S localhost:8000`).
6. Open http://localhost:8000/public/ - kiosk at http://localhost:8000/kiosk/

Have XAMPP? Skip steps 5 and 6 and use the next section instead.

Logins: `admin` / `admin123` (admin), `itinstructor` / `instructor123` (IT instructor, handles all 11 subjects).
Other instructors (`mreyes`, `jsantos`, ...) use `instructor123` too.
Demo cards: A1B2C3D4, B2C3D4E5, C3D4E5F6, D4E5F6A7 (type the UID + Enter on the kiosk).

## Running it on XAMPP
XAMPP's own PHP (8.2) runs the app, so there's nothing else to install. You only need Apache.
Leave MySQL off: the data lives in Supabase, not on your PC.

1. Put the project folder in `C:\xampp\htdocs\`, so you have `C:\xampp\htdocs\IM101_PRXSolid_RFID\`.
   The folder name is part of the address, so if you rename it, change the links below to match.
2. Turn on PostgreSQL in PHP. Open `C:\xampp\php\php.ini` in Notepad, find these two lines
   and delete the `;` in front of each, then save:
   ```
   ;extension=pdo_pgsql
   ;extension=pgsql
   ```
3. If you haven't yet, do Setup steps 1 to 4 above (the Supabase database and `includes/config.php`).
4. Open the XAMPP Control Panel and press Start next to Apache. If it was already running,
   press Stop and then Start, or it won't see the php.ini change.
5. Go to http://localhost/IM101_PRXSolid_RFID/public/ and log in.
   The kiosk is at http://localhost/IM101_PRXSolid_RFID/kiosk/

http://localhost/IM101_PRXSolid_RFID/ on its own answers 403 Forbidden. That's expected.
The `.htaccess` file serves only the website folders and hides the rest, including the database
password in `includes/config.php`. Quick check: open http://localhost/IM101_PRXSolid_RFID/includes/config.php.
You should get 404 Not Found. A blank page instead means Apache is ignoring `.htaccess`
(it needs `AllowOverride All`, which XAMPP already sets for htdocs).

The kiosk won't accept taps until `KIOSK_SECRET` is set in `includes/config.php` (the file shows how
to make one) and a staff member has logged in on that browser and opened the kiosk page.
It then keeps working until midnight, even after they log out.

When it doesn't work:
- The login page says "could not find driver": step 2 didn't stick. Check both php.ini lines
  have no `;`, then restart Apache.
- Apache won't start, or stops a second later: something else is using port 80, usually IIS or
  another web server. Close it, or change `Listen 80` to `Listen 8080` in
  `C:\xampp\apache\conf\httpd.conf` and add `:8080` after `localhost` in the links above.
- The login error mentions the host name or a timeout: recheck `includes/config.php`.
  Use the Session pooler details from Supabase (port 5432), not the direct connection.

Tests run against the XAMPP copy too. With Apache running, from the project folder in Command Prompt:
```
set BASE_URL=http://localhost/IM101_PRXSolid_RFID
C:\xampp\php\php.exe tests\subjects_exams_test.php
```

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
- `database/` schema, 12 objects, seed; `build.sh` makes `IM101_PRXSolid_Database.sql`
- `includes/` DB connection, auth, JSON helpers
- `api/` JSON endpoints called by the pages
- `public/` login, admin and instructor pages; `kiosk/` RFID tap screen
- `hardware/` optional ESP32 + RC522 reader
- `scripts/` documentation and screenshot builders
- `submission/` files for Google Classroom
