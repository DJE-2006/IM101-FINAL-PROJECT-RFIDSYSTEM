<?php
require_once __DIR__ . '/../../includes/response.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
// GET -> logged-in user, with the CSRF token that api.js sends back on every POST
json_ok(require_role() + ['csrf' => csrf_token()]);
