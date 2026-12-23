# NapLab

เว็บสำหรับห้องแล็บของโรงพยาบาล ใช้ส่งผลตรวจจาก HOSxP เข้าระบบ NAPPLUS LAB API ของ สปสช. ชื่อที่แสดงบนหน้าเว็บคือ **NAPPLUS LAB API**

- **โรงพยาบาลเป็นผู้ตรวจ:** Anti-HIV และเคมีเลือด (BC) NapLab อ่านผลจาก HOSxP แล้วส่งเข้า NAPPLUS

NapLab อ่าน HOSxP อย่างเดียว ไม่เขียนข้อมูลใด ๆ ลง HOSxP

## เมนูและหน้าที่ของแต่ละหน้า

| กลุ่ม | เมนู | ไฟล์ใน `public/` | ใช้ทำอะไร |
|---|---|---|---|
| ส่งผลเข้า NAPPLUS | ส่งผล Anti-HIV | `hiv_send.php` | ดึงใบส่งตรวจจาก NAPPLUS จับคู่กับผลใน HOSxP (เลขบัตรประชาชน + วันที่) แล้วส่งทีละใบหรือส่งทั้งหมด |
| | ส่งผล Blood Chemistry | `bc_send.php` | เหมือนกันสำหรับ BC (WBC, Hb, Cr, Chol, FBS, TG, SGPT) จับคู่ด้วยเลข NAP → HN |
| ผลที่ลงแล้วใน NAPPLUS | Anti-HIV, Blood Chemistry | `hiv_results.php`, `bc_results.php` | ผลที่ส่งเข้า NAPPLUS แล้ว |
| ภาพรวมและรายงาน | ภาพรวม, ยอดใบสั่งแล็บใน HOSxP, สถิติการส่งผล | `index.php`, `hosxp_orders.php`, `stats.php` | สรุปยอดและสถิติ |
| สำหรับผู้ดูแลระบบ | ตั้งค่าระบบ, ประวัติการใช้งาน | `settings.php`, `usage_history.php` | ข้อมูลโรงพยาบาลและตราสัญลักษณ์ รหัสแล็บ การจับคู่ NAP ↔ HN สิทธิ์ผู้ใช้ และประวัติ (การเชื่อมต่อ HOSxP และบัญชี NAPPLUS อยู่ใน .env) |
| อื่น ๆ | โปรไฟล์, เข้า/ออกจากระบบ, ตรวจความพร้อม | `profile.php`, `login.php` / `login_verify.php` / `logout.php`, `setup.php` | รูปโปรไฟล์ที่อัปโหลดเอง (WebP) หรือรูปจาก HOSxP, ล็อกอินด้วยบัญชี HOSxP หรือ `admin`, ตรวจรุ่น PHP / .env / MySQL / HOSxP ก่อนใช้งาน |

วิธีใช้แต่ละหน้าทีละขั้น ความหมายของสถานะ และสิ่งที่ต้องทำต่อ: [docs/user-guide.md](docs/user-guide.md)

รายละเอียดการจับคู่ผู้ป่วยและค่าจริงจาก API อยู่ใน [docs/nap-flow.md](docs/nap-flow.md)

## ค่าตั้งค่าอยู่ที่ไหน

| ค่า | ที่เก็บ | แก้ที่ |
|---|---|---|
| MySQL ของ NapLab, HOSxP (`HIS_DB_*`), บัญชี NAPPLUS และวันหมดอายุ Nap Key (`NAPPLUS_*`), เวลาเซสชัน | ไฟล์ `.env` | ไฟล์บนเซิร์ฟเวอร์ |
| ชื่อโรงพยาบาล, HCODE, รหัสแล็บ (ว่างไว้ = ใช้ชื่อ/รหัส รพ. จาก HOSxP, รหัสแล็บติดตั้งใหม่ว่างทุกช่อง) | ฐาน NapLab ตาราง `app_settings` | ตั้งค่าระบบ |
| ตราสัญลักษณ์โรงพยาบาล (ไม่อัปโหลด = รูปจาก HOSxP) | ไฟล์ `public/uploads/banner_logo/` | ตั้งค่าระบบ > ข้อมูลสถานพยาบาล |
| ผู้มีสิทธิ์ใช้งานและ Admin | ฐาน NapLab ตาราง `settings_access` | ตั้งค่าระบบ > สิทธิ์ผู้ใช้ |

หน้าเว็บไม่มีช่องแก้และไม่แสดงรหัสผ่าน HIS หรือ Nap Key

## ติดตั้งครั้งแรก (สรุป)

1. คัดลอก `.env.example` เป็น `.env` กรอกค่า MySQL ของ NapLab, HOSxP (`HIS_DB_*`, บัญชี SELECT เท่านั้น) และบัญชี NAPPLUS
2. นำเข้าฐาน MySQL ของ NapLab (ตารางตาม `includes/database_schema.php`, ฐาน utf8mb4_unicode_ci)
3. สร้างบัญชีผู้ดูแลของ NapLab: `php tools/create_admin.php` รหัสผ่านอยู่ในไฟล์ `initial-admin.txt` ข้าง `.env` จดแล้วลบไฟล์
4. ตั้ง Apache หรือ nginx ให้เปิดเฉพาะโฟลเดอร์ `public/` แล้วเปิดเว็บ ถ้ายังไม่พร้อม หน้า `setup.php` แจ้งให้ติดต่อผู้ดูแล ตรวจรายละเอียดด้วย `php tools/check_runtime.php --preflight` บนเครื่องติดตั้ง
5. ล็อกอินด้วย `admin` แล้วเลือกรหัสแล็บจากรายการใน HOSxP (รหัสของแต่ละ รพ. ไม่เหมือนกัน) และตั้งสิทธิ์ผู้ใช้

อ่าน[ขั้นตอนติดตั้ง สิทธิ์ไฟล์ และการย้ายระบบ](docs/configuration.md) รวมถึง[รายการตรวจรับก่อนเปิดใช้งาน](docs/configuration.md#deployment-checks)

**เมื่ออัปเกรด** ให้ลงชื่อเข้าใช้อีกครั้ง ตรวจรหัสแล็บที่ซ้ำข้ามรายการ และให้ผู้ดูแลยืนยันสิทธิ์รายคนก่อนเริ่มส่งผล บัญชี `admin` ท้องถิ่นใช้จัดการระบบ บัญชี HIS ที่จะส่งหรือแก้ผลต้องมีบทบาทตรงกับงาน

## เข้าสู่ระบบ

- **ผู้ใช้ทั่วไป:** ใช้ชื่อผู้ใช้และรหัสผ่านเดียวกับ HOSxP เข้าได้ตามรายชื่อในแท็บสิทธิ์ เมื่อยังไม่มีรายชื่อ เข้าได้เฉพาะผู้ดูแลท้องถิ่น บัญชี staff เดิมดูอย่างเดียว ให้กำหนดบทบาทส่งผลก่อนนำรุ่นนี้ไปใช้
- **Admin:** เข้าหน้าตั้งค่าและประวัติการใช้งานได้
- **บัญชี `admin`:** บัญชีของ NapLab เอง ไม่ผ่าน HOSxP ใช้ตอนติดตั้งและตอนต่อ HOSxP ไม่ได้ ลืมรหัสให้รัน `php tools/create_admin.php admin --reset`

## สำหรับนักพัฒนา

- PHP 8.6 (ต้องเปิด `pdo_mysql`, `pdo_pgsql`, `curl`, `fileinfo`, `mbstring`, `openssl`, `dom`, `gd` ที่รองรับ WebP ใน php.ini), MySQL (ฐานของ NapLab), PostgreSQL (HOSxP แบบอ่านอย่างเดียว), UI ใช้ Tabler Core 1.7.5 กับไลบรารีที่ Tabler ใช้ (vanilla-calendar-pro สำหรับ Datepicker, Tom Select สำหรับช่องเลือก, ApexCharts สำหรับกราฟ) จากไฟล์ในโปรเจกต์ JavaScript ของหน้าเขียนด้วยคำสั่งของเบราว์เซอร์ (fetch, querySelector) ไม่ใช้ jQuery ไม่มี Composer หรือ npm
- เว็บเปิดเฉพาะโฟลเดอร์ `public/` ตั้ง Apache หรือ nginx ให้ชี้มาที่ `public/` (ตัวอย่างใน [docs/configuration.md](docs/configuration.md)) โค้ดใน `includes/`, `app/` และ `.env` จึงเปิดผ่านเว็บไม่ได้
- ตอน dev วาง `.env` ไว้ที่รากโปรเจกต์ได้ (อยู่นอก `public/` และ git ไม่เก็บ)
- ก่อน commit รัน `php tests/run.php`, `node tests/ui.js` และ `php tools/check_runtime.php --offline` ให้ครบ หลังเลือกไฟล์เข้า staging ให้ตรวจ diff และรัน `php tools/check_repo.php` เพื่อตรวจชื่อไฟล์ต้องห้ามและข้อความเสี่ยงที่เพิ่มเข้ามา
- GitHub Actions ใน `.github/workflows/checks.yml` ตรวจซ้ำเมื่อ push หรือเปิด pull request งานนี้ไม่มีขั้นตอนเผยแพร่ระบบ
- ตรวจการแสดงผล 10 หน้าด้วย SQLite จำลอง `php tools/check_runtime.php --offline` ส่วนการตรวจฐานบนเครื่องติดตั้งใช้ `--preflight`
- กติกาการเขียนโค้ด โครงสร้างไฟล์ และข้อห้ามด้านความปลอดภัย: [AGENTS.md](AGENTS.md)

## เครดิต

NAPPLUS LAB API พัฒนาต่อยอดจากโปรแกรมส่งผลแล็บเข้า NAPPLUS ของโรงพยาบาลกุมภวาปี ขอบคุณทีมผู้พัฒนาเดิมที่เป็นต้นแบบของระบบนี้
