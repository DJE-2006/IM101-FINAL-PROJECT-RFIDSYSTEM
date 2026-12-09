/* Attendance for one class session: live list, counts, manual status change. */
(function () {
  'use strict';
  var sessions = [], timer = null;
  var sel = document.getElementById('session');

  function count(rows, st) { return rows.filter(function (r) { return App.cap(r.status) === st; }).length; }
  function set(id, v) { document.getElementById(id).textContent = v; }

  function loadAttendance() {
    var id = sel.value;
    if (!id) return;
    var s = sessions.filter(function (x) { return String(x.session_id) === id; })[0];
    if (s) document.getElementById('subtitle').textContent = s.subject_name + ' - ' + App.fmtDate(s.session_date) + ' - ' + (s.room || '') + ' - ' + App.cap(s.status);
    App.api('attendance/list.php', { params: { session_id: id } }).then(function (r) {
      if (!r.ok) { App.showMsg('pageMsg', r.message || 'Could not load attendance.'); return; }
      var rows = r.data || [];
      set('cPresent', count(rows, 'Present')); set('cLate', count(rows, 'Late')); set('cAbsent', count(rows, 'Absent'));
      set('cOut', rows.filter(function (x) { return x.time_out; }).length);
      App.fillTable('body', rows, [
        function (a) { return '<td>' + App.esc(a.student_id) + '</td>'; },
        function (a) { return '<td>' + App.esc(a.student_name) + '</td>'; },
        function (a) {
          // Barcode check-ins are flagged: a printed ID is easier to lend than an RFID card.
          var scan = a.time_in_method === 'BARCODE'
            ? ' <span class="tag Barcode" title="Checked in by scanning the ID card barcode, not an RFID card">ID scan</span>' : '';
          return '<td>' + App.esc(App.fmtTime(a.time_in)) + scan + '</td>';
        },
        function (a) { return '<td>' + App.esc(App.fmtTime(a.time_out)) + '</td>'; },
        function (a) { return '<td class="num">' + App.esc(a.minutes_late ? a.minutes_late : (a.time_in ? 0 : '')) + '</td>'; },
        function (a) { return '<td>' + App.tag(a.status) + '</td>'; },
        function (a) {
          var cur = App.cap(a.status);
          return '<td class="no-print"><select class="small" data-att="' + App.esc(a.attendance_id) + '" aria-label="Status for ' + App.esc(a.student_name) + '" style="width:auto;padding:2px 4px">' +
            ['Present', 'Late', 'Absent'].map(function (o) { return '<option' + (o === cur ? ' selected' : '') + '>' + o + '</option>'; }).join('') + '</select></td>';
        }
      ], 'No taps yet for this session.');
    });
  }

  function schedule() {
    clearInterval(timer);
    if (document.getElementById('auto').checked) timer = setInterval(function () {
      if (!document.querySelector('dialog[open]') && document.activeElement.tagName !== 'SELECT') loadAttendance();
    }, 5000);
  }

  document.getElementById('body').addEventListener('change', function (e) {
    var id = e.target.getAttribute('data-att');
    if (!id) return;
    var status = e.target.value;
    App.confirm('Change this record to ' + status + '? Use this for corrections such as an excused late arrival.').then(function (yes) {
      if (!yes) { loadAttendance(); return; }
      App.api('attendance/update.php', { body: { attendance_id: parseInt(id, 10), status: status } }).then(function (res) {
        if (!res.ok) App.showMsg('pageMsg', res.message || 'Update failed.');
        else App.toast('Status changed to ' + status + '.');
        loadAttendance();
      });
    });
  });

  sel.addEventListener('change', function () {
    history.replaceState(null, '', '?session_id=' + encodeURIComponent(sel.value));
    App.showMsg('pageMsg', '');
    loadAttendance();
  });
  document.getElementById('auto').addEventListener('change', schedule);
  document.getElementById('refreshBtn').addEventListener('click', loadAttendance);

  App.requireUser().then(function () {
    return App.api('sessions/list.php');
  }).then(function (r) {
    sessions = r.ok ? r.data : [];
    App.fillSelect(sel, sessions, 'session_id', function (s) {
      return App.fmtDate(s.session_date) + ' - ' + s.subject_name + ' (' + App.cap(s.status) + ')';
    }, sessions.length ? 'Select a session' : 'No sessions yet');
    var want = new URLSearchParams(location.search).get('session_id');
    if (!want) { var open = sessions.filter(function (s) { return App.cap(s.status) === 'Open'; })[0]; if (open) want = String(open.session_id); }
    if (want) { sel.value = want; loadAttendance(); }
    schedule();
  });
})();
