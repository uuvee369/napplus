<?php // พับไว้ก่อน ตารางหลักจะได้อยู่ในจอแรก ตัวเลขในตารางนี้กดกรองตารางหลักได้ ?>
<div class="card mb-3">
  <div class="accordion accordion-flush">
  <div class="accordion-item">
  <h2 class="accordion-header">
    <button type="button" class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#bcSummary" aria-expanded="false" aria-controls="bcSummary"><span class="card-title mb-0">สรุปผลเคมีเลือด</span><span class="accordion-button-toggle"><i class="ti ti-chevron-down" aria-hidden="true"></i></span></button>
  </h2>
  <div id="bcSummary" class="accordion-collapse collapse table-responsive">
    <table aria-label="สรุปผลเคมีเลือด" class="table card-table table-vcenter">
      <thead><tr><th scope="col">รายการตรวจ</th><th scope="col">ปกติ</th><th scope="col">ผิดปกติ</th><th scope="col">ไม่มีค่า</th></tr></thead>
      <tbody>
        <?php foreach (['wbc' => 'WBC', 'hb' => 'Hb', 'cr' => 'Cr', 'chol' => 'Cholesterol', 'fbs' => 'FBS', 'tg' => 'TG', 'sgtp' => 'SGPT (ALT)'] as $lab => $label): ?>
          <tr>
            <th scope="row"><?= $label ?></th>
            <?php foreach (['normal' => 'ปกติ', 'abnormal' => 'ผิดปกติ', 'none' => 'ไม่มีค่า'] as $status => $statusLabel): ?>
              <td><div class="form-selectgroup"><label class="form-selectgroup-item"><input type="radio" name="tableFilter" class="form-selectgroup-input" data-lab="<?= $lab ?>" data-status="<?= $status ?>" aria-label="กรอง <?= $label ?> <?= $statusLabel ?>"><span class="form-selectgroup-label" id="kpi_<?= $lab ?>_<?= $status ?>">0</span></label></div></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </div>
  </div>
</div>
