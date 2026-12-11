/* Class sessions: start (sp_start_session), list, close (txn_close_session). */
(function () {
  'use strict';
  var sessions = [], schedules = [], byId = {}, me = null;
  var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

  // Subject picker (App.fillSubjectSelect): an instructor sees the subjects assigned to them
  // first, then the other instructors' subjects (to substitute). Admins see every subject.
  function fillSchedules() {
    var today = DAYS[new Date().getDay()];
    var all = document.getElementById('showAll').checked;
    var sel = document.getElementById('schedule_id'), hint = document.getElementById('subjectHint');
    var list = schedules.filter(function (s) { return all || s.day === today; });
    var isInstr = me && me.role === 'instructor';
    var shown = App.fillSubjectSelect(sel, list, me, list.length ? 'Select the subject you are teaching'
      : 'No classes on ' + today + ' (tick "Show all days")', "Other teachers' subjects (as substitute)");
    var mine = shown.mine;
    var ownCount = isInstr ? schedules.filter(function (s) { return s.instructor_id === me.user_id; }).length : 0;
    if (mine.length === 1) sel.value = String(mine[0].schedule_id); // only one class of mine today: pick it

    var link = '<a href="' + App.ROOT + 'public/admin/schedules.php">My Subjects</a>';
    if (isInstr && !ownCount) {
      hint.innerHTML = 'No subject is assigned to you yet. Add the subjects you teach in ' + link +
        ' (or ask an admin to assign them). You can still start another teacher\'s class as a substitute.';
    } else if (isInstr && !mine.length && !all) {
      hint.innerHTML = 'None of your subjects meet on ' + App.esc(today) + '. Tick "Show all days", or add one in ' + link + '.';
    } else {
      hint.innerHTML = '';
    }
  }

  function load() {
    return Promise.all([App.api('sessions/list.php'), App.api('schedules/list.php')]).then(function (r) {
      if (!r[0].ok) App.showMsg('pageMsg', r[0].message || 'Could not load sessions.');
      sessions = r[0].ok ? r[0].data : [];
      schedules = r[1].ok ? r[1].data : [];
      byId = {};
      schedules.forEach(function (s) { byId[s.schedule_id] = s; });
      fillSchedules();
      render();
    });
  }

  function render() {
    var st = document.getElementById('fStatus').value, d = document.getElementById('fDate').value;
    var rows = sessions.filter(function (s) {
      return (!st || String(s.status).toLowerCase() === st) && (!d || String(s.session_date).slice(0, 10) === d);
    });
    App.fillTable('body', rows, [
      function (s) { return '<td>' + App.esc(s.session_id) + '</td>'; },
      function (s) { return '<td>' + App.esc(App.fmtDate(s.session_date)) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.subject_name) + App.examTag(s) + '</td>'; },
      function (s) {
        // the API already gives the exam's own time and room when it has them
        var sc = byId[s.schedule_id];
        var st = s.start_time || (sc && sc.start_time), en = s.end_time || (sc && sc.end_time);
        return '<td>' + App.esc(st ? App.fmtTime(st) + ' - ' + App.fmtTime(en) : '') + '</td>';
      },
      function (s) { return '<td>' + App.esc(s.room) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.instructor_name) + '</td>'; },
      function (s) { return '<td>' + App.tag(s.status) + (s.cancel_reason ? ' <span class="hint">' + App.esc(s.cancel_reason) + '</span>' : '') + '</td>'; },
      function (s) {
        var id = encodeURIComponent(s.session_id), open = App.cap(s.status) === 'Open', cancelled = App.cap(s.status) === 'Cancelled';
        return '<td class="actions"><a class="btn small" href="attendance.php?session_id=' + id + '">Attendance</a> ' +
          (open ? '<a class="btn small" href="' + App.ROOT + 'kiosk/index.php">Kiosk</a> ' : '') +
          // Shown on closed sessions too: closing twice is refused by txn_close_session (ROLLBACK demo).
          (cancelled ? '' : '<button type="button" class="small danger" data-close="' + App.esc(s.session_id) + '">Close</button>') + '</td>';
      }
    ], 'No sessions found.');
  }

  document.getElementById('startForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var id = document.getElementById('schedule_id').value;
    if (!id) { App.showMsg('pageMsg', 'Select the subject you are teaching first.'); return; }
    var body = { schedule_id: parseInt(id, 10) };
    if (document.getElementById('isExam').checked) {
      var v = function (k) { return document.getElementById(k).value.trim(); };
      body.exam = true;
      body.exam_label = v('exam_label');
      body.exam_start = v('exam_start');
      body.exam_end = v('exam_end');
      body.exam_room = v('exam_room');
      if (!body.exam_label) { App.showMsg('pageMsg', 'Name the exam (e.g. Midterm exam).'); document.getElementById('exam_label').focus(); return; }
      if (body.exam_start && body.exam_end && body.exam_end <= body.exam_start) {
        App.showMsg('pageMsg', 'The exam must end after it starts.'); return;
      }
    }
    var btn = document.getElementById('startBtn');
    btn.disabled = true;
    App.api('sessions/start.php', { body: body }).then(function (res) {
      btn.disabled = false;
      if (!res.ok) { App.showMsg('pageMsg', res.message || 'Could not start the session.'); return; }
      App.showMsg('pageMsg', (res.data && res.data.message) || 'Session started.', 'ok');
      load();
    });
  });

  document.getElementById('isExam').addEventListener('change', function (e) {
    document.getElementById('examFields').hidden = !e.target.checked;
    document.getElementById('startBtn').textContent = e.target.checked ? 'Start exam' : 'Start session';
    if (e.target.checked) document.getElementById('exam_label').focus();
  });

  document.getElementById('body').addEventListener('click', function (e) {
    var id = e.target.getAttribute('data-close');
    if (!id) return;
    var s = sessions.filter(function (x) { return String(x.session_id) === id; })[0];
    var text = App.cap(s.status) === 'Closed'
      ? 'This session is already closed. Try to close it again? (The database will refuse and roll back.)'
      : 'Close the ' + s.subject_name + ' session on ' + App.fmtDate(s.session_date) +
        '? Students who did not tap will be marked Absent and the kiosk will stop accepting taps for it.';
    App.confirm(text).then(function (yes) {
      if (!yes) return;
      App.api('sessions/close.php', { body: { session_id: parseInt(id, 10) } }).then(function (res) {
        // Show the transaction text verbatim: COMMIT: ... or ROLLBACK: ...
        if (!res.ok) { App.showMsg('pageMsg', res.message || 'Could not close the session.'); load(); return; }
        App.showMsg('pageMsg', (res.data && (res.data.result || res.data.message)) || 'Session closed.', 'ok');
        load();
      });
    });
  });

  document.getElementById('showAll').addEventListener('change', fillSchedules);
  document.getElementById('fStatus').addEventListener('change', render);
  document.getElementById('fDate').addEventListener('change', render);
  App.requireUser().then(function (u) { me = u; load(); });
})();
