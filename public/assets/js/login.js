// ระหว่างรอตรวจรหัสกับ HOSxP ให้ปุ่มหมุน (btn-loading ของ Tabler) และกดซ้ำไม่ได้
const loginButton = document.querySelector('#loginForm [type="submit"]');
document.getElementById('loginForm').addEventListener('submit', () => {
    loginButton.classList.add('btn-loading');
    loginButton.disabled = true;
});
// กดย้อนกลับมาหน้านี้ เบราว์เซอร์อาจคืนหน้าเดิมที่ปุ่มยังหมุนอยู่
window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    loginButton.classList.remove('btn-loading');
    loginButton.disabled = false;
});
