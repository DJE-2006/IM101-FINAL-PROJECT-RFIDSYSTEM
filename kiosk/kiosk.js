/* Kiosk: sends each card UID to api/attendance/tap.php (sp_process_rfid_tap). */
(function () {
  'use strict';
  var input = document.getElementById('uid');
  var result = document.getElementById('result');
  var recent = [], busy = false, resetTimer = null, lastUid = '', lastAt = 0;
  var sessSel = document.getElementById('kioskSession');
  var STORE = 'kioskSessionId';
  var TOKEN_STORE = 'kioskToken';
  var statusEl = document.getElementById('kioskStatus');

  function tick() {
    var d = new Date();
    document.getElementById('clock').textContent = d.toLocaleTimeString('en-US', { hour12: true });
    document.getElementById('date').textContent = d.toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
  }
  setInterval(tick, 1000); tick();

  // Keep focus on the input so the reader's keystrokes always land here.
  // (Not while the staff password dialog is open, or typing a password would be impossible.)
  function refocus() {
    if (document.querySelector('dialog[open]')) return;
    if (document.activeElement !== input && document.activeElement !== sessSel) input.focus();
  }
  document.addEventListener('click', function (e) { if (e.target.tagName !== 'A' && e.target.tagName !== 'SELECT' && e.target.tagName !== 'OPTION') refocus(); });
  setInterval(refocus, 1500);

  function beep(ok) {
    try {
      var ctx = new (window.AudioContext || window.webkitAudioContext)();
      var o = ctx.createOscillator(), g = ctx.createGain();
      o.frequency.value = ok ? 880 : 220; g.gain.value = 0.08;
      o.connect(g); g.connect(ctx.destination); o.start();
      setTimeout(function () { o.stop(); ctx.close(); }, ok ? 150 : 450);
    } catch (e) { /* no audio */ }
  }

  function show(cls, name, detail, note) {
    clearTimeout(resetTimer);
    result.className = 'result ' + cls;
    result.innerHTML = '<div><div class="name"></div><div class="detail"></div><div class="note"></div></div>';
    result.querySelector('.name').textContent = name;
    result.querySelector('.detail').textContent = detail || '';
    result.querySelector('.note').textContent = note || '';
    resetTimer = setTimeout(function () { result.className = 'result idle'; result.textContent = 'Ready'; }, 6000);
  }

  function addRecent(name, text) {
    recent.unshift({ at: new Date().toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', second: '2-digit' }), name: name, text: text });
    recent = recent.slice(0, 8);
    App.fillTable('recentBody', recent, [
      function (r) { return '<td style="white-space:nowrap">' + App.esc(r.at) + '</td>'; },
      function (r) { return '<td>' + App.esc(r.name) + '</td>'; },
      function (r) { return '<td>' + App.esc(r.text) + '</td>'; }
    ], 'No taps yet.');
  }

  var FAIL_TITLE = {
    UNKNOWN: 'Card not registered', NO_SESSION: 'No open class', DUPLICATE: 'Already tapped',
    DONE: 'Already timed out', ABSENT: 'Marked absent', ERROR: 'Tap not recorded',
    KIOSK_LOCKED: 'Kiosk not activated'
  };

  // Kiosk token (see includes/kiosk.php). The tap endpoint only accepts taps from a
  // browser that a logged-in staff member activated today, so a student's phone
  // cannot send taps. Once activated, staff may log out; the kiosk keeps working
  // until midnight.
  function getToken() {
    try {
      var t = JSON.parse(localStorage.getItem(TOKEN_STORE) || 'null');
      if (t && t.token && t.expires * 1000 > Date.now()) return t;
    } catch (e) { /* unreadable value: treat as no token */ }
    localStorage.removeItem(TOKEN_STORE);
    return null;
  }

  function showStatus(problem) {
    var t = getToken();
    if (t) {
      statusEl.className = 'kiosk-status ok';
      statusEl.textContent = 'Kiosk activated by ' + (t.by || 'staff') + ' until ' +
        new Date(t.expires * 1000).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }) + '.';
    } else {
      statusEl.className = 'kiosk-status locked';
      statusEl.textContent = problem ? 'Kiosk not activated: ' + problem
        : 'Kiosk not activated. A staff member must log in on this device and open the kiosk.';
    }
  }

  var activating = false;
  function activate() {
    if (getToken()) { showStatus(); return; }
    if (activating) return;
    activating = true;
    App.api('kiosk/activate.php', { body: {}, allow401: true }).then(function (res) {
      activating = false;
      if (res.ok && res.data && res.data.token) {
        localStorage.setItem(TOKEN_STORE, JSON.stringify(res.data));
        showStatus();
      } else {
        // "Please log in" just means no staff session here; anything else is worth showing.
        showStatus(/log in/i.test(res.message || '') ? '' : res.message);
      }
    });
  }

  // Taps that arrive while an earlier one is still being recorded wait here
  // instead of being dropped, so a quick line of students never loses a tap.
  var queue = [];
  var TAP_TIMEOUT = 15000;   // a request that hangs must not freeze the kiosk

  function next() {
    if (!busy && queue.length) tap(queue.shift());
  }

  function tap(uid) {
    busy = true;
    var settled = false;
    var body = { rfid_uid: uid };
    if (sessSel.value) body.session_id = parseInt(sessSel.value, 10);
    var tok = getToken();
    if (tok) body.kiosk_token = tok.token;

    function finish(res) {
      if (settled) return;   // late reply after the timeout already handled this tap
      settled = true;
      clearTimeout(watchdog);
      busy = false;
      // A tap that failed may be retried right away (skip the 3 s bounce filter).
      if (!res.ok && uid === lastUid) lastUid = '';
      handle(res);
      next();
    }
    var watchdog = setTimeout(function () {
      finish({ ok: false, message: 'The server took too long. Please tap again.' });
    }, TAP_TIMEOUT);
    App.api('attendance/tap.php', { body: body, allow401: true }).then(finish);

    function handle(res) {
      var d = res.data || {};
      if (res.ok) {
        var out = String(d.action).toUpperCase() === 'TIME_OUT';
        var status = App.cap(d.status);
        var detail = (out ? 'Time out ' : 'Time in ') + (d.time || '') + (out ? '' : ' - ' + status +
          (status === 'Late' && d.minutes_late ? ' (' + d.minutes_late + ' min late)' : ''));
        show(out ? 'out' : status, d.student || 'Student', detail, (d.subject || '') + (d.message ? ' | ' + d.message : ''));
        addRecent(d.student || uid, out ? 'Time out' : status);
        beep(true);
      } else {
        var title = /^ROLLBACK/i.test(res.message || '') ? 'Tap rolled back' :
          (FAIL_TITLE[String(d.action || '').toUpperCase()] || 'Tap not recorded');
        show('error', title, res.message || 'Please see your instructor.', 'Card UID ' + uid);
        addRecent(d.student || uid, title);
        beep(false);
        if (String(d.action || '').toUpperCase() === 'KIOSK_LOCKED') {
          // Token missing, expired or no longer valid: drop it and try to re-activate.
          localStorage.removeItem(TOKEN_STORE);
          activate();
        }
      }
    }
  }

  document.getElementById('tapForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var uid = input.value.trim().toUpperCase().replace(/[^0-9A-F]/g, '');
    input.value = '';
    if (!uid) return;
    if (uid.length < 4) { show('error', 'Card not read', 'Please tap the card again.'); return; }
    // Ignore the same card read twice within 3 seconds (reader bounce),
    // or a card that is already waiting in the queue.
    var now = Date.now();
    if (uid === lastUid && now - lastAt < 3000) return;
    if (queue.indexOf(uid) >= 0) return;
    lastUid = uid; lastAt = now;
    queue.push(uid);
    if (busy) {
      // Tell the student their tap was read, instead of silently waiting.
      show('idle', 'Please wait', 'Card read. Recording the previous tap first' +
        (queue.length > 1 ? ' (' + queue.length + ' waiting).' : '.'));
    }
    next();
  });

  function loadOpen() {
    App.api('sessions/list.php', { params: { status: 'open' }, allow401: true }).then(function (r) {
      var rows = r.ok ? r.data.filter(function (s) { return App.cap(s.status) === 'Open'; }) : [];
      // Classroom selector: today's open sessions; choice kept in localStorage.
      var todays = rows.filter(function (s) { return String(s.session_date).slice(0, 10) === App.today(); });
      var want = sessSel.value || localStorage.getItem(STORE) || '';
      sessSel.innerHTML = '<option value="">Auto (student&#39;s own class)</option>' + todays.map(function (s) {
        return '<option value="' + App.esc(s.session_id) + '">' + App.esc(s.subject_name + (s.room ? ' - ' + s.room : '') + ' (' + (s.instructor_name || '') + ')') + '</option>';
      }).join('');
      sessSel.value = todays.some(function (s) { return String(s.session_id) === String(want); }) ? want : '';
      App.fillTable('openBody', rows, [
        function (s) { return '<td>' + App.esc(s.subject_name) + '</td>'; },
        function (s) { return '<td>' + App.esc(s.room) + '</td>'; },
        function (s) { return '<td>' + App.esc(s.instructor_name) + '</td>'; }
      ], r.ok ? 'No open sessions. Ask your instructor to start the class.' : 'Log in as staff to see open sessions.');
    });
  }
  sessSel.addEventListener('change', function () {
    if (sessSel.value) localStorage.setItem(STORE, sessSel.value); else localStorage.removeItem(STORE);
    input.focus();
  });
  loadOpen();
  setInterval(loadOpen, 30000);
  activate();
  setInterval(activate, 60000);   // renews after midnight if staff are still logged in

  // Back / Staff log in. The kiosk often runs in a browser where a staff member is
  // logged in, and the login page forwards a logged-in user straight to the dashboard.
  // So leaving the kiosk never goes there directly:
  //   not logged in -> login page
  //   logged in     -> that staff member must re-enter their password first
  var leaving = false;

  function dashboardUrl(role) {
    return App.ROOT + (role === 'admin' ? 'public/admin/dashboard.php' : 'public/instructor/dashboard.php');
  }

  function askStaffPassword(u) {
    return new Promise(function (resolve) {
      var dlg = document.createElement('dialog');
      dlg.innerHTML = '<form novalidate><div class="dlg-head">Leave kiosk</div><div class="dlg-body">' +
        '<p class="who" style="margin-top:0"></p><div class="msg" role="alert"></div>' +
        '<div class="field"><label for="kioskPw">Password</label>' +
        '<input id="kioskPw" type="password" autocomplete="current-password" maxlength="255"></div></div>' +
        '<div class="dlg-foot"><button type="button" data-cancel>Cancel</button>' +
        '<button type="submit" class="primary">Continue</button></div></form>';
      dlg.querySelector('.who').textContent = (u.instructor_name || u.username) +
        ' is logged in on this kiosk. Enter their password to leave the kiosk.';
      var form = dlg.querySelector('form'), pw = dlg.querySelector('#kioskPw'), msg = dlg.querySelector('.msg');
      var submit = dlg.querySelector('button[type=submit]'), done = false;

      function finish(ok) {
        if (done) return;
        done = true;
        if (dlg.open) dlg.close();
        dlg.remove();
        resolve(ok);
      }
      dlg.querySelector('[data-cancel]').addEventListener('click', function () { finish(false); });
      dlg.addEventListener('cancel', function () { finish(false); });   // Esc key
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!pw.value) { App.showMsg(msg, 'Enter the password.'); pw.focus(); return; }
        submit.disabled = true;
        App.api('auth/login.php', { body: { username: u.username, password: pw.value }, allow401: true }).then(function (res) {
          submit.disabled = false;
          if (res.ok) { finish(true); return; }
          App.showMsg(msg, res.message || 'Wrong password.');
          pw.value = '';
          pw.focus();
        });
      });
      document.body.appendChild(dlg);
      dlg.showModal();
      pw.focus();
    });
  }

  function leaveKiosk(e) {
    e.preventDefault();
    if (leaving) return;
    leaving = true;
    App.api('auth/me.php', { allow401: true }).then(function (res) {
      if (res.ok && res.data) {
        askStaffPassword(res.data).then(function (ok) {
          leaving = false;
          if (ok) window.location.href = dashboardUrl(res.data.role);
          else input.focus();
        });
      } else if (/log in/i.test(res.message || '')) {
        window.location.href = App.ROOT + 'public/index.php';   // nobody logged in: plain login page
      } else {
        // Server unreachable: we cannot tell whether staff are logged in, so stay on the kiosk.
        leaving = false;
        show('error', 'Cannot leave the kiosk', res.message || 'Please try again.');
      }
    });
  }

  document.getElementById('kioskBack').addEventListener('click', leaveKiosk);
  document.getElementById('staffLink').addEventListener('click', leaveKiosk);
})();
