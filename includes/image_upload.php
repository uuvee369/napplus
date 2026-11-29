<?php
declare(strict_types=1);

// บันทึก/ลบรูปที่อัปโหลดใน uploads/ (ตราในหน้า settings.php, รูปโปรไฟล์ในหน้า profile.php) ไฟล์ไม่ผ่านจะโยน RuntimeException พร้อมข้อความภาษาไทย

const IMAGE_TYPES = [
    'image/jpeg'    => 'jpg',
    'image/png'     => 'png',
    'image/webp'    => 'webp',
    'image/gif'     => 'gif',
    'image/svg+xml' => 'svg',
];

/** ลบรูป $name ทุกนามสกุลใน uploads/$dir */
function image_delete(string $dir, string $name): void
{
    foreach (IMAGE_TYPES as $ext) {
        $path = dirname(__DIR__) . "/public/uploads/{$dir}/{$name}.{$ext}";
        if (file_exists($path)) @unlink($path);
    }
}

/** ตรวจไฟล์ $_FILES[$field] (อัปโหลดครบ ไม่เกิน 5MB เป็นรูปชนิดที่รับ) คืนนามสกุล */
function image_check(string $field, bool $allowSvg): string
{
    $error = $_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(match ($error) {
            UPLOAD_ERR_INI_SIZE   => 'ไฟล์ใหญ่เกินค่า upload_max_filesize ใน php.ini',
            UPLOAD_ERR_FORM_SIZE  => 'ไฟล์ใหญ่เกิน MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL    => 'อัพโหลดไฟล์ไม่สมบูรณ์',
            UPLOAD_ERR_NO_FILE    => 'ไม่มีการเลือกไฟล์',
            UPLOAD_ERR_NO_TMP_DIR => 'ไม่มีโฟลเดอร์ temp',
            UPLOAD_ERR_CANT_WRITE => 'ไม่สามารถเขียนไฟล์ลงดิสก์ได้',
            default               => 'เกิดข้อผิดพลาดในการอัพโหลด',
        });
    }

    $file = $_FILES[$field];
    if ($file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('ไฟล์ต้องมีขนาดไม่เกิน 5MB');
    }

    $allowed = $allowSvg ? IMAGE_TYPES : array_diff(IMAGE_TYPES, ['svg']);
    $ext     = $allowed[(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])] ?? null;
    if ($ext === null) {
        throw new RuntimeException('รองรับไฟล์ ' . strtoupper(implode(', ', $allowed)) . ' เท่านั้น');
    }
    return $ext;
}

/** บันทึกไฟล์จาก $_FILES[$field] เป็น uploads/$dir/$name.<นามสกุล> แทนรูปเดิม คืน URL ของรูปใหม่ */
function image_save(string $field, string $dir, string $name, bool $allowSvg): string
{
    $ext  = image_check($field, $allowSvg);
    $file = $_FILES[$field];
    $uploadDir = dirname(__DIR__) . "/public/uploads/{$dir}/";
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }
    image_delete($dir, $name);
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . "{$name}.{$ext}")) {
        throw new RuntimeException('บันทึกไฟล์ไม่สำเร็จ กรุณาตรวจสอบสิทธิ์โฟลเดอร์');
    }
    return "uploads/{$dir}/{$name}.{$ext}?v=" . time();
}

/** ตัดรูปจาก $_FILES[$field] เป็นสี่เหลี่ยมจัตุรัสกลางรูป ย่อเหลือ $size px แล้วบันทึกเป็น uploads/$dir/$name.webp แทนรูปเดิม */
function image_save_webp(string $field, string $dir, string $name, int $size = 256): void
{
    $ext = image_check($field, allowSvg: false);
    $tmp = $_FILES[$field]['tmp_name'];
    [$w, $h] = getimagesize($tmp) ?: [0, 0];
    if ($w * $h > 40_000_000) { // กันหน่วยความจำเต็มตอนเปิดรูปใหญ่มาก
        throw new RuntimeException('รูปมีความละเอียดสูงเกินไป กรุณาย่อรูปก่อนอัปโหลด');
    }
    $src = @imagecreatefromstring((string)file_get_contents($tmp));
    if ($src === false) {
        throw new RuntimeException('เปิดไฟล์รูปไม่ได้ ไฟล์อาจเสีย');
    }
    // รูปจากมือถือเก็บทิศทางไว้ใน EXIF หมุนให้ตั้งตรงก่อนตัด
    $exif  = $ext === 'jpg' && function_exists('exif_read_data') ? @exif_read_data($tmp) : false;
    $angle = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
    if ($angle !== 0) $src = imagerotate($src, $angle, 0);

    $side = min(imagesx($src), imagesy($src));
    $out  = imagecreatetruecolor($size, $size);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagecopyresampled($out, $src, 0, 0, intdiv(imagesx($src) - $side, 2), intdiv(imagesy($src) - $side, 2), $size, $size, $side, $side);

    $uploadDir = dirname(__DIR__) . "/public/uploads/{$dir}/";
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }
    image_delete($dir, $name);
    if (!imagewebp($out, $uploadDir . "{$name}.webp", 85)) {
        throw new RuntimeException('บันทึกไฟล์ไม่สำเร็จ กรุณาตรวจสอบสิทธิ์โฟลเดอร์');
    }
}
