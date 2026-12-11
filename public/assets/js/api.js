/* Shared helpers for every page: API calls, login check, nav, tables, dialogs.
   API contract: every endpoint returns JSON { ok: bool, data | message }. */
(function () {
  'use strict';

  // Project root, worked out from this script's own URL (/public/assets/js/api.js).
  var ROOT = new URL('../../../', document.currentScript.src).href;
  var API = ROOT + 'api/';

  // CSRF token of this login (api/auth/me.php gives it). Every POST sends it in the
  // X-CSRF-Token header; a page that has not asked yet fetches it before its first POST.
  var csrf = null;
  function getCsrf() {
    if (csrf) return Promise.resolve(csrf);
    return fetch(API + 'auth/me.php', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { csrf = (j && j.ok && j.data && j.data.csrf) || null; return csrf; })
      .catch(function () { return null; });
  }

  function apiCall(path, opts) {
    opts = opts || {};
    // POSTs that need a login carry the CSRF token (login itself has none yet)
    if (opts.body && path !== 'auth/login.php' && !opts.noCsrf) {
      return getCsrf().then(function (t) { return send(path, opts, t); }).then(function (res) {
        if (res && !res.ok && res.data && res.data.action === 'CSRF' && !opts.retried) {
          csrf = null;  // old token (logged in again in another tab): fetch the new one, try once more
          return apiCall(path, Object.assign({}, opts, { retried: true }));
        }
        return res;
      });
    }
    return send(path, opts, null).then(function (res) {
      if (path === 'auth/login.php') csrf = (res && res.ok && res.data && res.data.csrf) || null; // new login, new token
      return res;
    });
  }

  function send(path, opts, token) {
    var url = API + path;
    if (opts.params) {
      var qs = new URLSearchParams();
      Object.keys(opts.params).forEach(function (k) {
        var v = opts.params[k];
        if (v !== undefined && v !== null && v !== '') qs.append(k, v);
      });
      var s = qs.toString();
      if (s) url += (url.indexOf('?') < 0 ? '?' : '&') + s;
    }
    var init = { method: opts.body ? 'POST' : 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (opts.body) {
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(opts.body);
      if (token) init.headers['X-CSRF-Token'] = token;
    }
    return fetch(url, init).then(function (res) {
      return res.text().then(function (text) {
        var json;
        try { json = JSON.parse(text); } catch (e) {
          json = { ok: false, message: 'Server error (HTTP ' + res.status + '). Check the PHP server and database connection.' };
        }
        if (res.status === 401 && !opts.allow401) {
          // logged out after being idle (includes/auth.php): say so on the login page
          window.location.href = ROOT + 'public/index.php' + (/idle/i.test(json.message || '') ? '?idle=1' : '');
        }
        return json;
      });
    }).catch(function () {
      return { ok: false, message: 'Cannot reach the server. Is the PHP server running?' };
    });
  }

  function esc(v) {
    if (v === null || v === undefined) return '';
    return String(v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // "08:05:00" -> "8:05 AM"; already formatted values pass through.
  function fmtTime(t) {
    if (!t) return '';
    var m = /^(\d{1,2}):(\d{2})/.exec(String(t));
    if (!m || /[AP]M/i.test(t)) return String(t);
    var h = parseInt(m[1], 10), ap = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return h + ':' + m[2] + ' ' + ap;
  }
  function fmtDate(d) {
    if (!d) return '';
    var dt = new Date(String(d).slice(0, 10) + 'T00:00:00');
    if (isNaN(dt)) return String(d);
    return dt.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
  }
  function fmtDateTime(d) {
    if (!d) return '';
    var dt = new Date(String(d).replace(' ', 'T'));
    if (isNaN(dt)) return String(d);
    return dt.toLocaleString('en-US', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  }
  function cap(s) { s = String(s || ''); return s.charAt(0).toUpperCase() + s.slice(1).toLowerCase(); }
  function tag(status) { var s = cap(status); return '<span class="tag ' + esc(s) + '">' + esc(s) + '</span>'; }
  function today() {
    var d = new Date(), p = function (n) { return (n < 10 ? '0' : '') + n; };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  }

  var toastTimer;
  function toast(text, kind) {
    var el = document.getElementById('toast');
    if (!el) { el = document.createElement('div'); el.id = 'toast'; el.setAttribute('role', 'status'); document.body.appendChild(el); }
    el.textContent = text;
    el.className = 'show ' + (kind || 'ok');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.className = ''; }, kind === 'error' ? 7000 : 4000);
  }
  function showMsg(el, text, kind) {
    if (typeof el === 'string') el = document.getElementById(el);
    if (!el) return;
    el.textContent = text || '';
    el.className = 'msg' + (text ? ' show ' + (kind || 'error') : '');
  }

  // Render rows into a <tbody>. cols: array of function(row) -> html string.
  function fillTable(tbody, rows, cols, emptyText) {
    if (typeof tbody === 'string') tbody = document.getElementById(tbody);
    if (!rows || !rows.length) {
      tbody.innerHTML = '<tr><td class="empty" colspan="' + cols.length + '">' + esc(emptyText || 'No records found.') + '</td></tr>';
      return;
    }
    tbody.innerHTML = rows.map(function (r) {
      return '<tr>' + cols.map(function (c) { return c(r); }).join('') + '</tr>';
    }).join('');
  }

  // Simple confirm dialog that returns a Promise<boolean>.
  function confirmBox(text) {
    return new Promise(function (resolve) {
      var dlg = document.createElement('dialog');
      dlg.innerHTML = '<div class="dlg-head">Please confirm</div><div class="dlg-body"></div>' +
        '<div class="dlg-foot"><button type="button" data-v="0">Cancel</button><button type="button" class="primary" data-v="1">Yes, continue</button></div>';
      dlg.querySelector('.dlg-body').textContent = text;
      document.body.appendChild(dlg);
      dlg.addEventListener('click', function (e) {
        var v = e.target.getAttribute && e.target.getAttribute('data-v');
        if (v !== null && v !== undefined) { dlg.close(); resolve(v === '1'); dlg.remove(); }
      });
      dlg.addEventListener('cancel', function () { resolve(false); dlg.remove(); });
      dlg.showModal();
    });
  }

  // Asks for one line of text. opts: {label, value, maxlength, required, ok, title, dismiss, placeholder}.
  // Resolves with the trimmed text ('' allowed unless required), or null on Cancel.
  function promptBox(text, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var dlg = document.createElement('dialog');
      dlg.innerHTML = '<form novalidate><div class="dlg-head"></div><div class="dlg-body"><p class="pb-text" style="margin-top:0"></p>' +
        '<div class="field"><label for="pbInput"></label><input id="pbInput" autocomplete="off"></div><div class="msg" role="alert"></div></div>' +
        '<div class="dlg-foot"><button type="button" data-v="0">Cancel</button><button type="submit" class="primary"></button></div></form>';
      dlg.querySelector('.dlg-head').textContent = opts.title || 'Please confirm';
      dlg.querySelector('.pb-text').textContent = text;
      dlg.querySelector('label').textContent = opts.label || 'Note';
      dlg.querySelector('button[type=submit]').textContent = opts.ok || 'Save';
      dlg.querySelector('[data-v="0"]').textContent = opts.dismiss || 'Cancel';
      var input = dlg.querySelector('input');
      input.value = opts.value || '';
      input.maxLength = opts.maxlength || 255;
      if (opts.placeholder) input.placeholder = opts.placeholder;
      document.body.appendChild(dlg);
      var done = function (v) { if (dlg.open) dlg.close(); dlg.remove(); resolve(v); };
      dlg.querySelector('[data-v="0"]').addEventListener('click', function () { done(null); });
      dlg.addEventListener('cancel', function (e) { e.preventDefault(); done(null); });
      dlg.querySelector('form').addEventListener('submit', function (e) {
        e.preventDefault();
        var v = input.value.trim();
        if (opts.required && !v) { showMsg(dlg.querySelector('.msg'), (opts.label || 'This') + ' is required.'); input.focus(); return; }
        done(v);
      });
      dlg.showModal();
      input.focus();
    });
  }

  // "Change password" dialog for the logged-in user (api/auth/password.php).
  function changePassword() {
    var dlg = document.createElement('dialog');
    dlg.setAttribute('aria-labelledby', 'cpTitle');
    dlg.innerHTML = '<form novalidate><div class="dlg-head" id="cpTitle">Change my password</div><div class="dlg-body">' +
      '<div class="msg" role="alert"></div>' +
      '<div class="field"><label for="cpCur">Current password</label><input id="cpCur" type="password" autocomplete="current-password" maxlength="255" required></div>' +
      '<div class="field"><label for="cpNew">New password</label><input id="cpNew" type="password" autocomplete="new-password" maxlength="100" required>' +
      '<div class="hint">At least 8 characters</div></div>' +
      '<div class="field"><label for="cpNew2">New password again</label><input id="cpNew2" type="password" autocomplete="new-password" maxlength="100" required></div>' +
      '</div><div class="dlg-foot"><button type="button" data-v="0">Cancel</button><button type="submit" class="primary">Change password</button></div></form>';
    document.body.appendChild(dlg);
    var msg = dlg.querySelector('.msg'), v = function (id) { return dlg.querySelector('#' + id).value; };
    var done = function () { if (dlg.open) dlg.close(); dlg.remove(); };
    dlg.querySelector('[data-v="0"]').addEventListener('click', done);
    dlg.addEventListener('cancel', function (e) { e.preventDefault(); done(); });
    dlg.querySelector('form').addEventListener('submit', function (e) {
      e.preventDefault();
      if (!v('cpCur') || !v('cpNew')) { showMsg(msg, 'Fill in your current and new password.'); return; }
      if (v('cpNew').length < 8) { showMsg(msg, 'The new password needs at least 8 characters.'); return; }
      if (v('cpNew') !== v('cpNew2')) { showMsg(msg, 'The two new passwords do not match.'); return; }
      var btn = dlg.querySelector('button[type=submit]');
      btn.disabled = true;
      apiCall('auth/password.php', { body: { current_password: v('cpCur'), new_password: v('cpNew') } }).then(function (res) {
        btn.disabled = false;
        if (!res.ok) { showMsg(msg, res.message || 'Could not change the password.'); return; }
        done();
        toast('Password changed. Use the new one next time you log in.');
      });
    });
    dlg.showModal();
    dlg.querySelector('#cpCur').focus();
  }

  var NAV = {
    admin: [
      ['dashboard', 'Dashboard', 'public/admin/dashboard.php'],
      ['students', 'Students', 'public/admin/students.php'],
      ['sections', 'Sections', 'public/admin/sections.php'],
      ['schedules', 'Schedules', 'public/admin/schedules.php'],
      ['catalog', 'Courses', 'public/admin/catalog.php'],
      ['users', 'Users', 'public/admin/users.php'],
      ['sessions', 'Class Sessions', 'public/instructor/sessions.php'],
      ['attendance', 'Attendance', 'public/instructor/attendance.php'],
      ['reports', 'Reports', 'public/admin/reports.php'],
      ['audit', 'Activity Log', 'public/admin/audit.php'],
      ['kiosk', 'Kiosk', 'kiosk/index.php']
    ],
    instructor: [
      ['dashboard', 'Dashboard', 'public/instructor/dashboard.php'],
      ['schedules', 'My Subjects', 'public/admin/schedules.php'],
      ['sessions', 'Class Sessions', 'public/instructor/sessions.php'],
      ['attendance', 'Attendance', 'public/instructor/attendance.php'],
      ['reports', 'Reports', 'public/instructor/reports.php'],
      ['kiosk', 'Kiosk', 'kiosk/index.php']
    ]
  };

  function logout() {
    apiCall('auth/logout.php', { body: {}, allow401: true }).then(function () {
      window.location.href = ROOT + 'public/index.php';
    });
  }

  // Checks the login, draws the nav, and blocks pages the role may not open.
  // Resolves with the user object { user_id, username, role, instructor_name }.
  function requireUser() {
    var body = document.body;
    var allowed = (body.getAttribute('data-roles') || 'admin,instructor').split(',');
    var page = body.getAttribute('data-page') || '';
    return apiCall('auth/me.php').then(function (res) {
      if (!res.ok || !res.data) { window.location.href = ROOT + 'public/index.php'; return new Promise(function () {}); }
      var u = res.data;
      if (allowed.indexOf(u.role) < 0) {
        window.location.href = ROOT + (u.role === 'admin' ? 'public/admin/dashboard.php' : 'public/instructor/dashboard.php');
        return new Promise(function () {});
      }
      var nav = document.getElementById('nav');
      if (nav) {
        nav.innerHTML = (NAV[u.role] || []).map(function (n) {
          return '<a href="' + ROOT + n[2] + '"' + (n[0] === page ? ' class="active" aria-current="page"' : '') + '>' + n[1] + '</a>';
        }).join('');
      }
      var who = document.getElementById('who');
      if (who) who.innerHTML = esc(u.instructor_name || u.username) + ' <span class="role">(' + esc(cap(u.role)) + ')</span>';
      var lo = document.getElementById('logout');
      if (lo) {
        lo.addEventListener('click', logout);
        if (!document.getElementById('pwBtn')) {
          var pw = document.createElement('button');
          pw.type = 'button'; pw.id = 'pwBtn'; pw.className = 'small'; pw.textContent = 'Password';
          pw.title = 'Change my password';
          pw.addEventListener('click', changePassword);
          lo.parentNode.insertBefore(pw, lo);
        }
      }
      if (u.csrf) csrf = u.csrf;
      u.user_id = parseInt(u.user_id, 10);
      return u;
    });
  }

  // Fills a <select> from rows. label: function(row) -> text.
  function fillSelect(sel, rows, valueKey, label, placeholder) {
    if (typeof sel === 'string') sel = document.getElementById(sel);
    var html = placeholder ? '<option value="">' + esc(placeholder) + '</option>' : '';
    html += (rows || []).map(function (r) {
      return '<option value="' + esc(r[valueKey]) + '">' + esc(label(r)) + '</option>';
    }).join('');
    sel.innerHTML = html;
  }

  function scheduleLabel(s) {
    return s.subject_name + ' - ' + s.day + ' ' + fmtTime(s.start_time) + '-' + fmtTime(s.end_time) + (s.room ? ' (' + s.room + ')' : '');
  }

  // Subject picker shared by Class Sessions and Reports. An instructor sees the subjects
  // assigned to them first ("My subjects"), then the other instructors' subjects; an admin
  // sees every subject with its instructor. Returns {mine, others} (the rows shown).
  function fillSubjectSelect(sel, rows, me, placeholder, otherLabel) {
    if (typeof sel === 'string') sel = document.getElementById(sel);
    var isInstr = me && me.role === 'instructor';
    var mine = isInstr ? rows.filter(function (s) { return s.instructor_id === me.user_id; }) : [];
    var others = isInstr ? rows.filter(function (s) { return s.instructor_id !== me.user_id; }) : rows;
    var opts = function (list, withTeacher) {
      return list.map(function (s) {
        var text = scheduleLabel(s) + (withTeacher ? ' - ' + (s.instructor_name || 'no instructor yet') : '');
        return '<option value="' + esc(s.schedule_id) + '">' + esc(text) + '</option>';
      }).join('');
    };
    var html = '<option value="">' + esc(placeholder) + '</option>';
    if (isInstr) {
      if (mine.length) html += '<optgroup label="My subjects">' + opts(mine, false) + '</optgroup>';
      if (others.length) html += '<optgroup label="' + esc(otherLabel || "Other teachers' subjects") + '">' + opts(others, true) + '</optgroup>';
    } else {
      html += opts(others, true);
    }
    sel.innerHTML = html;
    return { mine: mine, others: others };
  }

  // "Exam" tag (with the exam name) for an exam-day class session, '' for a regular class.
  function examTag(s) {
    return s && s.session_type === 'exam'
      ? ' <span class="tag Exam" title="Exam day">' + esc(s.exam_label || 'Exam') + '</span>' : '';
  }

  window.App = {
    ROOT: ROOT, api: apiCall, esc: esc, fmtTime: fmtTime, fmtDate: fmtDate, fmtDateTime: fmtDateTime,
    cap: cap, tag: tag, today: today, toast: toast, showMsg: showMsg, fillTable: fillTable,
    confirm: confirmBox, requireUser: requireUser, fillSelect: fillSelect, scheduleLabel: scheduleLabel,
    examTag: examTag, prompt: promptBox, fillSubjectSelect: fillSubjectSelect, changePassword: changePassword
  };
})();
