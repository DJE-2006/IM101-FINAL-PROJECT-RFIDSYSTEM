<?php
/* Page header. Set before including:
   $title  page title
   $page   nav key (dashboard, students, ...)
   $roles  comma list of roles allowed on this page
   $depth  path back to /public (default '../') */
$title = $title ?? 'RFID Attendance';
$page  = $page ?? '';
$roles = $roles ?? 'admin,instructor';
$depth = $depth ?? '../';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title) ?> | HCDC RFID Attendance</title>
<link rel="stylesheet" href="<?= $depth ?>assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?: 0 ?>">
</head>
<body data-page="<?= htmlspecialchars($page) ?>" data-roles="<?= htmlspecialchars($roles) ?>">
<header class="topbar">
  <div class="brand">HCDC RFID Attendance</div>
  <nav id="nav" aria-label="Main"></nav>
  <div class="userbox"><span id="who"></span><button type="button" id="logout" class="small">Log out</button></div>
</header>
<main class="container">
