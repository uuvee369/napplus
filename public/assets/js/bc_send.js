// ส่งผล BC: ใบ NAPPLUS + ผล HOSxP (api/bc_requests.php) ส่งผ่าน api/send_result.php
document.addEventListener('DOMContentLoaded', function () {

    initDateRange('thisMonth');

    // ทำความสะอาดค่า Lab ก่อนส่ง: ส่งค่าตามที่อยู่ใน HIS ให้เซิร์ฟเวอร์ตรวจ (LabValue::bloodChemistry) ห้ามตัดหน่วยเองที่นี่
    function cleanLabValue(val) {
        if (!val || val === 'N/A' || val === '-') return null;
        return String(val).trim();
    }

    // ชื่อรายการในผลของ NAPPLUS (NAP_RESULTS) → คอลัมน์ในตาราง (เทียบแบบตัวเล็ก ไม่สนช่องว่าง จุด วงเล็บ)
    const NAP_ITEM_KEYS = {
        wbc: 'item_5', hb: 'item_3', hemoglobin: 'item_3', cr: 'item_78', creatinine: 'item_78',
        chol: 'item_102', cholesterol: 'item_102', fbs: 'item_600', tg: 'item_103', triglyceride: 'item_103',
        sgptalt: 'item_100', sgpt: 'item_100', alt: 'item_100'
    };

    const ITEM_KEYS = ['item_5', 'item_3', 'item_78', 'item_102', 'item_600', 'item_103', 'item_100'];
    const ITEM_NAMES = { item_5: 'WBC', item_3: 'Hb', item_78: 'Cr', item_102: 'Chol', item_600: 'FBS', item_103: 'TG', item_100: 'SGPT (ALT)' };
    const isNumber = value => /^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/.test(value);
    // ผลที่ NAPPLUS มีอยู่ของใบ เป็น { ชื่อรายการที่ส่ง: ค่า } null = ดึงไม่ได้หรือไม่เจอ
    function napValues(rows) {
        if (!rows.length) return null;
        const values = {};
        for (const r of rows) {
            const key = NAP_ITEM_KEYS[String(r.LAB_ITEM ?? '').toLowerCase().replace(/[^a-z0-9]/g, '')];
            const value = String(r.TEST_RESULT?.result1 ?? '').trim();
            if (key && value) values[ITEM_NAMES[key]] = value;
        }
        return values;
    }
    // ใบที่ส่งแล้ว: รายการที่ HOSxP มีผลแต่ NAPPLUS ยังไม่มี (ไม่รู้ว่า NAPPLUS มีอะไร = ไม่มีรายการให้ส่งเพิ่ม)
    function missingKeys(item) {
        if (item.raw_status !== 'ตรวจ' || !item.napValues) return [];
        return ITEM_KEYS.filter(k => isNumber(cleanLabValue(item[k])) && !(ITEM_NAMES[k] in item.napValues));
    }
    // ใบที่ส่งแล้วและข้อความในช่องสาเหตุต่างจากที่ NAPPLUS มี
    function remarkChanged(item) {
        return item.raw_status === 'ตรวจ' && item.remark.trim() !== item.napRemarks;
    }
    // ใบที่ส่งแล้ว: รายการที่ค่าใน HOSxP ต่างจากที่ NAPPLUS มี (แล็บแก้ผลหลังส่ง)
    function editedKeys(item) {
        if (item.raw_status !== 'ตรวจ' || !item.napValues) return [];
        const number = value => Number(String(value).replace(/,/g, ''));
        return ITEM_KEYS.filter(k => isNumber(cleanLabValue(item[k])) && ITEM_NAMES[k] in item.napValues
            && number(item[k]) !== number(item.napValues[ITEM_NAMES[k]]));
    }
    // วันที่ตรวจที่เลือกในแถว ไม่เลือก = resultDate
    function pickedDate(item) {
        return item.testDate || resultDate(item);
    }
    function dateChanged(item) {
        return item.raw_status === 'ตรวจ' && !!item.napDate && pickedDate(item) !== item.napDate;
    }
    function dateHtml(item) {
        const sent = item.raw_status === 'ตรวจ';
        const open = !!item.SEND_VERSION && !item.matchError && (!sent || window.PAGE.canEdit);
        if (!open) return testDateHtml(item.LAB_REQUEST_ID, null, sent ? item.napDate : '');
        return testDateHtml(item.LAB_REQUEST_ID, item.DATES, sent && !item.napDate ? '' : pickedDate(item));
    }
    function buttonState(item) {
        if (item.raw_status !== 'ตรวจ') return 'send';
        return missingKeys(item).length ? 'more' : remarkChanged(item) || dateChanged(item) ? 'remark' : 'done';
    }

    // ไม่พบผลใกล้วันส่งตรวจ แต่ HOSxP มีผลในวันที่ห่างออกไป (api/bc_requests.php หาให้ ±60 วัน): วันที่ในใบ NAPPLUS อาจผิด
    function dateMismatchBadge(item) {
        if (!item.nearestDate) return '';
        const days = Math.round(Math.abs(new Date(item.nearestDate) - new Date(napToIso(item.REQUEST_DATE))) / 86400000);
        const tip = `HOSxP มีผล BC วันที่ ${formatThaiDate(item.nearestDate)} (ห่าง ${days} วัน) ตรวจวันที่ในใบ NAPPLUS`;
        return ` <span class="badge bg-yellow-lt" title="${escapeHtml(tip)}"><i class="ti ti-calendar-exclamation fs-5" aria-hidden="true"></i>วันที่ไม่ตรง</span>`;
    }

    const notReported = window.PAGE.notReported;
    function resultBadge(type, value) {
        return value === notReported ? `<span class="badge bg-orange-lt" title="${escapeHtml(notReported)}"><i class="ti ti-clock" aria-hidden="true"></i>รอรายงาน</span>` : renderBcResultBadge(type, value);
    }
    // ผลที่จะส่งของใบ ผลที่แล็บยังไม่รายงานแยกไว้ใน skip เสมอ ถ้ากรอกสาเหตุ ค่าที่ไม่ใช่ตัวเลข (เช่น "CBC Clot") แยกไว้ใน skip ด้วย ไม่กรอก = ส่งทุกค่าให้เซิร์ฟเวอร์ตรวจ
    function splitResults(item, keys, remark) {
        const send = {}, skip = {};
        for (const k of keys) {
            const value = cleanLabValue(item[k]);
            if (value) (value === notReported || (remark && !isNumber(value)) ? skip : send)[ITEM_NAMES[k]] = value;
        }
        return { send, skip };
    }

    // ใบที่ส่งแล้วใช้วันที่ตรวจเดิมใน NAPPLUS ใบที่ไม่มีผลใน HOSxP ใช้วันส่งตรวจของใบ (แล็บยืนยันว่าตรวจวันเดียวกัน)
    function resultDate(item) {
        return item.napDate || isoToNap(item.raw_order_date || item.REQUEST_DATE);
    }

    // ส่งสำเร็จแล้ว: จำว่า NAPPLUS มีอะไร เพื่อให้แก้สาเหตุต่อได้โดยไม่ต้องค้นหาใหม่
    function markSent(item, results, remark, date) {
        item.napDate = date;
        item.testDate = '';
        item.napValues = { ...item.napValues, ...results };
        item.napRemarks = remark;
        item.raw_status = 'ตรวจ';
    }

    function sendResult(item, results, remark, date, operation = 'send') {
        const version = item.SEND_VERSION;
        delete item.SEND_VERSION;
        return postJson('api/send_result.php', {
            version, operation,
            LAB_TYPE: '204',
            LAB_REQUEST_ID: item.LAB_REQUEST_ID,
            REQUEST_DATE: date,
            test_results: JSON.stringify(results),
            remark
        });
    }

    // แก้ไขเป็นปุ่มแยก เพื่อให้ส่งเพิ่มหรือบันทึกสาเหตุได้โดยไม่ต้องแก้ผลที่แล็บยังไม่ยืนยัน
    function actionsHtml(item) {
        if (isCancelled(item.raw_status)) return statusBadge('cancelled');
        if (item.matchError) return escapeHtml(item.matchError);
        if (isNotApproved(item)) return '<span class="text-secondary">ระงับการส่ง</span>';
        if (!item.SEND_VERSION) return '<span class="text-secondary">ค้นหาใหม่ก่อนทำรายการ</span>';
        const attrs = { 'request-id': item.LAB_REQUEST_ID };
        // เปลี่ยนวันที่ต้องส่งทับทั้งใบ ส่วนแก้ผลส่งบางรายการด้วยวันเดิม จึงให้บันทึกวันที่ก่อน
        const edit = window.PAGE.canEdit && editedKeys(item).length && !dateChanged(item) ? actionBtn('edit', { ...attrs, edit: '1' }) : '';
        const state = buttonState(item);
        return (edit && state === 'done' ? '' : actionBtn(state, attrs)) + edit;
    }

    function remarkCell(item) {
        if (item.matchError) return '-';
        if (!window.PAGE.canEdit && item.raw_status === 'ตรวจ') return escapeHtml(item.napRemarks || '-');
        if (isCancelled(item.raw_status)) return escapeHtml(item.napRemarks || '-');
        return remarkInput(item.LAB_REQUEST_ID, item.remark);
    }

    let currentBcData = [];
    let activeBcFilter = { type: 'all', lab: null, status: null };

    // ปุ่มส่งทั้งหมดนับใบเดียวกับที่ส่งจริง (ไม่รวมใบไม่อนุมัติ)
    function canSendAll(r) {
        return !!r.SEND_VERSION && !r.matchError && r.raw_status !== 'ตรวจ' && !isCancelled(r.raw_status) && !isNotApproved(r)
            && Object.keys(splitResults(r, ITEM_KEYS, r.remark.trim()).send).length > 0;
    }

    function updateBcKpiSummary(data) {
        let total = Array.isArray(data) ? data.length : 0;
        let sent = 0, pending = 0;
        let stats = {
            wbc:  { normal: 0, abnormal: 0, none: 0 },
            hb:   { normal: 0, abnormal: 0, none: 0 },
            cr:   { normal: 0, abnormal: 0, none: 0 },
            chol: { normal: 0, abnormal: 0, none: 0 },
            fbs:  { normal: 0, abnormal: 0, none: 0 },
            tg:   { normal: 0, abnormal: 0, none: 0 },
            sgtp: { normal: 0, abnormal: 0, none: 0 }
        };

        if (Array.isArray(data)) {
            data.forEach(item => {
                if (item.raw_status === 'ตรวจ') {
                    sent++;
                } else if (!isCancelled(item.raw_status)) {
                    pending++;
                }

                stats.wbc[getBcResultCategory('wbc', item.item_5)]++;
                stats.hb[getBcResultCategory('hb', item.item_3)]++;
                stats.cr[getBcResultCategory('cr', item.item_78)]++;
                stats.chol[getBcResultCategory('chol', item.item_102)]++;
                stats.fbs[getBcResultCategory('fbs', item.item_600)]++;
                stats.tg[getBcResultCategory('tg', item.item_103)]++;
                stats.sgtp[getBcResultCategory('sgtp', item.item_100)]++;
            });
        }

        document.getElementById('kpiTotal').textContent = Number(total).toLocaleString('th-TH');
        document.getElementById('kpiSent').textContent = Number(sent).toLocaleString('th-TH');
        document.getElementById('kpiPending').textContent = Number(pending).toLocaleString('th-TH');

        document.getElementById('kpiCancelled').textContent = (data || []).filter(item => isCancelled(item.raw_status)).length.toLocaleString('th-TH');
        document.getElementById('kpiApproved').textContent = (data || []).filter(isApproved).length.toLocaleString('th-TH');
        document.getElementById('kpiRejected').textContent = (data || []).filter(isNotApproved).length.toLocaleString('th-TH');

        Object.keys(stats).forEach(lab => {
            document.getElementById(`kpi_${lab}_normal`).textContent = Number(stats[lab].normal).toLocaleString('th-TH');
            document.getElementById(`kpi_${lab}_abnormal`).textContent = Number(stats[lab].abnormal).toLocaleString('th-TH');
            document.getElementById(`kpi_${lab}_none`).textContent = Number(stats[lab].none).toLocaleString('th-TH');
        });

        const sendable = (data || []).filter(canSendAll).length;
        document.getElementById('pendingCount').textContent = Number(sendable).toLocaleString('th-TH');
        if (sendable > 0) {
            document.getElementById('sendAllBar').classList.remove('d-none');
            document.getElementById('btnSendAll').disabled = false;
        } else {
            document.getElementById('btnSendAll').disabled = true;
        }
    }

    function renderBcTable(data) {
        if (!Array.isArray(data)) data = [];

        let filtered = data.filter(item => {
            if (activeBcFilter.type === 'all') return true;
            if (activeBcFilter.type === 'sent') return item.raw_status === 'ตรวจ';
            if (activeBcFilter.type === 'pending') return item.raw_status !== 'ตรวจ' && !isCancelled(item.raw_status);
            if (activeBcFilter.type === 'cancelled') return isCancelled(item.raw_status);
            if (activeBcFilter.type === 'approved') return isApproved(item);
            if (activeBcFilter.type === 'rejected') return isNotApproved(item);
            if (activeBcFilter.type === 'lab') {
                let labVal = item.item_5;
                if (activeBcFilter.lab === 'wbc') labVal = item.item_5;
                else if (activeBcFilter.lab === 'hb') labVal = item.item_3;
                else if (activeBcFilter.lab === 'cr') labVal = item.item_78;
                else if (activeBcFilter.lab === 'chol') labVal = item.item_102;
                else if (activeBcFilter.lab === 'fbs') labVal = item.item_600;
                else if (activeBcFilter.lab === 'tg') labVal = item.item_103;
                else if (activeBcFilter.lab === 'sgtp') labVal = item.item_100;

                let cat = getBcResultCategory(activeBcFilter.lab, labVal);
                return cat === activeBcFilter.status;
            }
            return true;
        });

        let rows = filtered.map((item, i) => {
            return `<tr>
                <td>${hnHtml(item.HN)}</td>
                <td>${escapeHtml(item.LAB_REQUEST_ID)}</td>
                <td>${resultBadge('wbc', item.item_5)}</td>
                <td>${resultBadge('hb', item.item_3)}</td>
                <td>${resultBadge('cr', item.item_78)}</td>
                <td>${resultBadge('chol', item.item_102)}</td>
                <td>${resultBadge('fbs', item.item_600)}</td>
                <td>${resultBadge('tg', item.item_103)}</td>
                <td>${resultBadge('sgtp', item.item_100)}</td>
                <td><span class="btn-list d-inline-flex flex-nowrap" data-actions>${actionsHtml(item)}</span>${dateMismatchBadge(item)}</td>
                <td>${remarkCell(item)}</td>
                <td>${approvalBadge(item) || (isApproved(item) ? 'อนุมัติ' : '-')}</td>
                <td>${escapeHtml(formatThaiDate(item.REQUEST_DATE))}</td>
                <td data-nap-date>${dateHtml(item)}</td>
                <td>${item.napResults.length ? bcDetectedBadge(item.napResults.filter(r => r.IS_DETECTED && r.IS_DETECTED !== 'ตรวจได้').length) : '-'}</td>
                <td>${patientIdHtml(item.PATIENT_ID)}</td>
                <td>${escapeHtml(item.PATIENT_RIGHT || '-')}</td>
                <td>${escapeHtml(item.HCODE_REQUEST || '-')}</td>
                <td>${escapeHtml(item.HCODE_LAB || '-')}</td>
                <td>${i + 1}</td>
            </tr>`;
        });

        setSelectHtml(document.querySelector('#labTable tbody'), rows.join('') || tableMessage('#labTable tbody'));
        paginateRows('#labTable tbody');
    }

    // ตัวกรองตาราง: ปุ่มสถานะด้านบนและช่องในตารางสรุป อยู่ในกลุ่ม radio เดียวกัน (Tabler form-selectgroup)
    document.addEventListener('change', function (e) {
        const input = e.target;
        if (!input.matches('input[name="tableFilter"]')) return;
        activeBcFilter = input.dataset.lab
            ? { type: 'lab', lab: input.dataset.lab, status: input.dataset.status }
            : { type: input.dataset.filterType, lab: null, status: null };
        renderBcTable(currentBcData);
    });

    renderBcTable([]);

    const resetSearch = watchSearch(() => {
        currentBcData = [];
        updateBcKpiSummary([]);
        renderBcTable([]);
    });

    document.getElementById('searchBtn').addEventListener('click', function () {
        const isCurrent = resetSearch();
        let startDate = document.getElementById('start_date').value;
        let endDate = document.getElementById('end_date').value;

        if (startDate && endDate) {
            showSearchProgress('กำลังค้นหาคำสั่งตรวจ Blood Chemistry...');

            postJson('api/bc_requests.php', { start_date: startDate, end_date: endDate }).then(function (data) {
                if (!isCurrent()) return;
                    if (data.RESULT === "1" && Array.isArray(data.LAB_REQUEST) && data.LAB_REQUEST.length > 0) {
                        activeBcFilter = { type: 'all', lab: null, status: null };
                        document.querySelector('input[data-filter-type="all"]').checked = true;

                        // รหัสรายการใน HOSxP → คอลัมน์ในตาราง (ตามหน้าตั้งค่า)
                        const codeToKey = {};
                        const mapCodes = (csv, key) => {
                            String(csv || '').split(',').forEach(c => {
                                const trimmed = c.trim();
                                if (trimmed) codeToKey[trimmed] = key;
                            });
                        };
                        mapCodes(window.PAGE.bcCodes.wbc,      'item_5');
                        mapCodes(window.PAGE.bcCodes.hb,       'item_3');
                        mapCodes(window.PAGE.bcCodes.cr,       'item_78');
                        mapCodes(window.PAGE.bcCodes.chol,     'item_102');
                        mapCodes(window.PAGE.bcCodes.fbs,      'item_600');
                        mapCodes(window.PAGE.bcCodes.tg,       'item_103');
                        mapCodes(window.PAGE.bcCodes.sgpt_alt, 'item_100');

                        // api/bc_requests.php ส่งผลใน HOSxP ของแต่ละใบมาใน HIS_LAB_ORDERS แล้ว
                        currentBcData = data.LAB_REQUEST.map(function(result) {
                            const labData = Array.isArray(result.HIS_LAB_ORDERS) ? result.HIS_LAB_ORDERS : [];
                            const napResults = Array.isArray(result.NAP_RESULTS) ? result.NAP_RESULTS : [];
                            const itemRecord = {
                                SEND_VERSION: result.SEND_VERSION,
                                DATES: result.DATES,
                                PATIENT_ID: result.PATIENT_ID,
                                LAB_REQUEST_ID: result.LAB_REQUEST_ID,
                                REQUEST_DATE: result.REQUEST_DATE,
                                raw_status: result.LAB_STATUS,
                                matchError: result.MATCH_ERROR || '',
                                PATIENT_RIGHT: result.PATIENT_RIGHT ?? '',
                                REQUEST_APPROVED_STATUS: String(result.REQUEST_APPROVED_STATUS ?? ''),
                                REQUEST_APPROVED_REMARK: result.REQUEST_APPROVED_REMARK ?? '',
                                HCODE_REQUEST: result.HCODE_REQUEST ?? '',
                                HCODE_LAB: result.HCODE_LAB ?? '',
                                napResults,
                                napDate: napResults[0]?.RESULT_DATE ?? '',
                                napRemarks: [...new Set(napResults.map(r => String(r.REMARK_NODETECTED ?? '').trim()).filter(v => v && v !== '-'))].join(', '),
                                HN: result.HN || labData[0]?.hn || '',
                                raw_order_date: labData[0]?.order_date || '',
                                item_5: 'N/A',
                                item_3: 'N/A',
                                item_78: 'N/A',
                                item_102: 'N/A',
                                item_600: 'N/A',
                                item_103: 'N/A',
                                item_100: 'N/A',
                                napValues: napValues(napResults),
                                nearestDate: result.HIS_NEAREST_DATE || ''
                            };
                            itemRecord.remark = itemRecord.napRemarks;
                            // labData เรียงผลที่ใกล้วันส่งตรวจที่สุดมาก่อน: แต่ละรายการใช้ผลแรกที่มีค่า
                            labData.forEach(labResult => {
                                const key = codeToKey[String(labResult.lab_items_code).trim()];
                                const value = String(labResult.lab_order_result ?? '').trim();
                                if (key && value !== '' && itemRecord[key] === 'N/A') itemRecord[key] = value;
                            });
                            if (ITEM_KEYS.some(k => /[0-9]/.test(itemRecord[k]) && !isNumber(itemRecord[k]))) {
                                itemRecord.matchError = 'รูปแบบตัวเลขไม่ถูกต้อง กรุณาตรวจผลใน HOSxP';
                            }
                            return itemRecord;
                        });

                        updateBcKpiSummary(currentBcData);
                        renderBcTable(currentBcData);
                        hideSearchProgress();
                    } else {
                        currentBcData = [];
                        updateBcKpiSummary([]);
                        renderBcTable([]);
                        // uiAlert เปลี่ยนเนื้อหาหน้าต่าง "กำลังค้นหา" ที่เปิดอยู่เป็นข้อความแจ้ง
                        uiAlert('ไม่พบข้อมูล', 'ไม่พบคำสั่ง Lab ในช่วงวันที่ที่เลือก', 'info');
                    }
                }).catch(function (err) {
                    if (!isCurrent()) return;
                    uiAlert('เกิดข้อผิดพลาด', escapeHtml(err.data?.error || 'ไม่สามารถโหลดข้อมูลได้ กรุณาลองใหม่อีกครั้ง'), 'error');
                });
        } else {
            uiAlert('กรุณาเลือกวันที่', 'โปรดระบุทั้งวันที่เริ่มต้นและวันที่สิ้นสุด', 'warning');
        }
    });

    // ส่งทั้งหมด (BC)
    document.getElementById('btnSendAll').addEventListener('click', async function () {
        const pendingRows = currentBcData.filter(canSendAll);
        const total = pendingRows.length;
        if (!total) {
            uiAlert('ไม่มีรายการ', 'ไม่พบรายการที่รอส่ง', 'info');
            return;
        }

        const isConfirmed = await uiConfirm('ยืนยันส่งทั้งหมดเข้า NAPPLUS',
            `ต้องการส่งผลตรวจเคมีในเลือด (BC) ทั้งหมด <b>${total}</b> รายการใช่หรือไม่?<br><small class="text-secondary">ระบบจะส่งข้อมูลผลตรวจไปยัง NAP Plus API ทีละรายการโดยอัตโนมัติ</small>`,
            { confirmText: 'ส่งทั้งหมดเข้า NAPPLUS', cancelText: 'ยกเลิก' });
        if (!isConfirmed) return;

        const progressHtml = `
          <div class="py-1">
            <div id="pgEmojiBc" class="display-6 mb-2 lh-1"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>
            <div id="pgStatusBc" class="fw-semibold text-body-emphasis mb-3">กำลังเตรียม...</div>
            <div class="progress mb-2">
              <div id="pgBarBc" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width:0%"></div>
            </div>
            <div id="pgPctBc" class="fs-3 fw-bold text-primary mb-1">0%</div>
            <div id="pgDetailBc" class="small text-secondary">รายการที่ 0 / ${total}</div>
          </div>`;

        // หน้าต่างแสดงความคืบหน้า เปิดค้างไว้จนส่งครบ (ปิดเองไม่ได้)
        uiLoading('กำลังส่งผลตรวจ BC', progressHtml);

        function setProgressBc(current, statusText, detailText) {
            const pct = total ? Math.round((current / total) * 100) : 0;
            const body = uiDialogBody();
            const bar = body.querySelector('#pgBarBc');
            const pctEl = body.querySelector('#pgPctBc');
            const stEl  = body.querySelector('#pgStatusBc');
            const dtEl  = body.querySelector('#pgDetailBc');
            if (bar)   bar.style.width = pct + '%';
            if (pctEl) pctEl.textContent = pct + '%';
            if (stEl && statusText) stEl.textContent = statusText;
            if (dtEl && detailText) dtEl.textContent = detailText;
        }

        let done = 0, skipped = 0, errors = 0;
        const failList = [];

        for (let i = 0; i < pendingRows.length; i++) {
            const rowData = pendingRows[i];
            const labReqId = rowData.LAB_REQUEST_ID || '';

            setProgressBc(i, 'กำลังส่งผล', `รายการที่ ${i+1} / ${total}`);

            const remark = rowData.remark.trim();
            const { send, skip } = splitResults(rowData, ITEM_KEYS, remark);
            // "ตรวจไม่ได้" ต้องยืนยันทีละใบ จึงไม่ส่งจากปุ่มนี้
            if (Object.keys(send).length === 0) {
                skipped++;
                failList.push(`เลขที่ใบส่งตรวจ ${labReqId}: ${Object.values(skip).includes(notReported) ? 'แล็บยังไม่รายงานผล' : 'ไม่มีผลที่ส่งได้ ถ้าตรวจไม่ได้ให้กรอกสาเหตุแล้วส่งทีละใบ'}`);
                continue;
            }

            try {
                const date = pickedDate(rowData);
                const res = await sendResult(rowData, send, remark, date);

                if (res && (res.RESULT === '1' || res.RESULT === 1)) {
                    markSent(rowData, send, remark, date);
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

        setProgressBc(total, 'เสร็จสิ้น!', `ครบทั้งหมด ${total} รายการ`);
        await new Promise(r => setTimeout(r, 600));

        updateBcKpiSummary(currentBcData);
        renderBcTable(currentBcData);

        // Bootstrap ไม่มี utility max-height จึงใส่ inline
        const failHtml = failList.length
            ? `<br><hr><div class="text-start overflow-auto small bg-danger-subtle rounded p-2">${failList.map(x=>`<i class="ti ti-alert-triangle fs-5 text-danger me-1" aria-hidden="true"></i>${escapeHtml(x)}`).join('<br>')}</div>`
            : '';

        // แทนเนื้อหาหน้าต่างความคืบหน้าด้วยสรุปผล (มีปุ่ม ตกลง)
        uiAlert(errors ? 'มีรายการผิดพลาด' : skipped ? 'มีรายการที่ข้าม' : 'ส่งครบแล้ว', `
                <div class="d-flex justify-content-center gap-4 mt-2 mb-3 small">
                    <div class="text-center"><div class="fs-4"><i class="ti ti-circle-check fs-1 text-success" aria-hidden="true"></i></div><div class="fw-bold text-success">${done}</div><div class="text-secondary">สำเร็จ</div></div>
                    <div class="text-center"><div class="fs-4"><i class="ti ti-player-skip-forward fs-1 text-warning" aria-hidden="true"></i></div><div class="fw-bold text-warning">${skipped}</div><div class="text-secondary">ข้าม</div></div>
                    <div class="text-center"><div class="fs-4"><i class="ti ti-circle-x fs-1 text-danger" aria-hidden="true"></i></div><div class="fw-bold text-danger">${errors}</div><div class="text-secondary">ผิดพลาด</div></div>
                </div>${failHtml}`, errors || skipped ? 'warning' : 'success');
    });

    // ปุ่มของแถวตามเลขที่ใบส่งตรวจ (ข้ามถ้าแถวนั้นไม่ได้แสดงอยู่)
    function setRowButton(labReqId, state) {
        const button = [...document.querySelectorAll('#labTable [data-request-id]')].find(b => b.dataset.requestId === String(labReqId));
        if (button) setActionBtnState(button, state);
    }

    // จำข้อความที่พิมพ์ไว้กับใบ เพราะตารางวาดใหม่เมื่อกดตัวกรอง
    document.getElementById('labTable').addEventListener('input', function (e) {
        const item = currentBcData.find(x => String(x.LAB_REQUEST_ID) === e.target.dataset.remark);
        if (!item) return;
        item.remark = e.target.value;
        updateBcKpiSummary(currentBcData);
        e.target.closest('tr').querySelector('[data-actions]').innerHTML = actionsHtml(item);
    });

    document.getElementById('labTable').addEventListener('change', function (e) {
        const item = currentBcData.find(x => String(x.LAB_REQUEST_ID) === e.target.dataset.testDate);
        if (!item) return;
        item.testDate = e.target.value;
        e.target.closest('tr').querySelector('[data-actions]').innerHTML = actionsHtml(item);
    });

    document.getElementById('labTable').addEventListener('click', async function (e) {
        const btn = e.target.closest('.btn-action-send, .btn-action-retry');
        if (!btn) return;
        const item = currentBcData.find(x => String(x.LAB_REQUEST_ID) === btn.dataset.requestId);
        const sent = item.raw_status === 'ตรวจ';
        const edited = btn.dataset.edit ? editedKeys(item) : [];
        const more = edited.length ? [] : missingKeys(item);
        const remark = edited.length ? item.napRemarks : item.remark.trim();
        const newDate = !edited.length && dateChanged(item);
        const newRemark = !edited.length && remarkChanged(item);
        const changed = newDate || newRemark;
        const date = edited.length ? resultDate(item) : pickedDate(item);
        // แก้สาเหตุหรือวันที่ต้องส่งผลเดิมทั้งใบไปด้วย เพราะ NAPPLUS เก็บสองค่านี้ไว้กับผลทุกรายการ
        if ((changed || edited.length) && (!item.napValues || new Set(item.napResults.map(r => r.RESULT_DATE)).size > 1)) {
            uiAlert('บันทึกไม่ได้', item.napValues ? 'ใบนี้มีวันที่ตรวจหลายวัน ให้แก้ในเว็บ NAPPLUS' : 'ดึงผลเดิมของใบนี้จาก NAPPLUS ไม่ได้ กรุณาค้นหาใหม่', 'warning');
            return;
        }
        const { send: fresh, skip } = splitResults(item, edited.length ? edited : sent ? more : ITEM_KEYS, remark);
        const send = changed ? { ...item.napValues, ...fresh } : fresh;
        const hasResult = Object.keys(send).length > 0;
        // มีผลแล้วแต่รอแล็บรายงาน ห้ามส่งเป็นตรวจไม่ได้
        if (!hasResult && ITEM_KEYS.some(k => item[k] === notReported)) {
            uiAlert('ยังส่งไม่ได้', 'แล็บยังไม่รายงานผลใน HOSxP ให้แล็บรายงานผลแล้วค้นหาใหม่', 'warning');
            return;
        }
        if (!hasResult && !remark) {
            uiAlert('ยังส่งไม่ได้', 'ใบนี้ไม่มีผลตรวจ ถ้าตรวจไม่ได้ ให้กรอกช่อง <b>สาเหตุที่ตรวจไม่ได้</b> ก่อนส่ง', 'warning');
            return;
        }

        const list = results => escapeHtml(Object.entries(results).map(([name, value]) => `${name} ${value}`).join(', '));
        const lines = [`เลขที่ใบส่งตรวจ: ${escapeHtml(item.LAB_REQUEST_ID)}`,
            `วันที่ตรวจที่จะส่ง: ${newDate ? `<b>${escapeHtml(formatThaiDate(napToIso(date)))}</b> (เดิม ${escapeHtml(formatThaiDate(napToIso(item.napDate)))})` : escapeHtml(formatThaiDate(napToIso(date)))}`,
            edited.length ? `แก้ผลใน NAPPLUS ให้ตรงกับ HOSxP: <b>${escapeHtml(Object.entries(send).map(([name, value]) => `${name} ${item.napValues[name]} → ${value}`).join(', '))}</b>`
                : !hasResult ? 'ส่งเป็น <b>ตรวจไม่ได้</b> ทั้งใบ ไม่มีผลตรวจ'
                : sent && !more.length ? `ผลเดิมใน NAPPLUS (ไม่เปลี่ยน): ${list(send)}` : `ผลที่ส่ง${sent ? 'เพิ่ม' : ''}: <b>${list(fresh)}</b>`];
        if (Object.keys(skip).length) lines.push(`ไม่ส่ง (ไม่ใช่ตัวเลขหรือยังไม่รายงาน): <b>${list(skip)}</b>`);
        if (newRemark) lines.push(`สาเหตุเดิม: ${escapeHtml(item.napRemarks || '-')}`, `สาเหตุใหม่: <b>${escapeHtml(remark || 'ลบออก')}</b>`);
        else if (remark) lines.push(`สาเหตุที่ตรวจไม่ได้: <b>${escapeHtml(remark)}</b>`);
        if (edited.length) lines.push('<small class="text-secondary">รายการอื่นไม่เปลี่ยน ไม่แน่ใจว่าค่าไหนถูก ให้ถามแล็บก่อน</small>');
        if (more.length) lines.push('<small class="text-secondary">ผลที่ส่งไปแล้วไม่เปลี่ยน</small>');
        // ไม่เห็นผลไม่ได้แปลว่าตรวจไม่ได้: เตือนก่อนส่งเป็นตรวจไม่ได้
        if (!hasResult && !item.HN) lines.push('<span class="text-danger-emphasis">ใบนี้ยังไม่มี HN จึงยังไม่รู้ว่า HOSxP มีผลหรือไม่</span>');
        if (!hasResult && item.nearestDate) lines.push(`<span class="text-danger-emphasis">HOSxP มีผลวันที่ ${escapeHtml(formatThaiDate(item.nearestDate))} ตรวจวันที่ในใบก่อน</span>`);
        const ok = await uiConfirm(edited.length ? 'แก้ผลใน NAPPLUS' : more.length ? 'ส่งผลเพิ่มเข้า NAPPLUS' : changed ? (!newDate ? 'บันทึกสาเหตุใน NAPPLUS' : newRemark ? 'แก้วันที่ตรวจและสาเหตุใน NAPPLUS' : 'แก้วันที่ตรวจใน NAPPLUS') : 'ยืนยันส่งผลเข้าระบบ NAP Plus?', lines.join('<br>'),
            { confirmText: edited.length ? 'แก้ไข' : more.length ? 'ส่งเพิ่ม' : changed ? 'บันทึก' : 'ยืนยัน', icon: !hasResult || edited.length ? 'warning' : 'question' });
        if (!ok) return;

        btn.disabled = true;
        try {
            const response = await sendResult(item, send, newRemark && !remark ? ' ' : remark, date,
                edited.length ? 'edit' : changed ? 'remark' : sent ? 'more' : 'send');
            if (response.RESULT === "1") {
                markSent(item, send, remark, date);
                updateBcKpiSummary(currentBcData);
                uiAlert('สำเร็จ!', escapeHtml(response.RESULT_MESSAGE || 'ส่งผลตรวจเรียบร้อยแล้ว'), 'success');
            } else {
                uiAlert('เกิดข้อผิดพลาด!', 'พบปัญหา: ' + escapeHtml(response.RESULT_MESSAGE || 'ไม่สามารถส่งผลตรวจได้'), 'error');
            }
        } catch (err) {
            uiAlert('เกิดข้อผิดพลาด!', 'ไม่สามารถส่งข้อมูลได้: ' + escapeHtml(err.data?.RESULT_MESSAGE || err.message), 'error');
        }
        const row = btn.closest('tr');
        setSelectHtml(row.querySelector('[data-nap-date]'), dateHtml(item));
        row.querySelector('[data-actions]').innerHTML = actionsHtml(item);
    });

});
