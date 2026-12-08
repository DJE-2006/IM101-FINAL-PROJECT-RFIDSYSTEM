/* Login form -> api/auth/login.php, then redirect by role. */
(function () {
  'use strict';
  var form = document.getElementById('loginForm');
  var btn = document.getElementById('loginBtn');

  function go(role) {
    window.location.href = App.ROOT + (role === 'admin' ? 'public/admin/dashboard.php' : 'public/instructor/dashboard.php');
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
})();
