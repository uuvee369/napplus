// ใช้ปุ่มเดียวกันในหน้าเข้าสู่ระบบ ตั้งค่าครั้งแรก และตั้งค่าระบบ
document.addEventListener('click', event => {
    const button = event.target.closest('button[data-password-toggle]');
    if (!button) return;

    const input = button.closest('.input-group').querySelector('input');
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(visible));
    button.querySelector('i').className = visible ? 'ti ti-eye' : 'ti ti-eye-off';
});
