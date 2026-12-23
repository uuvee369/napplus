<div class="form-selectgroup form-selectgroup-pills" role="radiogroup" aria-label="กรองรายการ">
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter-type="all" checked><span class="form-selectgroup-label">ทั้งหมด <span class="badge bg-secondary-lt ms-2" id="kpiTotal">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter-type="sent"><span class="form-selectgroup-label">ส่งแล้ว <span class="badge bg-secondary-lt ms-2" id="kpiSent">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter-type="pending"><span class="form-selectgroup-label">ยังไม่ได้ส่ง <span class="badge bg-secondary-lt ms-2" id="kpiPending">0</span></span></label>
<?php if (empty($sendPage)): // หน้าดูผล ?>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter-type="date"><span class="form-selectgroup-label">วันที่ส่งตรวจไม่ตรงกับวันที่ตรวจ <span class="badge bg-orange-lt ms-2" id="kpiDateIssue">0</span></span></label>
<?php else: ?>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter-type="cancelled"><span class="form-selectgroup-label">ยกเลิก <span class="badge bg-secondary-lt ms-2" id="kpiCancelled">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter-type="approved"><span class="form-selectgroup-label">อนุมัติ <span class="badge bg-secondary-lt ms-2" id="kpiApproved">0</span></span></label>
  <label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-filter-type="rejected"><span class="form-selectgroup-label">ไม่อนุมัติ <span class="badge bg-secondary-lt ms-2" id="kpiRejected">0</span></span></label>
<?php endif; ?>
</div>
