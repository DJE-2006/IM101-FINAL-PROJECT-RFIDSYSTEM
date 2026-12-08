<?php
$title = 'Dashboard'; $page = 'dashboard'; $roles = 'instructor';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Dashboard</h1><p class="sub" id="greet">Your classes and sessions.</p></div>
  <a class="btn primary" href="sessions.php">Start a class session</a>
</div>
<div class="stats">
  <div class="stat"><div class="label">Schedules</div><div class="value" id="stSchedules">-</div></div>
  <div class="stat"><div class="label">My open sessions</div><div class="value" id="stOpen">-</div></div>
  <div class="stat"><div class="label">My sessions today</div><div class="value" id="stToday">-</div></div>
  <div class="stat"><div class="label">My sessions total</div><div class="value" id="stTotal">-</div></div>
</div>
<div class="panel">
  <h2>Open class sessions</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>Subject</th><th>Date</th><th>Room</th><th>Instructor</th><th>Status</th><th></th></tr></thead>
    <tbody id="openBody"><tr><td class="empty" colspan="6">Loading...</td></tr></tbody>
  </table></div>
</div>
<?php $script = 'dashboard.js'; require __DIR__ . '/../partials/footer.php'; ?>
