// ส่งผล Anti-HIV: ใบ NAPPLUS + ผล HOSxP (api/hiv_requests.php) ส่งผ่าน api/send_result.php
document.addEventListener('DOMContentLoaded', function () {

    initDateRange('thisMonth');

    let currentHivData = [];
    let activeResultFilter = 'all';

    // ยังไม่ส่ง มีผล แต่ไม่ใช่คำที่ NAP รับ (รายการเดียวกับ LabValue::HIV_RESULTS ที่เซิร์ฟเวอร์ตรวจตอนส่ง)
    const allowedResults = (window.PAGE?.hivResults || []).map(v => v.toLowerCase());
    // ผลใน HOSxP ไม่มีผล = ''
    function hisResult(item) {
        const v = String(item.lab_order_result ?? '').trim();
        return ['-', 'n/a'].includes(v.toLowerCase()) ? '' : v;
    }
    function needsFix(item) {
        if (item.MATCH_ERROR) return true;
        const v = hisResult(item);
        return item.LAB_STATUS !== 'ตรวจ' && !isCancelled(item.LAB_STATUS) && v !== '' && !allowedResults.includes(v.toLowerCase());
    }
    function notReported(item) {
        return hisResult(item).includes(window.PAGE.notReported);
    }
    // ส่งแล้ว แต่ผลใน HOSxP ต่างจากที่ NAPPLUS มี (แล็บแก้ผลหลังส่ง หรือเคยส่งเป็นตรวจไม่ได้) ดึงผลใน NAPPLUS ไม่ได้ = ไม่มี NAP_RESULT
    function isEdited(item) {
        const v = hisResult(item).toLowerCase();
        return item.LAB_STATUS === 'ตรวจ' && item.NAP_RESULT != null && (!!item.CHOICES || allowedResults.includes(v)) && v !== item.NAP_RESULT.toLowerCase();
    }
    // CHOICES = ไม่มีผลตรงวันและผลแต่ละวันต่างกัน (HivMatch) ใบที่ส่งแล้วและผลใน NAPPLUS ตรงกับวันใดวันหนึ่ง ถือว่าเลือกวันนั้นไปแล้ว
    function settleChoice(item) {
        const sent = item.NAP_RESULT && item.CHOICES?.find(c => c.lab_order_result.toLowerCase() === item.NAP_RESULT.toLowerCase());
        return sent ? { ...item, ...sent, CHOICES: null } : item;
    }
    // ใบสั่งแล็บหนึ่งวันใช้กับใบ NAP ได้ใบเดียว (กติกาเดียวกับ HivMatch)
    function usedByOther(item, orderDate) {
        return currentHivData.some(x => x !== item && x.PATIENT_ID === item.PATIENT_ID && x.order_date === orderDate && !isCancelled(x.LAB_STATUS));
    }
    /** ให้เลือกผลของวันใดวันหนึ่ง คืนวันที่เลือก หรือ null เมื่อยกเลิก */
    async function chooseResult(item) {
        const options = item.CHOICES.map((c, i) => {
            const why = usedByOther(item, c.order_date) ? 'ใช้กับใบอื่นแล้ว' : !c.lab_order_result ? 'ยังไม่มีผล' : allowedResults.includes(c.lab_order_result.toLowerCase()) ? '' : 'ส่งไม่ได้';
            return `<label class="form-selectgroup-item">
                <input type="radio" name="hivChoice" value="${i}" class="form-selectgroup-input"${why ? ' disabled' : ''}>
                <div class="form-selectgroup-label d-flex align-items-center p-3">
                    <div class="me-3"><span class="form-selectgroup-check"></span></div>
                    <div class="me-auto">สั่งแล็บ ${escapeHtml(formatThaiDate(c.order_date))}</div>
                    <div class="text-end">${c.lab_order_result ? renderHivResultBadge(c.lab_order_result) : ''}${why ? ` <span class="text-secondary">${why}</span>` : ''}</div>
                </div>
            </label>`;
        }).join('');
        const answer = uiConfirm('ใบนี้มีผลหลายวัน เลือกผลก่อนส่ง', `<div class="mb-3">HN: <b>${hnHtml(item.hn)}</b><br>เลขที่ใบส่งตรวจ: ${escapeHtml(item.LAB_REQUEST_ID)}<br>วันที่ส่งตรวจ: ${escapeHtml(formatThaiDate(item.REQUEST_DATE))}</div>
            <div class="form-selectgroup form-selectgroup-boxes d-flex flex-column" role="radiogroup" aria-label="ผลใน HOSxP">${options}</div>
            <div class="text-secondary mt-3">ไม่แน่ใจให้ถามแล็บก่อน</div>`, { confirmText: 'ถัดไป', icon: 'warning' });
        const group = uiDialogBody().querySelector('[role="radiogroup"]');
        const next = document.querySelector('#appDialog [data-app-confirm]');
        next.disabled = true;
        group.addEventListener('change', () => { next.disabled = false; });
        const ok = await answer;
        next.disabled = false; // ปุ่มนี้ใช้ร่วมกับหน้าต่างอื่น
        return ok ? item.CHOICES[group.querySelector(':checked').value] : null;
    }
    // ใบที่ส่งแล้วและข้อความในช่องสาเหตุต่างจากที่ NAPPLUS มี
    function remarkChanged(item) {
        return item.LAB_STATUS === 'ตรวจ' && item.remark.trim() !== (item.NAP_REMARK || '');
    }
    // วันที่ตรวจที่เลือกในแถว ไม่เลือก = วันที่ใน NAPPLUS ใบที่ยังไม่ส่งใช้วันที่ส่งตรวจ
    function pickedDate(item) {
        return item.testDate || (item.LAB_STATUS === 'ตรวจ' ? item.NAP_RESULT_DATE || '' : item.REQUEST_DATE);
    }
    function dateChanged(item) {
        return item.LAB_STATUS === 'ตรวจ' && !!item.NAP_RESULT_DATE && pickedDate(item) !== item.NAP_RESULT_DATE;
    }
    function dateHtml(item) {
        const sent = item.LAB_STATUS === 'ตรวจ';
        const open = !!item.SEND_VERSION && !needsFix(item) && (!sent || window.PAGE.canEdit);
        if (!open) return testDateHtml(item.LAB_REQUEST_ID, null, sent ? item.NAP_RESULT_DATE : '');
        return testDateHtml(item.LAB_REQUEST_ID, item.DATES, pickedDate(item));
    }
    function actionsHtml(item) {
        const attrs = { 'request-id': item.LAB_REQUEST_ID };
        if (isCancelled(item.LAB_STATUS)) return statusBadge('cancelled');
        if (item.MATCH_ERROR) return '-';
        if (isNotApproved(item)) return '<span class="text-secondary">ระงับการส่ง</span>';
        if (!item.SEND_VERSION) return '<span class="text-secondary">ค้นหาใหม่ก่อนทำรายการ</span>';
        if (needsFix(item)) return `<span class="text-orange">${notReported(item) ? 'รอแล็บรายงานผล' : 'แก้ผลใน HOSxP ก่อนส่ง'}</span>`;
        if (item.LAB_STATUS !== 'ตรวจ') {
            // ไม่มีผลใน HOSxP วันเดียวกับใบ (เช่น สั่งแล็บคนละวัน) ส่งได้เมื่อกรอกสาเหตุ (ส่งเป็นตรวจไม่ได้)
            return hisResult(item) || item.CHOICES || item.remark.trim() ? actionBtn('send', attrs) : '<span class="text-secondary">ไม่พบผลใน HOSxP</span>';
        }
        // แก้ไขเป็นปุ่มแยก เพื่อให้บันทึกสาเหตุได้โดยไม่ต้องแก้ผลที่แล็บยังไม่ยืนยัน
        if (!window.PAGE.canEdit) return actionBtn('done', attrs);
        const buttons = (remarkChanged(item) || dateChanged(item) ? actionBtn('remark', attrs) : '') + (isEdited(item) ? actionBtn('edit', { ...attrs, edit: '1' }) : '');
        return buttons || actionBtn('done', attrs);
    }
    // remark ว่างแต่ NAPPLUS มีสาเหตุอยู่ = ส่งเว้นวรรคเพื่อลบ
    function sendResult(item, value, date, remark, operation = 'send') {
        const version = item.SEND_VERSION;
        delete item.SEND_VERSION;
        return postJson('api/send_result.php', {
            version, operation,
            LAB_TYPE: item.LAB_TYPE,
            LAB_REQUEST_ID: item.LAB_REQUEST_ID,
            REQUEST_DATE: date,
            lab_order_result: value,
            remark: remark || (item.NAP_REMARK ? ' ' : '')
        });
    }
    // ส่งสำเร็จแล้ว: จำว่า NAPPLUS มีอะไร เพื่อให้แก้สาเหตุต่อได้โดยไม่ต้องค้นหาใหม่
    function markSent(item, value, date, remark) {
        Object.assign(item, { LAB_STATUS: 'ตรวจ', NAP_RESULT: value, NAP_RESULT_DATE: date, EDIT_DATE: date, NAP_REMARK: remark, testDate: '' });
    }
    const isPositive = value => value.toLowerCase() === 'positive';
    function readyToSend(r) {
        return !!r.SEND_VERSION && r.LAB_STATUS !== 'ตรวจ' && !isCancelled(r.LAB_STATUS) && !isNotApproved(r) && !needsFix(r) && hisResult(r) !== '';
    }
    // ผลบวกต้องมีคนตรวจและยืนยันทีละใบ (ผู้ใช้สั่ง 23 ธ.ค. 2569)
    function canSendAll(r) {
        return readyToSend(r) && !isPositive(hisResult(r));
    }
    function isPositivePending(r) {
        return readyToSend(r) && isPositive(hisResult(r));
    }
    // ใบที่ส่งทั้งหมดข้าม เพราะต้องมีคนดูทีละใบ
    function leftHtml() {
        const n = currentHivData.filter(isPositivePending).length;
        const m = currentHivData.filter(r => r.CHOICES && r.LAB_STATUS !== 'ตรวจ' && !isCancelled(r.LAB_STATUS) && !isNotApproved(r)).length;
        return (n ? `<div class="text-danger-emphasis mt-2">ผล Positive ${n} ใบไม่ถูกส่ง กดปุ่มกรอง <b>Positive รอส่ง</b> เพื่อตรวจและส่งทีละใบ</div>` : '')
            + (m ? `<div class="text-danger-emphasis mt-2">ใบที่มีผลหลายวัน ${m} ใบไม่ถูกส่ง พิมพ์ <b>เลือกผล</b> ในช่องค้นหาเพื่อเลือกและส่งทีละใบ</div>` : '');
    }
    function hisResultHtml(item) {
        if (item.MATCH_ERROR) return escapeHtml(item.MATCH_ERROR);
        if (item.CHOICES) return `<span class="badge bg-orange-lt"><i class="ti ti-alert-triangle" aria-hidden="true"></i>เลือกผล (${item.CHOICES.length} วัน)</span>`;
        if (notReported(item)) return `<span class="badge bg-orange-lt"><i class="ti ti-clock" aria-hidden="true"></i>${escapeHtml(item.lab_order_result)}</span>`;
        if (needsFix(item)) return `<span class="badge bg-orange-lt" title="ส่งได้เฉพาะ ${escapeHtml((window.PAGE?.hivResults || []).join(', '))} (ตามคู่มือ สปสช.) ให้แล็บแก้ผลใน HOSxP"><i class="ti ti-alert-triangle" aria-hidden="true"></i>ต้องแก้ผล: ${escapeHtml(item.lab_order_result)}</span>`;
        return renderHivResultBadge(item.lab_order_result_text || item.lab_order_result);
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
        document.getElementById('kpiPositivePending').textContent = (data || []).filter(isPositivePending).length.toLocaleString('th-TH');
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
            if (activeResultFilter === 'positivePending') return isPositivePending(item);
            if (activeResultFilter === 'cancelled') return isCancelled(item.LAB_STATUS);
            if (activeResultFilter === 'approved') return isApproved(item);
            if (activeResultFilter === 'rejected') return isNotApproved(item);
            return needsFix(item); // ต้องแก้ผล
        });

        let rows = '';
        filtered.forEach(function(item) {
            rows += `<tr>
                <td>${hnHtml(item.hn)}</td>
                <td>${patientIdHtml(item.PATIENT_ID)}</td>
                <td>${escapeHtml(item.LAB_REQUEST_ID)}</td>
                <td>${escapeHtml(formatThaiDate(item.REQUEST_DATE))}</td>
                <td data-nap-date>${dateHtml(item)}</td>
                <td data-his-result>${hisResultHtml(item)}</td>
                <td><span class="btn-list d-inline-flex flex-nowrap" data-actions>${actionsHtml(item)}</span></td>
                <td>${item.MATCH_ERROR || (!window.PAGE.canEdit && item.LAB_STATUS === 'ตรวจ') || isCancelled(item.LAB_STATUS) ? '-' : remarkInput(item.LAB_REQUEST_ID, item.remark)}</td>
                <td>${approvalBadge(item) || (isApproved(item) ? 'อนุมัติ' : '-')}</td>
                <td>${escapeHtml(item.PATIENT_RIGHT || '-')}</td>
            </tr>`;
        });

        setSelectHtml(tbody, rows || tableMessage(tbody));
        paginateRows(tbody);
    }

    for (const input of document.querySelectorAll('input[name="tableFilter"]')) {
        input.addEventListener('change', function () {
            activeResultFilter = this.dataset.filter;
            renderOrderTable(currentHivData);
        });
    }

    const resetSearch = watchSearch(() => {
        currentHivData = [];
        updateKpiSummary([]);
        renderOrderTable([]);
    });

    document.getElementById('searchBtn').addEventListener('click', function () {
        const isCurrent = resetSearch();
        let startDate = document.getElementById('start_date').value;
        let endDate = document.getElementById('end_date').value;

        if(startDate && endDate) {
            showSearchProgress('กำลังค้นหาคำสั่งตรวจ HIV...');

            postJson('api/hiv_requests.php', { start_date: startDate, end_date: endDate }).then(function (data) {
                if (!isCurrent()) return;
                    if (data && Array.isArray(data)) {
                        currentHivData = data.map(item => settleChoice({ ...item, remark: item.NAP_REMARK || '' }));
                        activeResultFilter = 'all';
                        document.querySelector('input[data-filter="all"]').checked = true;

                        updateKpiSummary(currentHivData);
                        renderOrderTable(currentHivData);

                        hideSearchProgress();
                    } else {
                        currentHivData = [];
                        updateKpiSummary([]);
                        renderOrderTable([]);
                        // uiAlert เปลี่ยนเนื้อหาหน้าต่าง "กำลังค้นหา" ที่เปิดอยู่เป็นข้อความแจ้ง
                        // API ตอบ { error } เมื่อยังไม่ได้ตั้งรหัสแล็บหรือ NAPPLUS ผิดพลาด
                        uiAlert(data?.error ? 'ค้นหาไม่สำเร็จ' : 'ไม่พบข้อมูล', escapeHtml(data?.error || 'ไม่พบคำสั่ง Lab ในช่วงวันที่ที่เลือก'), 'warning');
                    }
                }).catch(function (err) {
                    if (!isCurrent()) return;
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
            `ต้องการส่งผลตรวจ HIV ทั้งหมด <b>${total}</b> รายการใช่หรือไม่?<br><small class="text-secondary">ระบบจะส่งข้อมูลไปยัง NAP Plus API ทีละรายการโดยอัตโนมัติ</small>${leftHtml()}`,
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

        let done = 0, errors = 0;
        const failList = [];

        for (let i = 0; i < pendingRows.length; i++) {
            const rowData = pendingRows[i];
            const labReqId = rowData.LAB_REQUEST_ID;

            setProgressHiv(i, 'กำลังส่งผล', `รายการที่ ${i+1} / ${total}`);

            try {
                const remark = rowData.remark.trim();
                const date = pickedDate(rowData);
                const res = await sendResult(rowData, hisResult(rowData), date, remark);

                if (res && res.RESULT === '1') {
                    markSent(rowData, hisResult(rowData), date, remark);
                    setRowButton(labReqId, 'done');
                    done++;
                } else {
                    errors++;
                    const errMsg = res ? (res.RESULT_MESSAGE || 'ส่งไม่สำเร็จ') : 'ไม่ได้รับผลลัพธ์';
                    failList.push(`เลขที่ใบส่งตรวจ ${labReqId}: ${errMsg}`);
                    setRowButton(labReqId, 'error');
                }
            } catch (err) {
                errors++;
                failList.push(`เลขที่ใบส่งตรวจ ${labReqId}: ${err.data?.RESULT_MESSAGE || err.message || 'Network error'}`);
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
        uiAlert(errors > 0 ? 'เสร็จสิ้น (มีข้อผิดพลาด)' : leftHtml() ? 'ส่งแล้ว เหลือใบที่ต้องส่งทีละใบ' : 'ส่งครบแล้ว!', `
                <div class="d-flex justify-content-center gap-4 mt-2 mb-3 small">
                    <div class="text-center"><div class="fs-4"><i class="ti ti-circle-check fs-1 text-success" aria-hidden="true"></i></div><div class="fw-bold text-success">${done}</div><div class="text-secondary">สำเร็จ</div></div>
                    <div class="text-center"><div class="fs-4"><i class="ti ti-circle-x fs-1 text-danger" aria-hidden="true"></i></div><div class="fw-bold text-danger">${errors}</div><div class="text-secondary">ผิดพลาด</div></div>
                </div>${leftHtml()}${failHtml}`, errors > 0 ? 'warning' : 'success');
    });

    // ปุ่มของแถวตามเลขที่ใบส่งตรวจ (ข้ามถ้าแถวนั้นไม่ได้แสดงอยู่)
    function setRowButton(labReqId, state) {
        const button = [...document.querySelectorAll('#orderTable [data-request-id]')].find(b => b.dataset.requestId === String(labReqId));
        if (button) setActionBtnState(button, state);
    }

    // จำข้อความที่พิมพ์ไว้กับใบ เพราะตารางวาดใหม่เมื่อกดตัวกรอง
    document.getElementById('orderTable').addEventListener('input', function (e) {
        const item = currentHivData.find(x => String(x.LAB_REQUEST_ID) === e.target.dataset.remark);
        if (!item) return;
        item.remark = e.target.value;
        e.target.closest('tr').querySelector('[data-actions]').innerHTML = actionsHtml(item);
    });

    document.getElementById('orderTable').addEventListener('change', function (e) {
        const item = currentHivData.find(x => String(x.LAB_REQUEST_ID) === e.target.dataset.testDate);
        if (!item) return;
        item.testDate = e.target.value;
        e.target.closest('tr').querySelector('[data-actions]').innerHTML = actionsHtml(item);
    });

    document.getElementById('orderTable').addEventListener('click', async function (e) {
        const btn = e.target.closest('.btn-action-send, .btn-action-retry');
        if (!btn) return;
        const item = currentHivData.find(x => String(x.LAB_REQUEST_ID) === btn.dataset.requestId);
        const edit = !!btn.dataset.edit;
        const changed = !edit && item.LAB_STATUS === 'ตรวจ';
        // แก้สาเหตุหรือวันที่ต้องส่งผลเดิมไปด้วย เพราะการส่งทับทั้งใบ
        if (changed && !item.EDIT_DATE) {
            uiAlert('บันทึกไม่ได้', 'ดึงผลเดิมของใบนี้จาก NAPPLUS ไม่ได้ กรุณาค้นหาใหม่', 'warning');
            return;
        }
        const choice = item.CHOICES && !changed ? await chooseResult(item) : null;
        if (item.CHOICES && !changed && !choice) return;
        const value = changed ? item.NAP_RESULT : choice ? choice.lab_order_result : hisResult(item);
        const newDate = dateChanged(item);
        const date = (edit || changed) && !newDate ? item.EDIT_DATE : pickedDate(item);
        // ใบที่เคยส่งเป็นตรวจไม่ได้แล้วมีผล สาเหตุเดิมใช้ไม่ได้แล้ว
        const remark = !edit ? item.remark.trim() : item.NAP_RESULT ? item.NAP_REMARK || '' : '';
        if (!value && !remark) {
            uiAlert('บันทึกไม่ได้', 'ใบนี้ไม่มีผลตรวจ ต้องมีสาเหตุที่ตรวจไม่ได้', 'warning');
            return;
        }
        const oldDate = (edit || changed) && item.NAP_RESULT_DATE !== date ? ` (เดิม ${escapeHtml(formatThaiDate(napToIso(item.NAP_RESULT_DATE)))})` : '';

        const lines = [`เลขที่ใบส่งตรวจ: ${escapeHtml(item.LAB_REQUEST_ID)}`,
            `วันที่ตรวจ: ${escapeHtml(formatThaiDate(napToIso(date)))}${oldDate}`,
            edit ? `แก้ผลให้ตรงกับ HOSxP: <b>${escapeHtml(item.NAP_RESULT || 'ไม่มีผล')} → ${escapeHtml(value)}</b>`
                : !value ? 'ส่งเป็น <b>ตรวจไม่ได้</b> ไม่มีผลตรวจ'
                : changed ? `ผลเดิมใน NAPPLUS (ไม่เปลี่ยน): ${escapeHtml(value)}` : `ผลที่ส่ง: <b>${escapeHtml(value)}</b>`];
        const positive = !changed && isPositive(value);
        if (positive || choice) lines.splice(1, 0, `HN: <b>${hnHtml(item.hn)}</b>`, `วันที่ส่งตรวจ: ${escapeHtml(formatThaiDate(item.REQUEST_DATE))}`, `วันที่สั่งแล็บใน HOSxP: ${escapeHtml(formatThaiDate((choice || item).order_date))}`);
        if (changed && remarkChanged(item)) lines.push(`สาเหตุเดิม: ${escapeHtml(item.NAP_REMARK || '-')}`, `สาเหตุใหม่: <b>${escapeHtml(remark || 'ลบออก')}</b>`);
        else if (remark) lines.push(`สาเหตุที่ตรวจไม่ได้: <b>${escapeHtml(remark)}</b>`);
        if (edit) lines.push('<span class="text-danger-emphasis">ให้แล็บยืนยันผลก่อนแก้</span>');
        // ไม่เห็นผลไม่ได้แปลว่าตรวจไม่ได้: เตือนก่อนส่งเป็นตรวจไม่ได้
        if (!value && !changed) lines.push('<span class="text-danger-emphasis">ไม่พบผลใน HOSxP อาจเพราะสั่งแล็บคนละวัน ให้ถามแล็บก่อน</span>');
        const ok = await uiConfirm(positive ? 'ผลเป็น Positive ตรวจก่อนส่ง' : edit ? 'แก้ผลใน NAPPLUS' : changed ? (!newDate ? 'บันทึกสาเหตุใน NAPPLUS' : remarkChanged(item) ? 'แก้วันที่ตรวจและสาเหตุใน NAPPLUS' : 'แก้วันที่ตรวจใน NAPPLUS') : 'ยืนยันส่งผลเข้าระบบ NAP Plus?', lines.join('<br>'),
            { confirmText: positive ? 'ยืนยันส่งผล Positive' : edit ? 'แก้ไข' : changed ? 'บันทึก' : 'ยืนยัน', danger: positive, icon: positive || !value || edit ? 'warning' : 'question' });
        if (!ok) return;

        btn.disabled = true;
        try {
            const response = await sendResult(item, value, date, remark, edit ? 'edit' : changed ? 'remark' : 'send');
            if (response.RESULT === '1') {
                if (edit && !item.NAP_RESULT) item.remark = btn.closest('tr').querySelector('[data-remark]').value = '';
                markSent(item, value, date, remark);
                if (choice) Object.assign(item, choice, { CHOICES: null });
                btn.closest('tr').querySelector('[data-his-result]').innerHTML = hisResultHtml(item);
                updateKpiSummary(currentHivData);
                uiAlert('สำเร็จ!', escapeHtml(response.RESULT_MESSAGE), 'success');
            } else {
                uiAlert('เกิดข้อผิดพลาด!', 'พบปัญหา: ' + escapeHtml(response.RESULT_MESSAGE), 'error');
            }
        } catch (err) {
            uiAlert('เกิดข้อผิดพลาด!', 'ไม่สามารถส่งข้อมูลได้: ' + escapeHtml(err.data?.RESULT_MESSAGE || err.message), 'error');
        }
        const row = btn.closest('tr');
        setSelectHtml(row.querySelector('[data-nap-date]'), dateHtml(item));
        row.querySelector('[data-actions]').innerHTML = actionsHtml(item);
    });
});
