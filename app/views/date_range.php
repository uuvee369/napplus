<div class="col-12 col-sm-6 col-xl col-xxl-2">
  <label for="rangePreset" class="form-label">ช่วงเวลา</label>
  <?php // เลือกวันที่เองในช่องวันที่ได้เลย ช่องนี้จะว่าง (app.js) ?>
  <select id="rangePreset" class="form-select">
    <option value="today">วันนี้</option>
    <option value="week">7 วันล่าสุด</option>
    <option value="last30">30 วันล่าสุด</option>
    <option value="thisMonth">เดือนนี้</option>
    <option value="previousMonth">เดือนก่อน</option>
    <option value="fiscal">ปีงบประมาณปัจจุบัน</option>
  </select>
</div>
<?php // ช่องที่เห็นเปิด Datepicker ของ Tabler และแสดง พ.ศ. ส่วนค่า ISO ค.ศ. อยู่ในช่องซ่อน #start_date / #end_date ?>
<?php foreach (['start_date' => 'ตั้งแต่วันที่', 'end_date' => 'ถึงวันที่'] as $_id => $_label): ?>
<div class="col-12 col-sm-6 col-xl col-xxl-2">
  <label for="<?= $_id ?>_text" class="form-label"><?= $_label ?></label>
  <div class="input-icon">
    <input id="<?= $_id ?>_text" type="text" class="form-control" autocomplete="off" data-bs-toggle="datepicker" data-bs-bound-input="#<?= $_id ?>" data-bs-locale="th-TH-u-ca-buddhist" data-bs-first-weekday="0" data-bs-date-format='{"day":"numeric","month":"short","year":"numeric"}'>
    <span class="input-icon-addon"><i class="ti ti-calendar" aria-hidden="true"></i></span>
  </div>
  <input id="<?= $_id ?>" name="<?= $_id ?>" type="hidden">
</div>
<?php endforeach; ?>
