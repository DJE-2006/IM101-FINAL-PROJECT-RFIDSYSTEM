/* Attendance report (sp_attendance_report) with CSV export and print, and one student's
   history across subjects (api/students/history.php). */
(function () {
  'use strict';
  var rows = [], current = null, schedules = [], me = null, hist = null;
  var form = document.getElementById('form');

  function rate(r) { var n = parseFloat(r.rate); return isNaN(n) ? 0 : n; }
  function set(id, v) { document.getElementById(id).textContent = v; }

  function render() {
    App.fillTable('body', rows, [
      function (r) { return '<td>' + App.esc(r.student_id) + '</td>'; },
      function (r) { return '<td>' + App.esc(r.student_name) + '</td>'; },
      function (r) { return '<td class="num">' + App.esc(r.present) + '</td>'; },
      function (r) { return '<td class="num">' + App.esc(r.late) + '</td>'; },
      function (r) { return '<td class="num">' + App.esc(r.absent) + '</td>'; },
      function (r) { return '<td class="num">' + App.esc(r.excused || 0) + '</td>'; },
      function (r) { return '<td class="num">' + App.esc(r.minutes_late || 0) + '</td>'; },
      function (r) { return '<td class="num">' + rate(r).toFixed(2) + '%</td>'; },
      function (r) { return '<td>' + (r.at_risk ? '<span class="tag Absent">At risk</span>' : '') + '</td>'; }
    ], 'No enrolled students or no sessions in this date range.');
    var n = rows.length;
    document.getElementById('summary').style.display = n ? '' : 'none';
    set('sStudents', n);
    set('sAvg', n ? (rows.reduce(function (a, r) { return a + rate(r); }, 0) / n).toFixed(2) + '%' : '-');
    set('sLate', rows.reduce(function (a, r) { return a + (parseInt(r.late, 10) || 0); }, 0));
    set('sRisk', rows.filter(function (r) { return r.at_risk; }).length);
    document.getElementById('csvBtn').disabled = !n;
    document.getElementById('printBtn').disabled = !n;
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var p = { schedule_id: form.schedule_id.value, date_from: form.date_from.value, date_to: form.date_to.value };
    if (!p.schedule_id) { App.showMsg('pageMsg', 'Select a subject.'); return; }
    if (!p.date_from || !p.date_to) { App.showMsg('pageMsg', 'Enter both dates.'); return; }
    if (p.date_from > p.date_to) { App.showMsg('pageMsg', '"From" date must not be after the "To" date.'); return; }
    App.showMsg('pageMsg', '');
    App.api('reports/attendance.php', { params: p }).then(function (r) {
      if (!r.ok) { App.showMsg('pageMsg', r.message || 'Could not generate the report.'); rows = []; render(); return; }
      rows = r.data || [];
      current = p;
      var s = schedules.filter(function (x) { return String(x.schedule_id) === String(p.schedule_id); })[0];
      document.getElementById('subtitle').textContent = (s ? App.scheduleLabel(s) : 'Schedule ' + p.schedule_id) +
        ' | ' + App.fmtDate(p.date_from) + ' to ' + App.fmtDate(p.date_to);
      render();
    });
  });

  document.getElementById('printBtn').addEventListener('click', function () { window.print(); });
  // CSV download. A cell starting with = + - @ is prefixed with ' so Excel does not run it as a formula.
  function downloadCsv(name, table) {
    var lines = table.map(function (cols) {
      return cols.map(function (c) {
        c = String(c === null || c === undefined ? '' : c);
        if (/^[=+\-@]/.test(c) && isNaN(Number(c))) c = "'" + c;
        return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c;
      }).join(',');
    });
    var blob = new Blob([lines.join('\r\n')], { type: 'text/csv' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a); a.click(); a.remove();
  }

  document.getElementById('csvBtn').addEventListener('click', function () {
    var head = ['Student ID', 'Name', 'Present', 'Late', 'Absent', 'Excused', 'Minutes late', 'Attendance rate (%)', 'At risk'];
    downloadCsv('attendance_report_' + current.schedule_id + '_' + current.date_from + '_' + current.date_to + '.csv',
      [head].concat(rows.map(function (r) {
        return [r.student_id, r.student_name, r.present, r.late, r.absent, r.excused || 0, r.minutes_late || 0, rate(r).toFixed(2), r.at_risk ? 'Yes' : 'No'];
      })));
  });

  // ---- Student attendance history
  var hForm = document.getElementById('hForm');
  function showHistory(q) {
    App.showMsg('hMsg', '');
    document.getElementById('hMatches').innerHTML = '';
    document.getElementById('hResult').hidden = true;
    document.getElementById('hCsvBtn').disabled = true;
    hist = null;
    App.api('students/history.php', { params: { q: q, date_from: hForm.hFrom.value, date_to: hForm.hTo.value } }).then(function (r) {
      if (!r.ok) { App.showMsg('hMsg', r.message || 'Could not load the history.'); return; }
      var d = r.data || {};
      if (d.matches) {
        document.getElementById('hMatches').innerHTML = '<p class="sub">' + d.matches.length + (d.more ? '+' : '') +
          ' students match. Pick one:</p><div style="display:flex;flex-wrap:wrap;gap:6px">' +
          d.matches.map(function (m) {
            return '<button type="button" class="small" data-pick="' + App.esc(m.student_id) + '">' + App.esc(m.student_name) +
              ' (' + App.esc(m.student_id) + (m.section_name ? ', ' + App.esc(m.section_name) : '') + ')</button>';
          }).join('') + '</div>';
        return;
      }
      hist = d;
      hForm.hQuery.value = d.student.student_id;
      history.replaceState(null, '', '?student_id=' + encodeURIComponent(d.student.student_id));
      document.getElementById('hTitle').textContent = d.student.student_name + ' (' + d.student.student_id + ')' +
        (d.student.section_name ? ', ' + d.student.section_name : '') +
        (hForm.hFrom.value || hForm.hTo.value ? ' | ' + (App.fmtDate(hForm.hFrom.value) || 'start') + ' to ' + (App.fmtDate(hForm.hTo.value) || 'today') : '');
      App.fillTable('hSubjects', d.subjects, [
        function (s) { return '<td>' + App.esc(s.subject_name) + ' <span class="hint">' + App.esc(s.day + ' ' + App.fmtTime(s.start_time)) + '</span></td>'; },
        function (s) { return '<td>' + App.esc(s.instructor_name || '') + '</td>'; },
        function (s) { return '<td class="num">' + App.esc(s.present) + '</td>'; },
        function (s) { return '<td class="num">' + App.esc(s.late) + '</td>'; },
        function (s) { return '<td class="num">' + App.esc(s.absent) + '</td>'; },
        function (s) { return '<td class="num">' + App.esc(s.excused) + '</td>'; },
        function (s) {
          var held = (+s.present) + (+s.late) + (+s.absent);  // no closed class yet (or all excused): no rate
          return '<td class="num">' + (held ? rate(s).toFixed(2) + '%' : '<span class="hint" title="No closed class counted yet">&ndash;</span>') + '</td>';
        },
        function (s) { return '<td>' + (s.at_risk ? '<span class="tag Absent">At risk</span>' : '') + '</td>'; }
      ], me && me.role === 'instructor' ? 'This student is not enrolled in any of your subjects.' : 'This student is not enrolled in any subject.');
      App.fillTable('hRecords', d.records, [
        function (a) { return '<td>' + App.esc(App.fmtDate(a.session_date)) + '</td>'; },
        function (a) { return '<td>' + App.esc(a.subject_name) + App.examTag(a) + '</td>'; },
        function (a) { return '<td>' + App.tag(a.status) + '</td>'; },
        function (a) { return '<td>' + App.esc(App.fmtTime(a.time_in)) + '</td>'; },
        function (a) { return '<td>' + App.esc(App.fmtTime(a.time_out)) + '</td>'; },
        function (a) { return '<td class="num">' + App.esc(a.minutes_late || '') + '</td>'; },
        function (a) { return '<td>' + App.esc(a.remarks || '') + '</td>'; }
      ], 'No closed classes yet.');
      document.getElementById('hResult').hidden = false;
      document.getElementById('hCsvBtn').disabled = !d.records.length;
    });
  }
  hForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var q = hForm.hQuery.value.trim();
    if (!q) { App.showMsg('hMsg', 'Type a student ID or part of a name.'); hForm.hQuery.focus(); return; }
    if (hForm.hFrom.value && hForm.hTo.value && hForm.hFrom.value > hForm.hTo.value) { App.showMsg('hMsg', '"From" must not be after "To".'); return; }
    showHistory(q);
  });
  document.getElementById('hMatches').addEventListener('click', function (e) {
    var id = e.target.getAttribute && e.target.getAttribute('data-pick');
    if (id) showHistory(id);
  });
  document.getElementById('hCsvBtn').addEventListener('click', function () {
    if (!hist) return;
    downloadCsv('attendance_history_' + hist.student.student_id + '.csv',
      [['Date', 'Subject', 'Exam', 'Status', 'Time in', 'Time out', 'Minutes late', 'Note']].concat(hist.records.map(function (a) {
        return [String(a.session_date).slice(0, 10), a.subject_name, a.exam_label || '', a.status, a.time_in || '', a.time_out || '', a.minutes_late || '', a.remarks || ''];
      })));
  });

  App.requireUser().then(function (u) { me = u; return App.api('schedules/list.php'); }).then(function (r) {
    schedules = r.ok ? r.data : [];
    App.fillSubjectSelect('schedule_id', schedules, me, schedules.length ? 'Select a subject' : 'No subjects yet');
    var want = new URLSearchParams(location.search).get('student_id');
    if (want) { hForm.hQuery.value = want; showHistory(want); document.getElementById('historyPanel').scrollIntoView(); }
    var d = new Date();
    form.date_to.value = App.today();
    d.setDate(d.getDate() - 30);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    form.date_from.value = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  });
})();
