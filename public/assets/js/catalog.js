/* Courses & Subjects (admin): the catalog of official HCDC programs and subjects.
   api/catalog/list.php, course_save.php, course_delete.php, subject_save.php, subject_delete.php */
(function () {
  'use strict';
  var courses = [], subjects = [], editingCourse = null, editingSubject = null;
  var sel = document.getElementById('course');
  var courseDlg = document.getElementById('courseDlg'), subjDlg = document.getElementById('subjDlg');

  function current() { return courses.filter(function (c) { return String(c.course_id) === sel.value; })[0] || null; }
  function term(s) {
    if (!s.year_level) return s.semester || '-';
    return ['', '1st', '2nd', '3rd', '4th', '5th'][s.year_level] + ' year' + (s.semester ? ', ' + (s.semester === 'Summer' ? 'Summer' : s.semester + ' sem') : '');
  }
  function units(s) { var u = Number(s.units).toFixed(1); return s.credited ? u : '(' + u + ')'; }

  function loadCourses(keep) {
    return App.api('catalog/list.php').then(function (r) {
      if (!r.ok) { App.showMsg('pageMsg', r.message || 'Could not load the courses.'); return; }
      courses = r.data.courses;
      var want = keep || sel.value || (courses.filter(function (c) { return c.course_code === 'BSIT'; })[0] || courses[0] || {}).course_id;
      sel.innerHTML = courses.map(function (c) {
        return '<option value="' + App.esc(c.course_id) + '">' + App.esc(c.course_code + ' - ' + c.course_name) + '</option>';
      }).join('');
      if (want !== undefined && courses.some(function (c) { return String(c.course_id) === String(want); })) sel.value = String(want);
      return loadSubjects();
    });
  }

  function loadSubjects() {
    var c = current();
    if (!c) { subjects = []; render(); return Promise.resolve(); }
    return App.api('catalog/list.php?course_id=' + encodeURIComponent(c.course_id)).then(function (r) {
      subjects = r.ok ? r.data.subjects : [];
      render();
    });
  }

  function render() {
    var c = current();
    document.getElementById('courseInfo').textContent = c
      ? c.course_code + ': ' + c.course_name + ' - ' + c.subject_count + ' subject' + (c.subject_count === 1 ? '' : 's') +
        ', ' + c.section_count + ' section' + (c.section_count === 1 ? '' : 's')
      : 'No courses yet. Press Add course.';
    var q = document.getElementById('q').value.trim().toLowerCase();
    var list = subjects.filter(function (s) { return !q || (s.subject_code + ' ' + s.title).toLowerCase().indexOf(q) >= 0; });
    App.fillTable('body', list, [
      function (s) { return '<td class="mono">' + App.esc(s.subject_code) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.title) + '</td>'; },
      function (s) { return '<td class="num"' + (s.credited ? '' : ' title="Non-credit"') + '>' + App.esc(units(s)) + '</td>'; },
      function (s) { return '<td>' + App.esc(term(s)) + '</td>'; },
      function (s) { return '<td class="num">' + App.esc(s.schedule_count) + '</td>'; },
      function (s) {
        var id = App.esc(s.subject_id);
        return '<td class="actions"><button type="button" class="small" data-edit="' + id + '">Edit</button> ' +
          '<button type="button" class="small danger" data-remove="' + id + '">Remove</button></td>';
      }
    ], q ? 'No subject matches.' : 'No subjects in this course yet. Press Add subject.');
  }

  // ---- courses
  function openCourse(c) {
    editingCourse = c || null;
    App.showMsg('courseMsg', '');
    document.getElementById('courseTitle').textContent = c ? 'Edit course ' + c.course_code : 'Add course';
    document.getElementById('course_code').value = c ? c.course_code : '';
    document.getElementById('course_name').value = c ? c.course_name : '';
    courseDlg.showModal();
    document.getElementById(c ? 'course_name' : 'course_code').focus();
  }
  document.getElementById('addCourse').addEventListener('click', function () { openCourse(null); });
  document.getElementById('editCourse').addEventListener('click', function () { if (current()) openCourse(current()); });
  document.getElementById('courseForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var b = { course_code: document.getElementById('course_code').value.trim().toUpperCase(),
              course_name: document.getElementById('course_name').value.trim() };
    if (!/^[A-Z]{2,10}$/.test(b.course_code)) { App.showMsg('courseMsg', 'Code must be 2 to 10 capital letters, e.g. BSIT.'); return; }
    if (b.course_name.length < 3) { App.showMsg('courseMsg', 'Enter the course name.'); return; }
    if (editingCourse) b.course_id = editingCourse.course_id;
    App.api('catalog/course_save.php', { body: b }).then(function (res) {
      if (!res.ok) { App.showMsg('courseMsg', res.message || 'Save failed.'); return; }
      courseDlg.close();
      App.showMsg('pageMsg', res.message || 'Saved.', 'ok');
      loadCourses(res.data && res.data.course_id);
    });
  });
  document.getElementById('delCourse').addEventListener('click', function () {
    var c = current();
    if (!c) return;
    App.confirm('Delete course ' + c.course_code + ' (' + c.course_name + ')? Its list of ' + c.subject_count +
                ' subjects goes too; the subjects themselves stay in the catalog. A course with sections cannot be deleted.').then(function (yes) {
      if (!yes) return;
      App.api('catalog/course_delete.php', { body: { course_id: c.course_id } }).then(function (res) {
        if (!res.ok) { App.showMsg('pageMsg', res.message || 'Delete failed.'); return; }
        App.showMsg('pageMsg', res.message || 'Deleted.', 'ok');
        sel.value = '';
        loadCourses();
      });
    });
  });

  // ---- subjects
  function openSubject(s) {
    var c = current();
    if (!c) return;
    editingSubject = s || null;
    App.showMsg('subjMsg', '');
    document.getElementById('subjTitle').textContent = s ? 'Edit subject ' + s.subject_code : 'Add subject to ' + c.course_code;
    document.getElementById('subject_code').value = s ? s.subject_code : '';
    document.getElementById('subject_title').value = s ? s.title : '';
    document.getElementById('units').value = s ? s.units : 3;
    document.getElementById('noncredit').checked = s ? !s.credited : false;
    document.getElementById('year_level').value = s && s.year_level ? String(s.year_level) : '';
    document.getElementById('semester').value = s && s.semester ? s.semester : '';
    document.getElementById('subjDelete').style.display = s ? '' : 'none';
    document.getElementById('subjHint').textContent = s
      ? 'Code, title and units change in every course that lists this subject' +
        (s.schedule_count ? ', and its ' + s.schedule_count + ' schedule(s) show the new name' : '') + '. Year and semester are for ' + c.course_code + ' only.'
      : 'A subject with the same code and title already in the catalog (e.g. a GE subject of another course) is reused.';
    subjDlg.showModal();
    document.getElementById('subject_code').focus();
  }
  document.getElementById('addSubject').addEventListener('click', function () { openSubject(null); });
  document.getElementById('subjForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var c = current();
    var b = { course_id: c.course_id,
              subject_code: document.getElementById('subject_code').value.trim(),
              title: document.getElementById('subject_title').value.trim(),
              units: document.getElementById('units').value,
              credited: !document.getElementById('noncredit').checked,
              year_level: document.getElementById('year_level').value || null,
              semester: document.getElementById('semester').value || null };
    if (b.subject_code.length < 2) { App.showMsg('subjMsg', 'Enter the subject code, e.g. IM 101.'); return; }
    if (b.title.length < 2) { App.showMsg('subjMsg', 'Enter the subject title.'); return; }
    if (b.units === '' || isNaN(b.units) || b.units < 0 || b.units > 60) { App.showMsg('subjMsg', 'Units must be 0 to 60.'); return; }
    if (editingSubject) b.subject_id = editingSubject.subject_id;
    App.api('catalog/subject_save.php', { body: b }).then(function (res) {
      if (!res.ok) { App.showMsg('subjMsg', res.message || 'Save failed.'); return; }
      subjDlg.close();
      App.showMsg('pageMsg', res.message || 'Saved.', 'ok');
      loadCourses(c.course_id);
    });
  });
  document.getElementById('subjDelete').addEventListener('click', function () {
    var s = editingSubject;
    if (!s) return;
    App.confirm('Delete ' + s.subject_code + ' ' + s.title + ' from the catalog and from every course? A subject used by a schedule cannot be deleted.').then(function (yes) {
      if (!yes) return;
      App.api('catalog/subject_delete.php', { body: { subject_id: s.subject_id } }).then(function (res) {
        if (!res.ok) { App.showMsg('subjMsg', res.message || 'Delete failed.'); return; }
        subjDlg.close();
        App.showMsg('pageMsg', res.message || 'Deleted.', 'ok');
        loadCourses(current() && current().course_id);
      });
    });
  });

  document.getElementById('body').addEventListener('click', function (e) {
    var id = e.target.getAttribute('data-edit') || e.target.getAttribute('data-remove');
    if (!id) return;
    var s = subjects.filter(function (x) { return String(x.subject_id) === id; })[0], c = current();
    if (e.target.hasAttribute('data-edit')) { openSubject(s); return; }
    App.confirm('Remove ' + s.subject_code + ' ' + s.title + ' from ' + c.course_code + '? It stays in the catalog (other courses and schedules keep it).').then(function (yes) {
      if (!yes) return;
      App.api('catalog/subject_delete.php', { body: { subject_id: s.subject_id, course_id: c.course_id } }).then(function (res) {
        if (!res.ok) { App.showMsg('pageMsg', res.message || 'Remove failed.'); return; }
        App.showMsg('pageMsg', res.message || 'Removed.', 'ok');
        loadCourses(c.course_id);
      });
    });
  });

  sel.addEventListener('change', loadSubjects);
  document.getElementById('q').addEventListener('input', render);
  Array.prototype.forEach.call(document.querySelectorAll('[data-close]'), function (b) {
    b.addEventListener('click', function () { document.getElementById(b.getAttribute('data-close')).close(); });
  });

  App.requireUser().then(function () { return loadCourses(); });
})();
