<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
chdir(dirname(__DIR__));

// ตรวจจาก index โดยไม่แสดงบรรทัดหรือค่าที่ตรวจพบ
function repo_output(array $args): string
{
    $process = proc_open(['git', ...$args], [1 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('เรียก Git ไม่สำเร็จ');
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) throw new RuntimeException('อ่านข้อมูลจาก Git ไม่สำเร็จ');
    return $output;
}

$files = explode("\0", repo_output(['ls-files', '-z']));
foreach ($files as $file) {
    if ($file === '.env.example') continue;
    if (preg_match('~(?:^|/)(?:\.env(?:\..*)?|config\.ini(?:\.tmp)?|initial-admin\.txt|sys/_sk\.php|public/uploads/.+|[^/]+\.(?:pem|pfx|key))$~iD', $file)) {
        fwrite(STDERR, "พบไฟล์ที่ไม่ควรอยู่ใน Git ตรวจรายชื่อไฟล์ที่เตรียม commit\n");
        exit(1);
    }
}

$base = getenv('CHECK_BASE') ?: '';
$range = ['--cached'];
if (preg_match('/^[a-f0-9]{40}$/D', $base) && trim($base, '0') !== '') {
    $range = [$base, 'HEAD'];
} elseif (getenv('GITHUB_ACTIONS') === 'true') {
    $range = ['HEAD^', 'HEAD'];
}
$diff = repo_output(['diff', '--no-ext-diff', '--no-textconv', '--no-color', '-U0', ...$range,
    '--', '.', ':(exclude)public/assets/vendor/**', ':(exclude).env.example']);
foreach (explode("\n", $diff) as $line) {
    if (!str_starts_with($line, '+') || str_starts_with($line, '+++ ')) continue;
    if (preg_match('/(?<!\d)\d{13}(?!\d)|-----BEGIN [A-Z ]*PRIVATE KEY-----|^\+\s*(?:HIS_DB_PASSWORD|NAPLAB_DB_PASSWORD|NAPPLUS_PASSWORD|NAPPLUS_JSESSIONID)\s*=\s*\S/i', $line)) {
        fwrite(STDERR, "พบข้อความที่อาจมีข้อมูลส่วนบุคคลหรือกุญแจ ตรวจ diff ก่อน commit\n");
        exit(1);
    }
}
echo "PASS ตรวจไฟล์และบรรทัดที่เพิ่มใน Git\n";
