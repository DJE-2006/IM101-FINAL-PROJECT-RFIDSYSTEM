/* Login form -> api/auth/login.php, then redirect by role. */
(function () {
  'use strict';
  var form = document.getElementById('loginForm');
  var btn = document.getElementById('loginBtn');

  function go(role) {
    window.location.href = App.ROOT + (role === 'admin' ? 'public/admin/dashboard.php' : 'public/instructor/dashboard.php');
  }

  // Sent here after being idle too long (includes/auth.php): say why.
  if (/[?&]idle=1\b/.test(location.search)) {
    App.showMsg('loginMsg', 'You were logged out after a while without activity. Please log in again.', 'ok');
  }

  // Already logged in? Skip the form.
  App.api('auth/me.php', { allow401: true }).then(function (res) {
    if (res.ok && res.data && res.data.role) go(res.data.role);
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var username = form.username.value.trim();
    var password = form.password.value;
    if (!username || !password) { App.showMsg('loginMsg', 'Enter your username and password.'); return; }
    btn.disabled = true; btn.textContent = 'Logging in...';
    App.api('auth/login.php', { body: { username: username, password: password }, allow401: true }).then(function (res) {
      btn.disabled = false; btn.textContent = 'Log in';
      if (!res.ok) { App.showMsg('loginMsg', res.message || 'Invalid username or password.'); form.password.value = ''; form.password.focus(); return; }
      go(res.data && res.data.role);
    });
  });

  // Demo accounts (only on the page when DEMO_LOGIN is on): fill in and log in.
  Array.prototype.forEach.call(document.querySelectorAll('.demo-btn'), function (b) {
    b.addEventListener('click', function () {
      form.username.value = b.getAttribute('data-user');
      form.password.value = b.getAttribute('data-pass');
      form.requestSubmit();
    });
  });
})();
