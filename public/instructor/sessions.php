<?php
$title = 'Class Sessions'; $page = 'sessions'; $roles = 'admin,instructor';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Class Sessions</h1><p class="sub">Start a session so students can tap in at the kiosk. Closing a session marks everyone who did not tap as Absent.</p></div>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel no-print">
  <h2>Start a session for today</h2>
  <form id="startForm" class="toolbar" novalidate>
    <div class="field"><label for="schedule_id">Schedule</label><select id="schedule_id" required style="min-width:340px"></select></div>
    <div class="field"><label style="font-weight:normal;display:flex;gap:6px;align-items:center;padding-bottom:6px">
      <input type="checkbox" id="showAll" style="width:auto"> Show all days</label></div>
    <button type="submit" class="primary" id="startBtn">Start session</button>
  </form>
  <div class="hint" style="color:#666;font-size:12px">Calls sp_start_session. Only one session per schedule per day.</div>
</div>
<div class="panel">
  <div class="toolbar">
    <div class="field"><label for="fStatus">Status</label>
      <select id="fStatus"><option value="">All</option><option value="open">Open</option><option value="closed">Closed</option></select></div>
    <div class="field"><label for="fDate">Date</label><input id="fDate" type="date"></div>
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th>Date</th><th>Subject</th><th>Time</th><th>Room</th><th>Instructor</th><th>Status</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="8">Loading...</td></tr></tbody>
  </table></div>
</div>
<?php $script = 'sessions.js'; require __DIR__ . '/../partials/footer.php'; ?>
