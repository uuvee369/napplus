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
        const res = await fetch('api/stats.php', {
            method: 'POST',
            body: new URLSearchParams({ start_date: box.dataset.start, end_date: box.dataset.end, lab_type: 'all' })
        }).then(r => r.json());
        if (!res.success) throw new Error(res.error || '');
        for (const key of ['hiv', 'pcr', 'bc']) {
            const s = res.summary[key];
            show(key, s.pending.toLocaleString() + ' รายการ', `เดือนนี้ส่งแล้ว ${s.sent.toLocaleString()} จาก ${s.total.toLocaleString()} รายการ`);
        }
    } catch (e) {
        for (const key of ['hiv', 'pcr', 'bc']) show(key, '-', e.message || 'โหลดตัวเลขไม่ได้ ลองเปิดหน้าใหม่อีกครั้ง');
    }
})();
