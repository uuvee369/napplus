<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/image_upload.php';

// กรณีที่ต้องปฏิเสธ จบก่อนแตะไฟล์ใน uploads/
$tmp = tempnam(sys_get_temp_dir(), 'naplab_img');
$_FILES = [];
checkError('ไม่ได้เลือกไฟล์', fn() => image_save('logo', 'logo', 'logo'), 'ไม่มีการเลือกไฟล์');

$_FILES = ['logo' => ['error' => UPLOAD_ERR_PARTIAL, 'size' => 0, 'tmp_name' => '']];
checkError('อัปโหลดไม่ครบ', fn() => image_save('logo', 'logo', 'logo'), 'ไม่สมบูรณ์');

file_put_contents($tmp, 'x');
$_FILES = ['logo' => ['error' => UPLOAD_ERR_OK, 'size' => 6 * 1024 * 1024, 'tmp_name' => $tmp]];
checkError('ไฟล์ใหญ่เกิน 5MB', fn() => image_save('logo', 'logo', 'logo'), '5MB');

file_put_contents($tmp, 'ไม่ใช่รูป');
$_FILES = ['logo' => ['error' => UPLOAD_ERR_OK, 'size' => 20, 'tmp_name' => $tmp]];
checkError('ไม่ใช่ไฟล์รูป', fn() => image_save('logo', 'logo', 'logo'), 'เท่านั้น');

file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
$_FILES = ['logo' => ['error' => UPLOAD_ERR_OK, 'size' => 50, 'tmp_name' => $tmp]];
checkError('ไม่รับ SVG (ฝังสคริปต์ได้)', fn() => image_save('logo', 'logo', 'logo'), 'JPG, PNG, WEBP, GIF เท่านั้น');

// รูปโปรไฟล์: รูปแนวนอน 400x300 ต้องได้ WebP สี่เหลี่ยมจัตุรัส 256 px และลบได้
$img = imagecreatetruecolor(400, 300);
imagepng($img, $tmp);
$_FILES = ['avatar' => ['error' => UPLOAD_ERR_OK, 'size' => filesize($tmp), 'tmp_name' => $tmp]];
$out = __DIR__ . '/../public/uploads/avatars/test-webp.webp';
image_save_webp('avatar', 'avatars', 'test-webp');
check('รูปโปรไฟล์เป็น WebP 256x256', [getimagesize($out)[0] ?? 0, getimagesize($out)[1] ?? 0, getimagesize($out)['mime'] ?? ''], [256, 256, 'image/webp']);
$before = file_get_contents($out);
checkError('เขียนไม่ครบ ไม่แทนที่รูป', fn() => image_replace('avatars', 'test-webp', 'webp', fn($path) => file_put_contents($path, 'demo')), 'บันทึกไฟล์ไม่สำเร็จ');
check('ไฟล์เดิมยังเหมือนเดิม', file_get_contents($out) === $before, true);
image_save_webp('avatar', 'avatars', 'test-webp');
check('เขียนทับได้เมื่อรูปใหม่ผ่าน', getimagesize($out)['mime'], 'image/webp');
image_delete('avatars', 'test-webp');
check('ลบรูปโปรไฟล์แล้วไม่มีไฟล์', file_exists($out), false);

unlink($tmp);
$_FILES = [];

// ตรา SVG ที่อัปโหลดไว้ก่อนเลิกรับ ต้องถูกลบเมื่ออัปโหลดใหม่หรือกดกลับไปใช้รูปจาก HOSxP
$oldSvg = __DIR__ . '/../public/uploads/avatars/test-old.svg';
file_put_contents($oldSvg, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
image_delete('avatars', 'test-old');
check('ลบตรา SVG เก่าด้วย', file_exists($oldSvg), false);

// เครื่องที่เคยอัปโหลดตรา SVG ไว้ ต้องไม่แสดงไฟล์นั้นอีก
check('ตราไม่ใช้ svg', str_contains(file_get_contents(__DIR__ . '/../includes/config.php'), "'svg'"), false);
