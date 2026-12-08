/* Attendance report (sp_attendance_report) with CSV export and print. */
(function () {
  'use strict';
  var rows = [], current = null, schedules = [];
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
    if (!p.schedule_id) { App.showMsg('pageMsg', 'Select a schedule.'); return; }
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
  document.getElementById('csvBtn').addEventListener('click', function () {
    var head = ['Student ID', 'Name', 'Present', 'Late', 'Absent', 'Minutes late', 'Attendance rate (%)', 'At risk'];
    var lines = [head].concat(rows.map(function (r) {
      return [r.student_id, r.student_name, r.present, r.late, r.absent, r.minutes_late || 0, rate(r).toFixed(2), r.at_risk ? 'Yes' : 'No'];
    })).map(function (cols) {
      return cols.map(function (c) { c = String(c === null || c === undefined ? '' : c); return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(',');
    });
    var blob = new Blob([lines.join('\r\n')], { type: 'text/csv' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'attendance_report_' + current.schedule_id + '_' + current.date_from + '_' + current.date_to + '.csv';
    document.body.appendChild(a); a.click(); a.remove();
  });

  App.requireUser().then(function () { return App.api('schedules/list.php'); }).then(function (r) {
    schedules = r.ok ? r.data : [];
    App.fillSelect('schedule_id', schedules, 'schedule_id', App.scheduleLabel, 'Select a schedule');
    var d = new Date();
    form.date_to.value = App.today();
    d.setDate(d.getDate() - 30);
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    form.date_from.value = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  });
})();
