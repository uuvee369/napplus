# ไฟล์ส่วนหน้าของ NapLab

ทุกหน้าใช้ Tabler Core 1.7.5, Tabler Icons 3.52.0 และ Sarabun ผ่าน `app/views/head.php` ไฟล์พร้อมใช้บนเว็บเซิร์ฟเวอร์โดยไม่ต้องติดตั้ง Node.js

| ไฟล์ | หน้าที่ |
|---|---|
| `../tabler/` | CSS และ JavaScript จากแพ็กเกจ `@tabler/core@1.7.5` รวม Modal, Toast, Collapse, Dropdown, Tab, Datepicker และ CountUp (`tabler-vendors.min.css` = สไตล์ของไลบรารีเสริมเช่น Tom Select) |
| `../tabler-icons/` | ไอคอนจาก `@tabler/icons-webfont@3.52.0` |
| `../sarabun/` | ฟอนต์ไทยและละตินจาก `@fontsource/sarabun@5.3.0` |
| `apex-charts/` | ApexCharts 4.2.0 สำหรับหน้าสถิติ |
| `vanilla-calendar-pro/` | vanilla-calendar-pro 3.4.2 ปฏิทินของ Datepicker ใน Tabler (สไตล์อยู่ใน tabler.min.css แล้ว) |
| `tom-select/` | Tom Select 2.7.0 (รุ่น complete มีปลั๊กอิน `checkbox_options` สำหรับช่องรหัสแล็บ + ธีม bootstrap5) ช่อง select ทุกหน้า (`initSelects()` ใน app.js) ใช้คู่กับ `../tabler/tabler-vendors.min.css` |

หน้าตารางอ้างอิง [Card Table ของ Tabler](https://preview.tabler.io/tables.html) ช่องวันที่ใช้ Datepicker ของ Tabler แสดงวันที่ พ.ศ. ทั้งในช่องและหัวปฏิทิน และเก็บค่า ISO ในช่องซ่อน และเลือกปี พ.ศ. ผ่านตัวกรองช่วงเวลา
