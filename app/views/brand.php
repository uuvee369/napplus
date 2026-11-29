<?php // ตราในเมนูด้านข้าง (ตราที่อัปโหลดในหน้าตั้งค่า หรือรูปจาก HOSxP: hospital_emblem_url) พร้อมปุ่มปักหมุดของ Tabler (Page layouts > Pin button and saved state) ?>
<div class="navbar-brand">
  <a href="index.php" aria-label="NAPPLUS LAB API หน้าภาพรวม">
    <img src="<?= htmlspecialchars(hospital_emblem_url(), ENT_QUOTES) ?>" alt="" class="navbar-brand-image <?= hospital_emblem_class() ?>"><span class="nav-link-title ms-2 text-body">NAPPLUS LAB API</span>
  </a>
  <button type="button" class="btn btn-action btn-sm d-none d-lg-inline-flex" data-bs-toggle="sidebar-folded" aria-pressed="false" aria-label="ปักหมุดเมนูด้านข้าง" title="ปักหมุดเมนูด้านข้าง">
    <i class="ti ti-pin" aria-hidden="true"></i>
  </button>
</div>
