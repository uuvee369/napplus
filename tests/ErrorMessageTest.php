<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/preflight.php';

// ข้อความดิบไปที่ log ไม่ต้องรกผลเทสต์
ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');

// ── APP_ENV: ค่าในตัวอย่างคือ production ต้องไม่มีข้อความดิบ ──
$raw = new PDOException('connection to server at "10.0.0.5", user "hosxp_reader" failed');
check('production ไม่ส่งข้อความดิบ', app_error_message('อ่านไม่สำเร็จ', $raw), 'อ่านไม่สำเร็จ');
check('ต่อ HOSxP ไม่ได้ ไม่มีชื่อเครื่องหรือบัญชี', str_contains(his_error_message($raw), '10.0.0.5') || str_contains(his_error_message($raw), 'hosxp_reader'), false);
check('ข้อผิดพลาดที่ไม่ใช่ PDO ได้ข้อความกลาง', his_error_message(new RuntimeException('x')), 'เชื่อมต่อ HOSxP ไม่สำเร็จ');

// development แสดงข้อความดิบ (ทดสอบในโปรเซสใหม่ เพราะค่า .env ถูกอ่านครั้งเดียวต่อโปรเซส)
$code = 'putenv("NAPLAB_ENV_FILE=" . ' . var_export(realpath(__DIR__ . '/../.env.example'), true) . ');'
    . 'ini_set("error_log", ' . var_export(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', true) . ');'
    . 'require ' . var_export(realpath(__DIR__ . '/../includes/config.php'), true) . ';'
    . 'echo app_error_message("อ่านไม่สำเร็จ", new Exception("raw detail"));';
foreach (['development' => 'raw detail', 'Development' => 'อ่านไม่สำเร็จ', 'prod' => 'อ่านไม่สำเร็จ'] as $mode => $want) {
    $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes, null, ['APP_ENV' => $mode] + getenv());
    $out = stream_get_contents($pipes[1]);
    proc_close($proc);
    check("APP_ENV={$mode}", trim($out), $want);
}

// ── endpoint ใน public/api ส่ง getMessage() ออกหน้าเว็บได้เฉพาะข้อความของเราเอง (NAPPLUS / ค่าผลแล็บ) ──
$leaks = [];
foreach (glob(__DIR__ . '/../public/api/*.php') as $file) {
    $catch = '';
    foreach (file($file) as $no => $line) {
        if (preg_match('/catch\s*\(([^)]*)\)/', $line, $m)) $catch = $m[1];
        if (str_contains($line, 'getMessage()') && !preg_match('/error_log|app_error_message|his_error_message/', $line)
            && !preg_match('/\b(NapApiError|LabValueError)\b/', $catch)) {
            $leaks[] = basename($file) . ':' . ($no + 1);
        }
    }
}
check('ไม่มี endpoint ส่งข้อความดิบของฐานออกหน้าเว็บ', $leaks, []);

// หน้าเว็บที่แสดง getMessage() ของ RuntimeException ต้องดัก PDOException ก่อน (PDOException สืบทอด RuntimeException ข้อความมีชื่อเครื่อง/บัญชี)
$pageLeaks = [];
foreach (glob(__DIR__ . '/../public/*.php') as $file) {
    $src = file_get_contents($file);
    $runtimeAt = strpos($src, 'catch (RuntimeException');
    $pdoAt = strpos($src, 'catch (PDOException');
    if ($runtimeAt !== false && ($pdoAt === false || $pdoAt > $runtimeAt)) $pageLeaks[] = basename($file);
}
check('หน้าเว็บไม่แสดงข้อความดิบของฐาน', $pageLeaks, []);

foreach ([['RESULT'=>'1'], ['RESULT'=>1,'LAB_RESULT_ERROR'=>['demo']], ['RESULT'=>'0']] as $i => $response) {
    $result = \NapLab\NapApi::submissionStatus($response + ['RESULT_MESSAGE'=>'TEST_MARKER']);
    check('สถานะส่งจำลอง ' . $i, $result['RESULT'], $i === 0 ? '1' : '0');
    check('ไม่สะท้อนคำตอบดิบ ' . $i, str_contains(json_encode($result), 'TEST_MARKER'), false);
}
