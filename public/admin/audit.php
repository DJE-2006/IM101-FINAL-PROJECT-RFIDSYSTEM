<?php
$title = 'Activity Log'; $page = 'audit'; $roles = 'admin';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Activity Log</h1><p class="sub">Changes recorded by the database (triggers and transactions).</p></div>
  <button type="button" id="refreshBtn" class="no-print">Refresh</button>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="toolbar">
    <div class="field"><label for="q">Search</label><input id="q" type="search" placeholder="Text in details"></div>
    <div class="field"><label for="fTable">Table</label><select id="fTable"><option value="">All tables</option></select></div>
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th>#</th><th>When</th><th>Table</th><th>Action</th><th>Details</th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="5">Loading...</td></tr></tbody>
  </table></div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var rows = [];
  function render() {
    var q = document.getElementById('q').value.trim().toLowerCase(), t = document.getElementById('fTable').value;
    App.fillTable('body', rows.filter(function (r) {
      return (!t || r.table_name === t) && (!q || (r.details + ' ' + r.action).toLowerCase().indexOf(q) >= 0);
    }), [
      function (r) { return '<td>' + App.esc(r.log_id) + '</td>'; },
      function (r) { return '<td style="white-space:nowrap">' + App.esc(App.fmtDateTime(r.logged_at)) + '</td>'; },
      function (r) { return '<td>' + App.esc(r.table_name) + '</td>'; },
      function (r) { return '<td>' + App.esc(r.action) + '</td>'; },
      function (r) { return '<td>' + App.esc(r.details) + '</td>'; }
    ], 'No activity recorded yet.');
  }
  function load() {
    App.api('audit/list.php').then(function (r) {
      if (!r.ok) App.showMsg('pageMsg', r.message || 'Could not load the activity log.');
      rows = r.ok ? r.data : [];
      var tables = rows.map(function (x) { return x.table_name; }).filter(function (v, i, a) { return a.indexOf(v) === i; }).sort();
      var sel = document.getElementById('fTable'), keep = sel.value;
      sel.innerHTML = '<option value="">All tables</option>' + tables.map(function (t) { return '<option>' + App.esc(t) + '</option>'; }).join('');
      sel.value = keep;
      render();
    });
  }
  document.getElementById('q').addEventListener('input', render);
  document.getElementById('fTable').addEventListener('change', render);
  document.getElementById('refreshBtn').addEventListener('click', load);
  App.requireUser().then(load);
});
</script>
<?php $script = ''; require __DIR__ . '/../partials/footer.php'; ?>
