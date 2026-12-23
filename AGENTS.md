# AGENTS.md: คู่มือสำหรับ AI / นักพัฒนาที่มาทำงานต่อ

NapLab ส่งผลแล็บจาก HOSxP (PostgreSQL) ไปยัง NAPPLUS LAB API ของ สปสช.
โรงพยาบาลที่ติดตั้ง (ใช้ HCODE จากการตั้งค่าหรือ HOSxP) เป็น **แล็บ** ของ HIV (101) และ BC (204), เป็น **ผู้ส่งตรวจ** ของ CD4 (201) / VL (202) ชื่อที่แสดงบนหน้าเว็บคือ "NAPPLUS LAB API" (ชื่อโปรเจกต์ในโค้ดยังเป็น NapLab)

ภาพรวมระบบและหน้าที่ของแต่ละหน้าสำหรับคนทั่วไป: [README.md](README.md)

**สถานะตอนนี้ (อ่านก่อนเริ่มงาน)**
- ใช้งานเฉพาะ Anti-HIV และ Blood Chemistry ลบ PCR, CD4 และ VL ออกแล้วเพราะ รพ. ไม่ใช้ ห้ามสร้างกลับมาถ้าผู้ใช้ไม่ได้สั่ง เหลือเฉพาะ `LabType::Cd4`/`ViralLoad` ใน `NapplusWeb` เพราะใบ CD4/VL ช่วยหาคู่ NAP ↔ HN ให้ BC
- repo เป็น public: ห้ามมีข้อมูลจริงในโค้ด เทสต์ เอกสาร และข้อความ commit (รายละเอียดในหัวข้อความปลอดภัย)
- เรื่องที่ตัดสินแล้วของ BC (การส่ง "ตรวจไม่ได้", การผูก FBS) อยู่ใน [docs/nap-flow.md](docs/nap-flow.md) หัวข้อ "เรื่องที่ตัดสินแล้ว"

**อ่านก่อนแก้อะไรเกี่ยวกับ NAP: [docs/nap-flow.md](docs/nap-flow.md)** (การจับคู่ผู้ป่วย, ความหมายค่า API จริง, ปุ่มดึงคู่ NAP ↔ HN)

สเปก NAPPLUS LAB API ของ สปสช. (รหัส `LAB_TYPE` 101–204, พจนานุกรมข้อมูล, รูปแบบ request/response, ช่องว่างของโปรแกรมเดิม): [คู่มือและตัวอย่าง รพ.](docs/NAPPLUS_LAB_API_คู่มือ_และตัวอย่าง_รพ.md), [สรุปสไลด์ สปสช.](docs/NAPPLUS_LAB_API_สรุปสไลด์_สปสช.md), [สรุปจากสไลด์](docs/NAP_Lab_API_สรุปจากสไลด์.md) ถ้าค่า API จริงต่างจากคู่มือ ให้ยึด nap-flow.md

## โครงสร้าง

| ที่ | ใช้ทำอะไร |
|---|---|
| `public/` | โฟลเดอร์เดียวที่เปิดผ่านเว็บ (Apache หรือ nginx ชี้มาที่นี่) ที่เหลือทั้งหมดอยู่นอกเว็บ |
| `public/*.php` | หน้าเว็บ ตั้งชื่อ `<งาน>_<สิ่งที่ทำ>`: `hiv_send` / `bc_send` (ส่งผล), `hiv_results` / `bc_results` (ดูผล), `hosxp_orders`, `stats`, `settings`, `profile`, `usage_history`, `login` / `login_verify` / `logout`, `setup` |
| `public/assets/js/<หน้า>.js` | JS ชื่อเดียวกับหน้า, `app.js` = helper ร่วม: AJAX `postJson`/`getJson`/`requestJson`, หน้าต่าง `uiAlert`/`uiConfirm`/`uiLoading`/`uiClose`/`uiDialogBody`/`uiToast`, ตาราง `tableMessage`/`paginateRows`/`renderPager`/`downloadCsv`, ตัวกรอง `initSelects`/`initDateRange`/`showSearchProgress`/`hideSearchProgress`, วันที่ พ.ศ. `formatThaiDate`/`napToIso`/`isoToNap` (คู่กับ `NapDate`), ข้อมูลผู้ป่วย `patientIdHtml`/`hnHtml`/`nameHtml`, ปุ่มส่ง `actionBtn`/`setActionBtnState`, ช่องกรอกสาเหตุ `remarkInput`, ป้าย `statusBadge`/`approvalBadge`/`bcDetectedBadge`/`dateFlagBadge`/`renderHivResultBadge`/`renderBcResultBadge`, เกณฑ์ `getBcResultCategory`, สถานะใบ `isCancelled`/`isApproved`/`isNotApproved`/`isWaitingApproval`, `escapeHtml`, `form[data-confirm]` |
| `public/assets/css/app.css` | CSS ของแอปไฟล์เดียว มีเฉพาะที่ค่าเริ่มต้นของ Tabler ไม่ผ่านเกณฑ์ WCAG 2.2: สีป้าย `-lt`, ปุ่ม `?`, สีหลักในโหมดมืด |
| `public/api/` | endpoint AJAX (JSON) เฉพาะงานอ่านข้อมูลแล็บที่ช้าและงานที่ต้องทยอยทำ: `hiv_requests`, `bc_requests`, `results`, `send_result`, `hosxp_orders`, `stats`, `usage_logs`, `nap_hn_sync`, `session_status`, `avatar` (รูปจาก HOSxP ของผู้ที่ล็อกอินเท่านั้น), `hospital_emblem` (ตราเริ่มต้นจาก opdconfig ไม่ต้องล็อกอิน) |
| `public/uploads/` | ตราสัญลักษณ์ที่อัปโหลดในหน้าตั้งค่า (`banner_logo/`) และรูปโปรไฟล์จากหน้าโปรไฟล์ (`avatars/` เป็น WebP ชื่อไฟล์เป็น HMAC ของชื่อผู้ใช้ด้วยค่าสุ่ม `app.avatar_salt` ใน `app_settings` ห้ามแก้หรือลบ) ไม่เข้า git |
| `app/` | คลาสหลัก namespace `NapLab\` โหลดอัตโนมัติจาก `app/bootstrap.php` (ไม่มี Composer): `NapApi` (เรียก NAPPLUS ทุกครั้ง), `LabType` (รหัส `LAB_TYPE`), `LabValue` (ตรวจ/แปลงค่าผลก่อนส่ง, `hivFromNap` อ่านผล HIV ที่ NAPPLUS ตอบ, `bcItemFromNap` ชื่อรายการ BC ที่ NAPPLUS ตอบ), `SendCheck` (จำค่าที่ส่งได้ตอนค้นหา แล้วเทียบตอนส่ง กันผลที่แก้จากเบราว์เซอร์), `NapDate` (วันที่ ค.ศ. ↔ พ.ศ. ของ NAP, `canSend` กันวันที่ผิดก่อนส่ง, `resultFlag` ป้ายวันที่ผิดปกติในหน้าดูผล, `wrongYearRanges` ช่วงที่ต้องค้นเพิ่มเพื่อเจอผลที่ปีผิด), `HivMatch` (จับคู่ใบ Anti-HIV กับผล HOSxP ด้วย CID + วันที่), `NapHnMap` (เลข NAP → HN), `NapplusWeb` (อ่านเว็บ NAPPLUS เพื่อจับคู่ NAP ↔ HN), `NapSent` (ใบสั่งแล็บใบไหนส่งแล้ว ใช้ใน hosxp_orders และ stats), `Database` (`his()`/`hisOrNull()`/`local()`/`localOrNull()`), `NapApiError`/`LabValueError` (exception สองตัวเดียวที่ส่งข้อความออกหน้าเว็บได้) |
| `app/views/` | layout ร่วม (`head`, `menu`, `nav`, `brand`, `user_menu`, `footer`, `layout_top`/`layout_bottom`) และชิ้นส่วนที่หน้าใช้ซ้ำ: `date_range` (ช่วงเวลา + วันที่ ใช้กับ `initDateRange`), `table_search` (ช่องค้นหาใต้ตัวกรอง), `hiv_status_filters`/`bc_status_filters` (ปุ่มกรองสถานะ), `bc_summary` (ยอดผล BC แยกเกณฑ์ พับไว้ด้วย Accordion ของ Tabler), `id_toggle` (ปุ่มรูปตาซ่อนเลข) |
| `includes/` | ไฟล์ที่ include: ตัวกันหน้าที่ต้องล็อกอิน (`auth_guard` สำหรับหน้าเว็บ มี `redirect_with_message`, `auth_guard_api` สำหรับ API ตรวจล็อกอินและสิทธิ์), เวลาเซสชัน (`session_policy`), CSRF (`csrf_field`/`csrf_validate` สำหรับฟอร์ม, `csrf_verify_or_fail` เรียกเองในแต่ละ API ที่ต้องการ), config (`config` มี `config_get`/`config_get_list`/`config_require`/`config_lab_codes`/`app_error_message`, `env`, `app_settings`), ค่าจาก .env (`secrets`: `his_config`/`napplus_config` ไม่ได้เข้ารหัส), งานบันทึกของหน้า (`settings_actions`, `image_upload`), รูปโปรไฟล์ (`avatar`), ประวัติการใช้งาน (`usage_log`: งานใหม่ใช้ `usage_log_action()` ซึ่งบันทึกทั้งสองตาราง), ตรวจความพร้อม (`preflight` มี `his_error_message`), บัญชีผู้ดูแลของ NapLab (`admin_account`), สิทธิ์ผู้ใช้ (`user_access`), schema ฐานของแอป (`database_schema`) |
| `tests/` | `php tests/run.php` (ต้องผ่านทั้งหมดก่อน commit) |
| `tools/` | สคริปต์ CLI: `create_admin` (สร้าง/รีเซ็ตบัญชี `admin`), `check_runtime` (เปิดทุกหน้าในโปรเซสแยก ต่อ HOSxP แบบอ่านอย่างเดียว ไม่เรียก NAP เมื่อมีบัญชีใน .env รันได้), `nap_hn_sync` (จับคู่ NAP ↔ HN แบบบรรทัดคำสั่ง ใช้ `NAPPLUS_JSESSIONID`), `configure migrate` (ย้ายจาก config.ini) |

## กติกา

- **ใช้ของที่มีก่อนสร้างใหม่**: ก่อนเขียนฟังก์ชัน คลาส view ไฟล์ หรือ helper JS ใหม่ ให้ดูตารางโครงสร้างด้านบนและค้น (`grep`) ใน `app/`, `app/views/`, `includes/`, `public/assets/js/app.js` ก่อน ถ้ามีของที่ทำหน้าที่เดียวกันหรือใกล้เคียง ให้ใช้หรือขยายของเดิม ถ้ายังต้องสร้างใหม่ บอกผู้ใช้ว่าค้นอะไรแล้วไม่เจอ และเพิ่มชื่อพร้อมหน้าที่ลงตารางโครงสร้างใน commit เดียวกัน
- **UI ใช้ component ของ Tabler Core 1.7.5** และไอคอน Tabler Icons จากไฟล์ในโปรเจกต์ ใช้ PHP ล้วน ไม่ใช้อีโมจิ เพิ่มไลบรารีได้เฉพาะตัวที่ Tabler 1.7.5 ใช้ (รายการใน `core/libs.json` ของ Tabler เช่น vanilla-calendar-pro, Tom Select) โดยวางไฟล์ไว้ใน `public/assets/vendor/libs/` และไม่เขียน widget ทับ component ที่มีอยู่
- ยึดตัวอย่างของ Tabler โดยตรง หน้าใช้ `page-header` ตารางในบัตรใช้ `table-responsive` และ `table card-table table-vcenter` วาง pagination ใน `card-footer` ใช้ form-selectgroup สำหรับกรองข้อมูล ตัดของตกแต่งและลิงก์ที่ไม่มีปลายทางออก
- ไม่มีแผงปรับหน้าตา (Tabler Core ไม่มีให้ มีแค่ใน demo) หน้าตาใช้ค่าเริ่มต้นของ Tabler ยกเว้น `public/assets/css/app.css` ที่ผู้ใช้ให้เก็บไว้ (ปรับสีและขนาดที่ไม่ผ่าน WCAG 2.2 ด้วยตัวแปรสีของ Tabler) ห้ามเพิ่ม CSS เรื่องอื่นลงไฟล์นี้โดยไม่ถามผู้ใช้ และตรวจไฟล์นี้ซ้ำเมื่ออัปเดต Tabler โหมดสว่าง/มืดตามเครื่องผ่าน `tabler-theme.min.js` เมนูมีเฉพาะแถบด้านข้าง
- ไม่มีชื่อ รหัส หรือรหัสแล็บของโรงพยาบาลใดเขียนไว้ในโค้ด: ชื่อ รพ. และ HCODE มาจากการตั้งค่า ถ้าว่างใช้ `opdconfig` ใน HOSxP (`config_hospital_name`, `config_hcode`) รหัสแล็บเริ่มว่าง ผู้ดูแลเลือกจาก `lab_items` ใน HOSxP และทุกที่อ่านผ่าน `config_lab_codes(hiv|bc)` ตราใช้ที่อัปโหลดในหน้าตั้งค่า ถ้าไม่มีใช้รูปจาก HOSxP (`hospital_emblem_url`, `hospital_emblem_class` ตัดเป็นวงกลม) รูปสำรองสุดท้ายใช้ไอคอน Tabler ยกเว้นเครดิตต้นแบบ "โรงพยาบาลกุมภวาปี" ใน `app/views/footer.php` และ README ห้ามลบ
- ฟอนต์ Sarabun (Google Fonts ไม่ใช่ TH Sarabun New) โหลดจากไฟล์ในโปรเจกต์ทุกหน้า ขนาดตัวอักษรขยายที่ `html { font-size }` ใน `public/assets/vendor/sarabun/sarabun.css` ที่เดียว ไม่ปรับขนาดราย component
- เขียนตาม PHP 8.6 อ่าน [คู่มือย้ายไป 8.6](https://www.php.net/manual/en/migration86.php) ก่อนใช้ฟังก์ชันใหม่ ใช้ของใหม่เมื่อทำให้โค้ดสั้นและชัดขึ้น เช่น `clamp()`, partial function application (`str_replace(',', '', ?)`), first-class callable (`intval(...)`), pipe `|>`, `array_find`/`array_all` ห้ามใช้สิ่งที่ 8.6 ประกาศเลิก (`is_integer`, `is_double`, `doubleval`, `strcoll`, `spl_object_hash`, `return` ใน `finally` ฯลฯ) ใช้ได้ทุกไฟล์รวมถึงไฟล์ที่หน้า `setup.php` โหลด (เครื่องที่ PHP เก่ากว่า 8.6 เปิดหน้าใดไม่ได้เลย ต้องอัปเกรด PHP ก่อน)
- ข้อความ UI และคอมเมนต์เป็นภาษาไทย โค้ดเรียบง่าย อ่านง่าย ไม่ทำ abstraction เกินจำเป็น
- คอมเมนต์เขียนให้ dev อ่าน บอกเหตุผลหรือข้อห้ามที่โค้ดไม่ได้บอก บรรทัดเดียวสั้น ๆ ไม่อธิบายสิ่งที่โค้ดบอกอยู่แล้ว ไม่ใช้เส้นตกแต่งหรือหัวไฟล์ที่ซ้ำชื่อไฟล์ ตัวอย่างการใช้ helper เขียนในตารางโครงสร้างด้านบนแทน
- **ใช้เฉพาะสิ่งที่มีใน Tabler (docs.tabler.io)** ถ้า Tabler ไม่มี component นั้น ไม่ต้องสร้างเอง ก่อนเขียน markup ให้เปิดตัวอย่างใน docs แล้วใช้ class ตามนั้น
- helper ใน `app.js` สร้างจาก component ของ Tabler: `uiAlert`/`uiConfirm`/`uiLoading` = Modal แบบ `modal-status`, `uiToast` = Toast, `renderPager` = Pagination (`page-item disabled`), `tableMessage` = Empty state ในตาราง (ห้ามเขียนแถว `colspan` "ไม่มีข้อมูล" เอง)
- JavaScript ไม่ใช้ jQuery (Tabler ไม่ได้ใช้) เขียนด้วยคำสั่งของเบราว์เซอร์ AJAX ไปที่ `api/` ใช้ `postJson(url, data)` / `getJson(url, params)` / `requestJson()` ใน app.js เสมอ ซึ่งใส่ CSRF token และจัดการ error ให้ ห้ามเรียก `fetch` ตรง ๆ นอก app.js (API ที่ตรวจ CSRF: `send_result`, `nap_hn_sync`, `session_status` เฉพาะ POST ที่ต่ออายุเซสชัน) โค้ดของหน้าอยู่ใน `DOMContentLoaded` เพราะ `tabler.min.js` โหลดแบบ defer
- ตัวกรองแบบเลือกได้ทีละค่าใช้ `form-selectgroup form-selectgroup-pills` กับ `input type="radio"` ฟังเหตุการณ์ `change` ห้ามสลับ class `active` เอง
- ช่อง `<select class="form-select">` ทุกหน้าเป็น Tom Select อัตโนมัติ (`initSelects()` ใน app.js) select ที่สร้างทีหลังให้เรียก `initSelects(ส่วนนั้น)` และตั้งค่าจากโค้ดด้วย `el.tomselect.setValue(v, true)` ไม่ใช่ `el.value = v` คอลัมน์ของ select และช่องในแถวตัวกรองใช้คอลัมน์ที่ไม่ขึ้นกับความยาวข้อความ: ช่วงเวลาและวันที่ `col-12 col-sm-6 col-xl col-xxl-2`, ประเภทแล็บ `col-xl-2` (ถ้ามีตัวเลือกยาวอย่าง "เคมีเลือด (BC)" ใช้ `col-xl-3 col-xxl-2`), ปุ่ม `col-auto` อยู่บรรทัดเดียวกัน ไม่ใช้ `col-auto` เพราะ Tom Select และช่องวันที่จะกว้างตามตัวอักษร แล้วขยับตอนฟอนต์โหลดเสร็จ
- สีข้อความต้องชัดอย่างน้อย 4.5:1 ทั้งโหมดสว่างและมืด (WCAG 2.2) ข้อความสีใช้ `text-*-emphasis` ไม่ใช้ `text-info`/`text-danger`/`text-primary` ป้ายใช้ `badge bg-*-lt` ตามเดิม (`app.css` ปรับสีให้แล้ว)
- ตารางทุกตัวมี `aria-label` ตรงกับหัวการ์ด ช่องกรอกมี `<label for>` และหน้าใหม่ใช้ `layout_top.php` ซึ่งมีลิงก์ "ข้ามไปเนื้อหา" แล้ว
- สีข้อความรองใช้ `text-secondary` (ไม่ใช้ `text-body-secondary`) แถบนำทาง/หัวหน้า/ท้ายหน้าใส่ `d-print-none` ตาม Tabler
- พับเมนูด้านข้างด้วยปุ่ม `data-bs-toggle="sidebar-folded"` ของ Tabler (อยู่ใน `app/views/brand.php` แสดงเฉพาะจอกว้าง) เมนูผู้ใช้ (`app/views/user_menu.php`) อยู่ในแถบหัวบนจอกว้าง และอยู่ขวาบนของแถบเมนูบนจอแคบ (`d-lg-none`) ตาม layout เมนูแนวตั้งของ Tabler
- ข้อความบนหน้า: popover ภาษาไทยประโยคสั้นเดียว ไม่มีชื่อฟิลด์ API (`IS_DETECTED` ฯลฯ) วาง `?` ที่หัวคอลัมน์ ไม่ใช่ทุกแถว ชื่อคอลัมน์ตามคู่มือ สปสช. (เลขที่ใบส่งตรวจ, วันที่ส่งตรวจ) เมนูและหัวหน้าใช้ "Blood Chemistry" ตัดคอลัมน์ที่ว่างหรือเหมือนกันทุกแถว (ยกเว้น "สาเหตุที่ตรวจไม่ได้" ในหน้าดูผล Anti-HIV และช่องในหน้าส่งผล BC ที่ผู้ใช้ให้มีครบตาม NAPPLUS แม้ว่างหรือเหมือนกันทุกแถว) ตารางวางผลตรวจและปุ่มส่งไว้ถัดจากข้อมูลผู้ป่วยให้เห็นบนจอ 1366 px โดยไม่ต้องเลื่อน หน้าที่แสดงผู้ป่วยแสดง HN ด้วย ไม่แน่ใจให้เสนอข้อความให้ผู้ใช้เลือกก่อน
- ถ้าโจทย์กำกวม ให้ถามผู้ใช้ก่อน
- ทำฟีเจอร์หรือการแก้ไขเสร็จแต่ละงาน ให้ commit ทันทีหลังเทสต์ผ่าน งานละหนึ่ง commit เพื่อให้ `git revert` ยกเลิกทีละงานได้ ห้าม push จนกว่าผู้ใช้จะสั่ง
- การบันทึกจากหน้า (ตั้งค่า สิทธิ์ รูป) ใช้ `<form method="post">` ส่งกลับมาที่หน้านั้นเอง ตรวจ `csrf_validate()` แล้วจบด้วย `redirect_with_message()` (หน้าถัดไปแสดงผลเป็น Modal: `app/views/nav.php` ใส่ `data-app-flash` แล้ว `app.js` เปิด `uiAlert`) ไม่สร้างไฟล์ใน `api/` สำหรับงานนี้
- ไฟล์ที่เบราว์เซอร์ต้องเปิดได้เท่านั้นที่อยู่ใน `public/` โค้ด, `.env` และ `initial-admin.txt` อยู่นอก `public/` เสมอ ไม่พึ่ง `.htaccess` กัน (`.htaccess` ที่รากปิดทั้งหมด ส่วน `public/.htaccess` กันไฟล์ข้อมูลเพิ่ม)

## ความปลอดภัย / ข้อห้าม

- ดู [คู่มือตั้งค่าและย้ายระบบ](docs/configuration.md) ก่อนแก้การตั้งค่า ใช้ `.env` (ที่รากโปรเจกต์ที่เดียว ซึ่งอยู่นอก `public/`) สำหรับ MySQL ของ NapLab, การเชื่อมต่อ HOSxP (`HIS_DB_*`), บัญชี NAPPLUS, วันหมดอายุ Nap Key และ HCODE LAB (`NAPPLUS_USER`, `NAPPLUS_PASSWORD`, `NAPPLUS_KEY_EXPIRES`, `NAPPLUS_HCODE_LAB` ไม่ใช้ HCODE แทน) และนโยบายเซสชัน อ่านผ่าน `his_config()` / `napplus_config()` ใน `includes/secrets.php` หน้าเว็บไม่มีช่องแก้ค่าเหล่านี้ ส่วนค่าที่แก้ผ่าน Settings เก็บใน MySQL ของ NapLab ตาราง `app_settings` ห้ามส่งรหัสผ่าน HIS หรือ Nap Key กลับไปแสดงที่หน้าเว็บ และเรียก NAPPLUS ผ่าน `NapApi::fromConfig()` เท่านั้น และทุกที่ต่อ HIS ผ่าน `Database::his()` (หรือ `hisOrNull()`) เท่านั้น
- บัญชีผู้ดูแลของ NapLab (ตาราง `naplab_admins`, bcrypt, สร้างด้วย `tools/create_admin.php`) ล็อกอินได้แม้ยังไม่มีค่า HIS เป็น Admin เสมอ และไม่อยู่ใน `settings_access` การตรวจเวลาเซสชันของหน้าเว็บและ API ใช้ `includes/session_policy.php` ร่วมกัน เริ่มเซสชันด้วย `app_session_start()` เท่านั้น (ส่ง header กัน clickjacking/nosniff/Referrer/Permissions และตั้ง cookie `Secure` เมื่อเป็น HTTPS) ห้ามเรียก `session_start()` ตรง ๆ
- ใน Git เก็บเฉพาะ `.env.example` ที่มีค่าตัวอย่าง ห้าม commit `.env`, `config.ini`, `sys/_sk.php` (กุญแจของระบบเดิม) หรือไฟล์ใน `public/uploads/`
- repo เป็น public: คอมเมนต์ เทสต์ fixture เอกสาร และข้อความ commit ห้ามมีข้อมูลจริง (เลขบัตร, NAP ID, HN, ชื่อผู้ป่วย, IP/ชื่อเซิร์ฟเวอร์, ชื่อฐานข้อมูล, บัญชี/รหัสผ่าน, Nap Key) ใช้ค่าปลอมที่เห็นชัด เช่น NAP ID `D4-2099-000001`, `naplab.example.local` ตรวจ diff ก่อน commit ทุกครั้ง (เคยหลุดจนต้องล้างประวัติด้วย `git filter-repo`)
- ห้ามทดสอบ `set_lab_result` กับ API จริงโดยไม่ได้รับอนุญาต (เป็นการส่งผลจริงเข้าระบบ สปสช.)
- เว็บ NAPPLUS: อ่านอย่างเดียว ห้ามเก็บ JSESSIONID ลงไฟล์/ฐานข้อมูล/log
- HOSxP XE เป็นฐานอ่านอย่างเดียวสำหรับ NapLab ทุกหน้า ให้ใช้บัญชี PostgreSQL ที่มีสิทธิ์ SELECT ห้ามเพิ่ม API หรือปุ่มเขียนผล ยืนยันผล หรือแก้หมายเหตุใน HIS
- ปุ่มส่งเข้า NAPPLUS มีเฉพาะงานที่โรงพยาบาลส่งผลออก คือ Anti-HIV และเคมีเลือด
- error จากฐานหรือ exception ที่ไม่ใช่ข้อความของเราเอง ห้ามส่ง `getMessage()` ออกหน้าเว็บตรง ๆ ใช้ `app_error_message('ข้อความไทย', $e)` (`includes/config.php`) หรือ `his_error_message($e)` เมื่อต่อ HOSxP ไม่ได้ (`includes/preflight.php`) ข้อความดิบไปที่ log และแสดงแทนข้อความไทยเฉพาะ `APP_ENV=development` ส่งต่อได้ตรง ๆ เฉพาะ `NapApiError` และ `LabValueError` (`tests/ErrorMessageTest.php` ตรวจ)
- ตารางปิดเลขบัตรประชาชน NAP ID HN และชื่อบางส่วนเป็นค่าเริ่มต้น (ผู้ใช้สั่ง 23 ธ.ค. 2569) กดรูปตาเพื่อดูเต็มเวลาเทียบกับ HOSxP และ NAPPLUS เข้าได้เฉพาะผู้ที่ล็อกอิน ตารางใส่เลขบัตร/NAP ID ผ่าน `patientIdHtml()`, HN ผ่าน `hnHtml()`, ชื่อ-สกุลผ่าน `nameHtml()` (app.js) และวางปุ่มรูปตา `app/views/id_toggle.php` ที่หัวการ์ดของทุกตารางที่มีผู้ป่วย ห้ามส่งข้อมูลผู้ป่วยออกนอกระบบหรือเขียนลง log ยกเว้นประวัติการส่งผลใน `usage_action_log` ที่เก็บเลขที่ใบกับค่าที่ส่ง (ไม่มีชื่อ HN หรือเลขบัตร ดูได้เฉพาะ Admin)

## เรื่องที่มักพลาด

- `PATIENT_ID` ของ HIV = CID แต่ CD4/VL/BC = เลข NAP (หา HN ผ่าน `NapHnMap::hn`)
- ค่า API จริงไม่ตรงเอกสาร: `REQUEST_APPROVED_STATUS` 1/2/3, `LAB_STATUS` = `ตรวจ`/`รอตรวจ`/`ไม่ตรวจ` (ดู docs/nap-flow.md)
- ช่องวันที่ใช้ Datepicker ของ Tabler (`data-bs-toggle="datepicker"` + vanilla-calendar-pro) ช่องที่เห็นแสดง พ.ศ. ส่วนค่าในฟอร์มอยู่ในช่องซ่อน (`data-bs-bound-input`) เป็น ISO ค.ศ. ตั้ง `data-bs-locale="th-TH-u-ca-buddhist"` ทั้งช่องและหัวปฏิทินแสดง พ.ศ. ตั้งค่าจากโค้ดด้วย `tabler.Datepicker...setSelectedDates()`
- วันที่ส่ง API เป็น พ.ศ. `YYYYMMDD` ใช้ `NapDate::toNap` / `toIso`
- ใบ CD4/VL/BC ค้นด้วย `HCODE_REQUEST` (HIV ส่งทั้ง `HCODE_REQUEST` และ `HCODE_LAB`) BC แม้ รพ. เป็นผู้ตรวจ แต่ใบออกโดย รพ. เอง จึงค้นด้วย `HCODE_REQUEST`

## แก้แล้วต้องตามแก้ที่ไหน

ก่อนเพิ่ม ลบ หรือแก้ฟีเจอร์ ค้นทุกที่ที่เรียกใช้ (`grep` ชื่อฟังก์ชัน คีย์ตั้งค่า และรหัสประเภท) แล้วบอกผู้ใช้ว่าจะแก้กี่จุดก่อนลงมือ ตารางนี้เก็บเฉพาะจุดที่ผูกกันแต่ค้นด้วยชื่อเดียวไม่เจอ ถ้าแก้แล้วพบจุดใหม่ ให้เพิ่มลงตารางใน commit เดียวกัน

| ถ้าจะ... | ต้องแก้พร้อมกัน |
|---|---|
| เพิ่มกลุ่มรหัสแล็บ (เช่นเอา PCR กลับมา) | `includes/app_settings.php` (ค่าเริ่มต้น), `config_lab_codes()` ใน `includes/config.php`, ช่องใน `public/settings.php`, `api/hosxp_orders.php` กับตัวเลือกใน `hosxp_orders.php`, `api/stats.php` (รหัส, `LAB_TYPE` ของ NAP, ตัวนับ, หมวด) กับ `stats.php` / `stats.js`, `NapSent::GROUPS` (สถานะส่งแล้ว), การ์ดใน `index.php` / `index.js`, `docs/user-guide.md` |
| เพิ่มหรือเปลี่ยนรายการ BC | `includes/app_settings.php` กับ `config_lab_codes('bc')`, ช่องใน `public/settings.php`, `window.PAGE.bcCodes` ใน `bc_send.php`, รายการคีย์ใน `api/bc_requests.php`, `bc_send.js` (`mapCodes`, `NAP_ITEM_KEYS`, `ITEM_KEYS`/`ITEM_NAMES` (ชื่อรายการที่ส่ง), คอลัมน์ตารางและตัวกรอง), หัวตาราง "ผลตรวจ" (`colspan`) ใน `bc_send.php` และ `bc_results.php`, `LabValue::BC_ITEMS`, `LabValue::bcItemFromNap` (ต้องตรงกับ `NAP_ITEM_KEYS`), `bc_results.js` กับหัวคอลัมน์ใน `bc_results.php`, `app/views/bc_summary.php`, `getBcResultCategory` ใน `app.js` (เกณฑ์ปกติ) ระวังคีย์ SGPT สะกดสองแบบ: `sgtp` (เกณฑ์และยอดสรุป) ใน `bc_summary.php`, `bc_results.js`, `getBcResultCategory` และ `bc_send.js` ส่วน `sgpt_alt` (รหัสแล็บ) ใน `app_settings.php`, `config_lab_codes('bc')`, `settings.php`, `bc_send.php`, `api/bc_requests.php` และ `bc_send.js` (`window.PAGE.bcCodes.sgpt_alt`) |
| เปลี่ยนวิธีจับผล HOSxP กับใบ Anti-HIV (ช่วงวัน `NapSent::DAYS`) | `app/HivMatch.php`, ช่วงวันใน SQL ของ `api/hiv_requests.php`, `NapSent::isSent` (สถานะส่งแล้วต้องจับแบบเดียวกัน), ตัวเลือกผล `CHOICES` ใน `hiv_send.js` กับ `SendCheck::hiv`, `docs/nap-flow.md`, `docs/user-guide.md` |
| เปลี่ยนวิธีจับผล HOSxP กับใบ BC (ช่วงวัน `NapSent::DAYS` ใช้ร่วมกับ HIV, การเรียง, รายการที่ส่ง) | `api/bc_requests.php` กับ `bc_send.js`, `docs/nap-flow.md`, `docs/user-guide.md` |
| เปลี่ยนเกณฑ์ป้ายวันที่ผิดปกติ | `NapDate::resultFlag`, จำนวนวันใน `api/results.php`, popover "วันที่ตรวจ" ใน `hiv_results.php` และ `bc_results.php`, `docs/user-guide.md` |
| เพิ่มหรือแก้ `LAB_TYPE` ของ NAP | `app/LabType.php`, แล้วค้น `LabType::` ทั้ง `app/` และ `public/api/` (ส่งผล ดูผล สถิติ) |
