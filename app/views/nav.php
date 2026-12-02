<?php
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/avatar.php';

?>
<?php // ผลการบันทึกจากฟอร์ม (redirect_with_message) app.js เปิดเป็น Modal แบบ modal-status ?>
<?php foreach (['flash_error' => 'error', 'flash_success' => 'success'] as $_flashKey => $_flashType): ?>
<?php if (!empty($_SESSION[$_flashKey])): ?>
<div hidden data-app-flash="<?= $_flashType ?>"><?= htmlspecialchars($_SESSION[$_flashKey], ENT_QUOTES, 'UTF-8') ?></div>
<?php unset($_SESSION[$_flashKey]); endif; ?>
<?php endforeach; ?>
<?php
// เตือนก่อน Nap Key หมดอายุ (คู่มือ NAPPLUS LAB API: token อายุ 1 ปี) วันที่จาก NAPPLUS_KEY_EXPIRES ใน .env (YYYY-MM-DD)
$_nav_key_exp  = (string)config_get('napplus.nap_key_expires', '');
$_nav_key_date = DateTimeImmutable::createFromFormat('!Y-m-d', $_nav_key_exp) ?: null;
if ($_nav_key_date !== null):
    $_nav_key_days = (int)(new DateTimeImmutable('today'))->diff($_nav_key_date)->format('%r%a');
    if ($_nav_key_days <= 30):
        $_nav_key_cls = $_nav_key_days < 0 ? 'alert-danger' : 'alert-warning';
        $_nav_key_msg = $_nav_key_days < 0
            ? 'Nap Key หมดอายุแล้วเมื่อ ' . $_nav_key_exp . ' ส่งผลเข้า NAP ไม่ได้ ให้ Re Gen Key ในเว็บ NAPPLUS แล้วแก้ NAPPLUS_PASSWORD และ NAPPLUS_KEY_EXPIRES ใน .env'
            : 'Nap Key จะหมดอายุในอีก ' . $_nav_key_days . ' วัน (' . $_nav_key_exp . ') ให้ Re Gen Key ในเว็บ NAPPLUS แล้วแก้ NAPPLUS_PASSWORD และ NAPPLUS_KEY_EXPIRES ใน .env';
?>
<div class="alert <?= $_nav_key_cls ?> d-flex align-items-center gap-2 rounded-0 mb-0 py-2" role="alert">
  <i class="ti ti-key fs-2" aria-hidden="true"></i>
  <span class="flex-grow-1"><?= htmlspecialchars($_nav_key_msg, ENT_QUOTES, 'UTF-8') ?></span>
</div>
<?php endif; endif; ?>


<header class="navbar d-none d-lg-flex d-print-none" id="layout-navbar"
  data-session-remaining="<?= (int)$sessionRemaining ?>">
  <div class="container-xl">
    <span class="fw-semibold col text-break me-2"><?= htmlspecialchars(config_hospital_name(), ENT_QUOTES) ?></span>
    <div class="navbar-nav flex-row align-items-center gap-2">
      <?php include __DIR__ . '/user_menu.php'; ?>
    </div>
  </div>
</header>

