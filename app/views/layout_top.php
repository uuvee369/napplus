<?php
require_once __DIR__ . '/../../includes/csrf.php';
$isAdmin = user_is_admin($local_conn, $_SESSION['user_id'] ?? '');
?>
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars($pageTitle ?? '', ENT_QUOTES, 'UTF-8') ?> | NAPPLUS LAB API</title>
  <?php require __DIR__ . '/head.php'; ?>
</head>
<body>
<a href="#content" class="visually-hidden-focusable skip-link">ข้ามไปเนื้อหา</a>
<div class="page">
  <?php include __DIR__ . '/menu.php'; ?>
  <div class="page-wrapper">
    <?php include __DIR__ . '/nav.php'; ?>
    <div class="page-header d-print-none">
      <div class="container-xl"><h1 class="page-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1></div>
    </div>
    <main class="page-body" id="content" tabindex="-1">
      <div class="container-xl">
