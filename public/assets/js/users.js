/* Users: list, add/edit (password optional on edit), delete. */
(function () {
  'use strict';
  var rows = [], editing = null, me = null;
  var dlg = document.getElementById('dlg'), form = document.getElementById('form');

  function load() {
    return App.api('users/list.php').then(function (r) {
      if (!r.ok) App.showMsg('pageMsg', r.message || 'Could not load users.');
      rows = r.ok ? r.data : [];
      App.fillTable('body', rows, [
        function (u) { return '<td>' + App.esc(u.user_id) + '</td>'; },
        function (u) { return '<td>' + App.esc(u.instructor_name) + '</td>'; },
        function (u) {
          return '<td>' + App.esc(u.username) + (u.locked_until
            ? ' <span class="tag Absent" title="Locked after 5 wrong passwords until ' + App.esc(App.fmtDateTime ? App.fmtDateTime(u.locked_until) : u.locked_until) +
              '. Edit and Save this user to unlock it now.">Locked</span>' : '') + '</td>';
        },
        function (u) { return '<td>' + App.esc(u.role === 'admin' ? 'Administrator' : 'Instructor') + '</td>'; },
        function (u) {
          var self = me && String(me.user_id) === String(u.user_id);
          return '<td class="actions"><button type="button" class="small" data-edit="' + App.esc(u.user_id) + '">Edit</button> ' +
            '<button type="button" class="small danger" data-del="' + App.esc(u.user_id) + '"' + (self ? ' disabled title="You cannot delete your own account"' : '') + '>Delete</button></td>';
        }
      ], 'No users found.');
    });
  }

  function find(id) { return rows.filter(function (u) { return String(u.user_id) === String(id); })[0]; }

  function open(u) {
    editing = u || null;
    form.reset();
    App.showMsg('formMsg', '');
    document.getElementById('dlgTitle').textContent = editing ? 'Edit user' : 'Add user';
    document.getElementById('pwHint').textContent = editing ? 'Leave blank to keep the current password' : 'At least 8 characters';
    if (editing) {
      form.instructor_name.value = editing.instructor_name;
      form.username.value = editing.username;
      form.role.value = editing.role;
    }
    dlg.showModal();
    form.instructor_name.focus();
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var b = {
      instructor_name: form.instructor_name.value.trim(), username: form.username.value.trim(),
      role: form.role.value, password: form.password.value
    };
    if (b.instructor_name.length < 2) { App.showMsg('formMsg', 'Enter the full name.'); return; }
    if (!/^[A-Za-z0-9_.]{3,50}$/.test(b.username)) { App.showMsg('formMsg', 'Username must be 3-50 letters, numbers, dots or underscores.'); return; }
    if (!editing && b.password.length < 8) { App.showMsg('formMsg', 'Password must be at least 8 characters.'); return; }
    if (editing && b.password && b.password.length < 8) { App.showMsg('formMsg', 'New password must be at least 8 characters.'); return; }
    if (editing) { b.user_id = editing.user_id; if (!b.password) delete b.password; }
    App.api('users/save.php', { body: b }).then(function (res) {
      if (!res.ok) { App.showMsg('formMsg', res.message || 'Save failed.'); return; }
      dlg.close();
      App.showMsg('pageMsg', editing ? 'User updated.' : 'User added.', 'ok');
      load();
    });
  });

  document.getElementById('addBtn').addEventListener('click', function () { open(null); });
  document.getElementById('cancelBtn').addEventListener('click', function () { dlg.close(); });
  document.getElementById('body').addEventListener('click', function (e) {
    var t = e.target, id;
    if ((id = t.getAttribute('data-edit'))) open(find(id));
    else if ((id = t.getAttribute('data-del'))) {
      var u = find(id);
      App.confirm('Delete user ' + u.username + '? An instructor who already ran class sessions cannot be deleted (ON DELETE RESTRICT).').then(function (yes) {
        if (!yes) return;
        App.api('users/delete.php', { body: { user_id: u.user_id } }).then(function (res) {
          if (!res.ok) { App.showMsg('pageMsg', res.message || 'Delete failed.'); return; }
          App.showMsg('pageMsg', 'User deleted.', 'ok');
          load();
        });
      });
    }
  });

  App.requireUser().then(function (u) { me = u; return load(); });
})();
