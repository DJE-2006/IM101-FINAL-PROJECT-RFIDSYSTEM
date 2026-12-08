<?php
$title = 'Users'; $page = 'users'; $roles = 'admin';
require __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1>Users</h1><p class="sub">Administrator and instructor accounts that can log in.</p></div>
  <button type="button" class="primary" id="addBtn">Add user</button>
</div>
<div id="pageMsg" class="msg" role="alert"></div>
<div class="panel">
  <div class="table-wrap"><table>
    <thead><tr><th>ID</th><th>Name</th><th>Username</th><th>Role</th><th></th></tr></thead>
    <tbody id="body"><tr><td class="empty" colspan="5">Loading...</td></tr></tbody>
  </table></div>
</div>

<dialog id="dlg" aria-labelledby="dlgTitle">
  <form id="form" novalidate>
    <div class="dlg-head" id="dlgTitle">Add user</div>
    <div class="dlg-body">
      <div id="formMsg" class="msg" role="alert"></div>
      <div class="field"><label for="instructor_name">Full name</label><input id="instructor_name" name="instructor_name" required maxlength="100"></div>
      <div class="row">
        <div class="field"><label for="username">Username</label><input id="username" name="username" required maxlength="50" autocomplete="off">
          <div class="hint">At least 3 characters</div></div>
        <div class="field"><label for="role">Role</label>
          <select id="role" name="role"><option value="instructor">Instructor</option><option value="admin">Administrator</option></select></div>
      </div>
      <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" maxlength="100" autocomplete="new-password">
        <div class="hint" id="pwHint">At least 8 characters</div></div>
    </div>
    <div class="dlg-foot"><button type="button" id="cancelBtn">Cancel</button><button type="submit" class="primary">Save</button></div>
  </form>
</dialog>
<?php $script = 'users.js'; require __DIR__ . '/../partials/footer.php'; ?>
