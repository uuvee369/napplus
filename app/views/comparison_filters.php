<div id="comparisonSummary" class="form-selectgroup form-selectgroup-pills mb-3" role="radiogroup" aria-label="กรองตามสถานะการลงผล">
  <?php foreach (['all' => 'ทั้งหมด', 'matched' => 'ลงแล้ว ตรงกัน', 'pending' => 'ยังไม่ลงผล', 'partial' => 'ลงผลบางส่วน', 'different' => 'ผลต่างกัน', 'review' => 'ยังยืนยันไม่ได้'] as $key => $text): ?>
    <label class="form-selectgroup-item">
      <input type="radio" name="tableFilter" class="form-selectgroup-input" aria-label="<?= $text ?>" data-status="<?= $key ?>"<?= $key === 'all' ? ' checked' : '' ?>>
      <span class="form-selectgroup-label"><?= $text ?><span class="badge bg-secondary-lt ms-2">0</span></span>
    </label>
  <?php endforeach; ?>
</div>
