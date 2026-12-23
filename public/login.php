<?php
require_once dirname(__DIR__) . '/includes/session_policy.php';
app_session_start();
require_once dirname(__DIR__) . '/includes/csrf.php';
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/preflight.php';
$_checks = preflight_checks();
$_hisWarning = preflight_his_warning($_checks); // ต่อ HOSxP ไม่ได้ยังล็อกอินด้วยบัญชีผู้ดูแลของ NapLab ได้
$_hisNotSet = $_hisWarning === PREFLIGHT_HIS_NOT_SET;
if (!preflight_ready($_checks)) {
    header('Location: setup.php');
    exit;
}
$local_conn = \NapLab\Database::localOrNull();

// IP นี้ถูกล็อกอยู่ไหม
$_is_ip_locked = false;
$_remaining_lock_minutes = 0;
$_client_ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));

if ($_client_ip !== '' && isset($local_conn) && $local_conn instanceof PDO) {
    try {
        $_lock_stm = $local_conn->prepare("
            SELECT COUNT(*) AS fail_count,
                   TIMESTAMPDIFF(MINUTE, MAX(created_at), NOW()) AS min_since_last
            FROM usage_login_log
            WHERE success = 0
              AND ip = ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
        ");
        $_lock_stm->execute([$_client_ip]);
        $_lock_row = $_lock_stm->fetch(PDO::FETCH_ASSOC);
        if ($_lock_row && (int)($_lock_row['fail_count'] ?? 0) >= 3) {
            $_is_ip_locked = true;
            $_remaining_lock_minutes = clamp(30 - (int)($_lock_row['min_since_last'] ?? 0), 1, 30);
        }
    } catch (Throwable) {
        error_log('NapLab: อ่านสถานะระงับการเข้าสู่ระบบไม่ได้');
    }
}

$_err_msg       = $_SESSION['error'] ?? (isset($_GET['expired']) ? 'เซสชันหมดอายุ กรุณาเข้าสู่ระบบใหม่' : null);
$_err_type      = $_SESSION['error_type'] ?? 'general';
$_err_remaining = (int)($_SESSION['remaining_attempts'] ?? 0);
$_err_lock_min  = (int)($_SESSION['remaining_minutes'] ?? $_remaining_lock_minutes);

unset($_SESSION['error'], $_SESSION['error_type'], $_SESSION['remaining_attempts'], $_SESSION['remaining_minutes']);
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>เข้าสู่ระบบ | NAPPLUS LAB API</title>
  <?php require dirname(__DIR__) . '/app/views/head.php'; ?>
</head>
<body>
<main class="page page-center">
  <div class="container-tight py-4">
    <div class="text-center mb-4">
      <img src="<?= htmlspecialchars(hospital_emblem_url(), ENT_QUOTES) ?>" style="height: 64px; width: auto" class="mw-100 object-fit-contain mb-2 <?= hospital_emblem_class() ?>" alt="">
      <div class="h3 mb-0"><?= htmlspecialchars(config_hospital_name(), ENT_QUOTES) ?></div>
    </div>
    <div class="card card-md">
      <div class="card-body">
        <h1 class="h2 text-center mb-4">เข้าสู่ระบบ NAPPLUS LAB API</h1>
        <?php if ($_is_ip_locked): ?>
              <div class="alert alert-danger d-flex align-items-center gap-3 mb-3" role="alert">
                <i class="ti ti-lock fs-1" aria-hidden="true"></i>
                <div>
                  <h6 class="alert-heading mb-1">ระบบระงับการเข้าสู่ระบบชั่วคราว</h6>
                  <small>มีการกรอกรหัสผ่านผิดเกิน 3 ครั้ง กรุณารออีกประมาณ <b><?= $_remaining_lock_minutes ?> นาที</b> แล้วลองใหม่อีกครั้ง</small>
                </div>
              </div>
            <?php endif; ?>

            <?php // แสดงข้อความจากการเข้าสู่ระบบ ?>
            <?php if (!empty($_err_msg) && !($_err_type === 'his' && $_hisWarning !== '')): // กล่องเหลืองด้านล่างบอกแล้ว ?>
              <?php if ($_err_type === 'locked'): ?>
                <?php if (!$_is_ip_locked): // ถ้าแสดงกล่องระงับด้านบนแล้ว ไม่ต้องแสดงซ้ำ ?>
                  <div class="alert alert-danger mb-3" role="alert">
                    <h6 class="alert-heading mb-1"><i class="ti ti-lock fs-4 me-1" aria-hidden="true"></i>ระงับการเข้าสู่ระบบชั่วคราว</h6>
                    <p class="mb-1">ระบบตรวจพบการกรอกรหัสผ่านผิดพลาดครบ <b>3 ครั้ง</b> เพื่อความปลอดภัยของฐานข้อมูล ระบบได้ทำการระงับการเข้าสู่ระบบชั่วคราว</p>
                    <p class="mb-0 fw-medium"><i class="ti ti-clock fs-4 me-1" aria-hidden="true"></i>กรุณารออีกประมาณ <b><?= $_err_lock_min ?> นาที</b> แล้วลองใหม่อีกครั้ง</p>
                  </div>
                <?php endif; ?>
              <?php elseif ($_err_type === 'auth_fail'): ?>
                <div class="alert alert-warning mb-3" role="alert">
                  <h6 class="alert-heading mb-1"><i class="ti ti-alert-triangle fs-4 me-1" aria-hidden="true"></i>ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง</h6>
                  <p class="mb-0">เหลืออีก <?= $_err_remaining ?> ครั้ง ถ้าผิดครบจะล็อก 30 นาที</p>
                </div>
              <?php elseif ($_err_type === 'denied'): ?>
                <div class="alert alert-danger mb-3" role="alert">
                  <h6 class="alert-heading mb-1"><i class="ti ti-ban fs-4 me-1" aria-hidden="true"></i>ปฏิเสธการเข้าใช้งานระบบ</h6>
                  <p class="mb-1"><?= htmlspecialchars((string)$_err_msg, ENT_QUOTES, 'UTF-8') ?></p>
                  <p class="mb-0 small"><i class="ti ti-info-circle fs-4 me-1" aria-hidden="true"></i>บัญชีของท่านยังไม่ได้รับสิทธิ์เข้าใช้งานระบบ โปรดติดต่อผู้ดูแลระบบเพื่อเพิ่มสิทธิ์การเข้าใช้งาน</p>
                </div>
              <?php else: ?>
                <div class="alert alert-warning mb-3" role="alert">
                  <?= htmlspecialchars((string)$_err_msg, ENT_QUOTES, 'UTF-8') ?>
                </div>
              <?php endif; ?>
            <?php endif; ?>

            <?php if ($_hisWarning !== ''): ?>
              <div class="alert alert-warning mb-3" role="alert">
                <h6 class="alert-heading mb-1"><i class="ti ti-database-off fs-4 me-1" aria-hidden="true"></i><?= $_hisNotSet ? PREFLIGHT_HIS_NOT_SET : 'เชื่อมต่อ HOSxP ไม่ได้' ?></h6>
                <?php if ($_hisNotSet): ?><div>กรอก HIS_DB_* ในไฟล์ .env</div><?php endif; ?>
                <div<?= $_hisNotSet ? ' class="mt-1"' : '' ?>>แจ้งผู้ดูแลระบบ</div>
              </div>
            <?php endif; ?>
            <form action="login_verify.php" method="POST" id="loginForm">
              <?php echo csrf_field(); ?>
              <div class="mb-3">
                <label class="form-label" for="username_txt">ชื่อผู้ใช้งาน (Username)</label>
                <div class="input-group input-group-flat">
                  <span class="input-group-text"><i class="ti ti-user" aria-hidden="true"></i></span>
                  <input type="text" autocomplete="username" name="username_txt" id="username_txt" class="form-control" placeholder="username" required autofocus <?= $_is_ip_locked ? 'disabled' : '' ?>>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label" for="password_txt">รหัสผ่าน (Password)</label>
                <div class="input-group input-group-flat">
                  <span class="input-group-text"><span class="ti ti-lock"></span></span>
                  <input type="password" autocomplete="current-password" name="password_txt" id="password_txt" class="form-control" placeholder="&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;&#xb7;" required <?= $_is_ip_locked ? 'disabled' : '' ?>>
                  <button type="button" class="btn btn-outline-secondary" data-password-toggle aria-pressed="false" aria-label="แสดงรหัสผ่าน"><i class="ti ti-eye-off" aria-hidden="true"></i></button>
                </div>
              </div>

              <div class="form-footer"><button type="submit" name="btn_login" class="btn btn-primary w-100" <?= $_is_ip_locked ? 'disabled' : '' ?>>เข้าสู่ระบบ</button></div>
            </form>
      </div>
    </div>
  </div>
</main>
<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>
<script src="assets/js/login.js?v=<?= filemtime(__DIR__ . '/assets/js/login.js') ?>"></script>
</body>
</html>
