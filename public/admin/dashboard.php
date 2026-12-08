<?php
$title = 'Dashboard'; $page = 'dashboard'; $roles = 'admin';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Dashboard</h1><p class="sub" id="greet">Overview of students, schedules and today's classes.</p></div>
</div>
<div class="stats">
  <div class="stat"><div class="label">Students</div><div class="value" id="stStudents">-</div></div>
  <div class="stat"><div class="label">Schedules</div><div class="value" id="stSchedules">-</div></div>
  <div class="stat"><div class="label">Open sessions</div><div class="value" id="stOpen">-</div></div>
  <div class="stat"><div class="label">Sessions today</div><div class="value" id="stToday">-</div></div>
</div>
<div class="panel">
  <h2>Open class sessions</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>Subject</th><th>Date</th><th>Room</th><th>Instructor</th><th>Status</th><th></th></tr></thead>
    <tbody id="openBody"><tr><td class="empty" colspan="6">Loading...</td></tr></tbody>
  </table></div>
</div>
<div class="panel" id="auditPanel">
  <h2>Recent activity</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>When</th><th>Table</th><th>Action</th><th>Details</th></tr></thead>
    <tbody id="auditBody"><tr><td class="empty" colspan="4">Loading...</td></tr></tbody>
  </table></div>
</div>
<?php $script = 'dashboard.js'; require __DIR__ . '/../partials/footer.php'; ?>
