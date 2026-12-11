<?php
// GET -> {app, dir}: lets run.bat check that the web server on a port is THIS copy of the app
// (not another copy or another program). dir is a hash of the app folder, not the path itself.
// No login and no database: it must answer even before the database exists.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['app' => 'rfid-attendance', 'dir' => sha1(strtolower((string)realpath(__DIR__ . '/..')))]);
