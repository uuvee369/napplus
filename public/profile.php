<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/auth_guard.php';
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/avatar.php';

$userId      = (string)($_SESSION["user_id"] ?? "");
$displayName = (string)($_SESSION["providername"] ?? $userId);
$position    = (string)($_SESSION["position"] ?? "-");

// อัปโหลด/ลบรูปโปรไฟล์ เก็บใน NapLab เท่านั้น (รูปใน HOSxP ไม่ถูกแตะ)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once dirname(__DIR__) . '/includes/image_upload.php';
    try {
        if (!csrf_validate()) {
            throw new RuntimeException('CSRF token ไม่ถูกต้อง หรือเซสชันหมดอายุ กรุณาลองใหม่');
        }
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'avatar') {
            image_save_webp('avatar', 'avatars', user_avatar_name($userId));
            redirect_with_message('บันทึกรูปโปรไฟล์เรียบร้อยแล้ว');
        }
        if ($action === 'avatar_delete') {
            image_delete('avatars', user_avatar_name($userId));
            redirect_with_message(!empty($_SESSION['his_photo']) ? 'กลับไปใช้รูปจาก HOSxP เรียบร้อยแล้ว' : 'ลบรูปโปรไฟล์เรียบร้อยแล้ว');
        }
        throw new RuntimeException('ไม่รู้จักคำสั่งนี้');
    } catch (PDOException $e) { // สืบทอด RuntimeException ต้องดักก่อน ข้อความดิบมีชื่อเครื่อง/บัญชี
        redirect_with_message(app_error_message('บันทึกรูปไม่สำเร็จ กรุณาลองใหม่หรือแจ้งผู้ดูแลระบบ', $e), ok: false);
    } catch (RuntimeException $e) {
        redirect_with_message($e->getMessage(), ok: false);
    }
}

$hasUpload  = user_avatar_upload_url($userId) !== null;
$deleteText = !empty($_SESSION['his_photo']) ? 'กลับไปใช้รูปจาก HOSxP' : 'ลบรูป';

$pageTitle   = 'โปรไฟล์';
require dirname(__DIR__) . '/app/views/layout_top.php';
?>

          <!-- ข้อมูลผู้ใช้งาน: รูปที่อัปโหลด หรือรูปจาก HOSxP (includes/avatar.php) -->
          <div class="card mb-3">
            <div class="card-header"><h2 class="card-title">ข้อมูลผู้ใช้งาน</h2></div>
            <div class="card-body">
              <div class="row g-3 align-items-center mb-3">
                <div class="col-auto"><?= user_avatar_html('avatar-xl') ?></div>
                <div class="col-auto d-flex flex-wrap gap-2">
                  <?php // ปุ่มอัปโหลดเป็น label ของช่องไฟล์ที่ซ่อนไว้ เลือกไฟล์แล้วส่งฟอร์มทันที (ชนิด/ขนาดไฟล์ตรวจที่ image_save_webp) ?>
                  <form id="avatarForm" method="post" enctype="multipart/form-data" class="d-none">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="avatar">
                    <input type="file" name="avatar" id="avatarFile" accept="image/jpeg,image/png,image/webp,image/gif" onchange="this.form.requestSubmit()">
                  </form>
                  <label for="avatarFile" class="btn btn-primary mb-0"><i class="ti ti-upload fs-4 me-1" aria-hidden="true"></i>อัปโหลดรูป</label>
                  <?php if ($hasUpload): ?>
                    <form method="post" data-confirm="<?= $deleteText ?>?" data-confirm-text="รูปที่อัปโหลดไว้จะถูกลบ" data-confirm-button="ลบรูป">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="avatar_delete">
                      <button type="submit" class="btn btn-outline-danger"><i class="ti ti-trash fs-4 me-1" aria-hidden="true"></i><?= $deleteText ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
              <dl class="datagrid datagrid-horizontal">
                <div class="datagrid-item"><dt class="datagrid-title">ชื่อผู้ใช้งาน</dt><dd class="datagrid-content"><?= htmlspecialchars($userId, ENT_QUOTES) ?></dd></div>
                <div class="datagrid-item"><dt class="datagrid-title">ชื่อ-นามสกุล</dt><dd class="datagrid-content"><?= htmlspecialchars($displayName, ENT_QUOTES) ?></dd></div>
                <div class="datagrid-item"><dt class="datagrid-title">ตำแหน่ง</dt><dd class="datagrid-content"><?= htmlspecialchars($position, ENT_QUOTES) ?></dd></div>
              </dl>
            </div>
          </div>

<?php require dirname(__DIR__) . '/app/views/layout_bottom.php'; ?>
