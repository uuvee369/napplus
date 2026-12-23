<?php
require_once dirname(__DIR__) . '/includes/session_policy.php';
app_session_start();
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/user_access.php';
require_once dirname(__DIR__) . '/includes/preflight.php';
if (!preflight_ready()) {
    header('Location: setup.php');
    exit;
}

$local_conn = \NapLab\Database::localOrNull();
require_once dirname(__DIR__) . '/includes/usage_log.php';
require_once dirname(__DIR__) . '/includes/csrf.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!csrf_validate()) {
		$_SESSION['error'] = 'คำขอไม่ถูกต้อง กรุณาลองใหม่';
		$_SESSION['error_type'] = 'general';
		header('Location: login.php');
		exit();
	}
}

$clientIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
$username = trim((string)($_POST['username_txt'] ?? ''));
$password = (string)($_POST['password_txt'] ?? '');

// นับรหัสผิดและบันทึกรหัสผิดทีละคำขอ ยิงพร้อมกันแล้วข้ามตัวนับไม่ได้ (ล็อกทั้งระบบพอ ล็อกอินไม่กี่ครั้งต่อนาที)
// MySQL ปล่อยล็อกเองเมื่อ request จบและปิด connection รอนานกว่า connect_timeout ของ HOSxP (8 วิ) ไม่งั้นตอน HOSxP ช้าคนถัดไปได้ข้อความ error
if ($local_conn instanceof PDO) {
	try {
		$locked = (int)$local_conn->query("SELECT GET_LOCK('naplab_login', 15)")->fetchColumn() === 1;
	} catch (Throwable $e) {
		$locked = false;
	}
	if (!$locked) {
		$_SESSION['error_type'] = 'general';
		$_SESSION['error'] = 'ระบบกำลังตรวจการเข้าสู่ระบบอื่นอยู่ กรุณาลองใหม่';
		header('Location: login.php');
		exit();
	}
}

// ผิด 3 ครั้งใน 30 นาที ล็อก
if ($clientIp !== '' && isset($local_conn) && $local_conn instanceof PDO) {
	try {
		$rateStm = $local_conn->prepare(
			"SELECT COUNT(*) AS fail_count,
			        TIMESTAMPDIFF(MINUTE, MAX(created_at), NOW()) AS min_since_last
			 FROM usage_login_log
			 WHERE success = 0
			   AND (ip = :ip OR (:user != '' AND (username = :user OR user_id = :user)))
			   AND created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
		);
		$rateStm->execute([':ip' => $clientIp, ':user' => $username]);
		$rateRow = $rateStm->fetch(PDO::FETCH_ASSOC);
		$failCount = (int)($rateRow['fail_count'] ?? 0);
		if ($failCount >= 3) {
			$minSinceLast = (int)($rateRow['min_since_last'] ?? 0);
			$remMin = clamp(30 - $minSinceLast, 1, 30);

			system_log_login($local_conn, null, $username, false, "Blocked: ถูกระงับชั่วคราวเนื่องจากกรอกรหัสผิดครบ 3 ครั้ง (Lock 30m)", true);
			$_SESSION['error_type'] = 'locked';
			$_SESSION['remaining_minutes'] = $remMin;
			$_SESSION['error'] = "บัญชีหรือ IP ของท่านถูกระงับชั่วคราวเนื่องจากกรอกรหัสผ่านผิดเกิน 3 ครั้ง (กรุณารออีก {$remMin} นาที)";
			header('Location: login.php');
			exit();
		}
	} catch (Throwable $e) { }
}

if (empty($username)) {
	$_SESSION['error_type'] = 'warning';
	$_SESSION['error'] = "กรุณากรอกชื่อผู้ใช้งาน (Username)";
	header("Location: login.php");
	exit();
} else if (empty($password)) {
	$_SESSION['error_type'] = 'warning';
	$_SESSION['error'] = "กรุณากรอกรหัสผ่าน (Password)";
	header("Location: login.php");
	exit();
} else {
	// บัญชีผู้ดูแลของ NapLab ตรวจกับฐาน NapLab อย่างเดียว ชื่ออื่นตรวจกับ HOSxP
	$user = null; // [ชื่อผู้ใช้, ชื่อที่แสดง, ตำแหน่ง, เพศ '1'|'2'|null, มีรูปใน HOSxP]
	if (local_admin_exists($local_conn, $username)) {
		if (local_admin_verify($local_conn, $username, $password)) {
			$user = [trim($username), 'ผู้ดูแลระบบ NapLab', 'บัญชีผู้ดูแลของ NapLab', null, false];
		}
	} else {
		$conn = \NapLab\Database::hisOrNull();
		if (!$conn instanceof PDO) {
			$_SESSION['error_type'] = 'his';
			$_SESSION['error'] = 'เชื่อมต่อ HOSxP ไม่ได้';
			header('Location: login.php');
			exit();
		}
		try {
			// ตำแหน่งจาก doctor_position ถ้าว่างใช้ของ Provider ID (แบบเดียวกับแท็บสิทธิ์) เพศจาก doctor.sex (1 ชาย 2 หญิง) และมีรูปใน opduser ไหม ใช้แสดงรูปโปรไฟล์ (includes/avatar.php)
			$stm = $conn->prepare("SELECT o.officer_id, o.officer_name, o.officer_login_name, o.officer_login_password_md5, COALESCE(NULLIF(TRIM(p.name), ''), NULLIF(TRIM(d.provider_id_position), '')) AS position_name,
					d.sex, EXISTS (SELECT 1 FROM opduser u WHERE u.loginname = o.officer_login_name AND length(u.picture) > 0) AS has_photo
				FROM officer o
				LEFT JOIN doctor d ON d.code = o.officer_doctor_code
				LEFT JOIN doctor_position p ON p.id = d.position_id
				WHERE o.officer_login_name = ? AND o.officer_active = 'Y'"); // บัญชีที่ปิดใน HOSxP แล้ว (เช่น ลาออก) เข้าไม่ได้
			$stm->execute([$username]);
			$data = $stm->fetch();
		} catch (PDOException $e) {
			error_log('login: HOSxP officer lookup failed: ' . $e->getMessage());
			$_SESSION['error_type'] = 'general';
			$_SESSION['error'] = 'ตรวจรหัสผ่านกับ HOSxP ไม่สำเร็จ กรุณาลองใหม่หรือแจ้งผู้ดูแลระบบ';
			header('Location: login.php');
			exit();
		}
		if ($data && hash_equals((string)$data['officer_login_password_md5'] |> trim(...) |> strtolower(...), md5($password))) {
			$loginName = trim((string)$data['officer_login_name']);
			$user = [$loginName, $data['officer_name'] ?: $loginName, $data['position_name'] ?: '-',
				trim((string)$data['sex']) ?: null, (bool)$data['has_photo']];
		}
	}

	if ($user) {
		[$loginName, $displayName, $position, $sex, $hasPhoto] = $user;
		$access = user_access($local_conn, $loginName);
		if (!$access['allowed']) {
			system_log_login($local_conn, $loginName, $displayName, false, 'ไม่มีสิทธิ์เข้าใช้งานระบบ');
			$_SESSION['error_type'] = 'denied';
			$_SESSION['error'] = 'คุณไม่มีสิทธิ์เข้าใช้งานระบบ';
			header('Location: login.php');
			exit;
		}

		$_SESSION = [];
		session_regenerate_id(true);
		$_SESSION['user_id'] = $loginName;
		$_SESSION['providername'] = $displayName;
		$_SESSION['position'] = $position;
		$_SESSION['login_time'] = time();
		$_SESSION['last_activity'] = time();
		$_SESSION['user_role'] = user_role($local_conn, $loginName);
		$_SESSION['is_admin'] = $access['admin'];
		$_SESSION['sex'] = $sex;
		$_SESSION['his_photo'] = $hasPhoto;

		system_log_login($local_conn, $loginName, $displayName, true, "เข้าสู่ระบบสำเร็จ");
		usage_logs_purge($local_conn);
		header('Location: index.php');
		exit();
	}

	// รหัสผิด: บันทึกแล้วนับครั้งที่ผิดในรอบ 30 นาที
	system_log_login($local_conn, null, $username, false, "ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง (Invalid credentials)");
	$currentFails = 1;
	if (isset($local_conn) && $local_conn instanceof PDO) {
		try {
			$fStm = $local_conn->prepare(
				"SELECT COUNT(*) FROM usage_login_log
				 WHERE success = 0
				   AND (ip = :ip OR (:user != '' AND (username = :user OR user_id = :user)))
				   AND created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
			);
			$fStm->execute([':ip' => $clientIp, ':user' => $username]);
			$currentFails = (int)$fStm->fetchColumn();
		} catch (Throwable $e) {}
	}

	if ($currentFails >= 3) {
		$_SESSION['error_type'] = 'locked';
		$_SESSION['remaining_minutes'] = 30;
		$_SESSION['error'] = "คุณกรอกรหัสผ่านผิดครบ 3 ครั้ง ระบบได้ทำการระงับการเข้าสู่ระบบชั่วคราวเป็นเวลา 30 นาที";
	} else {
		$remAttempts = clamp(3 - $currentFails, 1, 3);
		$_SESSION['error_type'] = 'auth_fail';
		$_SESSION['remaining_attempts'] = $remAttempts;
		$_SESSION['error'] = "ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง (ผิดครั้งที่ {$currentFails}/3 ครั้ง — เหลือโอกาสอีก {$remAttempts} ครั้ง)";
	}
	header("Location: login.php");
	exit();
}
