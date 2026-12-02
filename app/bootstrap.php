<?php
declare(strict_types=1);

// โหลดคลาส NapLab\X จาก app/X.php อัตโนมัติ (ไม่มี Composer)

spl_autoload_register(function (string $class): void {
    $prefix = 'NapLab\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

// ค่าตั้งค่าของระบบ (config_get) อยู่ใน includes/config.php
require_once __DIR__ . '/../includes/config.php';
