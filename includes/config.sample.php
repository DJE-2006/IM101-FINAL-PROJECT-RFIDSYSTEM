<?php
// Copy this file to config.php. The values below are XAMPP's MySQL (MariaDB) defaults:
// user root with no password on 127.0.0.1:3306. Create the database first by importing
// database/IM101_PRXSolid_Database.sql in phpMyAdmin (http://localhost/phpmyadmin).
// With your own MariaDB user (recommended), put its name and password here.
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'rfid_attendance_system');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
// Kiosk security (see includes/kiosk.php). Make your own random values, e.g.
//   php -r "echo bin2hex(random_bytes(32));"   (KIOSK_SECRET, 64 characters)
//   php -r "echo bin2hex(random_bytes(16));"   (KIOSK_DEVICE_KEY, 32 characters)
// Until KIOSK_SECRET is set, the kiosk cannot be activated and taps are refused.
define('KIOSK_SECRET', getenv('KIOSK_SECRET') ?: '');
define('KIOSK_DEVICE_KEY', getenv('KIOSK_DEVICE_KEY') ?: '');   // the ESP32 sketch sends this
// Kiosk accepts the ID card barcode (student ID) as well as RFID card taps.
// false = RFID cards only. Barcode check-ins are marked "ID scan" on the attendance page.
define('KIOSK_BARCODE_CHECKIN', filter_var(getenv('KIOSK_BARCODE_CHECKIN') ?: 'true', FILTER_VALIDATE_BOOLEAN));
// Kiosk lets a student type their school ID number (for a lost card or an unreadable barcode).
// Anyone who knows a classmate's ID number can type it, so these check-ins are marked
// "Typed ID" on the attendance page. false = hide the "Type your school ID" button.
define('KIOSK_MANUAL_ID', filter_var(getenv('KIOSK_MANUAL_ID') ?: 'true', FILTER_VALIDATE_BOOLEAN));
// One-click demo accounts on the login page (they use the seed passwords).
// Turn off (false) before real use: anyone who opens the page could log in as admin.
define('DEMO_LOGIN', filter_var(getenv('DEMO_LOGIN') ?: 'true', FILTER_VALIDATE_BOOLEAN));
// Staff are logged out after this many minutes without activity (0 = never).
define('IDLE_TIMEOUT_MINUTES', (int)(getenv('IDLE_TIMEOUT_MINUTES') ?: 30));
date_default_timezone_set('Asia/Manila');
