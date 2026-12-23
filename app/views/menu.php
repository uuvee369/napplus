<?php
$_currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$menuGroups = [
    'ส่งผลเข้า NAPPLUS' => [
        ['hiv_send.php', 'medical-cross', 'ส่งผล Anti-HIV'],
        ['bc_send.php', 'test-pipe', 'ส่งผล Blood Chemistry'],
    ],
    'ผลที่ลงแล้วใน NAPPLUS' => [
        ['hiv_results.php', 'search', 'Anti-HIV'],
        ['bc_results.php', 'flask', 'Blood Chemistry'],
    ],
    'ภาพรวมและรายงาน' => [
        ['index.php', 'home', 'ภาพรวม'],
        ['hosxp_orders.php', 'building-hospital', 'ยอดใบสั่งแล็บใน HOSxP'],
        ['stats.php', 'chart-line', 'สถิติการส่งผล'],
    ],
];
if (!$canSend) unset($menuGroups['ส่งผลเข้า NAPPLUS']);
if ($isAdmin) {
    $menuGroups['สำหรับผู้ดูแลระบบ'] = [
        ['settings.php', 'settings', 'ตั้งค่าระบบ'],
        ['usage_history.php', 'history', 'ประวัติการใช้งาน'],
    ];
}
?>
<aside id="layout-menu" class="navbar navbar-vertical navbar-expand-lg d-print-none" aria-label="เมนูหลัก">
  <div class="container-fluid">
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu" aria-controls="sidebar-menu" aria-expanded="false" aria-label="เปิดหรือปิดเมนูหลัก">
      <span class="navbar-toggler-icon"></span>
    </button>
    <?php include __DIR__ . '/brand.php'; ?>
    <div class="navbar-nav flex-row d-lg-none">
      <?php include __DIR__ . '/user_menu.php'; ?>
    </div>
    <div class="collapse navbar-collapse" id="sidebar-menu">
      <ul class="navbar-nav pb-3">
        <?php foreach ($menuGroups as $groupTitle => $items): ?>
          <li class="nav-item px-3 pt-3 pb-1"><span class="subheader nav-link-title"><?= htmlspecialchars($groupTitle, ENT_QUOTES, 'UTF-8') ?></span></li>
          <?php foreach ($items as $_item): ?>
            <?php [$href, $icon, $label] = $_item; ?>
            <?php $_active = $href === $_currentPage; ?>
            <li class="nav-item<?= $_active ? ' active' : '' ?>">
              <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>" class="nav-link" aria-label="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>"<?= $_active ? ' aria-current="page"' : '' ?>>
                <span class="nav-link-icon"><i class="ti ti-<?= $icon ?>" aria-hidden="true"></i></span>
                <span class="nav-link-title"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</aside>
