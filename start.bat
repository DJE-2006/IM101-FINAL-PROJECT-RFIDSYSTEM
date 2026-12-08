@echo off
REM Starts the RFID Attendance system on http://localhost:8000
REM Needs PHP 8 on PATH. pdo_pgsql is loaded here so php.ini does not need editing.
cd /d "%~dp0"
if not exist includes\config.php (
  echo includes\config.php not found. Copy includes\config.sample.php to includes\config.php and add your Supabase details.
  pause
  exit /b 1
)
start "" http://localhost:8000/public/
php -d extension=pdo_pgsql -d extension=pgsql -S localhost:8000
