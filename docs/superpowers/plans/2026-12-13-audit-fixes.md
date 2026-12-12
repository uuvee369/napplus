# แก้ 8 ข้อจาก audit (2026-12-13) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** แก้ทั้ง 8 ข้อจากรายงาน audit: ผล HIV ที่เลือกส่งต้องไม่สุ่ม, ใบ HIV ที่หาผลไม่เจอต้องแสดง, API ตรวจสิทธิ์, ห้าม SVG, ปิดช่องยิงรหัสพร้อมกัน, join ตำแหน่งให้ตรงกัน, ตัดโค้ดที่ไม่ใช้

**Architecture:** ย้ายการจับคู่ใบ HIV กับผล HOSxP ออกจาก `public/api/hiv_requests.php` ไปเป็นเมธอด static หนึ่งตัวใน `app/HivMatch.php` เพื่อให้เทสต์ได้ ที่เหลือเป็นการแก้จุดเดียวในไฟล์เดิม ไม่มีชั้นใหม่

**Tech Stack:** PHP 8.6 ล้วน, เทสต์ `php tests/run.php` (ฟังก์ชัน `check()` / `checkError()` ใน `tests/run.php`), JS ใน `public/assets/js/hiv_send.js`

**Spec:** รายงาน audit ในบทสนทนา 2026-12-13 (ข้อ 1–8) สรุปไว้ใน Goal ข้างบน

## Global Constraints

- ทำตาม `AGENTS.md`: ข้อความ UI และคอมเมนต์ภาษาไทย บรรทัดเดียว บอกเหตุผล
- งานละหนึ่ง commit หลัง `php tests/run.php` ผ่านทั้งหมด ข้อความ commit ลงท้าย `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`
- repo เป็น public: เทสต์ใช้ค่าปลอมเท่านั้น เช่น CID `1234567890123`, `LAB_REQUEST_ID` `HIV-00000-0001`
- HOSxP อ่านอย่างเดียว ห้ามเรียก `set_lab_result` กับ API จริง
- ห้ามเพิ่มไลบรารี

## Review Focus

- ผู้ป่วยมีผล `Negative` สองแถวในวันเดียว (ตรวจซ้ำผลเดิม) → ต้องส่ง `Negative` ได้ตามปกติ ไม่ใช่ผลขัดกัน (Task 1 เทสต์ `hiv ผลซ้ำค่าเดิม`)
- ผลต่างกันแค่ตัวพิมพ์ `negative` กับ `Negative` → ไม่ใช่ผลขัดกัน (Task 1 เทสต์ `hiv ต่างแค่ตัวพิมพ์`)
- ใบที่หาผลไม่เจอต้องไม่ถูกส่งจากปุ่ม "ส่งทั้งหมด" และไม่มีปุ่มส่งรายแถว (Task 1 Step 6 ตรวจในเบราว์เซอร์)
- เครื่องที่ติดตั้งแล้วและมี `banner_logo.svg` อยู่ → ต้องไม่แสดง SVG นั้นอีก ใช้ตราจาก HOSxP แทน (Task 3 เทสต์ `ตราไม่ใช้ svg`)
- ผู้ใช้ที่ถูกถอนสิทธิ์กลางเซสชันเรียก API ใด ๆ → ได้ 401 (Task 2 เทสต์ source)

---

### Task 1: จับคู่ใบ HIV ใน `HivMatch` (ข้อ 1, 3, 7)

**Files:**
- Create: `app/HivMatch.php`
- Modify: `public/api/hiv_requests.php:14,70-172,179-180`
- Modify: `public/assets/js/hiv_send.js:16-18,65-80`
- Modify: `docs/nap-flow.md:31-32`
- Test: `tests/HivMatchTest.php`

**Interfaces:**
- Produces: `NapLab\HivMatch::rows(array $hisRows, array $requests, array $napResults): array`
  - `$hisRows`: แถวจาก SQL มีคีย์ `cid`, `hn`, `order_date`, `report_date`, `lab_order_result` เรียงตาม `lh.report_date, lo.lab_order_number`
  - `$requests`: `LAB_REQUEST` จาก NAP (มี `PATIENT_ID`, `REQUEST_DATE` พ.ศ. `YYYYMMDD`, `LAB_REQUEST_ID`)
  - `$napResults`: `[LAB_REQUEST_ID => แถว get_lab_result]`
  - คืนหนึ่งแถวต่อทุกใบใน `$requests` (รวมใบที่หาผลไม่เจอ) = `array_merge(ผล HIS, $request, ['REMARK_NODETECTED' => ..., 'ERROR_MESSAGE' => ...])` ผล HIS มีคีย์ `hn`, `order_date`, `report_date`, `lab_order_result`, `lab_order_result_text`; ใบที่หาไม่เจอทั้งห้าคีย์เป็น `''`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน** ใน `tests/HivMatchTest.php`

```php
<?php
declare(strict_types=1);
use NapLab\HivMatch;

$req = fn(string $id, string $cid = '1234567890123', string $date = '25691015') =>
    ['LAB_REQUEST_ID' => $id, 'PATIENT_ID' => $cid, 'REQUEST_DATE' => $date, 'LAB_STATUS' => 'รอตรวจ'];
$his = fn(string $result, string $cid = '1234567890123') =>
    ['cid' => $cid, 'hn' => '000001', 'order_date' => '2026-10-15', 'report_date' => '2026-10-16', 'lab_order_result' => $result];

$one = HivMatch::rows([$his('Negative')], [$req('HIV-00000-0001')], []);
check('hiv จับคู่ CID + วันที่', [$one[0]['hn'], $one[0]['lab_order_result']], ['000001', 'Negative']);

$same = HivMatch::rows([$his('Negative'), $his('Negative')], [$req('HIV-00000-0001')], []);
check('hiv ผลซ้ำค่าเดิม', $same[0]['lab_order_result'], 'Negative');

$case = HivMatch::rows([$his('negative'), $his('Negative')], [$req('HIV-00000-0001')], []);
check('hiv ต่างแค่ตัวพิมพ์', $case[0]['lab_order_result'], 'negative');

$conflict = HivMatch::rows([$his('Inconclusive'), $his('Positive')], [$req('HIV-00000-0001')], []);
check('hiv ผลขัดกันในวันเดียว ไม่เลือกให้', $conflict[0]['lab_order_result'], 'Inconclusive / Positive');

$numOnly = HivMatch::rows([$his('0.12')], [$req('HIV-00000-0001')], []);
check('hiv มีแต่ตัวเลข ใช้ตัวเลข', $numOnly[0]['lab_order_result'], '0.12');

$missing = HivMatch::rows([], [$req('HIV-00000-0002')], []);
check('hiv หาผลไม่เจอ ยังแสดงใบ', [count($missing), $missing[0]['hn'], $missing[0]['lab_order_result']], [1, '', '']);

$nap = HivMatch::rows([], [$req('HIV-00000-0003')], ['HIV-00000-0003' => ['REMARK_NODETECTED' => 'เลือดแข็ง', 'ERROR_MESSAGE' => '']]);
check('hiv เอาเหตุผลตรวจไม่ได้จาก NAP', $nap[0]['REMARK_NODETECTED'], 'เลือดแข็ง');
```

- [ ] **Step 2: รันเทสต์ให้เห็นว่าไม่ผ่าน**

Run: `php tests/run.php`
Expected: error `Class "NapLab\HivMatch" not found`

- [ ] **Step 3: เขียน `HivMatch::rows()` ใน `app/HivMatch.php`**

`final class HivMatch` namespace `NapLab` กฎเลือกผลต่อคีย์ `cid_order_date`: รวบรวมผลข้อความ (ไม่ใช่ `is_numeric`) ที่ไม่ว่าง ตัดซ้ำแบบไม่สนตัวพิมพ์โดยเก็บตัวแรกที่เจอ
- 1 ค่า → ค่านั้น
- มากกว่า 1 → `implode(' / ', ค่าทั้งหมด)` (คำนี้ไม่อยู่ใน `LabValue::HIV_RESULTS` หน้าเว็บจึงขึ้น "ต้องแก้ผล" และ `send_result.php` ปฏิเสธเอง ไม่ต้องแก้ JS)
- 0 → ผลตัวเลขตัวสุดท้าย ไม่มีก็ `''`

`lab_order_result_text` = ผลข้อความที่เลือก (`''` ถ้าไม่มี) `hn`/`order_date`/`report_date` ใช้แถวแรกของคีย์ วันที่ใบใช้ `NapDate::toIso($request['REQUEST_DATE'])` คอมเมนต์หนึ่งบรรทัดบอกว่าทำไมไม่เลือกผลให้เมื่อขัดกัน

- [ ] **Step 4: รันเทสต์ให้ผ่าน**

Run: `php tests/run.php`
Expected: `ไม่ผ่าน 0 ข้อ`

- [ ] **Step 5: ให้ `hiv_requests.php` ใช้ `HivMatch::rows()`**

- เพิ่ม `ORDER BY lh.report_date, lo.lab_order_number` ท้าย SQL
- `$hisRows = $stmt->fetchAll(PDO::FETCH_ASSOC)` แทนลูป `while` และ `$hisMap` ทั้งหมด (บรรทัด 85-126)
- แทนลูปจับคู่ (146-172) ด้วย `echo json_encode(HivMatch::rows($hisRows, $data['LAB_REQUEST'], $napResults), $json_flags)`
- ลบ `require_once config.php` ซ้ำ (บรรทัด 14), `if ($stmt)`, `$result = $stmt; if ($result)`, `$Hconn = null;` และ `?>` ท้ายไฟล์

ใน `hiv_send.js`:
- `canSendAll(r)` เพิ่มเงื่อนไข `&& r.lab_order_result`
- ใน `renderOrderTable` เพิ่มสาขาก่อน `item.LAB_STATUS !== 'ตรวจ'`: ถ้า `!item.lab_order_result` และยังไม่ส่ง แสดง `<span class="text-secondary">ไม่พบผลใน HOSxP</span>` แทนปุ่มส่ง

ใน `docs/nap-flow.md` แทนบรรทัด 31-32 ด้วย:
- ใบที่หาผลใน HOSxP ไม่เจอ (เช่น สั่งแล็บคนละวันกับวันออกใบใน NAP) แสดงในตารางเป็น "ไม่พบผลใน HOSxP" ส่งไม่ได้
- ผล HIV หลายครั้งของคนเดียวกันในวันเดียวกัน: ถ้าผลตรงกันใช้ค่านั้น ถ้าต่างกันแสดง "ต้องแก้ผล" ให้แล็บแก้ใน HOSxP ไม่เลือกให้

- [ ] **Step 6: ตรวจ**

Run: `php -l public/api/hiv_requests.php; php tests/run.php`
Expected: `No syntax errors` และ `ไม่ผ่าน 0 ข้อ`
ถ้ามี HOSxP: เปิดหน้า `hiv_send.php` ค้นช่วงวันที่มีใบ ตรวจว่าใบที่ไม่มีผลขึ้น "ไม่พบผลใน HOSxP" และปุ่มส่งทั้งหมดไม่นับใบนั้น (ห้ามกดส่งจริง)

- [ ] **Step 7: Commit**

```bash
git add app/HivMatch.php tests/HivMatchTest.php public/api/hiv_requests.php public/assets/js/hiv_send.js docs/nap-flow.md docs/superpowers/plans/2026-12-13-audit-fixes.md
git commit -m "Stop picking an arbitrary HIV result on same-day conflicts and list requests without a HOSxP result"
```

### Task 2: API ตรวจสิทธิ์ทุกครั้ง (ข้อ 2)

**Files:**
- Modify: `includes/auth_guard_api.php:3,9`
- Test: `tests/UserAccessTest.php`

**Interfaces:**
- Consumes: `user_access(?PDO $localConn, ?string $userId): array` จาก `includes/user_access.php`, `NapLab\Database::localOrNull(): ?PDO`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน** ต่อท้าย `tests/UserAccessTest.php`

```php
$apiGuard = file_get_contents(__DIR__ . '/../includes/auth_guard_api.php');
check('API ตรวจสิทธิ์ทุกครั้ง ไม่ใช่แค่ล็อกอิน', str_contains($apiGuard, "user_access(") && str_contains($apiGuard, "['allowed']"), true);
```

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน** — Run: `php tests/run.php` Expected: `✗ API ตรวจสิทธิ์ทุกครั้ง`

- [ ] **Step 3: แก้ `require_login_json()`** require `user_access.php` และ `app/bootstrap.php` แล้วเงื่อนไขผ่านเป็น ล็อกอิน + เวลาเหลือ + `user_access(\NapLab\Database::localOrNull(), $_SESSION['user_id'])['allowed']` ไม่ผ่านตอบ 401 เดิม คอมเมนต์ว่าถอนสิทธิ์แล้วต้องหยุดทันที ไม่รอเซสชันหมด

- [ ] **Step 4: รันให้ผ่าน** — Run: `php tests/run.php` Expected: `ไม่ผ่าน 0 ข้อ`

- [ ] **Step 5: Commit** — `git commit -m "Check user access on every API call, not only on page loads"`

### Task 3: เลิกรับตรา SVG (ข้อ 4)

**Files:**
- Modify: `includes/image_upload.php:6-12,24,44,53-55,71`
- Modify: `public/settings.php:37,203`
- Modify: `includes/config.php:57`
- Test: `tests/ImageUploadTest.php`

**Interfaces:**
- Produces: `image_check(string $field): string`, `image_save(string $field, string $dir, string $name): string` (ตัดพารามิเตอร์ `$allowSvg` ออก เพราะไม่มีที่ไหนรับ SVG แล้ว)

- [ ] **Step 1: แก้เทสต์ให้ตรงสัญญาใหม่** ใน `tests/ImageUploadTest.php` ลบอาร์กิวเมนต์ตัวสุดท้ายของ `image_save(...)` ทุกบรรทัด เปลี่ยนเทสต์บรรทัด 24 เป็น `'ไม่รับ SVG'` ที่คาดข้อความ `'JPG, PNG, WEBP, GIF เท่านั้น'` แล้วเพิ่ม

```php
check('ตราไม่ใช้ svg', str_contains(file_get_contents(__DIR__ . '/../includes/config.php'), "'svg'"), false);
```

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน** — Expected: `ArgumentCountError` หรือ `✗ ตราไม่ใช้ svg`

- [ ] **Step 3: แก้โค้ด** ลบ `'image/svg+xml' => 'svg'` จาก `IMAGE_TYPES` และพารามิเตอร์ `$allowSvg` ทั้งหมด, `settings.php` เรียก `image_save('banner_logo', 'banner_logo', 'banner_logo')` และตัด `image/svg+xml` ออกจาก `accept`, `hospital_emblem_url()` วนเฉพาะ `png, jpg, webp, gif` คอมเมนต์หนึ่งบรรทัดที่ `IMAGE_TYPES`: SVG ฝังสคริปต์ได้ จึงไม่รับ

- [ ] **Step 4: รันให้ผ่าน** — Run: `php tests/run.php` Expected: `ไม่ผ่าน 0 ข้อ` และ `grep -rn allowSvg includes public tests` ไม่พบ

- [ ] **Step 5: Commit** — `git commit -m "Stop accepting SVG emblems since they can run scripts on the app's origin"`

### Task 4: ล็อกอินทีละคำขอ (ข้อ 5)

**Files:**
- Modify: `public/login_verify.php:29-31,159`
- Test: `tests/LoginTest.php`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน** ต่อท้าย `tests/LoginTest.php`

```php
$lockAt = strpos($src, "GET_LOCK('naplab_login'");
check('ล็อกก่อนนับรหัสผิด กันยิงพร้อมกัน', $lockAt !== false && $lockAt < strpos($src, 'FROM usage_login_log'), true);
```

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน** — Expected: `✗ ล็อกก่อนนับรหัสผิด`

- [ ] **Step 3: แก้ `login_verify.php`** ก่อนบล็อกนับรหัสผิด (บรรทัด 29) ถ้ามี `$local_conn` เรียก `SELECT GET_LOCK('naplab_login', 5)` ถ้าได้ไม่ใช่ `1` ตั้ง `$_SESSION['error_type'] = 'general'`, `$_SESSION['error'] = 'ระบบกำลังตรวจการเข้าสู่ระบบอื่นอยู่ กรุณาลองใหม่'` แล้ว redirect ไป `login.php` ไม่ต้อง `RELEASE_LOCK` เพราะ MySQL ปล่อยเองเมื่อ request จบ คอมเมนต์: ให้นับรหัสผิดกับบันทึกรหัสผิดเกิดทีละคำขอ ยิงพร้อมกันแล้วข้ามตัวนับไม่ได้ (ล็อกทั้งระบบพอ เพราะล็อกอินไม่กี่ครั้งต่อนาที)

- [ ] **Step 4: รันให้ผ่าน** — Run: `php -l public/login_verify.php; php tests/run.php` Expected: `ไม่ผ่าน 0 ข้อ` ถ้ามี MySQL: ล็อกอินถูกหนึ่งครั้งและผิดหนึ่งครั้งในเบราว์เซอร์ ผลเหมือนเดิม

- [ ] **Step 5: Commit** — `git commit -m "Serialize login checks so parallel requests cannot skip the failed-attempt counter"`

### Task 5: ตำแหน่งในแท็บสิทธิ์ใช้ join เดียวกับล็อกอิน (ข้อ 6)

**Files:**
- Modify: `includes/settings_actions.php:50,65`
- Test: `tests/SettingsActionsTest.php`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน**

```php
$actions = file_get_contents(__DIR__ . '/../includes/settings_actions.php');
check('แท็บสิทธิ์ join doctor แบบเดียวกับล็อกอิน',
    [substr_count($actions, 'd.code = o.officer_doctor_code'), substr_count($actions, 'd.cid = o.officer_cid')], [2, 0]);
```

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน** — Expected: `✗ แท็บสิทธิ์ join doctor`
- [ ] **Step 3: เปลี่ยนทั้งสองจุดเป็น** `LEFT JOIN doctor d ON d.code = o.officer_doctor_code`
- [ ] **Step 4: รันให้ผ่าน** — Expected: `ไม่ผ่าน 0 ข้อ`
- [ ] **Step 5: Commit** — `git commit -m "Look up officer positions the same way on the permissions tab as at login"`

### Task 6: CSRF อ่านเฉพาะช่องที่ใช้จริง (ข้อ 8)

**Files:**
- Modify: `includes/csrf.php:25-38`
- Create: `tests/CsrfTest.php`

- [ ] **Step 1: เขียนเทสต์ที่ยังไม่ผ่าน**

```php
<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/csrf.php';
$_SESSION = ['_csrf_token' => 'abc'];
$_POST = ['_csrf_token' => 'abc'];
check('csrf จากฟอร์ม', csrf_validate(), true);
$_POST = [];
$_SERVER['HTTP_X_CSRF_TOKEN'] = 'abc';
check('csrf จาก header ของ postJson', csrf_validate(), true);
unset($_SERVER['HTTP_X_CSRF_TOKEN']);
$_POST = ['_token' => 'abc'];
check('csrf ไม่รับช่อง _token ที่ไม่มีใครส่ง', csrf_validate(), false);
$_POST = ['_csrf_token' => ['abc']];
check('csrf ค่าเป็น array ไม่พัง', csrf_validate(), false);
$_POST = []; $_SESSION = [];
```

- [ ] **Step 2: รันให้เห็นว่าไม่ผ่าน** — Expected: `✗ csrf ไม่รับช่อง _token` และ `TypeError` จาก `hash_equals`
- [ ] **Step 3: แก้ `csrf_validate()`** โทเค็น = `$_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''` ถ้าไม่ใช่ string หรือว่างคืน `false` ลบ `_token`, `HTTP_X_XSRF_TOKEN` และ `apache_request_headers()`
- [ ] **Step 4: รันให้ผ่าน** — Expected: `ไม่ผ่าน 0 ข้อ`
- [ ] **Step 5: Commit** — `git commit -m "Read the CSRF token only from the field and header the app sends"`
