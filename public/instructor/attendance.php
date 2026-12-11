<?php
$title = 'Attendance'; $page = 'attendance'; $roles = 'admin,instructor';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Attendance</h1><p class="sub" id="subtitle">Choose a class session to see who tapped in.</p></div>
  <div class="no-print"><button type="button" id="refreshBtn">Refresh</button> <button type="button" onclick="window.print()">Print</button>
    <button type="button" id="cancelBtn" hidden title="No class today (holiday, suspension): nobody is marked absent">Cancel class</button>
    <button type="button" class="danger" id="closeBtn" hidden title="Done taking attendance: students who did not tap are marked Absent">Close attendance</button></div>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="toolbar no-print">
    <div class="field"><label for="session">Class session</label><select id="session" style="min-width:380px"></select></div>
    <div class="field"><label style="font-weight:normal;display:flex;gap:6px;align-items:center;padding-bottom:6px">
      <input type="checkbox" id="auto" style="width:auto" checked> Auto-refresh every 5 s</label></div>
  </div>
  <div class="stats">
    <div class="stat"><div class="label">Present</div><div class="value" id="cPresent">-</div></div>
    <div class="stat"><div class="label">Late</div><div class="value" id="cLate">-</div></div>
    <div class="stat"><div class="label">Absent</div><div class="value" id="cAbsent">-</div></div>
    <div class="stat"><div class="label">Excused</div><div class="value" id="cExcused">-</div></div>
    <div class="stat"><div class="label">Timed out</div><div class="value" id="cOut">-</div></div>
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th>Student ID</th><th>Name</th><th>Time in</th><th>Time out</th><th class="num">Minutes late</th><th>Status</th><th>Remarks</th><th class="no-print">Change status</th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="8">Select a session.</td></tr></tbody>
  </table></div>
</div>
<?php $script = 'attendance.js'; require __DIR__ . '/../partials/footer.php'; ?>
