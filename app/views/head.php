<?php $assets = 'assets/'; // ทุกหน้าที่ใช้ head.php อยู่ที่รากของเว็บ
?>
<?php // ไอคอนแท็บใช้ตราเดียวกับเมนูด้านข้าง (อัปโหลด → HOSxP → ไอคอนโรงพยาบาล) หน้า setup อาจยังไม่ได้โหลด config ?>
<link rel="icon" href="<?= function_exists('hospital_emblem_url') ? htmlspecialchars(hospital_emblem_url(), ENT_QUOTES) : $assets . 'img/building-hospital.svg' ?>">
<link rel="stylesheet" href="<?= $assets ?>vendor/tabler/tabler.min.css?v=1.7.5">
<script src="<?= $assets ?>vendor/tabler/tabler-theme.min.js?v=1.7.5"></script>
<link rel="stylesheet" href="<?= $assets ?>vendor/tabler-icons/tabler-icons.min.css?v=3.52.0">
<?php // ช่อง select ทุกหน้าใช้ Tom Select (app.js) สไตล์ของ Tabler สำหรับ Tom Select อยู่ใน tabler-vendors ?>
<link rel="stylesheet" href="<?= $assets ?>vendor/libs/tom-select/tom-select.bootstrap5.min.css?v=2.7.0">
<link rel="stylesheet" href="<?= $assets ?>vendor/tabler/tabler-vendors.min.css?v=1.7.5">
<?php // โหลดฟอนต์ตัวปกติทันที ไม่ต้องรอ CSS ลดอาการฟอนต์แวบตอนเปลี่ยนหน้า ?>
<link rel="preload" href="<?= $assets ?>vendor/sarabun/sarabun-thai-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= $assets ?>vendor/sarabun/sarabun-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $assets ?>vendor/sarabun/sarabun.css?v=<?= filemtime(__DIR__ . '/../../public/assets/vendor/sarabun/sarabun.css') ?>">
<link rel="stylesheet" href="<?= $assets ?>css/app.css?v=<?= filemtime(__DIR__ . '/../../public/assets/css/app.css') ?>">
<?php // Datepicker ของ Tabler ใช้ vanilla-calendar-pro ต้องโหลดก่อน tabler.min.js ?>
<script defer src="<?= $assets ?>vendor/libs/vanilla-calendar-pro/index.js?v=3.4.2"></script>
<script defer src="<?= $assets ?>vendor/tabler/tabler.min.js?v=1.7.5"></script>
<script defer src="<?= $assets ?>js/password_toggle.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/password_toggle.js') ?>"></script>
