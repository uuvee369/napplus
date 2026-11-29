# NAPPLUS LAB API — สรุปสไลด์ของ สปสช. / กองโรคเอดส์ (27 หน้า)

> ที่มา: `ภาพรวมในการดำเนินงาน NAPPLUS LAB API mm.pdf` (Google Drive)
> หัวข้อ: ระบบสารสนเทศเชื่อมต่อข้อมูลการตรวจทางห้องปฏิบัติการเอชไอวีของหน่วยบริการ กับระบบบันทึกข้อมูลการให้บริการผู้ติดเชื้อ/ผู้ป่วยเอดส์แห่งชาติ (สปสช.) และการติดตาม NAPPLUS LAB API
> วันที่ 28 ต.ค. 2569 · ผู้นำเสนอ: นักเทคนิคการแพทย์ชำนาญการ กองโรคเอดส์และโรคติดต่อทางเพศสัมพันธ์
>
> ชุดนี้คือ **ฝั่งเจ้าของ API** ส่วนสไลด์ชุดแรก (`NAP_Lab_API_สรุปจากสไลด์.md`) คือฝั่ง รพ.กุมภวาปี ที่ทำโปรแกรม
> หมายเหตุ: หลายหน้าเป็นรูปภาพ ผมอ่านจากภาพหน้าจอ ค่าในตัวอย่าง JSON บางช่องถูกเบลอไว้ในต้นฉบับ

---

## 1. ทำไมต้องใช้ API (หน้า 2–4)

- เดิม: ห้องแล็บกรอกผล HIV ลง NAPPLUS ด้วยมือ ("Manual")
- ประโยชน์: **เร็ว** (อัปโหลดทันที), **แม่นยำ** (ลดการกรอกผิด), **ประสิทธิภาพ** (ประหยัดเวลา), **ปลอดภัย**
- เตรียมความพร้อม 2 ข้อ:
  1. **มี NAP ID ในระบบ:** หน่วยงานต้องมีตัวแปร NAP ID เชื่อมกับ HN
  2. **พัฒนาโปรแกรม API:** IT ของหน่วยงานพัฒนาโปรแกรมเรียกข้อมูลและส่งข้อมูลกับ NAPPLUS

---

## 2. LAB TYPE ทั้งหมด (หน้า 5) ⚠️ มีมากกว่าที่โปรแกรมเดิมรองรับ

| รหัส | ชื่อ | โปรแกรม Kumhos รองรับ |
|---|---|---|
| 101 | ANTIHIV | ✅ |
| **102** | **PCR** | ⚠️ มีแค่หน้า "ดูผล HIV/PCR" ไม่มีการส่งผล |
| 201 | CD4 | ✅ |
| 202 | Viral Load | ✅ |
| **203** | **Drug Resistance** | ❌ ไม่มี (สไลด์ไม่ได้ให้รูปแบบผลไว้) |
| 204 | Blood Chemistry | ✅ |

Blood Chemistry มี Lab item 7 ตัว: `"WBC"`, `"Hb"`, `"Cr"`, `"Chol"`, `"FBS"`, `"TG"`, `"SGPT (ALT)"`

---

## 3. Workflow (หน้า 6)

```
หน่วยส่ง (ผ่านหน้าเว็บ NAPPLUS)          หน่วยตรวจ (ผ่าน API)
───────────────────────────            ─────────────────────────
บันทึก "การส่งตรวจทางห้องปฏิบัติการ"  ──►  ดึงข้อมูลการส่งตรวจ  get_lab_request
                                              (ตามวันที่ส่งตรวจ)
                                                    │
                                                    ▼
                                           บันทึกผลการตรวจ  set_lab_result
                                                    │
                                                    ▼
ดูข้อมูลผลการตรวจทางหน้าจอ  ◄──────────  ตรวจสอบผลที่บันทึก  get_lab_result
```

**สำคัญ:** API ออกแบบมาให้ **หน่วยตรวจ (ห้องแล็บ)** ใช้ ส่วนหน่วยส่งตรวจดูผลผ่านหน้าเว็บ
การที่โปรแกรม Kumhos ใช้ `get_lab_result` ดึงผล CD4/VL จากแล็บภายนอกมาลง HIS จึงเป็นการใช้งานต่อยอดที่สไลด์ สปสช. ไม่ได้พูดถึง

---

## 4. การเข้าถึง API (หน้า 7–9)

| รายการ | ค่า |
|---|---|
| Base URL | `https://dmis.nhso.go.th/NAPPLUSLABAPI/api/` |
| Username | `LABXXXXX` (XXXXX = รหัสโรงพยาบาล) |
| Password | **Token** ที่ออกจาก NAPPLUS |
| Services | `get_lab_request`, `set_lab_result`, `get_lab_result` |
| Method | `POST`, `Content-Type: application/json` ทุกตัว |

**ขอ Token:**
1. เข้าเว็บ NAP Plus (`http://dmis.nhso.go.th/NAPPLUS`) ด้วย User Lab
2. หน้าหลัก → "การจัดการข้อมูลระบบ" → "User และ Key สำหรับการเข้าใช้งานผ่านทาง API"
3. กด **Gen Key** → Token มีอายุ **1 ปี**
4. ต้องการเปลี่ยนก่อนหมดอายุ กด **Re Gen Key**

ผลต่อโปรแกรม: ต้องมีช่องเก็บวันหมดอายุ Token และแจ้งเตือนก่อนหมด (config เดิมมี `nap_key_expires` อยู่แล้ว)

---

## 5. get_lab_request (หน้า 10–12)

### Request
```json
{
  "HEADER": {
    "HCODE_REQUEST": "XXXXX",      // รหัสโรงพยาบาล (ผู้ส่งตรวจ)
    "HCODE_LAB": "YYYYY",          // รหัสสถานที่ตรวจ
    "LAB_TYPE": "202",             // ประเภท lab
    "PATIENT_ID": "",              // ไม่ต้องใส่ ถ้าต้องการแบบ batch
    "LAB_REQUEST_ID": "",          // เลข lab request
    "REQUEST_DATE_FROM": "25670101", // YYYYMMDD พ.ศ.
    "REQUEST_DATE_TO": "25670131",
    "LAB_STATUS": "0"              // 0 = รอตรวจ (เฉพาะที่ยังไม่ลงผล)
  }
}
```

### Response (ตัวอย่างจากหน้า 12)
```json
{
  "HEADER": { ...ค่าที่ส่งไป... },
  "RESULT": "1",
  "RESULT_MESSAGE": "Success",
  "LAB_REQUEST": [
    {
      "LAB_TYPE": "CD4",                         // ⚠️ ตอบเป็นชื่อ ไม่ใช่รหัส 201
      "HCODE_REQUEST": "xxxxx",
      "PATIENT_ID": "D4-2006-021141",            // รูปแบบ NAP ID
      "LAB_REQUEST_ID": "CD4-10713-6508-14106506",
      "REQUEST_DATE": "25650805",
      "PATIENT_RIGHT": "สิทธิหลักประกันสุขภาพแห่งชาติ (ยกเว้น...)",
      "HCODE_LAB": "xxxxx",
      "HCODE_LAB_OTHER": "...",
      "REQUEST_APPROVED_STATUS": "2",
      "LAB_STATUS": "1",
      "BC_LAB_ITEM": null
    }
  ]
}
```

ข้อสังเกต:
- `LAB_TYPE` ใน response เป็น **ชื่อ** (`"CD4"`, `"Viral Load "`) ไม่ใช่รหัส ต้อง map กลับเอง และบางค่ามีช่องว่างท้าย ต้อง `trim()`
- `LAB_REQUEST_ID` มีรูปแบบ `{ชนิด}-{รหัส}-{ปีเดือน}-{เลข}`
- มีฟิลด์ที่โปรแกรมเดิมไม่ได้ใช้: `PATIENT_RIGHT`, `REQUEST_APPROVED_STATUS`, `BC_LAB_ITEM` (BC_LAB_ITEM น่าจะบอกว่าขอ BC รายการไหนบ้าง ควรถาม สปสช.)

---

## 6. set_lab_result (หน้า 13–15)

### Request
```json
{
  "HEADER": {
    "HCODE_LAB": "YYYYY",              // รหัสสถานที่ตรวจ
    "RESULT_DATE_FROM": "25670101",    // YYYYMMDD
    "RESULT_DATE_TO": "25670131"
  },
  "LAB_RESULT": [
    {
      "LAB_TYPE": "202",
      "LAB_REQUEST_ID": "",
      "RESULT_DATE": "25670101",       // วันที่ตรวจ YYYYMMDD
      "HCODE_REQUEST": "XXXXX",        // รหัสโรงพยาบาล
      "HCODE_LAB_OTHER": "",           // รหัสโรงพยาบาลอื่นๆ
      "IS_DETECTED": "1",              // 1 = ตรวจได้, 2 = ตรวจไม่ได้, 3 = Unamplifiable
      "TEST_RESULT": { },              // JSON object ตามตารางด้านล่าง
      "REMARK_NODETECTED": ""          // สาเหตุที่ตรวจไม่ได้
    }
  ]
}
```

### TEST_RESULT ตามประเภท (หน้า 15)

| LAB_TYPE | Key | ตัวอย่าง | ความหมาย |
|---|---|---|---|
| ANTIHIV (101) | Result1 | Positive / Negative / Inconclusive | Final Result |
| PCR (102) | Result1 | Positive / Negative / Inconclusive | Final Result |
| CD4 (201) | Result1 | 20.0 | % CD4 |
| | Result2 | 350 | CD4 value |
| Viral Load (202) | Result1 | `<`, `=`, `>` | Comparison Symbol |
| | Result2 | 121 | Viral Load Value |
| | Result3 | copies/ml | Unit of Measurement |
| Blood Chemistry (204) | WBC | 4500 | White Blood Cell Count |
| | Hb | 12.5 | Hemoglobin |
| | Cr | 7.5 | Creatinine |
| | Chol | 250 | Cholesterol |
| | FBS | 125 | Fasting Blood Sugar |
| | TG | 150 | Triglycerides |
| | SGPT | 35 | Serum Glutamic-Pyruvic Transaminase |

---

## 7. get_lab_result (หน้า 16–18)

### Request
```json
{
  "HEADER": {
    "HCODE_REQUEST": "XXXXX",
    "HCODE_LAB": "YYYYY",
    "LAB_TYPE": "202",
    "PATIENT_ID": "",                // ไม่ต้องใส่ ถ้าต้องการแบบ batch
    "LAB_REQUEST_ID": "",
    "RESULT_DATE_FROM": "25670101",
    "RESULT_DATE_TO": "25670131",
    "LAB_STATUS": "1"                // 1 = ตรวจแล้ว (ลงผลแล้ว), 2 = ไม่ตรวจ/ยกเลิก
  }
}
```

### Response (ตัวอย่างจากหน้า 18)
```json
{
  "HEADER": { "HCODE_LAB": "...", "LAB_TYPE": "VL", ... "LAB_STATUS": "1" },
  "RESULT": "1",
  "RESULT_MESSAGE": "Success",
  "LAB_RESULT": [
    {
      "LAB_TYPE": "Viral Load ",
      "LAB_REQUEST_ID": "VL-10713-6501-13267829",
      "RESULT_DATE": "25650114",
      "HCODE_LAB": "...",
      "HCODE_LAB_OTHER": "...",
      "IS_DETECTED": "ตรวจได้",         // ⚠️ ตอบเป็นข้อความไทย ไม่ใช่ "1"
      "TEST_RESULT": {
        "result3": "copies/ml",
        "result2": "15313",
        "result1": "="
      },
      "REMARK_NODETECTED": "",
      "LAB_ITEM": "VL"
    }
  ]
}
```

---

## 8. Dashboard ของ สปสช. (หน้า 19–25)

- ทุกการเรียก API ถูก สปสช. บันทึกไว้ และแสดงผลที่ **NAP Web Report** → หน้าจอ "ข้อมูลบริการดูแลรักษา"
  `http://napdl.nhso.go.th/NAPWebReport/`
- เมนู "การเรียกใช้ข้อมูลผ่าน LAB API" มี 5 รายงาน:

| รายงาน | แสดงอะไร |
|---|---|
| API Action | จำนวนแยกตาม Action Name |
| ผลการส่งข้อมูล | SUCCESS / ERROR |
| GET_LAB_REQUEST | พบข้อมูล / ไม่พบข้อมูล / ERROR |
| SET_LAB_RESULT | บันทึกสำเร็จ / บันทึกไม่สำเร็จ / ERROR (แยกตาม ANTIHIV, BC, CD4, VL) |
| GET_LAB_RESULT | พบข้อมูล / ไม่พบข้อมูล / ERROR |

- กรองได้ตาม เขต → จังหวัด → หน่วยบริการ, ปีงบ, ไตรมาส, เดือน และดูแบบตาราง/กราฟ
- ภาพตัวอย่างในหน้า 21 มีบางจังหวัดที่แท่ง **ERROR สูงมาก** (~60,000 ครั้ง) แปลว่าหลายหน่วยเรียก API ผิดรูปแบบอยู่จริง

ผลต่อโปรแกรม: สปสช. เห็นทุก request ที่ผิด ควร validate ข้อมูลก่อนส่ง ไม่ส่งซ้ำรัวๆ และไม่ควรมีการเรียก `get_*` วนถี่โดยไม่จำเป็น

---

## 9. ช่องทางติดต่อ (หน้า 26–27)

- LINE OA / Open chat สำหรับผู้ปฏิบัติงาน สื่อสารการพัฒนาระบบ (มี QR ในสไลด์)
- หน้าสุดท้ายอ้างถึง **API Manual** (ยังไม่มีไฟล์นี้)

---

## 10. สิ่งที่ได้จากสไลด์ชุดนี้ เทียบกับโปรแกรม Kumhos

### ตอบคำถามที่ค้างจากชุดแรก

| คำถามเดิม | คำตอบจากสไลด์ สปสช. |
|---|---|
| `IS_DETECTED` เป็น `"1"` เสมอไหม | **ไม่** มี 1 = ตรวจได้, 2 = ตรวจไม่ได้, 3 = Unamplifiable และต้องใส่เหตุผลใน `REMARK_NODETECTED` เมื่อไม่ใช่ 1 |
| มีคู่มือ API ไหม | มี ชื่อ "API Manual" สไลด์อ้างถึงแต่ไม่ได้แนบ |
| Not detected ส่งเป็น `= 0` ถูกไหม | ยังไม่ชัด สไลด์ไม่พูดถึง Not detected ของ VL โดยตรง อาจควรใช้ `IS_DETECTED` หรือ `<` + ค่าต่ำสุดที่วัดได้ ต้องถาม สปสช. |

### จุดที่โปรแกรมเดิมไม่ตรงกับสเปก

| เรื่อง | สเปก สปสช. | โค้ด Ver 8.15 |
|---|---|---|
| `IS_DETECTED` | 1 / 2 / 3 + `REMARK_NODETECTED` | ส่ง `"1"` ตายตัว ไม่มีทางส่ง "ตรวจไม่ได้" |
| `HCODE_REQUEST` ใน `LAB_RESULT` | มีในสเปก | ไม่ได้ส่ง |
| Header ของ `set_lab_result` | `HCODE_LAB`, `RESULT_DATE_FROM/TO` | ส่ง `LAB_TYPE`, `LAB_REQUEST_ID`, `LAB_STATUS` เพิ่ม (น่าจะไม่เป็นไร แต่ไม่ตรงสเปก) |
| ตัวพิมพ์ของ key | ตารางเขียน `Result1`, ตัวอย่าง response เขียน `result1` | ใช้ `result1` (ตรงกับ response) |
| key ของ ALT | หน้า 5 = `"SGPT (ALT)"`, ตาราง หน้า 15 = `SGPT` | ใช้ `"SGPT (ALT)"` ต้องยืนยันกับ API Manual |
| PCR (102) | ส่งผลได้ | ไม่มีการส่ง |
| Drug Resistance (203) | มีในรายการ | ไม่มี |
| `LAB_STATUS` ตอนดึงคำขอ | `0` = รอตรวจ | ส่ง `""` (ดึงทั้งหมด) |

### สิ่งที่ควรออกแบบในของใหม่

1. **`enum LabType`** ครบ 6 ค่า (101, 102, 201, 202, 203, 204) พร้อม method map ชื่อที่ API ตอบกลับ (`"CD4"`, `"Viral Load "`, `"VL"`) กลับเป็นรหัส
2. **`enum DetectStatus`** 1/2/3 และบังคับใส่ `REMARK_NODETECTED` เมื่อไม่ใช่ 1 ฝั่ง response ต้อง parse ข้อความไทย (`"ตรวจได้"`) ด้วย
3. **`enum LabStatus`** แยกความหมายตาม endpoint: request (`0` รอตรวจ) กับ result (`1` ตรวจแล้ว, `2` ไม่ตรวจ/ยกเลิก)
4. **Token หมดอายุ 1 ปี:** เก็บวันหมดอายุ แจ้งเตือนล่วงหน้า 30 วัน
5. **ลด ERROR ฝั่ง สปสช.:** validate payload ก่อนส่งทุกครั้ง, จำกัดการกดส่งซ้ำ
6. **HCODE 3 ตัว** ให้ชัด: `HCODE_REQUEST` (รพ. ที่ขอตรวจ), `HCODE_LAB` (รพ. ที่ตรวจ), `HCODE_LAB_OTHER` (แล็บอื่นที่ตรวจจริง)

### คำถามที่ยังต้องถาม สปสช. (ผ่าน LINE OA)

1. ขอไฟล์ **API Manual** ฉบับเต็ม
2. Key ของ ALT คือ `"SGPT"` หรือ `"SGPT (ALT)"` และตัวพิมพ์ `Result1` หรือ `result1`
3. VL ที่ Not detected ควรส่งแบบไหน (`= 0`, `< ค่าต่ำสุด` หรือ `IS_DETECTED` อื่น)
4. รูปแบบ `TEST_RESULT` ของ Drug Resistance (203)
5. `BC_LAB_ITEM` และ `REQUEST_APPROVED_STATUS` ใน response ของคำขอหมายถึงอะไร
6. หน่วยส่งตรวจใช้ `get_lab_result` ดึงผลจากแล็บภายนอกมาลง HIS ได้ตามนโยบายไหม (สไลด์ออกแบบ API ให้หน่วยตรวจใช้)
