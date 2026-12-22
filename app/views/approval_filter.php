<?php // กรองตามสถานะการอนุมัติของ สปสช. ใช้ร่วมกับปุ่มกรองสถานะการส่ง (approvalMatches / updateApprovalCounts ใน app.js) ?>
<div class="d-flex flex-wrap align-items-center gap-2 mt-2">
  <span class="text-secondary" id="approvalFilterLabel">สถานะการอนุมัติ</span>
  <div class="form-selectgroup form-selectgroup-pills" role="radiogroup" aria-labelledby="approvalFilterLabel">
    <label class="form-selectgroup-item"><input type="radio" name="approvalFilter" class="form-selectgroup-input" value="" checked><span class="form-selectgroup-label">ทั้งหมด</span></label>
<?php foreach (['approved' => 'อนุมัติ', 'waiting' => 'รอการอนุมัติ', 'rejected' => 'ไม่อนุมัติ'] as $_state => $_label): ?>
    <label class="form-selectgroup-item"><input type="radio" name="approvalFilter" class="form-selectgroup-input" value="<?= $_state ?>"><span class="form-selectgroup-label"><?= $_label ?> <span class="badge bg-secondary-lt ms-2" data-approval-count="<?= $_state ?>">0</span></span></label>
<?php endforeach; ?>
  </div>
</div>
