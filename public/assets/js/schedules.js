/* Schedules (admin) / My Subjects (instructor): list, add/edit, delete, and the class list.
   Instructors add subjects they handle and change only those (can_edit from the API).
   Admins hand subjects to instructors from the list: the "Handled by" dropdown in a row,
   or tick several and "Assign" (api/schedules/assign.php, all or nothing). */
(function () {
  'use strict';
  var me = null, rows = [], students = [], instructors = [], editing = null, enrollFor = null;
  var picked = {}, shown = [];   // admin: ticked schedule_ids; rows currently listed
  var dlg = document.getElementById('dlg'), form = document.getElementById('form');
  var eDlg = document.getElementById('enrollDlg'), eForm = document.getElementById('enrollForm');

  function hhmm(t) { return String(t || '').slice(0, 5); }

  // ---- subject picker: catalog of official HCDC subjects (api/catalog/list.php), course then subject
  var courses = null, courseSubjects = {}, PROGRAM = 'BSIT';
  var subjCourse = document.getElementById('subjCourse'), subjPick = document.getElementById('subjPick');
  subjPick.addEventListener('change', function () { if (subjPick.value) App.showMsg('formMsg', ''); });   // clear "Pick the course..." once picked
  function loadCourses() {
    if (courses) return Promise.resolve(courses);
    return App.api('catalog/list.php').then(function (r) {
      courses = r.ok ? r.data.courses : [];
      subjCourse.innerHTML = courses.map(function (c) {
        return '<option value="' + App.esc(c.course_id) + '" title="' + App.esc(c.course_name) + '">' + App.esc(c.course_code + ' - ' + c.course_name) + '</option>';
      }).join('');
      return courses;
    });
  }
  function loadSubjects(courseId) {
    if (courseSubjects[courseId]) return Promise.resolve(courseSubjects[courseId]);
    return App.api('catalog/list.php?course_id=' + encodeURIComponent(courseId)).then(function (r) {
      return (courseSubjects[courseId] = r.ok ? r.data.subjects : []);
    });
  }
  function termName(s) {
    if (!s.year_level) return 'Subjects';
    return ['', '1st', '2nd', '3rd', '4th', '5th'][s.year_level] + ' year' + (s.semester ? ', ' + (s.semester === 'Summer' ? 'Summer' : s.semester + ' semester') : '');
  }
  // Fill the subject dropdown for the chosen course; first = the first option's text ('' value).
  function fillSubjects(want, first) {
    var courseId = subjCourse.value;
    subjPick.innerHTML = '<option value="">Loading...</option>';
    return loadSubjects(courseId).then(function (list) {
      if (subjCourse.value !== courseId) return;   // the course changed meanwhile
      var html = '<option value="">' + App.esc(first) + '</option>', group = null;
      list.forEach(function (s) {
        var g = termName(s);
        if (g !== group) { html += (group === null ? '' : '</optgroup>') + '<optgroup label="' + App.esc(g) + '">'; group = g; }
        html += '<option value="' + App.esc(s.subject_id) + '">' + App.esc(s.label) + '</option>';
      });
      subjPick.innerHTML = html + (group === null ? '' : '</optgroup>');
      subjPick.value = want && subjPick.querySelector('option[value="' + want + '"]') ? String(want) : '';
    });
  }
  function firstText() {
    return editing && !editing.subject_id ? 'Keep: ' + editing.subject_name + ' (not in the catalog)'
         : editing ? 'Keep: ' + editing.subject_name : 'Pick a subject...';
  }
  subjCourse.addEventListener('change', function () {
    try { localStorage.setItem('schedCourse', subjCourse.value); } catch (e) {}
    fillSubjects(editing ? editing.subject_id : null, firstText());
  });
  function isAdmin() { return me && me.role === 'admin'; }

  function load() {
    return App.api('schedules/list.php').then(function (r) {
      if (!r.ok) App.showMsg('pageMsg', r.message || 'Could not load schedules.');
      rows = r.ok ? r.data : [];
      render();
    });
  }

  function setupRole() {
    var who = document.getElementById('fWho');
    if (isAdmin()) {
      who.innerHTML = '<option value="">All instructors</option>';
      return App.api('users/list.php').then(function (r) {
        instructors = (r.ok ? r.data : []).filter(function (u) { return u.role === 'instructor'; });
        var name = function (u) { return u.instructor_name || u.username; };
        App.fillSelect(who, instructors, 'user_id', name, 'All instructors');
        who.insertAdjacentHTML('beforeend', '<option value="none">Not assigned</option>');
        App.fillSelect('instructor_id', instructors, 'user_id', name, 'Not assigned');
        App.fillSelect('bulkTo', instructors, 'user_id', name, 'Not assigned');
        document.getElementById('bulkBar').hidden = false;
        document.getElementById('pickHead').hidden = false;
      });
    }
    document.getElementById('pageTitle').textContent = 'My Subjects';
    document.getElementById('pageSub').textContent = 'Add the subjects you handle, then enroll your students. You can change only your own subjects.';
    document.getElementById('addBtn').textContent = 'Add subject';
    document.getElementById('instrField').style.display = 'none';
    who.innerHTML = '<option value="mine">My subjects</option><option value="">All subjects</option>';
    return Promise.resolve();
  }

  function render() {
    var day = document.getElementById('fDay').value, who = document.getElementById('fWho').value;
    var list = rows.filter(function (s) {
      var byWho = !who || (who === 'mine' ? s.instructor_id === me.user_id
        : who === 'none' ? s.instructor_id === null : String(s.instructor_id) === who);
      return (!day || s.day === day) && byWho;
    });
    shown = list;
    var cols = [
      function (s) { return '<td>' + App.esc(s.schedule_id) + '</td>'; },
      function (s) {
        return '<td>' + App.esc(s.subject_name) + (s.subject_id === null
          ? ' <span class="tag Late" title="Typed before the catalog: Edit and pick the official subject">Not in catalog</span>' : '') + '</td>';
      },
      function (s) { return '<td>' + App.esc(s.day) + '</td>'; },
      function (s) { return '<td>' + App.esc(App.fmtTime(s.start_time) + ' - ' + App.fmtTime(s.end_time)) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.room) + '</td>'; },
      function (s) {
        if (isAdmin()) return '<td>' + handledBySelect(s) + '</td>';
        return '<td>' + (s.instructor_name ? App.esc(s.instructor_name) : '<span style="color:#888">Not assigned</span>') + '</td>';
      },
      function (s) { return '<td class="num">' + App.esc(s.enrolled_count || 0) + '</td>'; },
      function (s) {
        if (!s.can_edit) return '<td class="actions"><span style="color:#888;font-size:12px">View only</span></td>';
        var id = App.esc(s.schedule_id);
        return '<td class="actions"><button type="button" class="small" data-enroll="' + id + '">Students</button> ' +
          '<button type="button" class="small" data-edit="' + id + '">Edit</button> ' +
          '<button type="button" class="small danger" data-del="' + id + '">Delete</button></td>';
      }
    ];
    if (isAdmin()) cols.unshift(function (s) {
      return '<td><input type="checkbox" data-pick="' + App.esc(s.schedule_id) + '"' + (picked[s.schedule_id] ? ' checked' : '') +
        ' aria-label="Select ' + App.esc(s.subject_name) + '"></td>';
    });
    App.fillTable('body', list, cols,
      who === 'mine' ? 'You have no subjects yet. Use "Add subject" to add the ones you handle.' : 'No schedules found.');
    countPicked();
  }

  // ---- admin: hand subjects to an instructor
  function handledBySelect(s) {
    var cur = s.instructor_id === null ? '' : String(s.instructor_id);
    var opts = '<option value="">Not assigned</option>' + instructors.map(function (u) {
      var v = String(u.user_id);
      return '<option value="' + App.esc(v) + '"' + (v === cur ? ' selected' : '') + '>' + App.esc(u.instructor_name || u.username) + '</option>';
    }).join('');
    return '<select class="small" data-assign="' + App.esc(s.schedule_id) + '" aria-label="Handled by, ' + App.esc(s.subject_name) +
      '" style="width:auto;padding:2px 4px">' + opts + '</select>';
  }

  function pickedIds() {
    return Object.keys(picked).filter(function (k) { return picked[k]; }).map(function (k) { return parseInt(k, 10); });
  }

  function countPicked() {
    if (!isAdmin()) return;
    var n = pickedIds().length;
    document.getElementById('pickCount').textContent = n;
    var all = document.getElementById('pickAll');
    var onShown = shown.filter(function (s) { return picked[s.schedule_id]; }).length;
    all.checked = shown.length > 0 && onShown === shown.length;
    all.indeterminate = onShown > 0 && onShown < shown.length;
  }

  // ids: schedule_ids; to: user_id or null (Not assigned). All or nothing on the server.
  function assign(ids, to) {
    return App.api('schedules/assign.php', { body: { schedule_ids: ids, instructor_id: to } }).then(function (res) {
      App.showMsg('pageMsg', res.message || (res.ok ? 'Saved.' : 'Could not assign.'), res.ok ? 'ok' : 'error');
      return load().then(function () { return res.ok; });
    });
  }

  function find(id) { return rows.filter(function (s) { return String(s.schedule_id) === String(id); })[0]; }

  function open(s) {
    editing = s || null;
    form.reset();
    App.showMsg('formMsg', '');
    var noun = isAdmin() ? 'schedule' : 'subject';
    document.getElementById('dlgTitle').textContent = (editing ? 'Edit ' : 'Add ') + noun;
    loadCourses().then(function () {
      var saved = null;
      try { saved = localStorage.getItem('schedCourse'); } catch (e) {}
      var byCode = courses.filter(function (c) { return c.course_code === PROGRAM; })[0];
      var pick = editing && editing.subject_courses && editing.subject_courses.length
        ? (editing.subject_courses.indexOf(byCode && byCode.course_id) >= 0 ? byCode.course_id : editing.subject_courses[0])
        : (saved && courses.some(function (c) { return String(c.course_id) === saved; }) ? saved : (byCode ? byCode.course_id : (courses[0] || {}).course_id));
      if (pick !== undefined) subjCourse.value = String(pick);
      return fillSubjects(editing ? editing.subject_id : null, firstText());
    });
    if (editing) {
      form.day.value = editing.day;
      form.room.value = editing.room || '';
      form.start_time.value = hhmm(editing.start_time);
      form.end_time.value = hhmm(editing.end_time);
      form.instructor_id.value = editing.instructor_id || '';
    }
    dlg.showModal();
    subjCourse.focus();
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var b = {
      day: form.day.value, room: form.room.value.trim(),
      start_time: form.start_time.value, end_time: form.end_time.value
    };
    if (subjPick.value) b.subject_id = parseInt(subjPick.value, 10);
    else if (!editing) { App.showMsg('formMsg', 'Pick the course, then the subject.'); return; }
    if (!b.start_time || !b.end_time) { App.showMsg('formMsg', 'Enter the start and end time.'); return; }
    if (b.end_time <= b.start_time) { App.showMsg('formMsg', 'End time must be later than the start time.'); return; }
    if (isAdmin() && form.instructor_id.value) b.instructor_id = parseInt(form.instructor_id.value, 10);
    if (editing) b.schedule_id = editing.schedule_id;
    App.api('schedules/save.php', { body: b }).then(function (res) {
      if (!res.ok) { App.showMsg('formMsg', res.message || 'Save failed.'); return; }
      dlg.close();
      App.showMsg('pageMsg', res.message || 'Saved.', 'ok');
      load();
    });
  });

  // ---- class list: tick many students at once; "Select all shown" works with the filter
  function shownBoxes() {
    return Array.prototype.filter.call(eForm.querySelectorAll('input[name=st]'), function (c) {
      return c.closest('label').style.display !== 'none';
    });
  }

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
    var pick = document.getElementById('enrollSec');
    pick.innerHTML = '<option value="">Tick a section...</option>';
    App.api('sections/list.php').then(function (r) {
      (r.ok ? r.data : []).forEach(function (x) {
        if (!x.student_count) return;
        var o = document.createElement('option');
        o.value = x.section_id;
        o.textContent = x.section_name + ' (' + x.student_count + ' students)';
        pick.appendChild(o);
      });
    });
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
  document.getElementById('enrollQ').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') e.preventDefault();   // a barcode scan ends with Enter: filter, do not save
  });
  document.getElementById('enrollList').addEventListener('change', countEnroll);
  // Enroll a whole block (e.g. BSIT 2A): ticks every member of the section; nobody is unticked.
  document.getElementById('enrollSec').addEventListener('change', function (e) {
    var sec = e.target.value, n = 0;
    if (!sec) return;
    var inSec = {};
    students.forEach(function (s) { if (String(s.section_id) === sec) inSec[s.student_id] = true; });
    Array.prototype.forEach.call(eForm.querySelectorAll('input[name=st]'), function (c) {
      if (inSec[c.value] && !c.checked) { c.checked = true; n++; }
    });
    App.showMsg('enrollMsg', 'Ticked ' + n + ' more student' + (n === 1 ? '' : 's') + ' from ' + e.target.selectedOptions[0].textContent.replace(/ \(.*$/, '') + '. Press Save enrollment to keep it.', 'ok');
    e.target.value = '';
    countEnroll();
  });
  document.getElementById('enrollAll').addEventListener('click', function () {
    shownBoxes().forEach(function (c) { c.checked = true; }); countEnroll();
  });
  document.getElementById('enrollNone').addEventListener('click', function () {
    shownBoxes().forEach(function (c) { c.checked = false; }); countEnroll();
  });

  Array.prototype.forEach.call(document.querySelectorAll('[data-close]'), function (b) {
    b.addEventListener('click', function () { b.closest('dialog').close(); });
  });
  document.getElementById('addBtn').addEventListener('click', function () { open(null); });
  document.getElementById('fDay').addEventListener('change', render);
  document.getElementById('fWho').addEventListener('change', render);
  document.getElementById('body').addEventListener('change', function (e) {
    var t = e.target, id;
    if ((id = t.getAttribute('data-pick'))) { picked[id] = t.checked; countPicked(); }
    else if ((id = t.getAttribute('data-assign'))) {
      t.disabled = true;   // load() redraws the row with the saved value, or the old one on failure
      assign([parseInt(id, 10)], t.value ? parseInt(t.value, 10) : null);
    }
  });
  document.getElementById('pickAll').addEventListener('change', function (e) {
    shown.forEach(function (s) { picked[s.schedule_id] = e.target.checked; });
    render();
  });
  document.getElementById('bulkBtn').addEventListener('click', function () {
    var ids = pickedIds(), sel = document.getElementById('bulkTo');
    if (!ids.length) { App.showMsg('pageMsg', 'Tick the subjects to assign first.'); return; }
    var to = sel.value ? parseInt(sel.value, 10) : null;
    var who = to === null ? 'Not assigned' : sel.options[sel.selectedIndex].text;
    App.confirm('Set ' + ids.length + ' subject' + (ids.length === 1 ? '' : 's') + ' to "' + who + '"? ' +
      'If any of them clashes with another class of that instructor, nothing is changed. ' +
      'Instructors who already started a session of these subjects keep that session.').then(function (yes) {
      if (!yes) return;
      assign(ids, to).then(function (ok) { if (ok) { picked = {}; render(); } });
    });
  });
  document.getElementById('body').addEventListener('click', function (e) {
    var t = e.target, id;
    if ((id = t.getAttribute('data-edit'))) open(find(id));
    else if ((id = t.getAttribute('data-enroll'))) openEnroll(find(id));
    else if ((id = t.getAttribute('data-del'))) {
      var s = find(id);
      App.confirm('Delete "' + s.subject_name + '" (' + s.day + ')? Enrollments are removed too. A subject that already has class sessions cannot be deleted (ON DELETE RESTRICT).').then(function (yes) {
        if (!yes) return;
        App.api('schedules/delete.php', { body: { schedule_id: s.schedule_id } }).then(function (res) {
          if (!res.ok) { App.showMsg('pageMsg', res.message || 'Delete failed.'); return; }
          App.showMsg('pageMsg', 'Deleted.', 'ok');
          load();
        });
      });
    }
  });

  App.requireUser().then(function (u) {
    me = u;
    me.user_id = parseInt(u.user_id, 10);
    return setupRole();
  }).then(load);
})();
