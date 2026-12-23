<?php
declare(strict_types=1);

// บันทึก/ลบรูปที่อัปโหลดใน uploads/ (ตราในหน้า settings.php, รูปโปรไฟล์ในหน้า profile.php) ไฟล์ไม่ผ่านจะโยน RuntimeException พร้อมข้อความภาษาไทย

// ไม่รับ SVG: ฝังสคริปต์ได้ เปิดไฟล์ตรง ๆ แล้วสคริปต์รันในโดเมนของแอป
const IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];

/** ลบรูป $name ทุกนามสกุลใน uploads/$dir */
function image_delete(string $dir, string $name, ?string $keep = null): void
{
    // svg: ลบตราที่อัปโหลดไว้ก่อนเลิกรับ SVG ด้วย ไม่งั้นไฟล์ยังเปิดจาก URL ตรงได้
    foreach ([...IMAGE_TYPES, 'svg'] as $ext) {
        if ($ext === $keep) continue;
        $path = dirname(__DIR__) . "/public/uploads/{$dir}/{$name}.{$ext}";
        if (file_exists($path)) @unlink($path);
    }
}

/** ตรวจไฟล์ $_FILES[$field] (อัปโหลดครบ ไม่เกิน 5MB เป็นรูปชนิดที่รับ) คืนนามสกุล */
function image_check(string $field): string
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

    $ext = IMAGE_TYPES[(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])] ?? null;
    if ($ext === null) {
        throw new RuntimeException('รองรับไฟล์ ' . strtoupper(implode(', ', IMAGE_TYPES)) . ' เท่านั้น');
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || (IMAGE_TYPES[$info['mime']] ?? null) !== $ext) throw new RuntimeException('เปิดไฟล์รูปไม่ได้ ไฟล์อาจเสีย');
    if ($info[0] * $info[1] > 40_000_000) throw new RuntimeException('รูปมีความละเอียดสูงเกินไป กรุณาย่อรูปก่อนอัปโหลด');
    return $ext;
}

/** บันทึกไฟล์จาก $_FILES[$field] เป็น uploads/$dir/$name.<นามสกุล> แทนรูปเดิม คืน URL ของรูปใหม่ */
function image_save(string $field, string $dir, string $name): string
{
    $ext  = image_check($field);
    $tmp = $_FILES[$field]['tmp_name'];
    if (!is_uploaded_file($tmp)) throw new RuntimeException('ตรวจสอบไฟล์อัปโหลดไม่ได้');
    $image = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$image) throw new RuntimeException('เปิดไฟล์รูปไม่ได้ ไฟล์อาจเสีย');
    imagesavealpha($image, true);
    image_replace($dir, $name, $ext, static fn($path) => match ($ext) {
        'jpg' => imagejpeg($image, $path, 95),
        'png' => imagepng($image, $path),
        'webp' => imagewebp($image, $path, 95),
        'gif' => imagegif($image, $path),
    });
    return "uploads/{$dir}/{$name}.{$ext}?v=" . time();
}

/** ตัดรูปจาก $_FILES[$field] เป็นสี่เหลี่ยมจัตุรัสกลางรูป ย่อเหลือ $size px แล้วบันทึกเป็น uploads/$dir/$name.webp แทนรูปเดิม */
function image_save_webp(string $field, string $dir, string $name, int $size = 256): void
{
    $ext = image_check($field);
    $tmp = $_FILES[$field]['tmp_name'];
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

    image_replace($dir, $name, 'webp', static fn($path) => imagewebp($out, $path, 85));
}

// เขียนและตรวจในไดเรกทอรีเดียวกับปลายทาง เปลี่ยนชื่อสำเร็จแล้วจึงลบนามสกุลเดิม
function image_replace(string $dir, string $name, string $ext, callable $write): void
{
    $folder = dirname(__DIR__) . "/public/uploads/$dir";
    $error = 'บันทึกไฟล์ไม่สำเร็จ กรุณาตรวจสอบสิทธิ์โฟลเดอร์';
    if (!is_dir($folder) && !@mkdir($folder, 0750, true) && !is_dir($folder)) throw new RuntimeException($error);
    $tmp = $folder . '/.' . bin2hex(random_bytes(16)) . '.tmp';
    try {
        if (!$write($tmp)) throw new RuntimeException($error);
        $info = @getimagesize($tmp);
        if (!$info || (IMAGE_TYPES[$info['mime']] ?? null) !== $ext || !@rename($tmp, "$folder/$name.$ext")) {
            throw new RuntimeException($error);
        }
        image_delete($dir, $name, $ext);
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}
