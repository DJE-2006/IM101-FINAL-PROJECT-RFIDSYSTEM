@echo off
setlocal EnableExtensions DisableDelayedExpansion
REM ============================================================================
REM  RFID Attendance Monitoring System - the only file you need. Double-click it.
REM
REM  App not running  ->  starts everything and opens the app:
REM     settings (includes\config.php + kiosk secret), MySQL, the database
REM     (created if missing; backed up to backups\ and upgraded if older; never reset),
REM     the web server (Apache when this folder is in C:\xampp\htdocs, otherwise PHP's
REM     built-in server on the first free port from 8000 to 8010), then the browser.
REM  App running      ->  a menu: open it, stop it, or put a shortcut on the desktop.
REM
REM  From a command prompt:  run.bat start | stop | shortcut | open
REM  XAMPP somewhere else than C:\xampp?  set XAMPP=D:\xampp   before running.
REM  MySQL root has a password?           set MYSQL_ROOT_PASS=...  before running.
REM  No browser tab wanted?               set RUN_NO_BROWSER=1  before running.
REM ============================================================================

cd /d "%~dp0"
set "APPDIR=%~dp0"
set "APPDIR=%APPDIR:~0,-1%"
set "SELF=%~f0"
for %%I in ("%APPDIR%") do set "APPNAME=%%~nxI"
if not defined XAMPP set "XAMPP=C:\xampp"
set "DB=rfid_attendance_system"
set "MYSQL=%XAMPP%\mysql\bin\mysql.exe"
set "MYSQLADMIN=%XAMPP%\mysql\bin\mysqladmin.exe"
set "MYSQLDUMP=%XAMPP%\mysql\bin\mysqldump.exe"
set "PHP=%XAMPP%\php\php.exe"
set "LAUNCHER=%APPDIR%\scripts\launcher.php"
set "ROOTPW="
if defined MYSQL_ROOT_PASS set "ROOTPW=-p%MYSQL_ROOT_PASS%"

REM Colours (Windows 10 and later); plain text elsewhere.
for /f "delims=#" %%E in ('"prompt #$E# & for %%A in (1) do rem"') do set "ESC=%%E"
set "OK=%ESC%[92m[ok]%ESC%[0m"
set "NEW=%ESC%[96m[+] %ESC%[0m"
set "WAIT=%ESC%[93m[..]%ESC%[0m"
set "BAD=%ESC%[91m[X] %ESC%[0m"
set "WARN=%ESC%[93m[!] %ESC%[0m"
set "SKIP=%ESC%[90m[--]%ESC%[0m"

echo.
echo  %ESC%[1mRFID Attendance Monitoring System%ESC%[0m  -  Holy Cross of Davao College
echo  ==============================================================
echo.

if not exist "%MYSQL%" goto noxampp
if not exist "%PHP%" goto nophp

if "%~1"=="" goto auto
if /i "%~1"=="start" goto start
if /i "%~1"=="stop" goto stop
if /i "%~1"=="shortcut" goto shortcut
if /i "%~1"=="open" goto open_running
echo  Usage:  run.bat [start ^| stop ^| shortcut ^| open]
echo          (no word: start the app, or show the menu if it is already running)
exit /b 2

REM ============================================================================
REM  Double-click: start, or the menu when the app is already running
REM ============================================================================
:auto
call :find_running
if not defined URL goto start
title RFID Attendance System - running at %URL%
echo  %OK% The app is already running at %URL%/public/
echo.
:menu
echo    1  Open the app in the browser
echo    2  Stop the app (Apache and MySQL stop for every XAMPP site)
echo    3  Put a shortcut on the desktop
echo    4  Close this window
echo.
"%SystemRoot%\System32\choice.exe" /c 1234 /n /m "  Type 1, 2, 3 or 4: "
if errorlevel 4 exit /b 0
if errorlevel 3 goto shortcut
if errorlevel 2 goto stop
if not defined RUN_NO_BROWSER start "" "%URL%/public/"
echo  %OK% Opened %URL%/public/
exit /b 0

:open_running
call :find_running
if not defined URL goto start
if not defined RUN_NO_BROWSER start "" "%URL%/public/"
echo  %OK% Opened %URL%/public/
exit /b 0

REM Sets URL when the web server answers as THIS copy of the app (api/health.php)
REM and MySQL is up. A leftover .runport alone never counts as running.
:find_running
set "URL="
"%MYSQLADMIN%" -u root %ROOTPW% ping >nul 2>&1
if errorlevel 1 exit /b 0
if /i not "%APPDIR%"=="%XAMPP%\htdocs\%APPNAME%" goto find_running_php
"%PHP%" "%LAUNCHER%" health "http://localhost/%APPNAME%"
if not errorlevel 1 set "URL=http://localhost/%APPNAME%"
if defined URL exit /b 0
:find_running_php
if not exist ".runport" exit /b 0
set "RPORT="
set /p RPORT=<".runport"
if not defined RPORT exit /b 0
"%PHP%" "%LAUNCHER%" health "http://localhost:%RPORT%"
if not errorlevel 1 set "URL=http://localhost:%RPORT%"
exit /b 0

REM ============================================================================
REM  START
REM ============================================================================
:start
title RFID Attendance System - starting

REM ---- 1. Settings (config.php + kiosk secret) ----------------------------------
"%PHP%" "%LAUNCHER%" config
if errorlevel 1 goto start_fail

REM ---- 2. MySQL ------------------------------------------------------------------
"%MYSQLADMIN%" -u root %ROOTPW% ping >nul 2>&1
if not errorlevel 1 goto start_mysqlup
echo  %WAIT% Starting MySQL ...
start "MySQL - keep this window open" /min "%XAMPP%\mysql\bin\mysqld.exe" --defaults-file="%XAMPP%\mysql\bin\my.ini" --standalone
set /a TRIES=0
:start_waitmysql
ping -n 2 127.0.0.1 >nul
"%MYSQLADMIN%" -u root %ROOTPW% ping >nul 2>&1
if not errorlevel 1 goto start_mysqlup
set /a TRIES+=1
if %TRIES% lss 30 goto start_waitmysql
echo  %BAD% MySQL did not start within 30 seconds.
echo       Port 3306 may be used by another MySQL, or XAMPP's MySQL data needs repair.
echo       Open the XAMPP Control Panel, press Start next to MySQL and read its Logs.
goto start_fail
:start_mysqlup
"%MYSQL%" -u root %ROOTPW% -e "SELECT 1" >nul 2>&1
if not errorlevel 1 goto start_mysqlok
echo  %BAD% MySQL is running but refused the login as root.
echo       If root has a password, run:  set MYSQL_ROOT_PASS=yourpassword   then run.bat again.
goto start_fail
:start_mysqlok
echo  %OK% MySQL is running.

REM ---- 3. Database ---------------------------------------------------------------
"%PHP%" "%LAUNCHER%" dbstate
if errorlevel 64 goto start_fail
if errorlevel 11 goto start_dbupgrade
if errorlevel 10 goto start_dbcreate
if errorlevel 1 goto start_fail
echo  %OK% Database %DB% is up to date.
goto start_dbready

:start_dbcreate
echo  %WAIT% Database %DB% not found: creating it with the sample data ...
"%MYSQL%" -u root %ROOTPW% < "database\IM101_PRXSolid_Database.sql"
if errorlevel 1 goto start_importfailed
echo  %NEW% Database %DB% created.
goto start_dbready
:start_importfailed
echo  %BAD% Creating the database failed (see the message above).
goto start_fail

:start_dbupgrade
echo  %WAIT% Database %DB% is an older version: backing it up, then upgrading (your data is kept) ...
set "STAMP="
for /f %%S in ('powershell -NoProfile -Command "Get-Date -Format yyyy-MM-dd_HHmmss"') do set "STAMP=%%S"
if not defined STAMP set "STAMP=%RANDOM%%RANDOM%"
if not exist backups mkdir backups
set "BACKUP=backups\%DB%_before_upgrade_%STAMP%.sql"
"%MYSQLDUMP%" -u root %ROOTPW% --routines --triggers --single-transaction --databases %DB% > "%BACKUP%"
if errorlevel 1 goto start_backupfailed
REM a dump of this database is never this small: an almost empty file means the backup failed
for %%F in ("%BACKUP%") do if %%~zF LSS 2000 goto start_backupfailed
echo  %NEW% Backup saved: %BACKUP%
"%MYSQL%" -u root %ROOTPW% %DB% < "database\upgrade.sql"
if errorlevel 1 goto start_upgradefailed
"%PHP%" "%LAUNCHER%" dbstate >nul
if errorlevel 1 goto start_upgradefailed
echo  %NEW% Database upgraded.
goto start_dbready
:start_backupfailed
echo  %BAD% The backup failed, so the upgrade was NOT run. Nothing was changed.
goto start_fail
:start_upgradefailed
echo  %BAD% The upgrade failed (see the message above). Your data is safe in %BACKUP%.
echo       To put it back:  "%MYSQL%" -u root ^< "%BACKUP%"
goto start_fail
:start_dbready

REM ---- 4. Web server -------------------------------------------------------------
if /i not "%APPDIR%"=="%XAMPP%\htdocs\%APPNAME%" goto start_phpserver
set "URL=http://localhost/%APPNAME%"
"%PHP%" "%LAUNCHER%" health "%URL%"
if not errorlevel 1 goto start_apacheup
tasklist /fi "imagename eq httpd.exe" 2>nul | findstr /i /c:"httpd.exe" >nul
if not errorlevel 1 goto start_waitapachestart
echo  %WAIT% Starting Apache ...
start "Apache - keep this window open" /min /d "%XAMPP%\apache" "%XAMPP%\apache\bin\httpd.exe"
:start_waitapachestart
set /a TRIES=0
:start_waitapache
ping -n 2 127.0.0.1 >nul
"%PHP%" "%LAUNCHER%" health "%URL%"
if not errorlevel 1 goto start_apacheup
set /a TRIES+=1
if %TRIES% lss 10 goto start_waitapache
echo  %WARN% Apache is not answering on port 80 (another program, such as IIS or Skype, may be using it).
goto start_phpserver
:start_apacheup
echo  %OK% Apache is serving the app.
goto start_open

:start_phpserver
REM First port from 8000 to 8010 that already runs THIS app, or is free.
set /a PORT=8000
:start_tryport
set "URL=http://localhost:%PORT%"
"%PHP%" "%LAUNCHER%" health "%URL%"
if not errorlevel 1 goto start_phpup
if errorlevel 2 goto start_startphp
echo  %WARN% Port %PORT% is used by something else (another copy of the app?). Trying the next port ...
set /a PORT+=1
if %PORT% leq 8010 goto start_tryport
echo  %BAD% Ports 8000 to 8010 are all in use. Close the other web servers and run.bat again.
goto start_fail
:start_startphp
echo  %WAIT% Starting PHP's web server on port %PORT% ...
start "RFID web server port %PORT% - keep this window open" /min /d "%APPDIR%" "%PHP%" -S localhost:%PORT%
set /a TRIES=0
:start_waitphp
ping -n 2 127.0.0.1 >nul
"%PHP%" "%LAUNCHER%" health "%URL%"
if not errorlevel 1 goto start_phpup
set /a TRIES+=1
if %TRIES% lss 10 goto start_waitphp
echo  %BAD% The web server on port %PORT% did not start.
goto start_fail
:start_phpup
echo  %OK% PHP web server is serving the app on port %PORT%.
REM remembered for "Stop"
> "%APPDIR%\.runport" echo %PORT%

REM ---- 5. Open the app -----------------------------------------------------------
:start_open
if not defined RUN_NO_BROWSER start "" "%URL%/public/"
title RFID Attendance System - running at %URL%
echo.
echo  ==============================================================
echo   %ESC%[1mReady.%ESC%[0m  The app is open in your browser.
echo.
echo     App      %URL%/public/
echo     Kiosk    %URL%/kiosk/
echo.
echo     Admin       admin / admin123
echo     Instructor  itinstructor / instructor123
echo.
echo   MySQL and the web server run in their own minimized windows.
echo   Leave them open while you use the app. To stop it, double-click
echo   run.bat again and choose 2.
echo  ==============================================================
echo.
echo  You can close this window now.
pause >nul
exit /b 0

:start_fail
echo.
echo  Not started. Fix the problem above and run run.bat again.
title RFID Attendance System - not started
pause
exit /b 1

REM ============================================================================
REM  STOP: the web server, then MySQL with a clean shutdown (never killed)
REM ============================================================================
:stop
title RFID Attendance System - stopping
echo.
echo  Stopping the RFID Attendance System ...
echo.
tasklist /fi "imagename eq httpd.exe" 2>nul | findstr /i /c:"httpd.exe" >nul
if errorlevel 1 goto stop_noapache
taskkill /f /im httpd.exe >nul 2>&1
if exist "%XAMPP%\apache\logs\httpd.pid" del "%XAMPP%\apache\logs\httpd.pid"
echo  %OK% Apache stopped.
goto stop_apachedone
:stop_noapache
echo  %SKIP% Apache was not running.
:stop_apachedone

REM PHP's built-in server: only the php.exe listening on the port run.bat used.
set "PORT=8000"
if exist ".runport" set /p PORT=<".runport"
set "PHPPID="
for /f "tokens=5" %%P in ('netstat -ano ^| findstr /r /c:"127\.0\.0\.1:%PORT% .*LISTENING" /c:"\[::1\]:%PORT% .*LISTENING"') do (
  tasklist /fi "pid eq %%P" 2>nul | findstr /i /c:"php.exe" >nul && set "PHPPID=%%P"
)
if not defined PHPPID goto stop_nophp
taskkill /f /pid %PHPPID% >nul 2>&1
echo  %OK% PHP web server on port %PORT% stopped.
goto stop_phpdone
:stop_nophp
echo  %SKIP% No PHP web server on port %PORT%.
:stop_phpdone
if exist ".runport" del ".runport"

"%MYSQLADMIN%" -u root %ROOTPW% ping >nul 2>&1
if errorlevel 1 goto stop_nomysql
"%MYSQLADMIN%" -u root %ROOTPW% shutdown
if errorlevel 1 goto stop_mysqlfail
echo  %OK% MySQL stopped cleanly.
goto stop_end
:stop_mysqlfail
echo  %BAD% MySQL did not stop. Stop it in the XAMPP Control Panel (never end it in Task Manager).
goto stop_end
:stop_nomysql
echo  %SKIP% MySQL was not running.
:stop_end
title RFID Attendance System - stopped
echo.
echo  Done. Press any key to close this window.
pause >nul
exit /b 0

REM ============================================================================
REM  SHORTCUT: "RFID Attendance" on the desktop, pointing at this file
REM ============================================================================
:shortcut
set "ICON=%SystemRoot%\System32\shell32.dll,22"
powershell -NoProfile -Command "$d=[Environment]::GetFolderPath('Desktop'); $s=(New-Object -ComObject WScript.Shell).CreateShortcut((Join-Path $d 'RFID Attendance.lnk')); $s.TargetPath=$env:SELF; $s.WorkingDirectory=$env:APPDIR; $s.IconLocation=$env:ICON; $s.Description='Start the RFID Attendance System'; $s.Save()"
if errorlevel 1 goto shortcut_fail
echo  %NEW% Made "RFID Attendance" on your desktop. Double-click it to start the app.
goto shortcut_end
:shortcut_fail
echo  %BAD% Could not make the shortcut.
:shortcut_end
echo.
pause
exit /b 0

REM ============================================================================
:noxampp
echo  %BAD% XAMPP was not found in %XAMPP%.
echo       Install XAMPP (https://www.apachefriends.org), or if it is elsewhere run:
echo         set XAMPP=D:\path\to\xampp
echo       and then run.bat again from the same window.
goto start_fail
:nophp
echo  %BAD% %PHP% was not found. Is XAMPP installed completely?
goto start_fail
