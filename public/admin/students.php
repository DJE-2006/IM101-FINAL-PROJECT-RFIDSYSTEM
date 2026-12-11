<?php
$title = 'Students'; $page = 'students'; $roles = 'admin';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Students</h1><p class="sub">Register students (type or scan the ID card barcode), assign their RFID card and enroll them in schedules.</p></div>
  <button type="button" class="primary" id="addBtn">Add student</button>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="toolbar">
    <div class="field"><label for="q">Search</label><input id="q" type="search" placeholder="ID, name or RFID UID (or scan an ID)"></div>
    <div class="field"><label for="fSched">Schedule</label><select id="fSched"></select></div>
    <div class="field"><label for="fSec">Section</label><select id="fSec"></select></div>
    <span id="count" class="sub" style="color:#666;padding-bottom:6px"></span>
  </div>
  <div class="bulkbar" id="bulkBar" hidden>
    <span id="pickCount"></span>
    <button type="button" class="primary small" id="bulkAdd">Add to class...</button>
    <button type="button" class="small" id="bulkSec">Make sections...</button>
    <button type="button" class="small" id="bulkClear">Clear selection</button>
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th class="pick"><input type="checkbox" id="pickAll" aria-label="Select all students shown"></th><th>Student ID</th><th>Name</th><th>Section</th><th>RFID UID</th><th>Enrolled schedules</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="7">Loading...</td></tr></tbody>
  </table></div>
</div>

<dialog id="bulkDlg" aria-labelledby="bulkTitle">
  <form id="bulkForm" novalidate>
    <div class="dlg-head" id="bulkTitle">Add students to a class</div>
    <div class="dlg-body">
      <div id="bulkMsg" class="msg" role="alert"></div>
      <div class="field"><label for="bulkSched">Class</label><select id="bulkSched" required></select></div>
      <div class="field"><label>Selected students</label><div class="checklist" id="bulkList" style="max-height:200px"></div>
        <div class="hint">Students already in the class stay enrolled; nobody is removed.</div></div>
    </div>
    <div class="dlg-foot"><button type="button" id="bulkCancel">Cancel</button><button type="submit" class="primary" id="bulkSave">Add to class</button></div>
  </form>
</dialog>

<dialog id="secDlg" aria-labelledby="secTitle">
  <form id="secForm" novalidate>
    <div class="dlg-head" id="secTitle">Make sections</div>
    <div class="dlg-body">
      <div id="secMsg" class="msg" role="alert"></div>
      <div class="row">
        <div class="field"><label for="secProgram">Program</label><select id="secProgram"></select></div>
        <div class="field"><label for="secYear">Year level</label><select id="secYear"><option value="1">1st year</option><option value="2" selected>2nd year</option><option value="3">3rd year</option><option value="4">4th year</option><option value="5">5th year</option></select></div>
      </div>
      <div class="field"><label>Sections to be made</label><div class="checklist" id="secPlan" style="max-height:220px"></div>
        <div class="hint">At most 45 students per section, sorted by surname. The students are split evenly over as few sections as needed (100 students: 34 + 33 + 33). Letters continue after the sections that already exist.</div></div>
    </div>
    <div class="dlg-foot"><button type="button" id="secCancel">Cancel</button><button type="submit" class="primary" id="secSave" disabled>Make sections</button></div>
  </form>
</dialog>

<dialog id="dlg" aria-labelledby="dlgTitle">
  <form id="form" novalidate>
    <div class="dlg-head" id="dlgTitle">Add student</div>
    <div class="dlg-body">
      <div id="formMsg" class="msg" role="alert"></div>
      <div class="row">
        <div class="field">
          <label for="student_id">Student ID</label>
          <input id="student_id" name="student_id" inputmode="numeric" required maxlength="10" pattern="[0-9]{1,10}" autocomplete="off">
          <div class="hint">Scan the barcode on the school ID, or type the number (e.g. 59841389)</div>
        </div>
        <div class="field">
          <label for="rfid_uid">RFID card UID <span style="font-weight:normal">(optional)</span></label>
          <input id="rfid_uid" name="rfid_uid" class="mono" maxlength="50" pattern="[0-9A-Fa-f]{4,50}" autocomplete="off">
          <div class="hint">Click here and tap the card on the reader. Leave empty if the student has no card yet: they check in by scanning their ID barcode at the kiosk.</div>
        </div>
      </div>
      <div class="field">
        <label for="student_name">Full name</label>
        <input id="student_name" name="student_name" required maxlength="100" placeholder="Last name, First name M.">
      </div>
      <div class="field" id="secField">
        <label for="stuYear">Section <span style="font-weight:normal">(optional)</span></label>
        <div class="row" style="grid-template-columns:1fr 1fr 1fr">
          <select id="stuProg" aria-label="Program"></select>
          <select id="stuYear" aria-label="Year level"></select>
          <select id="stuLetter" aria-label="Section letter"></select>
        </div>
        <div class="hint">Pick the year and the section letter: 1st year + A = section 1A. Each letter shows how many students it has
          (at most 45; a full section cannot be picked). A section marked "new" is made when you save. Year "No section" = none.</div>
      </div>
      <div class="field" id="schedField">
        <label>Enroll in schedules</label>
        <div class="checklist" id="schedList"></div>
        <div class="hint">Saving runs txn_register_student: the student and every enrollment are saved together, or nothing is saved.</div>
      </div>
    </div>
    <div class="dlg-foot">
      <button type="button" id="cancelBtn">Cancel</button>
      <button type="submit" class="primary" id="saveBtn">Save</button>
    </div>
  </form>
</dialog>
<?php $script = 'students.js'; require __DIR__ . '/../partials/footer.php'; ?>
