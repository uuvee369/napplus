<?php
// เมนูผู้ใช้ (รูป + ชื่อ + dropdown) ใช้สองที่ตาม layout เมนูแนวตั้งของ Tabler:
// แถบหัว (nav.php, จอกว้าง) และแถบบนของเมนูด้านข้าง (menu.php, จอแคบ d-lg-none)
require_once __DIR__ . '/../../includes/avatar.php';
?>
<div class="nav-item dropdown">
  <button type="button" class="nav-link d-flex lh-1" data-bs-toggle="dropdown" aria-expanded="false" aria-label="เมนูผู้ใช้งาน">
    <?= user_avatar_html('avatar-sm') ?>
    <span class="d-none d-md-block ps-2 text-start">
      <span class="d-block"><?= htmlspecialchars($_SESSION['providername'] ?? $_SESSION['user_id'] ?? '', ENT_QUOTES) ?></span>
      <small class="text-secondary"><?= $isAdmin ? 'ผู้ดูแลระบบ' : 'เจ้าหน้าที่' ?></small>
    </span>
  </button>
  <div class="dropdown-menu dropdown-menu-end">
    <a class="dropdown-item" href="profile.php">โปรไฟล์</a>
    <?php if ($isAdmin): ?>
      <a class="dropdown-item" href="settings.php">ตั้งค่าระบบ</a>
      <a class="dropdown-item" href="usage_history.php">ประวัติการใช้งาน</a>
    <?php endif; ?>
    <div class="dropdown-divider"></div>
    <form method="post" action="logout.php">
      <?= csrf_field() ?>
      <button type="submit" class="dropdown-item">ออกจากระบบ</button>
    </form>
  </div>
</div>
