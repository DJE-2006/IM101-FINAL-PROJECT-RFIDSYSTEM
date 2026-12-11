<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> users (never returns password hashes)
require_role('admin');
// locked_until: set while the account is locked after 5 wrong passwords (NULL otherwise)
json_ok(db()->query('SELECT user_id, username, role, instructor_name,
        IF(locked_until > NOW(), locked_until, NULL) AS locked_until
    FROM app_user ORDER BY role, instructor_name')->fetchAll());
