<div class="card mb-3">
  <div class="card-header"><h2 class="card-title">สรุปผลเคมีเลือด</h2></div>
  <div class="table-responsive">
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
