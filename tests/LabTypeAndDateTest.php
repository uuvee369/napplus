<?php
declare(strict_types=1);

/**
 * เทสต์รหัสแล็บ (คู่มือ ตารางที่ 1) และการแปลงวันที่ (สไลด์ หัวข้อ 2.1)
 */

use NapLab\LabType;
use NapLab\NapDate;

// ── รหัสแล็บ ─────────────────────────────────────────────
check('CD4 = 201', LabType::Cd4->value, '201');
check('VL = 202', LabType::ViralLoad->value, '202');
check('BC = 204', LabType::BloodChemistry->value, '204');

// API ตอบชื่อแทนรหัส บางค่ามีช่องว่างท้าย (สไลด์ สปสช. หน้า 12, 18)
check('ชื่อ "ANTIHIV" (หน้าส่งผล HIV ส่งค่านี้)', LabType::fromApiName('ANTIHIV'), LabType::AntiHiv);
check('ชื่อ "CD4"', LabType::fromApiName('CD4'), LabType::Cd4);
check('ชื่อ "Viral Load "', LabType::fromApiName('Viral Load '), LabType::ViralLoad);
check('ชื่อ "VL"', LabType::fromApiName('VL'), LabType::ViralLoad);
check('รหัส "204"', LabType::fromApiName('204'), LabType::BloodChemistry);
check('ชื่อที่ไม่รู้จัก', LabType::fromApiName('XYZ'), null);

// ── วันที่ ────────────────────────────────────────────────
check('ค.ศ. → พ.ศ.', NapDate::toNap('2026-10-15'), '25691015');
check('พ.ศ. → ค.ศ.', NapDate::toIso('25691015'), '2026-10-15');
check('วันที่ผิดรูปแบบ', NapDate::toNap('15/10/2026'), '');
check('วันที่ไม่มีจริง', NapDate::toIso('25690231'), '');


// ── วันที่ตรวจที่ส่งเข้า NAPPLUS ได้ ───────────────────────
check('ส่งได้: วันนี้', NapDate::canSend('25691222', '2026-12-22'), true);
check('ส่งได้: พรุ่งนี้ (เซิร์ฟเวอร์ตั้งเวลา UTC)', NapDate::canSend('25691223', '2026-12-22'), true);
check('ส่งไม่ได้: มะรืน', NapDate::canSend('25691224', '2026-12-22'), false);
check('ส่งไม่ได้: ปี 2784', NapDate::canSend('27840707', '2026-12-22'), false);
check('ส่งไม่ได้: ลืมแปลงเป็น พ.ศ.', NapDate::canSend('20260707', '2026-12-22'), false);
check('ส่งได้: ครบ 3 ปีพอดี', NapDate::canSend('25661222', '2026-12-22'), true);
check('ส่งไม่ได้: เก่าเกิน 3 ปี', NapDate::canSend('25661221', '2026-12-22'), false);
check('ส่งไม่ได้: ว่าง', NapDate::canSend('', '2026-12-22'), false);
