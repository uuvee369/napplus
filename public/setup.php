<?php
declare(strict_types=1);
// ตรวจความพร้อมก่อนใช้งาน ผู้ดูแลแก้ค่าในไฟล์ .env และนำเข้าฐาน MySQL เอง หน้านี้แจ้งว่าข้อไหนยังไม่ผ่าน
require_once dirname(__DIR__) . '/includes/preflight.php';

$checks = preflight_checks();
if (preflight_ready($checks)) {
    header('Location: login.php');
    exit;
}
http_response_code(503);
$icons = [
    'ok'   => ['circle-check', 'success'],
    'fail' => ['circle-x', 'danger'],
    'wait' => ['clock', 'secondary'],
];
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
      <div class="list-group list-group-flush">
        <?php foreach ($checks as $check): ?>
          <?php [$icon, $tone] = $icons[$check['ok'] === true ? 'ok' : ($check['ok'] === false ? 'fail' : 'wait')]; ?>
          <div class="list-group-item">
            <div class="row align-items-center">
              <div class="col-auto"><i class="ti ti-<?= $icon ?> text-<?= $tone ?> fs-2" aria-hidden="true"></i></div>
              <div class="col">
                <div class="fw-medium"><?= htmlspecialchars($check['label'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-<?= $check['ok'] === false ? 'danger' : 'secondary' ?>"><?= htmlspecialchars($check['message'], ENT_QUOTES, 'UTF-8') ?></div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="card-footer d-flex justify-content-between align-items-center gap-2">
        <span class="text-secondary">แก้ค่าในไฟล์ .env แล้วกดตรวจอีกครั้ง</span>
        <a class="btn btn-primary" href="setup.php">ตรวจอีกครั้ง</a>
      </div>
    </div>
  </main>
</body>
</html>
