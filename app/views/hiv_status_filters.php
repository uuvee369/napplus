<?php // $sendPage = หน้าส่งผล: กรองตามสถานะการส่ง และ "ต้องแก้ผล" (ผลใน HOSxP ที่ส่งไม่ได้) หน้าดูผล: กรองตามผลตรวจ (ผลใน NAPPLUS ส่งแล้วทั้งหมด) และวันที่ผิดปกติ (DATE_FLAG) ?>
<div class="form-selectgroup form-selectgroup-pills" role="radiogroup" aria-label="กรองรายการ">
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="all" checked><span class="form-selectgroup-label">ทั้งหมด <span class="badge bg-secondary-lt ms-2" id="kpiTotal">0</span></span></label>
<?php if (empty($sendPage)): ?>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="negative"><span class="form-selectgroup-label">ปกติ / ผลลบ <span class="badge bg-secondary-lt ms-2" id="kpiNegative">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="positive"><span class="form-selectgroup-label">ผิดปกติ / ผลบวก <span class="badge bg-secondary-lt ms-2" id="kpiPositive">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="inconclusive"><span class="form-selectgroup-label">สรุปผลไม่ได้ / ต้องตรวจซ้ำ <span class="badge bg-secondary-lt ms-2" id="kpiInconclusive">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="date"><span class="form-selectgroup-label">วันที่ส่งตรวจไม่ตรงกับวันที่ตรวจ <span class="badge bg-orange-lt ms-2" id="kpiDateIssue">0</span></span></label>
<?php else: ?>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="sent"><span class="form-selectgroup-label">ส่งแล้ว <span class="badge bg-secondary-lt ms-2" id="kpiSent">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="pending"><span class="form-selectgroup-label">ยังไม่ได้ส่ง <span class="badge bg-secondary-lt ms-2" id="kpiPending">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="positivePending"><span class="form-selectgroup-label">Positive รอส่ง <span class="badge bg-danger-lt ms-2" id="kpiPositivePending">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="fix"><span class="form-selectgroup-label">ต้องแก้ผล <span class="badge bg-orange-lt ms-2" id="kpiFix">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="cancelled"><span class="form-selectgroup-label">ยกเลิก <span class="badge bg-secondary-lt ms-2" id="kpiCancelled">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="approved"><span class="form-selectgroup-label">อนุมัติ <span class="badge bg-secondary-lt ms-2" id="kpiApproved">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter="rejected"><span class="form-selectgroup-label">ไม่อนุมัติ <span class="badge bg-secondary-lt ms-2" id="kpiRejected">0</span></span></label>
<?php endif; ?>
</div>
