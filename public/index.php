<?php /* Login page. Redirects to admin/ or instructor/ dashboard by role. */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in | HCDC RFID Attendance</title>
<link rel="stylesheet" href="assets/css/style.css">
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
    <div class="foot">For administrators and instructors. Students tap their RFID card at the <a href="../kiosk/index.php">kiosk</a>.</div>
  </div>
</div>
<script src="assets/js/api.js"></script>
<script src="assets/js/login.js"></script>
</body>
</html>
