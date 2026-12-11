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
    var s = current();
    if (s) {
      document.getElementById('subtitle').innerHTML = App.esc(s.subject_name) + App.examTag(s) + ' - ' + App.esc(App.fmtDate(s.session_date)) +
        ' - ' + App.esc(App.fmtTime(s.start_time) + '-' + App.fmtTime(s.end_time)) + ' - ' + App.esc(s.room || '') + ' - ' + App.tag(s.status) +
        (s.cancel_reason ? ' (' + App.esc(s.cancel_reason) + ')' : '');
    }
    var isOpen = !!(s && App.cap(s.status) === 'Open');
    document.getElementById('closeBtn').hidden = !isOpen;
    document.getElementById('cancelBtn').hidden = !isOpen;
    App.api('attendance/list.php', { params: { session_id: id } }).then(function (r) {
      if (!r.ok) { App.showMsg('pageMsg', r.message || 'Could not load attendance.'); return; }
      var rows = r.data || [];
      rowsById = {};
      rows.forEach(function (x) { rowsById[x.attendance_id] = x; });
      set('cPresent', count(rows, 'Present')); set('cLate', count(rows, 'Late')); set('cAbsent', count(rows, 'Absent'));
      set('cExcused', count(rows, 'Excused'));
      set('cOut', rows.filter(function (x) { return x.time_out; }).length);
      App.fillTable('body', rows, [
        function (a) { return '<td>' + App.esc(a.student_id) + '</td>'; },
        function (a) { return '<td>' + App.esc(a.student_name) + '</td>'; },
        function (a) {
          // Check-ins without a card are flagged: a printed ID is easier to lend than an RFID
          // card, and a typed ID only needs the number.
          var scan = a.time_in_method === 'BARCODE'
            ? ' <span class="tag Barcode" title="Checked in by scanning the ID card barcode, not an RFID card">ID scan</span>'
            : a.time_in_method === 'MANUAL'
            ? ' <span class="tag Barcode" title="Checked in by typing the school ID number at the kiosk, not an RFID card">Typed ID</span>' : '';
          return '<td>' + App.esc(App.fmtTime(a.time_in)) + scan + '</td>';
        },
        function (a) { return '<td>' + App.esc(App.fmtTime(a.time_out)) + '</td>'; },
        function (a) { return '<td class="num">' + App.esc(a.minutes_late ? a.minutes_late : (a.time_in ? 0 : '')) + '</td>'; },
        function (a) { return '<td>' + App.tag(a.status) + '</td>'; },
        function (a) {
          return '<td>' + App.esc(a.remarks || '') + ' <button type="button" class="small no-print" data-note="' + App.esc(a.attendance_id) +
            '" title="Add or change the note (e.g. medical certificate)">' + (a.remarks ? 'Edit' : 'Note') + '</button></td>';
        },
        function (a) {
          var cur = App.cap(a.status);
          return '<td class="no-print"><select class="small" data-att="' + App.esc(a.attendance_id) + '" aria-label="Status for ' + App.esc(a.student_name) + '" style="width:auto;padding:2px 4px">' +
            ['Present', 'Late', 'Absent', 'Excused'].map(function (o) { return '<option' + (o === cur ? ' selected' : '') + '>' + o + '</option>'; }).join('') + '</select></td>';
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

  var rowsById = {};
  function save(id, status, remarks) {
    var body = { attendance_id: parseInt(id, 10), status: status };
    if (remarks !== undefined) body.remarks = remarks;
    return App.api('attendance/update.php', { body: body }).then(function (res) {
      if (!res.ok) App.showMsg('pageMsg', res.message || 'Update failed.');
      else App.toast(remarks !== undefined && status === App.cap(rowsById[id] && rowsById[id].status) ? 'Note saved.' : 'Status changed to ' + status + '.');
      loadAttendance();
    });
  }

  // Status change. Excused (an excused absence or late arrival) asks for the reason, which is
  // kept as the record's note; Excused is left out of the attendance rate.
  document.getElementById('body').addEventListener('change', function (e) {
    var id = e.target.getAttribute('data-att');
    if (!id) return;
    var status = e.target.value, row = rowsById[id] || {};
    if (status === 'Excused') {
      App.prompt('Mark ' + (row.student_name || 'this student') + ' as Excused? An excused record counts neither for nor against the attendance rate.',
        { title: 'Excuse this record', label: 'Reason (optional)', value: row.remarks || '', placeholder: 'e.g. medical certificate', ok: 'Mark Excused' })
        .then(function (note) { if (note === null) { loadAttendance(); return; } save(id, status, note); });
      return;
    }
    App.confirm('Change this record to ' + status + '?').then(function (yes) {
      if (!yes) { loadAttendance(); return; }
      save(id, status);
    });
  });

  // Note on a record (kept with the record, shown in reports' CSV): keeps the status.
  document.getElementById('body').addEventListener('click', function (e) {
    var id = e.target.getAttribute && e.target.getAttribute('data-note');
    if (!id) return;
    var row = rowsById[id] || {};
    App.prompt('Note for ' + (row.student_name || 'this record') + '. Leave it empty to remove the note.',
      { title: 'Attendance note', label: 'Note', value: row.remarks || '', placeholder: 'e.g. medical certificate, left early with permission' })
      .then(function (note) { if (note !== null) save(id, App.cap(row.status), note); });
  });

  // No class today (holiday, suspension): cancel the session instead of closing it, so nobody
  // is marked absent and it is left out of reports and attendance rates.
  document.getElementById('cancelBtn').addEventListener('click', function () {
    var s = current();
    if (!s) return;
    App.prompt('Cancel ' + s.subject_name + ' on ' + App.fmtDate(s.session_date) + '? The kiosk stops taking taps, nobody is marked absent, ' +
      'and the class is left out of reports. It cannot be reopened today.',
      { title: 'Cancel class', label: 'Reason', required: true, maxlength: 100, placeholder: 'e.g. holiday, class suspension', ok: 'Cancel class', dismiss: 'Go back' })
      .then(function (reason) {
        if (reason === null) return;
        App.api('sessions/cancel.php', { body: { session_id: parseInt(s.session_id, 10), reason: reason } }).then(function (res) {
          if (!res.ok) App.showMsg('pageMsg', res.message || 'Could not cancel the class.');
          else App.showMsg('pageMsg', res.message || 'Class cancelled.', 'ok');
          loadSessions(String(s.session_id));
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

  // Done taking attendance: close the session (txn_close_session). Everyone who did not
  // tap becomes Absent, missing time-outs get the end time, and the kiosk stops for it.
  document.getElementById('closeBtn').addEventListener('click', function () {
    var s = current();
    if (!s) return;
    App.confirm('Close attendance for ' + s.subject_name + (s.exam_label ? ' (' + s.exam_label + ')' : '') + ' on ' +
      App.fmtDate(s.session_date) + '? Students who did not tap will be marked Absent and the kiosk will stop accepting taps for it.').then(function (yes) {
      if (!yes) return;
      var btn = document.getElementById('closeBtn');
      btn.disabled = true;
      App.api('sessions/close.php', { body: { session_id: parseInt(s.session_id, 10) } }).then(function (res) {
        btn.disabled = false;
        var text = (res.data && (res.data.result || res.data.message)) || res.message;
        if (!res.ok) App.showMsg('pageMsg', text || 'Could not close the session.');
        else App.showMsg('pageMsg', text || 'Attendance closed.', 'ok');
        loadSessions(String(s.session_id));
      });
    });
  });

  function current() {
    return sessions.filter(function (x) { return String(x.session_id) === sel.value; })[0];
  }

  function loadSessions(want) {
    return App.api('sessions/list.php').then(function (r) {
      sessions = r.ok ? r.data : [];
      App.fillSelect(sel, sessions, 'session_id', function (s) {
        return App.fmtDate(s.session_date) + ' - ' + s.subject_name + (s.exam_label ? ' - ' + s.exam_label : '') + ' (' + App.cap(s.status) + ')';
      }, sessions.length ? 'Select a session' : 'No sessions yet');
      if (want) { sel.value = want; loadAttendance(); }
    });
  }

  App.requireUser().then(function () {
    var want = new URLSearchParams(location.search).get('session_id');
    return loadSessions(want).then(function () {
      if (!want) {
        var open = sessions.filter(function (s) { return App.cap(s.status) === 'Open'; })[0];
        if (open) { sel.value = String(open.session_id); loadAttendance(); }
      }
      schedule();
    });
  });
})();
