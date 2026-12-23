<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/preflight.php';

header('Cache-Control: no-store');
$checks = preflight_checks();
if (preflight_ready($checks)) {
    header('Location: login.php');
    exit;
}
http_response_code(503);
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ตรวจความพร้อม | NAPPLUS LAB API</title>
  <?php require dirname(__DIR__) . '/app/views/head.php'; ?>
</head>
<body class="page-center">
  <main class="container-tight py-4">
    <div class="card">
      <div class="card-header">
        <h1 class="card-title">NAPPLUS LAB API ยังไม่พร้อมใช้งาน</h1>
      </div>
      <div class="card-footer d-flex justify-content-between align-items-center gap-2">
        <span class="text-secondary">กรุณาแจ้งผู้ดูแลระบบเพื่อตรวจสอบการติดตั้ง</span>
        <a class="btn btn-primary" href="setup.php">ตรวจอีกครั้ง</a>
      </div>
    </div>
  </main>
</body>
</html>
