<?php
declare(strict_types=1);

/**
 * รันเทสต์ทั้งหมด:  php tests/run.php
 *
 * ไม่ต้องติดตั้งอะไรเพิ่ม เทสต์แต่ละไฟล์ใน tests/ ที่ลงท้ายด้วย Test.php
 * จะถูกโหลดมารัน ผ่านทั้งหมดได้ exit code 0, มีข้อที่ไม่ผ่านได้ 1
 */

if (PHP_SAPI !== 'cli') {
    exit('Run from command line: php tests/run.php');
}

// ใช้เฉพาะค่าตัวอย่างในชุดทดสอบ แยกจากการติดตั้งบนเครื่อง
putenv('NAPLAB_ENV_FILE=' . __DIR__ . '/../.env.example');
require_once __DIR__ . '/../app/bootstrap.php';

$passed = 0;
$failed = [];

/** เทียบค่าที่ได้กับค่าที่ควรได้ */
function check(string $name, mixed $actual, mixed $expected): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        return;
    }
    $failed[] = "$name\n    ควรได้: " . json_encode($expected, JSON_UNESCAPED_UNICODE)
              . "\n    ได้จริง: " . json_encode($actual, JSON_UNESCAPED_UNICODE);
}

/** ตรวจว่าโค้ดโยน error และข้อความมีคำที่กำหนด */
function checkError(string $name, callable $code, string $messageContains): void
{
    global $passed, $failed;
    try {
        $result = $code();
        $failed[] = "$name\n    ควร error แต่ได้: " . json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        if (str_contains($e->getMessage(), $messageContains)) {
            $passed++;
        } else {
            $failed[] = "$name\n    error ไม่ตรง: " . $e->getMessage();
        }
    }
}

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    require $file;
}

echo "ผ่าน $passed ข้อ, ไม่ผ่าน " . count($failed) . " ข้อ\n";
foreach ($failed as $message) {
    echo "\n✗ $message\n";
}
exit($failed === [] ? 0 : 1);
