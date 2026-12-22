// ส่งผล Anti-HIV: ใบ NAPPLUS + ผล HOSxP (api/hiv_requests.php) ส่งผ่าน api/send_result.php
document.addEventListener('DOMContentLoaded', function () {

    initDateRange('thisMonth');

    let currentHivData = [];
    let activeResultFilter = 'all';

    // ยังไม่ส่ง มีผล แต่ไม่ใช่คำที่ NAP รับ (รายการเดียวกับ LabValue::HIV_RESULTS ที่เซิร์ฟเวอร์ตรวจตอนส่ง)
    const allowedResults = (window.PAGE?.hivResults || []).map(v => v.toLowerCase());
    function needsFix(item) {
        const v = String(item.lab_order_result ?? '').trim();
        return item.LAB_STATUS !== 'ตรวจ' && !isCancelled(item.LAB_STATUS)
            && !['', '-', 'n/a'].includes(v.toLowerCase()) && !allowedResults.includes(v.toLowerCase());
    }
    // ส่งแล้ว แต่ผลใน HOSxP ต่างจากที่ NAPPLUS มี (แล็บแก้ผลหลังส่ง)
    function isEdited(item) {
        const v = String(item.lab_order_result ?? '').trim().toLowerCase();
        return item.LAB_STATUS === 'ตรวจ' && !!item.NAP_RESULT && allowedResults.includes(v) && v !== item.NAP_RESULT.toLowerCase();
    }
    function canSendAll(r) {
        return r.LAB_STATUS !== 'ตรวจ' && !isCancelled(r.LAB_STATUS) && !isNotApproved(r) && !needsFix(r) && r.lab_order_result;
    }

    function updateKpiSummary(data) {
        let total = Array.isArray(data) ? data.length : 0;
        let sent = 0, pending = 0, fix = 0;
        if (Array.isArray(data)) {
            data.forEach(item => {
                if (needsFix(item)) fix++;
                else if (item.LAB_STATUS === 'ตรวจ') sent++;
                else if (!isCancelled(item.LAB_STATUS)) pending++;
            });
        }
        document.getElementById('kpiTotal').textContent = Number(total).toLocaleString('th-TH');
        document.getElementById('kpiSent').textContent = Number(sent).toLocaleString('th-TH');
        document.getElementById('kpiPending').textContent = Number(pending).toLocaleString('th-TH');

        document.getElementById('kpiCancelled').textContent = (data || []).filter(item => isCancelled(item.LAB_STATUS)).length.toLocaleString('th-TH');
        document.getElementById('kpiApproved').textContent = (data || []).filter(isApproved).length.toLocaleString('th-TH');
        document.getElementById('kpiRejected').textContent = (data || []).filter(isNotApproved).length.toLocaleString('th-TH');
        document.getElementById('kpiFix').textContent = Number(fix).toLocaleString('th-TH');
        document.getElementById('fixAlertCount').textContent = Number(fix).toLocaleString('th-TH');
        document.getElementById('fixAlert').classList.toggle('d-none', fix === 0);

        // ปุ่มส่งทั้งหมดนับใบเดียวกับที่ส่งจริง (ไม่รวมใบไม่อนุมัติ)
        const sendable = (data || []).filter(canSendAll).length;
        document.getElementById('pendingCount').textContent = Number(sendable).toLocaleString('th-TH');
        if (sendable > 0) {
            document.getElementById('sendAllBar').classList.remove('d-none');
            document.getElementById('btnSendAll').disabled = false;
        } else {
            document.getElementById('btnSendAll').disabled = true;
        }
    }

    function renderOrderTable(data) {
        const tbody = document.querySelector('#orderTable tbody');
        if (!Array.isArray(data)) data = [];

        let filtered = data.filter(item => {
            if (activeResultFilter === 'all') return true;
            if (activeResultFilter === 'sent') return item.LAB_STATUS === 'ตรวจ';
            if (activeResultFilter === 'pending') return item.LAB_STATUS !== 'ตรวจ' && !isCancelled(item.LAB_STATUS) && !needsFix(item);
            if (activeResultFilter === 'cancelled') return isCancelled(item.LAB_STATUS);
            if (activeResultFilter === 'approved') return isApproved(item);
            if (activeResultFilter === 'rejected') return isNotApproved(item);
            return needsFix(item); // ต้องแก้ผล
        });

        let rows = '';
        filtered.forEach(function(item) {
            // คอลัมน์สถานะ (ท้ายสุด): ยังไม่ส่ง = ปุ่มส่ง, ส่งแล้ว = ป้ายส่งแล้ว
            let actionButton = '';
            const fix = needsFix(item);
            if (isCancelled(item.LAB_STATUS)) {
                actionButton = statusBadge('cancelled');
            } else if (fix) {
                actionButton = '<span class="text-orange">แก้ผลใน HOSxP ก่อนส่ง</span>';
            } else if (item.LAB_STATUS !== 'ตรวจ' && !item.lab_order_result) {
                // ไม่มีผลใน HOSxP วันเดียวกับใบ (เช่น สั่งแล็บคนละวัน) แสดงไว้ให้เห็น แต่ไม่มีปุ่มส่ง
                actionButton = '<span class="text-secondary">ไม่พบผลใน HOSxP</span>';
            } else if (item.LAB_STATUS !== 'ตรวจ') {
                actionButton = actionBtn('send', {
                    'request-id': item.LAB_REQUEST_ID,
                    'lab-type': item.LAB_TYPE,
                    'request-date': item.REQUEST_DATE,
                    'lab-order-result': item.lab_order_result,
                    'not-approved': isNotApproved(item) ? '1' : '',
                    'approved-remark': item.REQUEST_APPROVED_REMARK || ''
                });
            } else if (isEdited(item)) {
                actionButton = actionBtn('edit', {
                    'request-id': item.LAB_REQUEST_ID,
                    'lab-type': item.LAB_TYPE,
                    'request-date': item.EDIT_DATE,
                    'old-date': item.NAP_RESULT_DATE,
                    'lab-order-result': item.lab_order_result,
                    'old-result': item.NAP_RESULT
                });
            } else {
                actionButton = actionBtn('done', {});
            }

            rows += `<tr>
                <td>${hnHtml(item.hn)}</td>
                <td>${patientIdHtml(item.PATIENT_ID)}</td>
                <td>${escapeHtml(item.LAB_REQUEST_ID)}</td>
                <td>${escapeHtml(formatThaiDate(item.REQUEST_DATE))}</td>
                <td>${fix
                    ? `<span class="badge bg-orange-lt" title="ส่งได้เฉพาะ ${escapeHtml((window.PAGE?.hivResults || []).join(', '))} (ตามคู่มือ สปสช.) ให้แล็บแก้ผลใน HOSxP"><i class="ti ti-alert-triangle" aria-hidden="true"></i>ต้องแก้ผล: ${escapeHtml(item.lab_order_result)}</span>`
                    : renderHivResultBadge(item.lab_order_result_text || item.lab_order_result)}</td>
                <td>${actionButton}</td>
                <td>${approvalBadge(item) || (isApproved(item) ? 'อนุมัติ' : '-')}</td>
                <td>${escapeHtml(item.PATIENT_RIGHT || '-')}</td>
            </tr>`;
        });

        tbody.innerHTML = rows || tableMessage(tbody);
        paginateRows(tbody);
    }

    for (const input of document.querySelectorAll('input[name="tableFilter"]')) {
        input.addEventListener('change', function () {
            activeResultFilter = this.dataset.filter;
            renderOrderTable(currentHivData);
        });
    }

    document.getElementById('searchBtn').addEventListener('click', function () {
        let startDate = document.getElementById('start_date').value;
        let endDate = document.getElementById('end_date').value;

        if(startDate && endDate) {
            showSearchProgress('กำลังค้นหาคำสั่งตรวจ HIV...');

            postJson('api/hiv_requests.php', { start_date: startDate, end_date: endDate }).then(function (data) {
                    if (data && Array.isArray(data)) {
                        currentHivData = data;
                        activeResultFilter = 'all';
                        document.querySelector('input[data-filter="all"]').checked = true;

                        updateKpiSummary(currentHivData);
                        renderOrderTable(currentHivData);

                        hideSearchProgress();
                    } else {
                        console.error('LAB_REQUEST data is not an array:', data);
                        currentHivData = [];
                        updateKpiSummary([]);
                        renderOrderTable([]);
                        // uiAlert เปลี่ยนเนื้อหาหน้าต่าง "กำลังค้นหา" ที่เปิดอยู่เป็นข้อความแจ้ง
                        // API ตอบ { error } เมื่อยังไม่ได้ตั้งรหัสแล็บหรือ NAPPLUS ผิดพลาด
                        uiAlert(data?.error ? 'ค้นหาไม่สำเร็จ' : 'ไม่พบข้อมูล', escapeHtml(data?.error || 'ไม่พบคำสั่ง Lab ในช่วงวันที่ที่เลือก'), 'warning');
                    }
                }).catch(function (err) {
                    console.error('Error fetching data:', err);
                    uiAlert('เกิดข้อผิดพลาด', escapeHtml(err.data?.error || 'ไม่สามารถดึงข้อมูลได้ โปรดลองอีกครั้ง'), 'error');
                });
        } else {
            uiAlert('กรุณาเลือกวันที่', 'โปรดระบุทั้งวันที่เริ่มต้นและวันที่สิ้นสุด', 'warning');
        }
    });

    renderOrderTable([]);

    // ส่งทั้งหมด (HIV)
    document.getElementById('btnSendAll').addEventListener('click', async function () {
        const pendingRows = currentHivData.filter(canSendAll);
        const total = pendingRows.length;
        if (!total) {
            uiAlert('ไม่มีรายการ', 'ไม่พบรายการที่รอส่ง', 'info');
            return;
        }

        const isConfirmed = await uiConfirm('ยืนยันส่งทั้งหมดเข้า NAPPLUS',
            `ต้องการส่งผลตรวจ HIV ทั้งหมด <b>${total}</b> รายการใช่หรือไม่?<br><small class="text-secondary">ระบบจะส่งข้อมูลไปยัง NAP Plus API ทีละรายการโดยอัตโนมัติ</small>`,
            { confirmText: 'ส่งทั้งหมดเข้า NAPPLUS', cancelText: 'ยกเลิก' });
        if (!isConfirmed) return;

        const progressHtml = `
          <div class="py-1">
            <div id="pgEmojiHiv" class="display-6 mb-2 lh-1"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>
            <div id="pgStatusHiv" class="fw-semibold text-body-emphasis mb-3">กำลังเตรียม...</div>
            <div class="progress mb-2">
              <div id="pgBarHiv" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width:0%"></div>
            </div>
            <div id="pgPctHiv" class="fs-3 fw-bold text-primary mb-1">0%</div>
            <div id="pgDetailHiv" class="small text-secondary">รายการที่ 0 / ${total}</div>
          </div>`;

        // หน้าต่างแสดงความคืบหน้า เปิดค้างไว้จนส่งครบ (ปิดเองไม่ได้)
        uiLoading('กำลังส่งผลตรวจ HIV', progressHtml);

        function setProgressHiv(current, statusText, detailText) {
            const pct = total ? Math.round((current / total) * 100) : 0;
            const body = uiDialogBody();
            const bar = body.querySelector('#pgBarHiv');
            const pctEl = body.querySelector('#pgPctHiv');
            const stEl  = body.querySelector('#pgStatusHiv');
            const dtEl  = body.querySelector('#pgDetailHiv');
            if (bar)   bar.style.width = pct + '%';
            if (pctEl) pctEl.textContent = pct + '%';
            if (stEl && statusText) stEl.textContent = statusText;
            if (dtEl && detailText) dtEl.textContent = detailText;
        }

        let done = 0, skipped = 0, errors = 0;
        const failList = [];

        for (let i = 0; i < pendingRows.length; i++) {
            const rowData = pendingRows[i];
            const labReqId = rowData.LAB_REQUEST_ID;
            const hn = rowData.hn || rowData.HN || '-';

            setProgressHiv(i, `กำลังส่ง HN: ${hn}`, `รายการที่ ${i+1} / ${total}`);

            if (!rowData.lab_order_result || rowData.lab_order_result === 'N/A' || rowData.lab_order_result === '-') {
                skipped++;
                failList.push(`เลขที่ใบส่งตรวจ ${labReqId} (HN ${hn}): ไม่มีผลตรวจ`);
                continue;
            }

            try {
                const res = await postJson('api/send_result.php', {
                    LAB_TYPE: rowData.LAB_TYPE,
                    LAB_REQUEST_ID: labReqId,
                    REQUEST_DATE: rowData.REQUEST_DATE,
                    lab_order_result: rowData.lab_order_result
                });

                if (res && res.RESULT === '1') {
                    rowData.LAB_STATUS = 'ตรวจ';
                    setRowButton(labReqId, 'done');
                    done++;
                } else {
                    errors++;
                    const errMsg = res ? (res.RESULT_MESSAGE || 'ส่งไม่สำเร็จ') : 'ไม่ได้รับผลลัพธ์';
                    failList.push(`เลขที่ใบส่งตรวจ ${labReqId} (HN ${hn}): ${errMsg}`);
                    setRowButton(labReqId, 'error');
                }
            } catch (err) {
                console.error(err);
                errors++;
                failList.push(`เลขที่ใบส่งตรวจ ${labReqId} (HN ${hn}): ${err.data?.RESULT_MESSAGE || err.message || 'Network error'}`);
                setRowButton(labReqId, 'error');
            }
        }

        setProgressHiv(total, 'เสร็จสิ้น!', `ครบทั้งหมด ${total} รายการ`);
        await new Promise(r => setTimeout(r, 600));

        updateKpiSummary(currentHivData);
        renderOrderTable(currentHivData);

        // Bootstrap ไม่มี utility max-height จึงใส่ inline
        const failHtml = failList.length
            ? `<br><hr><div class="text-start overflow-auto small bg-danger-subtle rounded p-2">${failList.map(x=>`<i class="ti ti-alert-triangle fs-5 text-danger me-1" aria-hidden="true"></i>${escapeHtml(x)}`).join('<br>')}</div>`
            : '';

        // แทนเนื้อหาหน้าต่างความคืบหน้าด้วยสรุปผล (มีปุ่ม ตกลง)
        uiAlert(errors > 0 ? 'เสร็จสิ้น (มีข้อผิดพลาด)' : 'ส่งครบแล้ว!', `
                <div class="d-flex justify-content-center gap-4 mt-2 mb-3 small">
                    <div class="text-center"><div class="fs-4"><i class="ti ti-circle-check fs-1 text-success" aria-hidden="true"></i></div><div class="fw-bold text-success">${done}</div><div class="text-secondary">สำเร็จ</div></div>
                    <div class="text-center"><div class="fs-4"><i class="ti ti-player-skip-forward fs-1 text-warning" aria-hidden="true"></i></div><div class="fw-bold text-warning">${skipped}</div><div class="text-secondary">ข้าม</div></div>
                    <div class="text-center"><div class="fs-4"><i class="ti ti-circle-x fs-1 text-danger" aria-hidden="true"></i></div><div class="fw-bold text-danger">${errors}</div><div class="text-secondary">ผิดพลาด</div></div>
                </div>${failHtml}`, errors > 0 ? 'warning' : 'success');
    });

    // ปุ่มของแถวตามเลขที่ใบส่งตรวจ (ข้ามถ้าแถวนั้นไม่ได้แสดงอยู่)
    function setRowButton(labReqId, state) {
        const button = [...document.querySelectorAll('#orderTable [data-request-id]')].find(b => b.dataset.requestId === String(labReqId));
        if (button) setActionBtnState(button, state);
    }

    document.getElementById('orderTable').addEventListener('click', async function (e) {
        const btn = e.target.closest('.btn-action-send, .btn-action-retry');
        if (!btn) return;
        const d = btn.dataset;
        const labRequestId = d.requestId;
        // ใบไม่อนุมัติ: ถามครั้งเดียวพร้อมเหตุผล
        const ok = d.oldResult
            ? await uiConfirm('แก้ผลใน NAPPLUS',
                `เลขที่ใบส่งตรวจ: ${escapeHtml(labRequestId)}<br>วันที่ตรวจ: ${escapeHtml(formatThaiDate(napToIso(d.requestDate)))}${d.oldDate === d.requestDate ? '' : ` (เดิม ${escapeHtml(formatThaiDate(napToIso(d.oldDate)))})`}<br>แก้ผลให้ตรงกับ HOSxP: <b>${escapeHtml(d.oldResult)} → ${escapeHtml(d.labOrderResult)}</b><br><span class="text-danger-emphasis">ให้แล็บยืนยันผลก่อนแก้</span>`,
                { confirmText: 'แก้ไข', icon: 'warning' })
            : d.notApproved
            ? await uiConfirm('คำขอนี้ สปสช. ไม่อนุมัติ',
                `เลขที่ใบส่งตรวจ: ${escapeHtml(labRequestId)}<br>เหตุผล: <b>${escapeHtml(d.approvedRemark || 'ไม่ระบุ')}</b><br><small class="text-secondary">NAP อาจปฏิเสธผลของคำขอนี้ ต้องการส่งต่อหรือไม่?</small>`,
                { confirmText: 'ส่งต่อ', cancelText: 'ยกเลิก', icon: 'warning' })
            : await uiConfirm('ยืนยันส่งผลเข้าระบบ NAP Plus?', `เลขที่ใบส่งตรวจ: ${escapeHtml(labRequestId)}`);
        if (!ok) return;
        btn.disabled = true;
        try {
            const response = await postJson('api/send_result.php', {
                LAB_TYPE: d.labType,
                LAB_REQUEST_ID: labRequestId,
                REQUEST_DATE: d.requestDate,
                lab_order_result: d.labOrderResult
            });
            if (response.RESULT === '1') {
                setActionBtnState(btn, 'done');
                const found = currentHivData.find(x => String(x.LAB_REQUEST_ID) === labRequestId);
                if (found) Object.assign(found, { LAB_STATUS: 'ตรวจ', NAP_RESULT: d.labOrderResult });
                updateKpiSummary(currentHivData);
                uiAlert('สำเร็จ!', escapeHtml(response.RESULT_MESSAGE), 'success');
            } else {
                setActionBtnState(btn, 'error');
                uiAlert('เกิดข้อผิดพลาด!', 'พบปัญหา: ' + escapeHtml(response.RESULT_MESSAGE), 'error');
            }
        } catch (err) {
            setActionBtnState(btn, 'error');
            uiAlert('เกิดข้อผิดพลาด!', 'ไม่สามารถส่งข้อมูลได้: ' + escapeHtml(err.data?.RESULT_MESSAGE || err.message), 'error');
        }
    });
});
