<?php
/* RFID tap station. A USB RFID reader acts as a keyboard: it types the card UID and presses Enter.
   A USB barcode scanner does the same with the student ID printed on the school ID card, so the
   student first presses "Scan school ID" to say which one is coming (the two can look alike).
   "Type your school ID" lets a student key in the ID number by hand. */
require_once __DIR__ . '/../includes/db.php';      // loads includes/config.php (no connection made)
require_once __DIR__ . '/../includes/kiosk.php';
$barcode = kiosk_barcode_enabled();
$manual  = kiosk_manual_enabled();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kiosk | HCDC RFID Attendance</title>
<link rel="stylesheet" href="../public/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../public/assets/css/style.css') ?: 0 ?>">
<link rel="stylesheet" href="../public/assets/css/kiosk.css">
</head>
<body class="kiosk" data-barcode="<?= $barcode ? '1' : '0' ?>">
<div class="kiosk-wrap">
  <div class="kiosk-head">
    <div class="kiosk-brand">
      <a href="../public/index.php" id="kioskBack" class="kiosk-back" aria-label="Back to staff pages">&larr; Back</a>
      <div><div class="title">RFID Attendance</div><div style="font-size:12px;color:#c8d3e2">Holy Cross of Davao College</div></div>
    </div>
    <div><div class="clock" id="clock">--:--:--</div><div class="date" id="date"></div></div>
  </div>
  <div class="tap-box">
    <div class="field" style="max-width:420px;margin:0 auto 14px;text-align:left">
      <label for="kioskSession">Classroom session</label>
      <select id="kioskSession"><option value="">Auto (student's own class)</option></select>
    </div>
    <div id="kioskStatus" class="kiosk-status locked" role="status">Checking kiosk activation...</div>
    <div class="prompt" id="prompt">Tap your RFID card</div>
    <form id="tapForm" autocomplete="off">
      <label for="uid" id="uidLabel" class="visually-hidden" style="position:absolute;left:-9999px">RFID card UID</label>
      <input id="uid" name="uid" maxlength="50" autofocus placeholder="Waiting for card...">
    </form>
<?php if ($barcode || $manual): ?>
    <div class="mode-switch">
<?php if ($barcode): ?>
      <button type="button" id="modeBtn" data-mode="BARCODE" aria-pressed="false">No card? Scan your school ID</button>
<?php endif; ?>
<?php if ($manual): ?>
      <button type="button" id="manualBtn" data-mode="MANUAL" aria-pressed="false">Type your school ID</button>
<?php endif; ?>
    </div>
<?php endif; ?>
    <div class="hint" id="tapHint">First tap records time in. The next tap records time out. If no reader is attached, type the UID and press Enter.</div>
    <div class="result idle" id="result" aria-live="assertive">Ready</div>
  </div>
  <div class="kiosk-grid">
    <div class="panel">
      <h2>Open class sessions</h2>
      <div class="table-wrap"><table>
        <thead><tr><th>Subject</th><th>Room</th><th>Instructor</th></tr></thead>
        <tbody id="openBody"><tr><td class="empty" colspan="3">Loading...</td></tr></tbody>
      </table></div>
    </div>
    <div class="panel">
      <h2>Recent check-ins</h2>
      <div class="table-wrap"><table>
        <thead><tr><th>Time</th><th>Student</th><th>Result</th></tr></thead>
        <tbody id="recentBody"><tr><td class="empty" colspan="3">No taps yet.</td></tr></tbody>
      </table></div>
    </div>
  </div>
  <p style="text-align:center;font-size:12px"><a href="../public/index.php" id="staffLink">Staff log in</a></p>
</div>
<script src="../public/assets/js/api.js"></script>
<script src="kiosk.js"></script>
</body>
</html>
