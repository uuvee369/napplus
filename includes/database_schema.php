<?php
declare(strict_types=1);

// ตารางที่ฐาน MySQL ของ NapLab ต้องมี (setup.php ตรวจว่าครบ, tools/configure.php migrate สร้างตอนย้ายจาก config.ini)
return [
    "app_settings" => "CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(120) NOT NULL PRIMARY KEY,
        setting_value TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "usage_login_log" => "CREATE TABLE IF NOT EXISTS `usage_login_log` (
        `id`         BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
        `user_id`    VARCHAR(100)     DEFAULT NULL,
        `username`   VARCHAR(100)     DEFAULT NULL,
        `success`    TINYINT(1)       NOT NULL DEFAULT 0,
        `reason`     VARCHAR(255)     DEFAULT NULL,
        `ip`         VARCHAR(45)      DEFAULT NULL,
        `user_agent` VARCHAR(255)     DEFAULT NULL,
        `created_at` TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_ip_created` (`ip`, `created_at`),
        KEY `idx_success`    (`success`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "usage_action_log" => "CREATE TABLE IF NOT EXISTS `usage_action_log` (
        `id`         BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
        `user_id`    VARCHAR(100)     DEFAULT NULL,
        `action`     VARCHAR(80)      DEFAULT NULL,
        `module`     VARCHAR(80)      DEFAULT NULL,
        `ref_key`    VARCHAR(120)     DEFAULT NULL,
        `qty`        INT              DEFAULT NULL,
        `status`     VARCHAR(20)      DEFAULT 'OK',
        `message`    VARCHAR(255)     DEFAULT NULL,
        `ip`         VARCHAR(45)      DEFAULT NULL,
        `created_at` TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_user_action` (`user_id`, `action`),
        KEY `idx_created_at`  (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "settings_access" => "CREATE TABLE IF NOT EXISTS `settings_access` (
        `id`            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
        `user_id`       VARCHAR(100)     NOT NULL,
        `display_name`  VARCHAR(255)     DEFAULT NULL,
        `position_name` VARCHAR(255)     DEFAULT NULL,
        `role`          VARCHAR(20)      NOT NULL DEFAULT 'staff',
        `created_at`    TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `idx_user_id` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    "system_usage_log" => "CREATE TABLE IF NOT EXISTS `system_usage_log` (
        `id`            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
        `user_id`       VARCHAR(100)     DEFAULT NULL,
        `user_name`     VARCHAR(255)     DEFAULT NULL,
        `activity_type` VARCHAR(50)      NOT NULL DEFAULT 'PAGEVIEW',
        `page_name`     VARCHAR(150)     DEFAULT NULL,
        `page_title`    VARCHAR(255)     DEFAULT NULL,
        `request_uri`   VARCHAR(255)     DEFAULT NULL,
        `action_detail` TEXT             DEFAULT NULL,
        `ip_address`    VARCHAR(45)      NOT NULL DEFAULT '127.0.0.1',
        `user_agent`    VARCHAR(255)     DEFAULT NULL,
        `device_type`   VARCHAR(50)      DEFAULT 'Desktop',
        `browser_name`  VARCHAR(50)      DEFAULT NULL,
        `status`        VARCHAR(20)      NOT NULL DEFAULT 'SUCCESS',
        `created_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_user_id`       (`user_id`),
        KEY `idx_activity_type` (`activity_type`),
        KEY `idx_page_name`     (`page_name`),
        KEY `idx_ip_address`    (`ip_address`),
        KEY `idx_created_at`    (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

    // เลข NAP ↔ HN ดึงจากเว็บ NAPPLUS ด้วย tools/nap_hn_sync.php (ดู app/NapHnMap.php)
    "nap_hn_map" => "CREATE TABLE IF NOT EXISTS `nap_hn_map` (
        `nap_id`     VARCHAR(30)  NOT NULL,
        `hn`         VARCHAR(20)  NOT NULL,
        `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`nap_id`),
        KEY `idx_hn` (`hn`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    // บัญชีผู้ดูแลของ NapLab (bcrypt) สำหรับล็อกอินก่อนมีค่า HIS และเป็นบัญชีฉุกเฉิน (includes/admin_account.php)
    "naplab_admins" => "CREATE TABLE IF NOT EXISTS `naplab_admins` (
        `username`      VARCHAR(50)  NOT NULL,
        `password_hash` VARCHAR(255) NOT NULL,
        `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`username`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
