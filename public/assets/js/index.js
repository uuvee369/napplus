// การ์ดงานค้างเดือนนี้: นับจาก api/stats.php ตัวเดียวกับหน้าสถิติการส่งผล
(async function () {
    const box = document.getElementById('pendingCards');
    const show = (key, count, detail) => {
        const col = box.querySelector(`[data-pending="${key}"]`);
        col.classList.remove('placeholder-glow');
        col.querySelector('[data-count]').textContent = count;
        col.querySelector('[data-detail]').textContent = detail;
    };
    try {
        const res = await postJson('api/stats.php', { start_date: box.dataset.start, end_date: box.dataset.end, lab_type: 'all', summary_only: '1' });
        if (!res.success) throw new Error(res.error || '');
        for (const key of ['hiv', 'bc']) {
            const s = res.summary[key];
            show(key, s.pending.toLocaleString() + ' รายการ', `เดือนนี้ส่งแล้ว ${s.sent.toLocaleString()} จาก ${s.total.toLocaleString()} รายการ · ตรวจสอบไม่ได้ ${s.unknown.toLocaleString()} รายการ`);
        }
    } catch (e) {
        for (const key of ['hiv', 'bc']) show(key, '-', e.message || 'โหลดตัวเลขไม่ได้ ลองเปิดหน้าใหม่อีกครั้ง');
    }
})();
