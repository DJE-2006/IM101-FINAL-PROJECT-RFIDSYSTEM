/* Shared helpers for every page: API calls, login check, nav, tables, dialogs.
   API contract: every endpoint returns JSON { ok: bool, data | message }. */
(function () {
  'use strict';

  // Project root, worked out from this script's own URL (/public/assets/js/api.js).
  var ROOT = new URL('../../../', document.currentScript.src).href;
  var API = ROOT + 'api/';

  function apiCall(path, opts) {
    opts = opts || {};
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
    }
    return fetch(url, init).then(function (res) {
      return res.text().then(function (text) {
        var json;
        try { json = JSON.parse(text); } catch (e) {
          json = { ok: false, message: 'Server error (HTTP ' + res.status + '). Check the PHP server and database connection.' };
        }
        if (res.status === 401 && !opts.allow401) {
          window.location.href = ROOT + 'public/index.php';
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

  var NAV = {
    admin: [
      ['dashboard', 'Dashboard', 'public/admin/dashboard.php'],
      ['students', 'Students', 'public/admin/students.php'],
      ['sections', 'Sections', 'public/admin/sections.php'],
      ['schedules', 'Schedules', 'public/admin/schedules.php'],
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
      if (lo) lo.addEventListener('click', logout);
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

  // "Exam" tag (with the exam name) for an exam-day class session, '' for a regular class.
  function examTag(s) {
    return s && s.session_type === 'exam'
      ? ' <span class="tag Exam" title="Exam day">' + esc(s.exam_label || 'Exam') + '</span>' : '';
  }

  window.App = {
    ROOT: ROOT, api: apiCall, esc: esc, fmtTime: fmtTime, fmtDate: fmtDate, fmtDateTime: fmtDateTime,
    cap: cap, tag: tag, today: today, toast: toast, showMsg: showMsg, fillTable: fillTable,
    confirm: confirmBox, requireUser: requireUser, fillSelect: fillSelect, scheduleLabel: scheduleLabel,
    examTag: examTag
  };
})();
