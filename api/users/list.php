<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> users (never returns password hashes)
require_role('admin');
json_ok(db()->query('SELECT user_id, username, role, instructor_name FROM app_user ORDER BY role, instructor_name')->fetchAll());
