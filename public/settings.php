<?php
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/settings_actions.php';
require_once dirname(__DIR__) . '/app/bootstrap.php';

// เฉพาะ Admin
if (!user_is_admin($local_conn, $_SESSION['user_id'] ?? '')) {
    $_SESSION['flash_error'] = 'คุณไม่มีสิทธิ์เข้าถึงหน้าตั้งค่าระบบ (เฉพาะผู้ที่ได้รับอนุญาตเท่านั้น)';
    header('Location: index.php');
    exit();
}

// ฐาน HOSxP (อ่านอย่างเดียว) ใช้เติมชื่อและรายชื่อเจ้าหน้าที่ ถ้าเชื่อมไม่ได้หน้ายังใช้งานได้
$conn = \NapLab\Database::hisOrNull();
$his = isset($conn) && $conn instanceof PDO ? $conn : null;

// ฟอร์มในหน้านี้ส่งกลับมาที่หน้านี้
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $back   = match ($action) {
        'permissions' => "settings.php?tab={$action}",
        default              => 'settings.php',
    };
    try {
        if (!csrf_validate()) {
            throw new RuntimeException('CSRF token ไม่ถูกต้อง หรือเซสชันหมดอายุ กรุณาลองใหม่');
        }
        if ($action === 'settings') {
            settings_save(\NapLab\Database::local(), $_POST);
            redirect_with_message('บันทึกการตั้งค่าเรียบร้อยแล้ว', to: $back);
        }
        if ($action === 'emblem' || $action === 'emblem_delete') {
            require_once dirname(__DIR__) . '/includes/image_upload.php';
            if ($action === 'emblem') {
                image_save('banner_logo', 'banner_logo', 'banner_logo', allowSvg: true);
                redirect_with_message('บันทึกตราสัญลักษณ์เรียบร้อยแล้ว', to: $back);
            }
            image_delete('banner_logo', 'banner_logo');
            redirect_with_message('กลับไปใช้รูปจาก HOSxP เรียบร้อยแล้ว', to: $back);
        }
        if ($action === 'permissions') {
            $users = json_decode((string)($_POST['users_json'] ?? ''), true);
            if (!is_array($users)) throw new RuntimeException('ข้อมูลรายชื่อผู้ใช้ไม่ถูกต้อง');
            $message = permissions_save($local_conn, $his, $users, (string)$_SESSION['user_id'], [
                'display_name'  => (string)($_SESSION['providername'] ?? ''),
                'position_name' => (string)($_SESSION['position'] ?? ''),
            ]);
            redirect_with_message($message, to: $back);
        }
        throw new RuntimeException('ไม่รู้จักคำสั่งนี้');
    } catch (RuntimeException $e) {
        redirect_with_message($e->getMessage(), ok: false, to: $back);
    }
}

$settings = config_app_settings();

// รายชื่อผู้มีสิทธิ์ (ชื่อ ตำแหน่ง ระดับสิทธิ์)
try {
    $_perm_users_list = $local_conn->query("SELECT `user_id`, `display_name`, `position_name`, `role` FROM `settings_access` ORDER BY `user_id`")
        ->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $_perm_ex) {
    http_response_code(503);
    exit('อ่านรายชื่อผู้มีสิทธิ์จากฐาน NapLab ไม่สำเร็จ');
}

// เติมชื่อ/ตำแหน่งที่ยังว่างจาก HOSxP และโหลดรายชื่อเจ้าหน้าที่ให้เลือก
$_officers = [];
$_officersError = $his ? '' : 'เชื่อมต่อฐานข้อมูล HIS ไม่ได้ จึงยังเพิ่มผู้ใช้จากรายชื่อเจ้าหน้าที่ไม่ได้';
if ($his) {
    try {
        $names = his_officer_names($his, array_column($_perm_users_list, 'user_id'));
        foreach ($_perm_users_list as &$row) {
            $found = $names[$row['user_id']] ?? null;
            if (!$found) continue;
            if ((empty($row['display_name']) || $row['display_name'] === $row['user_id']) && !empty($found['display_name'])) {
                $row['display_name'] = $found['display_name'];
            }
            if (empty($row['position_name']) && !empty($found['position_name'])) {
                $row['position_name'] = $found['position_name'];
            }
        }
        unset($row);
        $_officers = his_officers($his);
    } catch (Throwable $_his_ex) {
        $_officersError = 'อ่านรายชื่อเจ้าหน้าที่จาก HIS ไม่สำเร็จ';
    }
}

// รายการแล็บจาก HOSxP ให้เลือกในแท็บรหัสแล็บ (ทั้งที่เปิดและปิดใช้งาน เพื่อเตือนรหัสที่ถูกปิดไปแล้ว)
$_labItems = [];
$_labItemsError = $his ? '' : 'เชื่อมต่อฐานข้อมูล HIS ไม่ได้ จึงยังเลือกรหัสแล็บไม่ได้ ค่าที่บันทึกไว้ยังใช้งานตามเดิม';
if ($his) {
    try {
        $_labItems = $his->query("SELECT lab_items_code AS code, lab_items_name AS name, (active_status = 'Y')::int AS active FROM lab_items ORDER BY lab_items_name")
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $_lab_ex) {
        $_labItemsError = app_error_message('อ่านรายการแล็บจาก HIS ไม่สำเร็จ ค่าที่บันทึกไว้ยังใช้งานตามเดิม', $_lab_ex);
    }
}

// ช่องรหัสแล็บ: [section, key, ชื่อที่แสดง] ทุกช่องเลือกได้หลายรหัส
$_labFields = [
    'tab-lab' => [
        'รหัส Lab HIV' => [['lab', 'hiv_codes', 'Anti-HIV'], ['lab', 'pcr_codes', 'PCR for HIV']],
        'รหัส Lab CD4' => [['lab', 'code_cd4_pct', '%CD4'], ['lab', 'code_cd4_abs', 'Absolute CD4']],
        'รหัส Lab Viral Load (VL)' => [['lab', 'code_vl_display', 'VL (ค่าพร้อมเครื่องหมาย)'], ['lab', 'code_vl_log10', 'VL log10']],
    ],
    'tab-bc' => [
        'รหัส Lab Blood Chemistry' => [
            ['bc', 'code_wbc', 'WBC'], ['bc', 'code_hb', 'Hb'], ['bc', 'code_cr', 'Creatinine'],
            ['bc', 'code_chol', 'Cholesterol'], ['bc', 'code_fbs', 'FBS'], ['bc', 'code_tg', 'Triglyceride'],
            ['bc', 'code_sgpt_alt', 'SGPT / ALT'],
        ],
    ],
];

#[\NoDiscard]
function iv(string $section, string $key, string $default = ''): string {
    global $settings;
    $v = $settings[$section][$key] ?? $default;
    return htmlspecialchars((string)$v, ENT_QUOTES);
}
$_emblemUrl    = hospital_emblem_url();
$_emblemCustom = str_starts_with($_emblemUrl, 'uploads/'); // false = ใช้รูปจาก HOSxP
$pageTitle   = 'ตั้งค่าระบบ';
$pageScripts = ['assets/js/settings.js'];
require dirname(__DIR__) . '/app/views/layout_top.php';
?>
<div class="card">
  <div class="card-header">
                  <ul class="nav nav-tabs card-header-tabs flex-wrap" role="tablist">
                    <li class="nav-item" role="presentation">
                      <button type="button" class="nav-link settings-tab-btn active" data-tab="site" data-bs-toggle="tab" data-bs-target="#tab-site" role="tab" aria-controls="tab-site" aria-selected="true">
                        <i class="ti ti-medical-cross fs-4 me-1" aria-hidden="true"></i>ข้อมูลสถานพยาบาล
                      </button>
                    </li>
                    <li class="nav-item" role="presentation">
                      <button type="button" class="nav-link settings-tab-btn" data-tab="naphn" data-bs-toggle="tab" data-bs-target="#tab-naphn" role="tab" aria-controls="tab-naphn" aria-selected="false">
                        <i class="ti ti-link fs-4 me-1" aria-hidden="true"></i>จับคู่ NAP ↔ HN
                      </button>
                    </li>
                    <li class="nav-item" role="presentation">
                      <button type="button" class="nav-link settings-tab-btn" data-tab="lab" data-bs-toggle="tab" data-bs-target="#tab-lab" role="tab" aria-controls="tab-lab" aria-selected="false">
                        <i class="ti ti-dna fs-4 me-1" aria-hidden="true"></i>Lab HIV / CD4 / VL
                      </button>
                    </li>
                    <li class="nav-item" role="presentation">
                      <button type="button" class="nav-link settings-tab-btn" data-tab="bc" data-bs-toggle="tab" data-bs-target="#tab-bc" role="tab" aria-controls="tab-bc" aria-selected="false">
                        <i class="ti ti-test-pipe fs-4 me-1" aria-hidden="true"></i>Blood Chemistry
                      </button>
                    </li>
                    <li class="nav-item" role="presentation">
                      <button type="button" class="nav-link settings-tab-btn" data-tab="permissions" data-bs-toggle="tab" data-bs-target="#tab-permissions" role="tab" aria-controls="tab-permissions" aria-selected="false">
                        <i class="ti ti-shield fs-4 me-1" aria-hidden="true"></i>สิทธิ์ผู้ใช้
                      </button>
                    </li>
                  </ul>

  </div>
  <div class="card-body">
                  <form id="settingsForm" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="settings">

                    <div class="tab-content p-0">
                    <div class="tab-pane fade show active" id="tab-site" role="tabpanel">
                      <div class="mb-4">
                        <h2 class="card-title">ข้อมูลโรงพยาบาล</h2>
                        <div class="row g-3">
                          <div class="col-md-6">
                            <label class="form-label">ชื่อโรงพยาบาล</label>
                            <?php // ว่างไว้ = ใช้ชื่อจาก HOSxP ที่แสดงเป็น placeholder ?>
                            <input type="text" class="form-control" name="site[hospital_name]"
                              value="<?= iv('site','hospital_name') ?>"
                              placeholder="<?= htmlspecialchars(his_hospital()['name'], ENT_QUOTES) ?>">
                          </div>
                          <div class="col-md-3">
                            <label class="form-label">HCODE
                              <span class="form-help" tabindex="0" role="button" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="รหัสสถานพยาบาลหลัก (5 หลัก)">?</span>
                            </label>
                            <?php // ว่างไว้ = ใช้รหัสจาก HOSxP ที่แสดงเป็น placeholder (เก็บที่ napplus.hcode เหมือนเดิม) ?>
                            <input type="text" class="form-control" name="napplus[hcode]"
                              value="<?= iv('napplus','hcode') ?>" placeholder="<?= htmlspecialchars(his_hospital()['code'], ENT_QUOTES) ?>">
                          </div>
                          <div class="col-md-3">
                            <label class="form-label">HCODE LAB
                              <span class="form-help" tabindex="0" role="button" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="รหัสห้อง Lab ที่ใช้กับ NAPPLUS ปกติเหมือนกับ HCODE">?</span>
                            </label>
                            <?php // ว่างไว้ = ใช้ HCODE ที่แสดงเป็น placeholder ?>
                            <input type="text" class="form-control" name="napplus[hcode_lab]"
                              value="<?= iv('napplus','hcode_lab') ?>" placeholder="<?= htmlspecialchars(config_hcode(), ENT_QUOTES) ?>">
                          </div>
                        </div>
                      </div>

                      <?php // ตราสัญลักษณ์: ใช้ที่เมนูด้านข้างและหน้าล็อกอิน ไม่อัปโหลด = รูปจาก HOSxP (hospital_emblem_url)
                            // ช่องผูกกับ emblemForm / emblemDeleteForm นอกฟอร์มหลัก ?>
                      <div class="mb-4">
                        <h2 class="card-title">ตราสัญลักษณ์โรงพยาบาล
                          <span class="form-help" tabindex="0" role="button" data-bs-toggle="popover" data-bs-trigger="focus" data-bs-placement="top" data-bs-content="รองรับไฟล์ JPG, PNG, WEBP, SVG, GIF ไม่เกิน 5MB แนะนำ PNG พื้นโปร่งใส">?</span>
                        </h2>
                        <div class="row g-3 align-items-center">
                          <div class="col-auto">
                            <img src="<?= htmlspecialchars($_emblemUrl, ENT_QUOTES) ?>" alt="ตราสัญลักษณ์ปัจจุบัน" style="height: 64px; width: auto" class="mw-100 object-fit-contain <?= hospital_emblem_class() ?>">
                          </div>
                          <div class="col-auto d-flex flex-wrap gap-2">
                            <?php // ปุ่มอัปโหลดเป็น label ของช่องไฟล์ที่ซ่อนไว้ เลือกไฟล์แล้วส่งฟอร์มทันที (ชนิด/ขนาดไฟล์ตรวจที่ image_save) ?>
                            <input type="file" name="banner_logo" id="emblemFile" form="emblemForm" class="d-none" accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml" onchange="this.form.requestSubmit()">
                            <label for="emblemFile" class="btn btn-primary mb-0"><i class="ti ti-upload fs-4 me-1" aria-hidden="true"></i>อัปโหลด</label>
                            <?php if ($_emblemCustom): ?>
                              <button type="submit" class="btn btn-outline-danger" form="emblemDeleteForm"><i class="ti ti-trash fs-4 me-1" aria-hidden="true"></i>กลับไปใช้รูปจาก HOSxP</button>
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    </div>

                    <!-- จับคู่เลข NAP ↔ HN จากเว็บ NAPPLUS (assets/js/settings.js → api/nap_hn_sync.php)
                         ช่องในแท็บนี้ไม่มี name จึงไม่ถูกส่งไปกับฟอร์มตั้งค่า และแท็บนี้ไม่มีปุ่มบันทึก -->
                    <div class="tab-pane fade" id="tab-naphn" role="tabpanel">
                      <div id="napHnSyncCard">
                        <h2 class="card-title">จับคู่เลข NAP กับ HN</h2>
                        <div class="row g-3 align-items-end">
                          <div class="col-md-7">
                            <label for="napHnSession" class="form-label">JSESSIONID จากเว็บ NAPPLUS</label>
                            <div class="input-group input-group-flat">
                              <input type="password" class="form-control" id="napHnSession" autocomplete="off">
                              <button type="button" class="btn btn-outline-secondary" data-password-toggle aria-pressed="false" aria-label="แสดงรหัสผ่าน"><i class="ti ti-eye-off" aria-hidden="true"></i></button>
                            </div>
                          </div>
                          <div class="col-md-2">
                            <label for="napHnDays" class="form-label">ย้อนหลัง (วัน)</label>
                            <input type="number" class="form-control" id="napHnDays" value="365" min="1" max="3650">
                          </div>
                          <div class="col-md-3">
                            <button type="button" class="btn btn-primary w-100" id="btnNapHnSync"><i class="ti ti-download me-1" aria-hidden="true"></i> ดึงข้อมูล</button>
                          </div>
                        </div>
                        <div class="mt-3 d-none" id="napHnProgress">
                          <div class="progress mb-2"><div class="progress-bar" role="progressbar" style="width: 0%"></div></div>
                          <div class="small text-secondary" id="napHnStatus"></div>
                        </div>
                      </div>
                    </div>

                    <?php foreach ($_labFields as $_tabId => $_groups): ?>
                    <div class="tab-pane fade" id="<?= $_tabId ?>" role="tabpanel">
                      <?php if ($_labItemsError !== ''): ?>
                        <div class="alert alert-warning" role="alert"><?= htmlspecialchars($_labItemsError, ENT_QUOTES, 'UTF-8') ?></div>
                      <?php endif; ?>
                      <?php foreach ($_groups as $_groupTitle => $_fields): ?>
                      <div class="mb-4">
                        <h2 class="card-title"><?= $_groupTitle ?></h2>
                        <div class="row g-3">
                          <?php foreach ($_fields as [$_sec, $_key, $_label]): ?>
                          <div class="col-md-6" data-lab-field>
                            <?php // Tom Select (assets/js/settings.js) ไม่มี name ค่าที่ส่งอยู่ในช่องซ่อน คั่นด้วย , ?>
                            <label class="form-label" for="lab_<?= $_key ?>_select"><?= $_label ?></label>
                            <select id="lab_<?= $_key ?>_select" class="form-select" multiple data-lab-select
                              data-placeholder="พิมพ์ชื่อหรือรหัสแล็บ"<?= $_labItems ? '' : ' disabled' ?>></select>
                            <input type="hidden" id="lab_<?= $_key ?>" name="<?= $_sec ?>[<?= $_key ?>]" value="<?= iv($_sec, $_key) ?>">
                            <div class="mt-2" data-lab-list></div>
                          </div>
                          <?php endforeach; ?>
                        </div>
                      </div>
                      <?php endforeach; ?>
                    </div>
                    <?php endforeach; ?>

                    <div class="tab-pane fade" id="tab-permissions" role="tabpanel">

                      <!-- ── ผู้ที่ได้รับสิทธิ์แล้ว ── -->
                      <div class="mb-4">
                        <h2 class="card-title">ผู้ที่ได้รับสิทธิ์เข้าใช้งานระบบ (Authorized Users)</h2>
                        <div id="permGrantedPanel">
                          <!-- rendered by JS on load -->
                        </div>
                      </div>

                      <!-- ── จัดการสิทธิ์ ── -->
                      <div class="mb-4">
                        <?php if ($_officersError !== ''): ?>
                          <div class="alert alert-danger" role="alert"><?= htmlspecialchars($_officersError, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php else: ?>
                        <div class="mb-3">
                          <input type="search" id="officerSearch" class="form-control" aria-label="ค้นหาเจ้าหน้าที่" placeholder="ค้นหาชื่อ ผู้ใช้งาน หรือตำแหน่ง">
                        </div>

                        <!-- รายชื่อทั้งหมด (toggle) -->
                        <div id="officersListWrapper" class="mt-1">
                          <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#officerChoices" aria-expanded="false" aria-controls="officerChoices">รายชื่อทั้งหมด</button>
                          <div id="officerChoices" class="collapse">
                            <div class="list-group list-group-selectable list-group-sm overflow-auto dropdown-menu-scrollable mt-2" id="officersList"></div>
                            <p id="noOfficerMatches" class="text-secondary d-none" role="status">ไม่พบรายชื่อที่ตรงกัน</p>
                          </div>
                        </div>
                        <?php endif; ?>

                        <div id="permSaveArea" class="mt-3 d-flex align-items-center gap-3 d-none">
                          <button type="button" id="btnSavePermissions" class="btn btn-primary">
                            <i class="ti ti-device-floppy fs-4 me-1" aria-hidden="true"></i>บันทึกสิทธิ์
                          </button>
                          <span id="permCurrentCount" class="small text-secondary"></span>
                        </div>
                      </div>
                    </div>

                    </div><!-- /.tab-content -->

                    <div class="d-flex justify-content-end gap-2 mt-3" id="mainSaveBtnArea">
                      <button type="button" class="btn btn-outline-secondary" id="btnReset">
                        <i class="ti ti-restore fs-4 me-1" aria-hidden="true"></i>รีเซ็ต
                      </button>
                      <button type="submit" class="btn btn-primary">
                        <i class="ti ti-device-floppy fs-4 me-1" aria-hidden="true"></i>บันทึกการตั้งค่า
                      </button>
                    </div>
                  </form>
                  <!-- ตราสัญลักษณ์ในแท็บข้อมูลสถานพยาบาล (ช่องผูกด้วย form="emblemForm" / "emblemDeleteForm") -->
                  <form id="emblemForm" method="post" enctype="multipart/form-data" class="d-none">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="emblem">
                  </form>
                  <form id="emblemDeleteForm" method="post" class="d-none" data-confirm="กลับไปใช้รูปจาก HOSxP?" data-confirm-text="รูปที่อัปโหลดไว้จะถูกลบ" data-confirm-button="ลบรูป">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="emblem_delete">
                  </form>
                  <!-- รายชื่อสิทธิ์ที่เลือกใน JS ส่งเป็น users_json -->
                  <form id="permForm" method="post" class="d-none">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="permissions">
                    <input type="hidden" name="users_json" id="permUsersJson">
                  </form>
  </div>
</div>

<script>window.PAGE = <?= json_encode(['currentUser' => (string)($_SESSION['user_id'] ?? ''), 'currentIsLocal' => local_admin_exists($local_conn, (string)($_SESSION['user_id'] ?? '')), 'permUsers' => $_perm_users_list, 'officers' => $_officers, 'labItems' => $_labItems], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
