<?php require_once __DIR__ . '/../../includes/config.php'; ?>
<footer class="footer footer-transparent d-print-none">
  <div class="container-xl">
    <div class="row text-center align-items-center small text-secondary">
      <div class="col-12 col-lg-auto"><?= htmlspecialchars(config_hospital_name(), ENT_QUOTES, 'UTF-8') ?> | พัฒนาต่อยอดจากโปรแกรมของโรงพยาบาลกุมภวาปี</div>
      <div class="col-12 col-lg-auto ms-lg-auto mt-1 mt-lg-0">v<?= APP_VERSION ?></div>
    </div>
  </div>
</footer>
