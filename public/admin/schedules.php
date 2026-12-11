<?php
// Admins: every schedule. Instructors ("My Subjects"): add the subjects they handle,
// and edit or enroll students only in those (fn_can_manage_schedule).
$title = 'Schedules'; $page = 'schedules'; $roles = 'admin,instructor';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1 id="pageTitle">Schedules</h1><p class="sub" id="pageSub">Subjects, meeting day, time, room and the instructor who handles each one. Late is counted from the start time.</p></div>
  <button type="button" class="primary" id="addBtn">Add schedule</button>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="toolbar">
    <div class="field"><label for="fWho">Show</label><select id="fWho"></select></div>
    <div class="field"><label for="fDay">Day</label>
      <select id="fDay"><option value="">All days</option><option>Monday</option><option>Tuesday</option><option>Wednesday</option><option>Thursday</option><option>Friday</option><option>Saturday</option></select>
    </div>
    <!-- admins: hand the ticked subjects to one instructor (all or nothing) -->
    <div class="field" id="bulkBar" hidden><label for="bulkTo">Assign <span id="pickCount">0</span> selected to</label>
      <div style="display:flex;gap:6px"><select id="bulkTo"></select><button type="button" id="bulkBtn">Assign</button></div>
    </div>
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th id="pickHead" hidden><input type="checkbox" id="pickAll" aria-label="Select all shown subjects"></th><th>ID</th><th>Subject</th><th>Day</th><th>Time</th><th>Room</th><th>Handled by</th><th class="num">Enrolled</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="8">Loading...</td></tr></tbody>
  </table></div>
</div>

<dialog id="dlg" aria-labelledby="dlgTitle">
  <form id="form" novalidate>
    <div class="dlg-head" id="dlgTitle">Add schedule</div>
    <div class="dlg-body">
      <div id="formMsg" class="msg" role="alert"></div>
      <div class="field"><label for="subjPick">Subject</label>
        <div class="row" style="grid-template-columns:1fr">
          <select id="subjCourse" aria-label="Course"></select>
          <select id="subjPick" aria-label="Subject"></select>
        </div>
        <div class="hint" id="subjHint">Official HCDC subjects: pick the course, then the subject. The list is kept on the Courses &amp; Subjects page.</div></div>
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
      <div class="field" id="instrField"><label for="instructor_id">Handled by</label><select id="instructor_id" name="instructor_id"></select>
        <div class="hint">The instructor can then edit this subject and its class list.</div></div>
    </div>
    <div class="dlg-foot"><button type="button" data-close>Cancel</button><button type="submit" class="primary">Save</button></div>
  </form>
</dialog>

<dialog id="enrollDlg" aria-labelledby="enrollTitle">
  <form id="enrollForm">
    <div class="dlg-head" id="enrollTitle">Enrolled students</div>
    <div class="dlg-body">
      <div id="enrollMsg" class="msg" role="alert"></div>
      <div class="toolbar" style="margin-bottom:6px">
        <div class="field" style="flex:1"><input id="enrollQ" type="search" placeholder="Filter by name or ID" aria-label="Filter students" style="width:100%"></div>
        <div class="field"><select id="enrollSec" aria-label="Tick a whole section"><option value="">Tick a section...</option></select></div>
        <button type="button" class="small" id="enrollAll">Select all shown</button>
        <button type="button" class="small" id="enrollNone">Clear shown</button>
      </div>
      <div class="checklist" id="enrollList" style="max-height:320px"></div>
      <div class="hint" style="color:#666;font-size:12px;margin-top:6px"><span id="enrollCount"></span> Checked students are enrolled in this schedule.</div>
    </div>
    <div class="dlg-foot"><button type="button" data-close>Cancel</button><button type="submit" class="primary">Save enrollment</button></div>
  </form>
</dialog>
<?php $script = 'schedules.js'; require __DIR__ . '/../partials/footer.php'; ?>
