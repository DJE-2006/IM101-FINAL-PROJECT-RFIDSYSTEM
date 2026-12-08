/* Schedules: list, add/edit, delete, and manage enrolled students. */
(function () {
  'use strict';
  var rows = [], students = [], editing = null, enrollFor = null;
  var dlg = document.getElementById('dlg'), form = document.getElementById('form');
  var eDlg = document.getElementById('enrollDlg'), eForm = document.getElementById('enrollForm');

  function hhmm(t) { return String(t || '').slice(0, 5); }

  function load() {
    return App.api('schedules/list.php').then(function (r) {
      if (!r.ok) App.showMsg('pageMsg', r.message || 'Could not load schedules.');
      rows = r.ok ? r.data : [];
      render();
    });
  }

  function render() {
    var day = document.getElementById('fDay').value;
    App.fillTable('body', rows.filter(function (s) { return !day || s.day === day; }), [
      function (s) { return '<td>' + App.esc(s.schedule_id) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.subject_name) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.day) + '</td>'; },
      function (s) { return '<td>' + App.esc(App.fmtTime(s.start_time) + ' - ' + App.fmtTime(s.end_time)) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.room) + '</td>'; },
      function (s) { return '<td class="num">' + App.esc(s.enrolled_count || 0) + '</td>'; },
      function (s) {
        var id = App.esc(s.schedule_id);
        return '<td class="actions"><button type="button" class="small" data-enroll="' + id + '">Students</button> ' +
          '<button type="button" class="small" data-edit="' + id + '">Edit</button> ' +
          '<button type="button" class="small danger" data-del="' + id + '">Delete</button></td>';
      }
    ], 'No schedules found.');
  }

  function find(id) { return rows.filter(function (s) { return String(s.schedule_id) === String(id); })[0]; }

  function open(s) {
    editing = s || null;
    form.reset();
    App.showMsg('formMsg', '');
    document.getElementById('dlgTitle').textContent = editing ? 'Edit schedule' : 'Add schedule';
    if (editing) {
      form.subject_name.value = editing.subject_name;
      form.day.value = editing.day;
      form.room.value = editing.room || '';
      form.start_time.value = hhmm(editing.start_time);
      form.end_time.value = hhmm(editing.end_time);
    }
    dlg.showModal();
    form.subject_name.focus();
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var b = {
      subject_name: form.subject_name.value.trim(), day: form.day.value, room: form.room.value.trim(),
      start_time: form.start_time.value, end_time: form.end_time.value
    };
    if (b.subject_name.length < 2) { App.showMsg('formMsg', 'Enter the subject name.'); return; }
    if (!b.start_time || !b.end_time) { App.showMsg('formMsg', 'Enter the start and end time.'); return; }
    if (b.end_time <= b.start_time) { App.showMsg('formMsg', 'End time must be later than the start time.'); return; }
    if (editing) b.schedule_id = editing.schedule_id;
    App.api('schedules/save.php', { body: b }).then(function (res) {
      if (!res.ok) { App.showMsg('formMsg', res.message || 'Save failed.'); return; }
      dlg.close();
      App.showMsg('pageMsg', editing ? 'Schedule updated.' : 'Schedule added.', 'ok');
      load();
    });
  });

  function renderEnroll() {
    var q = document.getElementById('enrollQ').value.trim().toLowerCase();
    var checked = {};
    Array.prototype.forEach.call(eForm.querySelectorAll('input[name=st]'), function (c) { checked[c.value] = c.checked; });
    document.getElementById('enrollList').innerHTML = students.map(function (s) {
      var id = String(s.student_id);
      var on = id in checked ? checked[id] : (s.schedule_ids || []).map(String).indexOf(String(enrollFor.schedule_id)) >= 0;
      var hide = q && (id + ' ' + s.student_name).toLowerCase().indexOf(q) < 0;
      return '<label' + (hide ? ' style="display:none"' : '') + '><input type="checkbox" name="st" value="' + App.esc(id) + '"' + (on ? ' checked' : '') + '> ' +
        App.esc(s.student_name) + ' <span style="color:#888">(' + App.esc(id) + ')</span></label>';
    }).join('') || '<span style="color:#888">No students yet.</span>';
    countEnroll();
  }
  function countEnroll() {
    document.getElementById('enrollCount').textContent = eForm.querySelectorAll('input[name=st]:checked').length + ' selected.';
  }

  function openEnroll(s) {
    enrollFor = s;
    App.showMsg('enrollMsg', '');
    document.getElementById('enrollTitle').textContent = 'Students in ' + s.subject_name + ' (' + s.day + ')';
    document.getElementById('enrollQ').value = '';
    document.getElementById('enrollList').innerHTML = 'Loading...';
    eDlg.showModal();
    App.api('students/list.php').then(function (r) {
      students = r.ok ? r.data : [];
      document.getElementById('enrollList').innerHTML = '';
      renderEnroll();
    });
  }

  eForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var ids = Array.prototype.map.call(eForm.querySelectorAll('input[name=st]:checked'), function (c) { return parseInt(c.value, 10); });
    App.api('schedules/enroll.php', { body: { schedule_id: enrollFor.schedule_id, student_ids: ids } }).then(function (res) {
      if (!res.ok) { App.showMsg('enrollMsg', res.message || 'Could not save enrollment.'); return; }
      eDlg.close();
      App.showMsg('pageMsg', res.message || 'Enrollment saved.', 'ok');
      load();
    });
  });
  document.getElementById('enrollQ').addEventListener('input', renderEnroll);
  document.getElementById('enrollList').addEventListener('change', countEnroll);

  Array.prototype.forEach.call(document.querySelectorAll('[data-close]'), function (b) {
    b.addEventListener('click', function () { b.closest('dialog').close(); });
  });
  document.getElementById('addBtn').addEventListener('click', function () { open(null); });
  document.getElementById('fDay').addEventListener('change', render);
  document.getElementById('body').addEventListener('click', function (e) {
    var t = e.target, id;
    if ((id = t.getAttribute('data-edit'))) open(find(id));
    else if ((id = t.getAttribute('data-enroll'))) openEnroll(find(id));
    else if ((id = t.getAttribute('data-del'))) {
      var s = find(id);
      App.confirm('Delete schedule "' + s.subject_name + '" (' + s.day + ')? Enrollments are removed too. A schedule that already has class sessions cannot be deleted (ON DELETE RESTRICT).').then(function (yes) {
        if (!yes) return;
        App.api('schedules/delete.php', { body: { schedule_id: s.schedule_id } }).then(function (res) {
          if (!res.ok) { App.showMsg('pageMsg', res.message || 'Delete failed.'); return; }
          App.showMsg('pageMsg', 'Schedule deleted.', 'ok');
          load();
        });
      });
    }
  });

  App.requireUser().then(load);
})();
