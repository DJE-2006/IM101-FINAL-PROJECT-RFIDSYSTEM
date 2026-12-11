<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> latest 200 audit log rows
require_role('admin');
json_ok(db()->query("SELECT log_id, table_name, action, details, DATE_FORMAT(logged_at, '%Y-%m-%d %H:%i:%s') AS logged_at FROM audit_log ORDER BY log_id DESC LIMIT 200")->fetchAll());
