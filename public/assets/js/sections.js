/* Sections: list with the number of students (at most 45), view the members, delete. */
(function () {
  'use strict';
  var rows = [];

  function load() {
    return App.api('sections/list.php').then(function (r) {
      if (!r.ok) { App.showMsg('pageMsg', r.message || 'Could not load sections.'); rows = []; }
      else rows = r.data;
      App.fillTable('body', rows, [
        function (s) { return '<td><b>' + App.esc(s.section_name) + '</b></td>'; },
        function (s) { return '<td>' + App.esc(s.program) + '</td>'; },
        function (s) { return '<td class="num">' + App.esc(s.year_level) + '</td>'; },
        function (s) {
          var full = s.student_count >= s.max;
          return '<td class="num"' + (full ? ' title="Full"' : '') + '>' + App.esc(s.student_count) + ' / ' + App.esc(s.max) +
            (full ? ' <span class="tag Late">Full</span>' : '') + '</td>';
        },
        function (s) {
          var id = App.esc(s.section_id);
          return '<td class="actions"><a class="btn small" href="students.php?section=' + id + '">Students</a> ' +
            '<button type="button" class="small danger" data-del="' + id + '">Delete</button></td>';
        }
      ], 'No sections yet. Tick students on the Students page and press Make sections.');
    });
  }

  document.getElementById('body').addEventListener('click', function (e) {
    var id = e.target.getAttribute('data-del');
    if (!id) return;
    var s = rows.filter(function (x) { return String(x.section_id) === id; })[0];
    App.confirm('Delete section ' + s.section_name + '? Its ' + s.student_count + ' students stay registered and enrolled; they just have no section (ON DELETE SET NULL).').then(function (yes) {
      if (!yes) return;
      App.api('sections/delete.php', { body: { section_id: parseInt(id, 10) } }).then(function (res) {
        if (!res.ok) { App.showMsg('pageMsg', res.message || 'Delete failed.'); return; }
        App.showMsg('pageMsg', res.message || 'Section deleted.', 'ok');
        load();
      });
    });
  });

  App.requireUser().then(load);
})();
