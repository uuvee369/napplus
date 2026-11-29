<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';
$pageTitle = 'ภาพรวม';
$pageScripts = ['assets/js/index.js'];
require dirname(__DIR__) . '/app/views/layout_top.php';

// งานค้างของเดือนนี้: ใบสั่งใน HOSxP ที่ยังไม่ได้ส่งผลเข้า NAPPLUS (ตัวเลขโหลดจาก api/stats.php หลังเปิดหน้า)
$_pending = [
    ['hiv', 'hiv_send.php', 'medical-cross', 'bg-danger', 'Anti-HIV'],
    ['pcr', 'hiv_send.php', 'dna', 'bg-purple', 'PCR for HIV'],
    ['bc', 'bc_send.php', 'test-pipe', 'bg-warning', 'เคมีเลือด (BC)'],
];
?>
<div class="row row-cards" id="pendingCards" data-start="<?= date('Y-m-01') ?>" data-end="<?= date('Y-m-d') ?>">
  <?php foreach ($_pending as [$key, $href, $icon, $color, $label]): ?>
    <div class="col-sm-6 col-lg-4">
      <a class="card card-sm card-link" href="<?= $href ?>">
        <div class="card-body">
          <div class="row align-items-center">
            <div class="col-auto"><span class="<?= $color ?> text-white avatar"><i class="ti ti-<?= $icon ?> fs-2" aria-hidden="true"></i></span></div>
            <div class="col placeholder-glow" data-pending="<?= $key ?>">
              <div class="font-weight-medium"><?= $label ?> รอส่ง <span data-count><span class="placeholder col-2"></span></span></div>
              <div class="text-secondary" data-detail><span class="placeholder col-8"></span></div>
            </div>
          </div>
        </div>
      </a>
    </div>
  <?php endforeach; ?>
  <div class="col-12">
    <div class="card">
      <div class="list-group list-group-flush">
        <a class="list-group-item list-group-item-action" href="http://napdl.nhso.go.th/NAPWebReport/" target="_blank" rel="noopener noreferrer">NAP Web Report ของ สปสช.</a>
      </div>
    </div>
  </div>
</div>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
