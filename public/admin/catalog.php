<?php
// Courses & Subjects: the catalog of official HCDC programs and subjects (from the HCDC
// prospectus pages). Schedules pick their subject from it; section programs are its course codes.
$title = 'Courses & Subjects'; $page = 'catalog'; $roles = 'admin';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Courses &amp; Subjects</h1><p class="sub">Official HCDC programs and their subjects, from the prospectus pages of the HCDC student portal.
    Schedules pick their subject from this list, and section programs (BSIT 2A) are these course codes.</p></div>
  <button type="button" class="primary" id="addCourse">Add course</button>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="toolbar">
    <div class="field" style="flex:2"><label for="course">Course</label><select id="course"></select></div>
    <div class="field" style="flex:1"><label for="q">Search subjects</label><input id="q" type="search" placeholder="Code or title"></div>
    <button type="button" class="small" id="editCourse">Edit course</button>
    <button type="button" class="small danger" id="delCourse">Delete course</button>
    <button type="button" class="primary small" id="addSubject">Add subject</button>
  </div>
  <p class="sub" id="courseInfo" style="margin:8px 0"></p>
  <div class="table-wrap"><table>
    <thead><tr><th>Code</th><th>Title</th><th class="num">Units</th><th>Year / semester</th><th class="num">Schedules</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="6">Loading...</td></tr></tbody>
  </table></div>
</div>

<dialog id="courseDlg" aria-labelledby="courseTitle">
  <form id="courseForm" novalidate>
    <div class="dlg-head" id="courseTitle">Add course</div>
    <div class="dlg-body">
      <div id="courseMsg" class="msg" role="alert"></div>
      <div class="row" style="grid-template-columns:1fr 3fr">
        <div class="field"><label for="course_code">Code</label><input id="course_code" maxlength="10" required autocomplete="off" style="text-transform:uppercase" placeholder="e.g. BSIT"></div>
        <div class="field"><label for="course_name">Name</label><input id="course_name" maxlength="150" required placeholder="e.g. Bachelor of Science in Information Technology"></div>
      </div>
      <div class="hint">The code is 2 to 10 capital letters and names the sections (BSIT 2A). It cannot change while the course has sections.</div>
    </div>
    <div class="dlg-foot"><button type="button" data-close="courseDlg">Cancel</button><button type="submit" class="primary">Save</button></div>
  </form>
</dialog>

<dialog id="subjDlg" aria-labelledby="subjTitle">
  <form id="subjForm" novalidate>
    <div class="dlg-head" id="subjTitle">Add subject</div>
    <div class="dlg-body">
      <div id="subjMsg" class="msg" role="alert"></div>
      <div class="row" style="grid-template-columns:1fr 3fr">
        <div class="field"><label for="subject_code">Code</label><input id="subject_code" maxlength="30" required autocomplete="off" placeholder="e.g. IM 101"></div>
        <div class="field"><label for="subject_title">Title</label><input id="subject_title" maxlength="150" required placeholder="e.g. Database Systems 1"></div>
      </div>
      <div class="row" style="grid-template-columns:1fr 1fr 1fr">
        <div class="field"><label for="units">Units</label><input id="units" type="number" min="0" max="60" step="0.5" value="3" required></div>
        <div class="field"><label for="year_level">Year</label><select id="year_level"><option value="">-</option><option value="1">1st year</option><option value="2">2nd year</option><option value="3">3rd year</option><option value="4">4th year</option><option value="5">5th year</option></select></div>
        <div class="field"><label for="semester">Semester</label><select id="semester"><option value="">-</option><option value="1st">1st semester</option><option value="2nd">2nd semester</option><option value="Summer">Summer</option></select></div>
      </div>
      <label style="display:flex;gap:8px;align-items:center;font-weight:normal"><input type="checkbox" id="noncredit" style="width:auto;margin:0"> Non-credit units (shown as (3.0) in the prospectus)</label>
      <div class="hint" id="subjHint"></div>
    </div>
    <div class="dlg-foot">
      <button type="button" class="danger" id="subjDelete" style="margin-right:auto">Delete from catalog</button>
      <button type="button" data-close="subjDlg">Cancel</button><button type="submit" class="primary">Save</button>
    </div>
  </form>
</dialog>
<?php $script = 'catalog.js'; require __DIR__ . '/../partials/footer.php'; ?>
