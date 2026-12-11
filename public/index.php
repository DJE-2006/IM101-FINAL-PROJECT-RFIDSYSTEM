<?php
/* Login page. Redirects to admin/ or instructor/ dashboard by role.
   DEMO_LOGIN (includes/config.php) adds one-click demo accounts for presenting the
   system. They use the seed passwords; when it is off nothing below is sent at all. */
require_once __DIR__ . '/../includes/db.php';   // loads includes/config.php (no connection made)
$demo = defined('DEMO_LOGIN') && DEMO_LOGIN === true;
$demoAccounts = [
    ['Admin',      'admin',  'admin123',      'Students, schedules, users, reports, audit log'],
    ['IT Instructor', 'itinstructor', 'instructor123', 'Handles all 11 subjects: sessions, exams, attendance'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in | HCDC RFID Attendance</title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: 0 ?>">
</head>
<body>
<div class="login-page">
  <div class="login-box">
    <div class="head">
      <strong>RFID Attendance Monitoring System</strong>
      <span>Holy Cross of Davao College</span>
    </div>
    <form id="loginForm" novalidate>
      <div id="loginMsg" class="msg" role="alert"></div>
      <div class="field">
        <label for="username">Username</label>
        <input id="username" name="username" autocomplete="username" required maxlength="50" autofocus>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="100">
      </div>
      <button type="submit" class="primary" id="loginBtn" style="width:100%">Log in</button>
    </form>
<?php if ($demo): ?>
    <div class="demo-login" aria-labelledby="demoTitle">
      <div class="demo-title" id="demoTitle">Demo accounts</div>
<?php foreach ($demoAccounts as [$label, $user, $pass, $what]): ?>
      <button type="button" class="demo-btn" data-user="<?= htmlspecialchars($user) ?>" data-pass="<?= htmlspecialchars($pass) ?>">
        <span class="demo-role">Log in as <?= htmlspecialchars($label) ?></span>
        <span class="demo-cred mono"><?= htmlspecialchars($user) ?> / <?= htmlspecialchars($pass) ?></span>
        <span class="demo-what"><?= htmlspecialchars($what) ?></span>
      </button>
<?php endforeach; ?>
    </div>
<?php endif; ?>
    <div class="foot">For administrators and instructors. Students tap their RFID card at the <a href="../kiosk/index.php">kiosk</a>.</div>
  </div>
</div>
<script src="assets/js/api.js"></script>
<script src="assets/js/login.js"></script>
</body>
</html>
