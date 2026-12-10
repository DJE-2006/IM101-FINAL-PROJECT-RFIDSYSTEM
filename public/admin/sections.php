<?php
$title = 'Sections'; $page = 'sections'; $roles = 'admin';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Sections</h1><p class="sub">Student blocks such as BSIT 2A, at most 45 students each. To make sections, tick students on the <a href="students.php?section=none">Students</a> page and press Make sections.</p></div>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="table-wrap"><table>
    <thead><tr><th>Section</th><th>Program</th><th class="num">Year</th><th class="num">Students</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="5">Loading...</td></tr></tbody>
  </table></div>
</div>
<?php $script = 'sections.js'; require __DIR__ . '/../partials/footer.php'; ?>
