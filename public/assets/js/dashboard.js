/* Dashboard for both roles. Counts come from the list endpoints. */
(function () {
  'use strict';
  function set(id, v) { var el = document.getElementById(id); if (el) el.textContent = v; }

  App.requireUser().then(function (u) {
    set('greet', 'Welcome, ' + (u.instructor_name || u.username) + '. Today is ' + App.fmtDate(App.today()) + '.');

    if (u.role === 'admin') {
      App.api('students/list.php').then(function (r) { set('stStudents', r.ok ? r.data.length : '?'); });
      App.api('audit/list.php', { params: { limit: 8 } }).then(function (r) {
        App.fillTable('auditBody', r.ok ? r.data.slice(0, 8) : [], [
          function (x) { return '<td>' + App.esc(App.fmtDateTime(x.logged_at)) + '</td>'; },
          function (x) { return '<td>' + App.esc(x.table_name) + '</td>'; },
          function (x) { return '<td>' + App.esc(x.action) + '</td>'; },
          function (x) { return '<td>' + App.esc(x.details) + '</td>'; }
        ], r.ok ? 'No activity yet.' : (r.message || 'Could not load activity.'));
      });
    }
    App.api('schedules/list.php').then(function (r) { set('stSchedules', r.ok ? r.data.length : '?'); });

    App.api('sessions/list.php').then(function (r) {
      var rows = r.ok ? r.data : [];
      var open = rows.filter(function (s) { return App.cap(s.status) === 'Open'; });
      var today = App.today();
      set('stOpen', open.length);
      set('stToday', rows.filter(function (s) { return String(s.session_date).slice(0, 10) === today; }).length);
      set('stTotal', rows.length);
      App.fillTable('openBody', open, [
        function (s) { return '<td>' + App.esc(s.subject_name) + App.examTag(s) + '</td>'; },
        function (s) { return '<td>' + App.esc(App.fmtDate(s.session_date)) + '</td>'; },
        function (s) { return '<td>' + App.esc(s.room) + '</td>'; },
        function (s) { return '<td>' + App.esc(s.instructor_name) + '</td>'; },
        function (s) { return '<td>' + App.tag(s.status) + '</td>'; },
        function (s) {
          return '<td class="actions"><a class="btn small" href="' + App.ROOT + 'public/instructor/attendance.php?session_id=' +
            encodeURIComponent(s.session_id) + '">View attendance</a></td>';
        }
      ], r.ok ? 'No open sessions. Start one from Class Sessions.' : (r.message || 'Could not load sessions.'));
    });
  });
})();
