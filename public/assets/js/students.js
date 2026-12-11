/* Students: list, search, add (txn_register_student), edit, delete, make sections. */
(function () {
  'use strict';
  var students = [], schedules = {}, scheduleRows = [], sections = [], editing = null;
  var wantSec = new URLSearchParams(location.search).get('section') || '';   // link from the Sections page
  var picked = {}, shown = [];   // bulk selection (student_id -> true), rows currently listed
  var dlg = document.getElementById('dlg'), form = document.getElementById('form');

  function load() {
    return Promise.all([App.api('students/list.php'), App.api('schedules/list.php'), App.api('sections/list.php'),
                        App.api('catalog/list.php')]).then(function (r) {
      if (!r[0].ok) { App.showMsg('pageMsg', r[0].message || 'Could not load students.'); students = []; }
      else students = r[0].data;
      var exists = {};
      students.forEach(function (s) { exists[s.student_id] = true; });
      Object.keys(picked).forEach(function (id) { if (!exists[id]) delete picked[id]; });   // deleted meanwhile
      scheduleRows = r[1].ok ? r[1].data : [];
      schedules = {};
      scheduleRows.forEach(function (s) { schedules[s.schedule_id] = s; });
      var keep = document.getElementById('fSched').value;
      App.fillSelect('fSched', scheduleRows, 'schedule_id', App.scheduleLabel, 'All schedules');
      document.getElementById('fSched').value = keep;
      sections = r[2].ok ? r[2].data : [];
      courses = r[3].ok ? r[3].data.courses : [];
      fillPrograms(document.getElementById('secProgram'), document.getElementById('secProgram').value || PROGRAM);
      var fSec = document.getElementById('fSec'), keepSec = wantSec || fSec.value;
      wantSec = '';
      fSec.innerHTML = '<option value="">All sections</option><option value="none">No section</option>' + sectionOptions();
      fSec.value = keepSec;
      if (fSec.value !== keepSec) fSec.value = '';
      render();
    });
  }

  // Section on the student form: program + year + letter dropdowns (BSIT, 1st year, A = BSIT 1A),
  // sent as "BSIT 1A" (api/students/create.php and update.php make a new section when needed).
  // PROGRAM must match SECTION_PROGRAM in includes/sections.php.
  var PROGRAM = 'BSIT', SECTION_MAX = 45, LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'.split('');
  var YEARS = ['1st year', '2nd year', '3rd year', '4th year', '5th year'];
  var courses = [];   // catalog courses (api/catalog/list.php): the programs a section can have
  // Program options: every catalog course code (the full name shows on hover).
  function fillPrograms(selEl, want) {
    var list = courses.length ? courses : [{ course_code: PROGRAM, course_name: '' }];
    selEl.innerHTML = list.map(function (c) {
      return '<option value="' + App.esc(c.course_code) + '" title="' + App.esc(c.course_name) + '">' + App.esc(c.course_code) + '</option>';
    }).join('');
    selEl.value = list.some(function (c) { return c.course_code === want; }) ? want : list[0].course_code;
  }
  var stuProg = document.getElementById('stuProg'), stuYear = document.getElementById('stuYear'), stuLetter = document.getElementById('stuLetter');

  function sectionByName(name) { return sections.filter(function (x) { return x.section_name === name; })[0] || null; }

  // Letter options for the picked program and year, with each section's size; a full one is
  // disabled unless it is the student's own section.
  function fillLetters(want) {
    var year = stuYear.value;
    stuProg.disabled = stuLetter.disabled = !year;
    if (!year) { stuLetter.innerHTML = '<option value="">-</option>'; return; }
    var own = editing ? editing.section_name : null, firstFree = null;
    stuLetter.innerHTML = LETTERS.map(function (L) {
      var name = stuProg.value + ' ' + year + L, x = sectionByName(name);
      var full = x && x.student_count >= (x.max || SECTION_MAX) && name !== own;
      if (!full && firstFree === null) firstFree = L;
      var label = year + L + (x ? ' (' + x.student_count + '/' + (x.max || SECTION_MAX) + (full ? ', full' : '') + ')' : ' (new)');
      return '<option value="' + L + '"' + (full ? ' disabled' : '') + '>' + App.esc(label) + '</option>';
    }).join('');
    var opt = want && stuLetter.querySelector('option[value="' + want + '"]:not([disabled])');
    stuLetter.value = opt ? want : (firstFree || '');
  }

  // Fill the three dropdowns; sec = the student's current section row (or null).
  function setSection(sec) {
    fillPrograms(stuProg, sec ? sec.program : PROGRAM);
    stuYear.innerHTML = '<option value="">No section</option>' + YEARS.map(function (y, i) {
      return '<option value="' + (i + 1) + '">' + y + '</option>';
    }).join('');
    stuYear.value = sec ? String(sec.year_level) : '';
    fillLetters(sec ? sec.section_name.slice(-1) : 'A');
  }

  function pickedSection() {
    return stuYear.value && stuLetter.value ? stuProg.value + ' ' + stuYear.value + stuLetter.value : '';
  }
  stuYear.addEventListener('change', function () { fillLetters(stuLetter.value || 'A'); });
  stuProg.addEventListener('change', function () { fillLetters(stuLetter.value); });

  function sectionOptions() {
    return sections.map(function (x) {
      return '<option value="' + App.esc(x.section_id) + '">' + App.esc(x.section_name) + ' (' + App.esc(x.student_count) + '/' + App.esc(x.max) + ')</option>';
    }).join('');
  }

  function render() {
    var q = document.getElementById('q').value.trim().toLowerCase();
    var sid = document.getElementById('fSched').value, sec = document.getElementById('fSec').value;
    var rows = students.filter(function (s) {
      var hit = !q || String(s.student_id).indexOf(q) >= 0 || String(s.student_name).toLowerCase().indexOf(q) >= 0 ||
        String(s.rfid_uid || '').toLowerCase().indexOf(q) >= 0;
      var inSched = !sid || (s.schedule_ids || []).map(String).indexOf(sid) >= 0;
      var inSec = !sec || (sec === 'none' ? s.section_id === null : String(s.section_id) === sec);
      return hit && inSched && inSec;
    });
    document.getElementById('count').textContent = rows.length + ' of ' + students.length + ' students';
    shown = rows;
    App.fillTable('body', rows, [
      function (s) {
        var id = App.esc(s.student_id);
        return '<td class="pick"><input type="checkbox" data-pick="' + id + '"' + (picked[s.student_id] ? ' checked' : '') +
          ' aria-label="Select ' + App.esc(s.student_name) + '"></td>';
      },
      function (s) { return '<td>' + App.esc(s.student_id) + '</td>'; },
      function (s) { return '<td>' + App.esc(s.student_name) + '</td>'; },
      function (s) { return s.section_name ? '<td>' + App.esc(s.section_name) + '</td>' : '<td><span style="color:#888">None</span></td>'; },
      function (s) {
        return s.rfid_uid ? '<td class="mono">' + App.esc(s.rfid_uid) + '</td>'
          : '<td><span class="tag NoCard" title="Checks in by scanning the ID card barcode">No card</span></td>';
      },
      function (s) {
        var ids = s.schedule_ids || [];
        var full = ids.map(function (id) { return schedules[id] ? App.scheduleLabel(schedules[id]) : '#' + id; });
        var codes = ids.map(function (id) { return schedules[id] ? String(schedules[id].subject_name).split(' ')[0] : '#' + id; });
        return '<td title="' + App.esc(full.join('; ')) + '">' + (codes.length ? App.esc(codes.join(', ')) : '<span style="color:#888">None</span>') + '</td>';
      },
      function (s) {
        return '<td class="actions"><a class="btn small" href="reports.php?student_id=' + encodeURIComponent(s.student_id) + '" title="Attendance history">History</a> ' +
          '<button type="button" class="small" data-edit="' + App.esc(s.student_id) + '">Edit</button> ' +
          '<button type="button" class="small danger" data-del="' + App.esc(s.student_id) + '">Delete</button></td>';
      }
    ], 'No students found.');
    updateBulk();
  }

  // ---- select many students, then add them all to one class (enroll.php mode 'add')
  function pickedIds() { return Object.keys(picked).map(Number); }
  function updateBulk() {
    var n = pickedIds().length, all = document.getElementById('pickAll');
    document.getElementById('bulkBar').hidden = n === 0;
    document.getElementById('pickCount').textContent = n + ' student' + (n === 1 ? '' : 's') + ' selected';
    var on = shown.filter(function (s) { return picked[s.student_id]; }).length;
    all.checked = shown.length > 0 && on === shown.length;
    all.indeterminate = on > 0 && on < shown.length;
  }
  document.getElementById('pickAll').addEventListener('change', function (e) {
    shown.forEach(function (s) { if (e.target.checked) picked[s.student_id] = true; else delete picked[s.student_id]; });
    render();
  });
  document.getElementById('bulkClear').addEventListener('click', function () { picked = {}; render(); });

  var bulkDlg = document.getElementById('bulkDlg'), bulkForm = document.getElementById('bulkForm');
  document.getElementById('bulkAdd').addEventListener('click', function () {
    App.showMsg('bulkMsg', '');
    App.fillSelect('bulkSched', scheduleRows, 'schedule_id', function (s) {
      return App.scheduleLabel(s) + (s.instructor_name ? ' - ' + s.instructor_name : '') + ' [' + (s.enrolled_count || 0) + ' enrolled]';
    }, 'Select a class');
    var keep = document.getElementById('fSched').value;
    if (keep) document.getElementById('bulkSched').value = keep;
    document.getElementById('bulkList').innerHTML = students.filter(function (s) { return picked[s.student_id]; }).map(function (s) {
      return '<div>' + App.esc(s.student_name) + ' <span style="color:#888">(' + App.esc(s.student_id) + ')</span></div>';
    }).join('');
    document.getElementById('bulkSave').textContent = 'Add ' + pickedIds().length + ' to class';
    bulkDlg.showModal();
  });
  document.getElementById('bulkCancel').addEventListener('click', function () { bulkDlg.close(); });
  bulkForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var sid = document.getElementById('bulkSched').value;
    if (!sid) { App.showMsg('bulkMsg', 'Choose the class to add the students to.'); return; }
    var btn = document.getElementById('bulkSave');
    btn.disabled = true;
    App.api('schedules/enroll.php', { body: { schedule_id: parseInt(sid, 10), student_ids: pickedIds(), mode: 'add' } }).then(function (res) {
      btn.disabled = false;
      if (!res.ok) { App.showMsg('bulkMsg', res.message || 'Could not add the students.'); return; }
      bulkDlg.close();
      picked = {};
      var s = schedules[sid];
      App.showMsg('pageMsg', (res.message || 'Students added') + (s ? ' (' + s.subject_name + ', ' + s.day + ').' : '.'), 'ok');
      load();
    });
  });

  // ---- section maker: the picked students go into new sections of at most 45 (api/sections/make.php)
  var secDlg = document.getElementById('secDlg'), secAsk = 0;
  function secBody(preview) {
    return { program: document.getElementById('secProgram').value,
             year_level: parseInt(document.getElementById('secYear').value, 10),
             student_ids: pickedIds(), preview: preview };
  }
  function secPreview() {
    var btn = document.getElementById('secSave'), plan = document.getElementById('secPlan'), ask = ++secAsk;
    btn.disabled = true;
    App.showMsg('secMsg', '');
    var body = secBody(true);
    if (!/^[A-Z]{2,10}$/.test(body.program)) { plan.innerHTML = ''; App.showMsg('secMsg', 'Program must be 2 to 10 letters, e.g. BSIT.'); return; }
    plan.innerHTML = 'Working out the sections...';
    App.api('sections/make.php', { body: body }).then(function (res) {
      if (ask !== secAsk) return;   // an older preview answered after a newer one was asked
      if (!res.ok) { plan.innerHTML = ''; App.showMsg('secMsg', res.message || 'Could not plan the sections.'); return; }
      plan.innerHTML = res.data.sections.map(function (x) {
        return '<div><b>' + App.esc(x.section_name) + '</b>: ' + App.esc(x.student_count) + ' students <span style="color:#888">(' +
          App.esc(x.first) + ' to ' + App.esc(x.last) + ')</span></div>';
      }).join('');
      btn.textContent = 'Make ' + res.data.sections.length + ' section' + (res.data.sections.length === 1 ? '' : 's');
      btn.disabled = false;
    });
  }
  document.getElementById('bulkSec').addEventListener('click', function () {
    document.getElementById('secTitle').textContent = 'Make sections for ' + pickedIds().length + ' student' + (pickedIds().length === 1 ? '' : 's');
    secDlg.showModal();
    secPreview();
  });
  document.getElementById('secProgram').addEventListener('change', secPreview);
  document.getElementById('secYear').addEventListener('change', secPreview);
  document.getElementById('secCancel').addEventListener('click', function () { secDlg.close(); });
  document.getElementById('secForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = document.getElementById('secSave');
    if (btn.disabled) return;
    btn.disabled = true;
    App.api('sections/make.php', { body: secBody(false) }).then(function (res) {
      if (!res.ok) { btn.disabled = false; App.showMsg('secMsg', res.message || 'Could not make the sections.'); return; }
      secDlg.close();
      picked = {};
      App.showMsg('pageMsg', (res.message || 'Sections made') + '.', 'ok');
      load();
    });
  });

  function open(student) {
    editing = student || null;
    form.reset();
    App.showMsg('formMsg', '');
    document.getElementById('dlgTitle').textContent = editing ? 'Edit student' : 'Add student';
    form.student_id.readOnly = !!editing;
    document.getElementById('schedField').style.display = editing ? 'none' : '';
    setSection(editing && editing.section_id !== null
      ? sections.filter(function (x) { return x.section_id === editing.section_id; })[0] || null : null);
    if (editing) {
      form.student_id.value = editing.student_id;
      form.student_name.value = editing.student_name;
      form.rfid_uid.value = editing.rfid_uid || '';
    } else {
      document.getElementById('schedList').innerHTML = scheduleRows.length ? scheduleRows.map(function (s) {
        return '<label><input type="checkbox" name="sched" value="' + App.esc(s.schedule_id) + '"> ' + App.esc(App.scheduleLabel(s)) + '</label>';
      }).join('') : '<span style="color:#888">No schedules yet. Add them on the Schedules page.</span>';
    }
    dlg.showModal();
    (editing ? form.student_name : form.student_id).focus();
  }

  function validate() {
    var id = form.student_id.value.trim(), name = form.student_name.value.trim(), uid = form.rfid_uid.value.trim().toUpperCase();
    if (!/^[0-9]{1,10}$/.test(id) || parseInt(id, 10) <= 0) return 'Student ID must be a positive number.';
    if (name.length < 2) return 'Enter the student\'s full name.';
    if (uid && !/^[0-9A-F]{4,50}$/.test(uid)) return 'RFID UID must be 4-50 hexadecimal characters (0-9, A-F), or left empty.';
    if (uid && uid === id) return BARCODE_IN_UID;
    if (stuYear.value && !stuLetter.value) return 'Every section of that year is full: pick another year, or "No section".';
    return null;
  }

  var BARCODE_IN_UID = 'The card UID is the same as the student ID: that is the ID barcode, not the RFID card. Clear it and tap the RFID card, or leave it empty.';

  // A USB barcode scanner types the number on the ID card and presses Enter. Some send
  // start/stop characters too (e.g. *59841389*), so keep only the digits.
  function digitsOnly() {
    var v = form.student_id.value, d = v.replace(/\D/g, '');
    if (d !== v) form.student_id.value = d;
    return d;
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var err = validate();
    if (err) { App.showMsg('formMsg', err); return; }
    var body = {
      student_id: parseInt(form.student_id.value.trim(), 10),
      student_name: form.student_name.value.trim(),
      rfid_uid: form.rfid_uid.value.trim().toUpperCase(),
      section: pickedSection()
    };
    var path = 'students/update.php';
    if (!editing) {
      path = 'students/create.php';
      body.schedule_ids = Array.prototype.map.call(form.querySelectorAll('input[name=sched]:checked'), function (c) { return parseInt(c.value, 10); });
    }
    var btn = document.getElementById('saveBtn');
    btn.disabled = true;
    App.api(path, { body: body }).then(function (res) {
      btn.disabled = false;
      if (!res.ok) { App.showMsg('formMsg', res.message || 'Save failed.'); return; }
      dlg.close();
      var proof = res.data && res.data.result;
      App.showMsg('pageMsg', proof || (editing ? 'Student updated.' : 'Student added.'), 'ok');
      load();
    });
  });

  document.getElementById('addBtn').addEventListener('click', function () { open(null); });
  document.getElementById('cancelBtn').addEventListener('click', function () { dlg.close(); });
  document.getElementById('q').addEventListener('input', render);
  document.getElementById('fSched').addEventListener('change', render);
  document.getElementById('fSec').addEventListener('change', render);
  form.rfid_uid.addEventListener('keydown', function (e) {
    // USB readers type the UID then Enter; keep Enter from submitting half a form.
    if (e.key !== 'Enter') return;
    e.preventDefault();
    var uid = form.rfid_uid.value.trim().toUpperCase();
    if (uid && uid === form.student_id.value.trim()) { App.showMsg('formMsg', BARCODE_IN_UID); form.rfid_uid.select(); return; }
    App.showMsg('formMsg', '');
    form.student_name.focus();
  });
  form.student_id.addEventListener('input', digitsOnly);
  form.student_id.addEventListener('keydown', function (e) {
    // Barcode scan (or typing) ends with Enter: go on to the next field instead of saving.
    if (e.key !== 'Enter') return;
    e.preventDefault();
    var id = digitsOnly();
    if (!id) return;
    var known = !editing && students.some(function (s) { return String(s.student_id) === String(parseInt(id, 10)); });
    App.showMsg('formMsg', known ? 'Student ' + id + ' is already registered. Use Edit on the list instead.' : '');
    if (!known) (form.rfid_uid.value ? form.student_name : form.rfid_uid).focus();
  });

  document.getElementById('body').addEventListener('change', function (e) {
    var id = e.target.getAttribute('data-pick');
    if (!id) return;
    if (e.target.checked) picked[id] = true; else delete picked[id];
    updateBulk();
  });

  document.getElementById('body').addEventListener('click', function (e) {
    var t = e.target, id;
    if ((id = t.getAttribute('data-edit'))) {
      open(students.filter(function (s) { return String(s.student_id) === id; })[0]);
    } else if ((id = t.getAttribute('data-del'))) {
      var s = students.filter(function (x) { return String(x.student_id) === id; })[0];
      App.confirm('Delete ' + s.student_name + ' (' + id + ')? Their enrollments and attendance records are deleted too (ON DELETE CASCADE).').then(function (yes) {
        if (!yes) return;
        App.api('students/delete.php', { body: { student_id: parseInt(id, 10) } }).then(function (res) {
          if (!res.ok) { App.showMsg('pageMsg', res.message || 'Delete failed.'); return; }
          App.showMsg('pageMsg', 'Student deleted.', 'ok');
          load();
        });
      });
    }
  });

  App.requireUser().then(load);
})();
