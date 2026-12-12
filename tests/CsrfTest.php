<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/csrf.php';

// รับโทเค็นเฉพาะช่องที่แอปส่งจริง: ฟอร์ม (_csrf_token) และ postJson (X-CSRF-TOKEN)
$_SESSION = ['_csrf_token' => 'test-token'];
$_POST = ['_csrf_token' => 'test-token'];
check('csrf จากฟอร์ม', csrf_validate(), true);

$_POST = [];
$_SERVER['HTTP_X_CSRF_TOKEN'] = 'test-token';
check('csrf จาก header ของ postJson', csrf_validate(), true);
unset($_SERVER['HTTP_X_CSRF_TOKEN']);

$_POST = ['_token' => 'test-token'];
check('csrf ไม่รับช่อง _token ที่ไม่มีใครส่ง', csrf_validate(), false);

$_POST = ['_csrf_token' => ['test-token']];
check('csrf ค่าเป็น array ไม่พัง', csrf_validate(), false);

$_POST = [];
$_SESSION = [];
