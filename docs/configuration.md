# ตั้งค่า NapLab บนเซิร์ฟเวอร์

## ไฟล์ .env อยู่ที่ไหน

ที่เดียว: `.env` ที่รากโปรเจกต์ (โฟลเดอร์เดียวกับ `app/`, `includes/`, `public/` เช่น `/var/www/html/napplus/.env`) git ไม่เก็บไฟล์นี้ และเว็บต้องชี้มาที่ `public/` เท่านั้น ถ้าชี้รากโปรเจกต์ ใครก็เปิด `/.env` อ่านรหัสผ่านได้

ตัวแปรของระบบที่ชื่อเดียวกับคีย์ในไฟล์มีลำดับสูงกว่าค่าในไฟล์ ใน `.env` เขียนหนึ่งค่าต่อบรรทัด ค่าที่มีช่องว่างหรือ `#` ให้ครอบด้วยเครื่องหมายคำพูด ระบบรักษา `$` ตามตัวอักษร

| คีย์ | ใช้ทำอะไร |
|---|---|
| `NAPLAB_DB_HOST` `NAPLAB_DB_PORT` `NAPLAB_DB_NAME` `NAPLAB_DB_USER` `NAPLAB_DB_PASSWORD` | MySQL ของ NapLab (จำเป็น แก้ในแอปไม่ได้ เพราะถ้าผิดจะเข้าแอปมาแก้กลับไม่ได้) |
| `HIS_DB_HOST` `HIS_DB_PORT` `HIS_DB_NAME` `HIS_DB_USER` `HIS_DB_PASSWORD` | การเชื่อมต่อ HOSxP (บัญชี SELECT เท่านั้น) แก้ได้ที่ .env ที่เดียว |
| `SESSION_IDLE_MINUTES` `SESSION_MAX_MINUTES` | เวลาเซสชัน |
| `LOG_RETENTION_DAYS` | เก็บประวัติการใช้งานกี่วัน (ว่าง = 365, ต่ำสุด 90 สูงสุด 3650) ระบบลบที่เก่ากว่านี้เองเมื่อมีคนล็อกอินสำเร็จ หน้าเว็บไม่มีปุ่มลบประวัติ ถ้าต้องลบเองให้ผู้ดูแลเซิร์ฟเวอร์ลบที่ MySQL |
| `HIS_DB_SSL_CA` และ `NAPLAB_DB_SSL_CA` | พาธไฟล์ CA ของ PostgreSQL และ MySQL ตามลำดับ เว้นว่างเพื่อคงพฤติกรรมไดรเวอร์เดิม |
| `APP_ENV` | `production` (ค่าเริ่มต้น เมื่อไม่ตั้งหรือสะกดค่าอื่น) หน้าเว็บแสดงข้อความ error กว้าง ๆ, `development` แสดงข้อความดิบจากฐานแทนข้อความไทยไว้ดีบัก ห้ามใช้บนเครื่องจริง ตัวจัดการข้อผิดพลาดบันทึกประเภทข้อผิดพลาดแทนข้อความดิบ |
| `NAPPLUS_USER` `NAPPLUS_PASSWORD` `NAPPLUS_KEY_EXPIRES` | บัญชี NAPPLUS LAB API (`LABxxxxx`, Nap Key และวันหมดอายุ YYYY-MM-DD) แก้ได้ที่ .env ที่เดียว |
| `NAPPLUS_HCODE_LAB` | HCODE LAB 5 หลักที่ส่งไปกับผลแล็บ ไม่ใช้ HCODE แทน ว่าง = ส่งผลไม่ได้ |

## ติดตั้งใหม่

1. **สร้างไฟล์ .env:** คัดลอก `.env.example` เป็น `.env` ที่รากโปรเจกต์ กรอกค่า MySQL ของ NapLab, HOSxP (`HIS_DB_*`) และบัญชี NAPPLUS ให้ผู้ดูแลเขียนได้และบัญชีที่รัน PHP อ่านได้ (Linux: ไฟล์ `0640` กลุ่มของบริการ PHP, Windows: ACL เฉพาะผู้ดูแลและบัญชีบริการ)
2. **นำเข้าฐาน MySQL ของ NapLab เอง** (เช่นไฟล์ .sql ผ่าน HeidiSQL หรือ phpMyAdmin) ใช้ utf8mb4_unicode_ci และต้องมีตารางครบตาม `includes/database_schema.php` รวม `naplab_admins` ถ้าตาราง `app_settings` ว่าง ระบบใช้ค่าเริ่มต้นจนกว่าผู้ดูแลจะบันทึกในหน้าตั้งค่า
3. **สร้างบัญชีผู้ดูแลของ NapLab:** `php tools/create_admin.php` (ครั้งเดียว) รหัสผ่านสุ่มอยู่ในไฟล์ `initial-admin.txt` ข้าง .env ในฐานเก็บเฉพาะ bcrypt จดแล้วลบไฟล์ ลืมรหัสให้รันซ้ำพร้อม `--reset` ถ้า HOSxP มีผู้ใช้ชื่อ `admin` อยู่แล้ว ให้ตั้งชื่ออื่น เช่น `php tools/create_admin.php naplab` เพราะชื่อที่ซ้ำกันจะตรวจรหัสกับ NapLab เท่านั้น ผู้ใช้ HOSxP ชื่อนั้นจะล็อกอินด้วยรหัส HOSxP ไม่ได้
4. **ตั้งเว็บเซิร์ฟเวอร์ให้เปิดเฉพาะ `public/`:** ดูหัวข้อ "ตั้ง Apache" หรือ "ตั้ง nginx" ด้านล่าง
5. เปิดหน้าเว็บหลังตรวจ `php tools/check_runtime.php --preflight` รายละเอียดการติดตั้งจำกัดไว้ที่ CLI หาก HOSxP ไม่พร้อม ผู้ดูแลท้องถิ่นยังเข้าสู่ระบบได้
6. **ล็อกอินด้วย `admin`** แล้วในหน้าตั้งค่า:
   - แท็บ "ข้อมูลสถานพยาบาล": ชื่อ รพ., HCODE และตราสัญลักษณ์
   - แท็บรหัสแล็บ HIV และ BC: ติดตั้งใหม่ทุกช่องว่าง (รหัสของแต่ละ รพ. ไม่เหมือนกัน) เลือกจากรายการแล็บใน HOSxP ให้ครบ ช่องที่ยังว่างจะค้นไม่พบรายการของแล็บนั้น
   - แท็บ "สิทธิ์ผู้ใช้": เลือกผู้ใช้ HOSxP และ Admin อย่างน้อยหนึ่งคน

บัญชี `admin` เป็น Admin เสมอ ไม่อยู่ในรายชื่อสิทธิ์ และเก็บไว้เป็นบัญชีฉุกเฉินเมื่อต่อ HOSxP ไม่ได้

## PHP

ใช้ PHP 8.6 ขึ้นไป (รุ่นเก่ากว่านี้เปิดหน้าเว็บไม่ได้ รวมถึงหน้า setup) ใน php.ini ต้องเปิด `extension=pdo_mysql`, `pdo_pgsql`, `curl`, `fileinfo`, `mbstring`, `openssl` รวมถึง `dom` และ `gd` ที่รองรับ WebP การทดสอบหน้าเว็บออฟไลน์ต้องเปิด `pdo_sqlite` ด้วย อัปเกรด PHP แล้วให้ตรวจ php.ini ใหม่ทุกครั้ง เพราะไฟล์ของรุ่นใหม่ไม่ได้รับค่าที่เคยเปิดไว้ในรุ่นเดิม

ค่าเซสชันใน php.ini ให้คงค่าเริ่มต้นของ 8.6: `session.use_strict_mode = 1`, `session.cookie_httponly = 1`, `session.cookie_samesite = "Lax"` และตั้ง `session.cookie_secure = 1` เมื่อเปิดเว็บผ่าน HTTPS

## ตั้ง Apache

เว็บต้องเปิดเฉพาะโฟลเดอร์ `public/` ถ้าชี้ Apache มาที่รากโปรเจกต์ ไฟล์ `.env` และโค้ดใน `includes/` จะเปิดผ่านเว็บได้ทันทีเมื่อ Apache ปิด `.htaccess` (`AllowOverride None` ซึ่งเป็นค่าเริ่มต้นของหลายเครื่อง)

**ใช้ที่อยู่ `http://เครื่อง/naplab/`:** สร้างไฟล์ conf ของ Apache (Laragon: `C:\laragon\etc\apache2\alias\naplab.conf`) แก้พาธให้ตรงเครื่อง แล้ว Reload Apache

```apache
Alias /naplab "C:/laragon/www/naplab/public"

<Directory "C:/laragon/www/naplab/public">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

**ใช้ทั้งโดเมน (เช่น `http://naplab.รพ.local/`):** ตั้ง VirtualHost ให้ `DocumentRoot` เป็นโฟลเดอร์ `public/` และใส่ `<Directory>` แบบเดียวกัน

ตรวจหลังตั้งค่า: เปิด `http://เครื่อง/naplab/.env` ต้องไม่เห็นเนื้อหาไฟล์ (ได้ 403 หรือ 404)

## ตั้ง nginx

nginx ไม่อ่าน `.htaccess` กฎที่ `public/.htaccess` ทำให้ใน Apache ต้องเขียนไว้ใน server block เอง แนะนำให้ใช้ทั้งโดเมนหรือ port แยก ไม่วางใต้โฟลเดอร์ย่อย (`/naplab/` ใน nginx ต้องใช้ `alias` คู่กับ PHP ซึ่งพลาดง่าย)

1. วางโค้ดที่ `/var/www/naplab` และ `.env` ที่ `/var/www/naplab/.env` (ไฟล์ `0640` เจ้าของ root กลุ่ม `www-data`)
2. ให้ `www-data` เขียน `public/uploads/` ได้ (ตราและรูปโปรไฟล์) ที่เหลืออ่านอย่างเดียว
3. สร้าง server block แก้ `server_name` และ socket ของ PHP-FPM ให้ตรงเครื่อง (ดูใน `/run/php/`) แล้วรัน `nginx -t` ก่อน reload

```nginx
server {
    listen 80;
    server_name naplab.example.local;
    root /var/www/naplab/public;
    index index.php;
    client_max_body_size 5m;

    # แทน public/.htaccess: ไฟล์ซ่อนและไฟล์ข้อมูล (.well-known ให้ certbot ใช้)
    location ^~ /.well-known/ { }
    location ~ /\. { deny all; }
    location ~* \.(ini|log|bak|sql|env|json|md|txt)$ { deny all; }
    location ~* -(backup|bak)\.php$ { deny all; }

    # ห้ามรัน PHP ในโฟลเดอร์อัปโหลด
    location ^~ /uploads/ {
        location ~ \.php$ { deny all; }
    }

    location / { try_files $uri $uri/ =404; }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.6-fpm.sock;
    }
}
```

ไม่ต้องตั้ง `autoindex` (ค่าเริ่มต้นปิด จึงไม่แสดงรายชื่อไฟล์) เปิด HTTPS ด้วยใบรับรองของ รพ. หรือ certbot แล้วตั้ง `session.cookie_secure = 1` ใน php.ini

ตรวจหลังตั้งค่า: `/.env`, `/uploads/` และ `/includes/config.php` ต้องได้ 403 หรือ 404 แล้วเปิด `setup.php` ให้ผ่านทุกข้อ

## ย้ายเครื่อง

คัดลอกไฟล์ .env ไปเครื่องใหม่ด้วย (มีค่า HOSxP และบัญชี NAPPLUS) สำรอง .env แยกจากไฟล์สำรองฐานเสมอ

## แก้การเชื่อมต่อ HOSxP และบัญชี NAPPLUS

แก้ `HIS_DB_*` หรือ `NAPPLUS_USER` / `NAPPLUS_PASSWORD` ใน .env แล้วเปิดหน้า `setup.php` เพื่อตรวจว่าต่อ HOSxP ได้ หน้าเว็บไม่มีช่องแก้ค่าเหล่านี้ และไม่แสดงรหัสผ่านหรือ Nap Key เมื่อ Gen Nap Key ใหม่ทุกปี ให้แก้ `NAPPLUS_PASSWORD` และ `NAPPLUS_KEY_EXPIRES` (วันหมดอายุ YYYY-MM-DD หัวเว็บเตือนก่อน 30 วัน) ใน .env

ค่าเหล่านี้อยู่ใน .env เป็นข้อความธรรมดา ป้องกันด้วยสิทธิ์ไฟล์ (หัวข้อติดตั้งใหม่ ข้อ 1) และบัญชี HOSxP ที่มีสิทธิ์ SELECT เท่านั้น

## ย้ายจาก config.ini

สำรองฐาน NapLab และไฟล์ตั้งค่าเดิมตามกระบวนการของโรงพยาบาล สร้างโฟลเดอร์ส่วนตัวสำหรับไฟล์ปลายทาง แล้วรัน `php tools/configure.php migrate` โดยมี `config.ini` และ `sys/_sk.php` เดิมอยู่ครบ CLI ถอดรหัสในหน่วยความจำ นำเข้าค่าของแอปก่อนเปิดใช้ไฟล์ .env และข้ามคีย์ที่มีในฐานอยู่แล้ว หากพบไฟล์ .env ที่ค่าขัดกันจะหยุดและระบุชื่อคีย์ ตรวจสิทธิ์อ่านไฟล์ที่สร้างให้บัญชีบริการ PHP โดยเฉพาะเมื่อ CLI กับ PHP ใช้คนละบัญชีบน Linux

ตรวจการเข้าสู่ระบบและ Settings หลังย้าย แล้วจัดเก็บ `config.ini` และกุญแจเดิมในที่สำรองที่จำกัดสิทธิ์ภายนอกโฟลเดอร์เว็บ หากต้องย้อนกลับ ให้ใช้รุ่นโค้ดเดิมพร้อมไฟล์เดิมทั้งคู่ ใน Git ให้เก็บเฉพาะ `.env.example`

## เวลาเซสชัน

`SESSION_IDLE_MINUTES` นับจากคำขอใช้งานล่าสุด และ `SESSION_MAX_MINUTES` นับจากตอนล็อกอิน เมื่อถึงกำหนดใดก่อน PHP ยุติเซสชัน ตัวตรวจเวลาที่เบราว์เซอร์เรียกไม่ต่ออายุเซสชัน หน้าเว็บเตือนก่อนหมด 1 นาที และต่ออายุเมื่อผู้ใช้กด "ใช้งานต่อ" เท่านั้น (ต่อเกิน `SESSION_MAX_MINUTES` ไม่ได้) หน้าเว็บและ API ใช้นโยบายเดียวกัน `.env.example` ตั้งไว้ 120 และ 480 นาที ถ้าเว้นว่างใช้ 5 และ 480 นาที ให้โรงพยาบาลปรับตามนโยบาย ขณะย้ายระบบจะรักษาระยะเวลาเดิมเป็นอายุสูงสุดและใช้เวลาว่างไม่เกิน 5 นาที ตั้งอายุเก็บ session ของ PHP ให้สอดคล้องกับนโยบายด้วย

### เว็บหลัง reverse proxy

เปิดให้เข้าผ่าน HTTPS เท่านั้น ให้ proxy แทนค่า `X-Forwarded-Proto` จากการเชื่อมต่อจริงทุกครั้งและปิดการเข้าถึง backend โดยตรง ห้ามเชื่อค่า header จากผู้ใช้ ทดสอบจากเครื่องปลายทางว่า cookie มี Secure, HttpOnly และ SameSite=Lax หน้าและ API ที่มีข้อมูลส่วนบุคคลต้องได้ Cache-Control แบบ private, no-store ตรวจการกดย้อนกลับหลังออกจากระบบบนเครื่องใช้ร่วมกัน รวมถึงการหมดเวลาจริงทั้งช่วงไม่มีการใช้งานและอายุสูงสุด

หลังอัปเกรดให้เข้าสู่ระบบใหม่ เซสชันเดิมไม่มีข้อมูลแหล่งบัญชีจึงใช้ต่อไม่ได้ การตรวจบัญชี HOSxP ต้องอ่านสถานะเจ้าหน้าที่ได้ หากฐานขัดข้องให้ผู้ดูแลใช้บัญชีท้องถิ่นของ NapLab

### ตรวจความพร้อมบนเครื่องติดตั้ง

ใช้ `php tools/check_runtime.php --preflight` ในเทอร์มินัลที่จำกัดสิทธิ์ ตรวจ PHP 8.6, pdo_mysql, curl, mbstring, dom, fileinfo, GD พร้อม WebP และ pdo_pgsql สำหรับ HOSxP ตรวจทั้งชื่อตารางและคอลัมน์จาก `includes/database_schema.php` ให้ครบรวมถึง `nap_hn_map` ก่อนเปิดใช้งาน การตรวจนี้อ่านฐานตามไฟล์ตั้งค่าและไม่เรียก NAPPLUS ใช้บัญชีติดตั้งแยกสำหรับสร้างหรือปรับตาราง หน้าเว็บไม่สร้างตารางเมื่อดึงคู่ NAP กับ HN

### TLS ของฐานข้อมูล

สำหรับการเชื่อมข้ามเครื่องให้ระบุพาธเต็มของไฟล์ CA ที่บัญชีบริการอ่านได้ อยู่นอก `public/` ใช้พาธไม่มีช่องว่างและชื่อโฮสต์ตามใบรับรอง PostgreSQL ใช้ [verify-full](https://www.postgresql.org/docs/current/libpq-ssl.html) ส่วน MySQL เปิดการตรวจใบรับรองและตรวจว่าเซสชันได้รหัสการเข้ารหัสจริง ตั้งให้ฐานบังคับใช้ TLS ด้วย ทดสอบในระบบแยกทั้งกรณีใบรับรองถูกต้อง ชื่อโฮสต์ไม่ตรง และ CA ไม่ถูกต้องก่อนเปลี่ยนค่าจริง ช่องว่างยังไม่บังคับตรวจใบรับรองจากแอป
