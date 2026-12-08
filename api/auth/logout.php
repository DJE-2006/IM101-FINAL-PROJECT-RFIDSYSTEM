<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// POST -> ends the session
$_SESSION = [];
session_destroy();
json_ok(null, 'Logged out');
