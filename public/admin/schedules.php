<?php
$title = 'Schedules'; $page = 'schedules'; $roles = 'admin';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Schedules</h1><p class="sub">Subjects, meeting day, time and room. Late is counted from the start time.</p></div>
  <button type="button" class="primary" id="addBtn">Add schedule</button>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="toolbar">
    <div class="field"><label for="fDay">Day</label>
      <select id="fDay"><option value="">All days</option><option>Monday</option><option>Tuesday</option><option>Wednesday</option><option>Thursday</option><option>Friday</option><option>Saturday</option></select>
    </div>
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th>Subject</th><th>Day</th><th>Time</th><th>Room</th><th class="num">Enrolled</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="7">Loading...</td></tr></tbody>
  </table></div>
</div>

<dialog id="dlg" aria-labelledby="dlgTitle">
  <form id="form" novalidate>
    <div class="dlg-head" id="dlgTitle">Add schedule</div>
    <div class="dlg-body">
      <div id="formMsg" class="msg" role="alert"></div>
      <div class="field"><label for="subject_name">Subject</label><input id="subject_name" name="subject_name" required maxlength="100" placeholder="e.g. IM101 - Information Management"></div>
      <div class="row">
        <div class="field"><label for="day">Day</label>
          <select id="day" name="day" required><option>Monday</option><option>Tuesday</option><option>Wednesday</option><option>Thursday</option><option>Friday</option><option>Saturday</option></select>
        </div>
        <div class="field"><label for="room">Room</label><input id="room" name="room" maxlength="50" placeholder="e.g. CL-3"></div>
      </div>
      <div class="row">
        <div class="field"><label for="start_time">Start time</label><input id="start_time" name="start_time" type="time" required></div>
        <div class="field"><label for="end_time">End time</label><input id="end_time" name="end_time" type="time" required></div>
      </div>
    </div>
    <div class="dlg-foot"><button type="button" data-close>Cancel</button><button type="submit" class="primary">Save</button></div>
  </form>
</dialog>

<dialog id="enrollDlg" aria-labelledby="enrollTitle">
  <form id="enrollForm">
    <div class="dlg-head" id="enrollTitle">Enrolled students</div>
    <div class="dlg-body">
      <div id="enrollMsg" class="msg" role="alert"></div>
      <div class="field"><input id="enrollQ" type="search" placeholder="Filter students" aria-label="Filter students"></div>
      <div class="checklist" id="enrollList" style="max-height:320px"></div>
      <div class="hint" style="color:#666;font-size:12px;margin-top:6px"><span id="enrollCount"></span> Checked students are enrolled in this schedule.</div>
    </div>
    <div class="dlg-foot"><button type="button" data-close>Cancel</button><button type="submit" class="primary">Save enrollment</button></div>
  </form>
</dialog>
<?php $script = 'schedules.js'; require __DIR__ . '/../partials/footer.php'; ?>
