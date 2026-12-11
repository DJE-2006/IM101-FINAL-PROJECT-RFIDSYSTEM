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
    <div class="field"><label for="schedule_id">Subject you are teaching</label><select id="schedule_id" required style="min-width:340px" aria-describedby="subjectHint"></select></div>
    <div class="field"><label style="font-weight:normal;display:flex;gap:6px;align-items:center;padding-bottom:6px">
      <input type="checkbox" id="showAll" style="width:auto"> Show all days</label></div>
    <div class="field"><label style="font-weight:normal;display:flex;gap:6px;align-items:center;padding-bottom:6px">
      <input type="checkbox" id="isExam" style="width:auto"> Exam day</label></div>
    <button type="submit" class="primary" id="startBtn">Start session</button>
    <div class="hint" id="subjectHint" style="flex-basis:100%;color:#666;font-size:12px"></div>
    <div class="exam-fields" id="examFields" style="flex-basis:100%" hidden>
      <div class="field"><label for="exam_label">Exam</label>
        <input id="exam_label" list="examNames" maxlength="50" placeholder="e.g. Midterm exam" style="min-width:200px">
        <datalist id="examNames"><option>Prelim exam</option><option>Midterm exam</option><option>Semi-final exam</option><option>Final exam</option><option>Long test</option></datalist></div>
      <div class="field"><label for="exam_start">Exam start</label><input id="exam_start" type="time" style="min-width:0"></div>
      <div class="field"><label for="exam_end">Exam end</label><input id="exam_end" type="time" style="min-width:0"></div>
      <div class="field"><label for="exam_room">Exam room</label><input id="exam_room" maxlength="50" placeholder="Same as class"></div>
      <div class="hint" style="flex-basis:100%;color:#666;font-size:12px">Leave the time and room empty to use the class schedule.
        Late (more than 15 minutes) is counted from the exam start, and students who forget to tap out get the exam end time.</div>
    </div>
  </form>
  <div class="hint" style="color:#666;font-size:12px">Calls sp_start_session. Only one session per subject class per day. Tick "Exam day" for a prelim, midterm or final exam.</div>
</div>
<div class="panel">
  <div class="toolbar">
    <div class="field"><label for="fStatus">Status</label>
      <select id="fStatus"><option value="">All</option><option value="open">Open</option><option value="closed">Closed</option><option value="cancelled">Cancelled</option></select></div>
    <div class="field"><label for="fDate">Date</label><input id="fDate" type="date"></div>
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th>Date</th><th>Subject</th><th>Time</th><th>Room</th><th>Instructor</th><th>Status</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="8">Loading...</td></tr></tbody>
  </table></div>
</div>
<?php $script = 'sessions.js'; require __DIR__ . '/../partials/footer.php'; ?>
