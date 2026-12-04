<?php
declare(strict_types=1);

// ช่อง HCODE_LAB ที่ส่ง NAP ต้องมาจาก config_hcode_lab() (NAPPLUS_HCODE_LAB) ไม่ใช่ HCODE ของ รพ.
$wrong = array_filter(glob(__DIR__ . '/../public/api/*.php'),
    fn($f) => preg_match('/[\'"]HCODE_LAB[\'"]\s*=>\s*\$hcode\b(?!_lab)/', file_get_contents($f)));
check('HCODE_LAB ไม่ใช้ HCODE ของ รพ.', array_map(basename(...), array_values($wrong)), []);
