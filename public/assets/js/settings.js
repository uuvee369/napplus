document.addEventListener('DOMContentLoaded', function () {
  // แท็บ
  for (const tabButton of document.querySelectorAll('.settings-tab-btn')) tabButton.addEventListener('click', function () {
    // สลับ pane ให้ Bootstrap (data-bs-toggle="tab")
    // ปุ่มบันทึกซ่อนด้วย d-none (display แบบ inline แพ้ d-flex !important)
    const tab = this.dataset.tab;
    document.getElementById('mainSaveBtnArea').classList.toggle('d-none', ['permissions', 'naphn'].includes(tab)); // สิทธิ์และ HIS มีปุ่มบันทึกของตัวเอง จับคู่ NAP↔HN ไม่มีอะไรต้องบันทึก
    document.getElementById('permSaveArea').classList.toggle('d-none', tab !== 'permissions');
  });

  // เปิดแท็บตามชื่อใน URL
  const urlParams = new URLSearchParams(window.location.search);
  const activeTabParam = urlParams.get('tab');
  if (activeTabParam && document.getElementById('tab-' + activeTabParam)) {
    document.querySelector('.settings-tab-btn[data-tab="' + CSS.escape(activeTabParam) + '"]')?.click();
  }

  document.getElementById('btnReset').addEventListener('click', async function () {
    if (await uiConfirm('รีเซ็ตฟอร์ม?', 'จะคืนค่าทั้งหมดกลับเป็นที่บันทึกไว้ล่าสุด', { confirmText: 'รีเซ็ต' })) {
      location.reload();
    }
  });

  // ฟอร์มส่งไปที่ settings.php ตามปกติ ระหว่างรอแสดงหน้าต่างกำลังบันทึก
  document.getElementById('settingsForm').addEventListener('submit', () => uiLoading('กำลังบันทึกการตั้งค่า...'));

  // แท็บสิทธิ์ผู้ใช้
  const _currentUser  = window.PAGE.currentUser;
  const _initPerm     = window.PAGE.permUsers;   // array from PHP [{user_id, display_name, position_name, role}]
  let   _allOfficers  = [];   // [{officer_login_name, display_name, position_name}]
  // login -> ชื่อ, ตำแหน่ง, role
  const _selMap = new Map();
  const _selPosMap = new Map();
  const _selRoleMap = new Map();

  if (Array.isArray(_initPerm)) {
    _initPerm.forEach(u => {
      if (typeof u === 'object' && u !== null) {
        const uid = u.user_id || '';
        if (uid) {
          _selMap.set(uid, u.display_name || uid);
          if (u.position_name) _selPosMap.set(uid, u.position_name);
          const r = Object.hasOwn(window.PAGE.roles, u.role) ? u.role : 'staff';
          _selRoleMap.set(uid, r);
        }
      } else if (typeof u === 'string' && u) {
        _selMap.set(u, u);
        _selRoleMap.set(u, 'staff');
      }
    });
  }

  // เมื่อเปิดหน้าด้วยบัญชีแอดมินแรก ให้แสดงสิทธิ์ที่จะบันทึกจริง
  // บัญชีผู้ดูแลของ NapLab เป็น Admin อยู่แล้ว ไม่ใส่ในรายชื่อสิทธิ์ของผู้ใช้ HOSxP
  if (!window.PAGE.currentIsLocal) {
    if (!_selMap.has(_currentUser)) _selMap.set(_currentUser, _currentUser);
    if (!_selRoleMap.has(_currentUser)) _selRoleMap.set(_currentUser, 'admin');
  }

  // แผงผู้ได้รับสิทธิ์
  function renderGrantedPanel() {
    const panel = document.getElementById('permGrantedPanel');
    // รายการของ Tom Select อยู่ใต้ body ต้องลบทิ้งก่อนสร้างตารางใหม่
    panel.querySelectorAll('select.tomselected').forEach(el => el.tomselect.destroy());
    if (_selMap.size === 0) {
      panel.innerHTML =
        `<div class="alert alert-secondary mb-0" role="alert">
          <i class="ti ti-info-circle fs-4 me-1" aria-hidden="true"></i>
          ยังไม่ได้เลือกผู้ใช้
        </div>`;
      return;
    }

    const hasAdmin = [..._selRoleMap.values()].some(r => r === 'admin' || r === 'admin_full');
    const bannerHtml = hasAdmin ? '' : `
        <div class="alert alert-warning d-flex align-items-center gap-2 mb-4" role="alert">
          <i class="ti ti-bulb fs-2" aria-hidden="true"></i>
          <div><b>ขณะนี้ยังไม่มีการตั้ง Admin:</b> กรุณาเลือกผู้ดูแลระบบอย่างน้อยหนึ่งคนก่อนบันทึก</div>
        </div>
      `;

    const rows = [..._selMap].map(([login, name]) => {
      const isMe = login === _currentUser;
      const role = _selRoleMap.get(login) || 'staff';
      const attr = escapeHtml(login);
      return `
        <tr>
          <td>${escapeHtml(login)}${isMe ? ' <span class="badge bg-success-lt ms-1">คุณ</span>' : ''}</td>
          <td>${escapeHtml(name)}</td>
          <td class="text-secondary">${escapeHtml(_selPosMap.get(login) || '-')}</td>
          <td>
            <select class="form-select form-select-sm perm-role" data-login="${attr}" aria-label="สิทธิ์ของ ${attr}">
              ${Object.entries(window.PAGE.roles).map(([key, label]) =>
                  `<option value="${key}"${role === key ? ' selected' : ''}>${escapeHtml(label)}</option>`).join('')}
            </select>
          </td>
          <td class="w-1">${isMe ? '' : `<button type="button" class="btn btn-sm btn-ghost-danger perm-tag-remove" data-login="${attr}">ลบ</button>`}</td>
        </tr>`;
    }).join('');
    panel.innerHTML = bannerHtml + `
      <div class="card">
        <div class="table-responsive">
          <table aria-label="ผู้ที่ได้รับสิทธิ์เข้าใช้งานระบบ" class="table card-table table-vcenter text-nowrap">
            <thead><tr><th>Username</th><th>ชื่อ-สกุล</th><th>ตำแหน่ง</th><th>สิทธิ์</th><th class="w-1"></th></tr></thead>
            <tbody>${rows}</tbody>
          </table>
        </div>
      </div>`;
    initSelects(panel);
  }

  function updatePermCount() {
    const n = _selMap.size;
    let adminCount = 0;
    _selRoleMap.forEach(r => { if (r === 'admin' || r === 'admin_full') adminCount++; });

    if (n === 0) {
      document.getElementById('permCurrentCount').textContent = 'ยังไม่ได้เลือกผู้ใช้';
    } else {
      document.getElementById('permCurrentCount').textContent = `เลือกแล้ว ${n} คน (Admin ${adminCount} คน, User ${n - adminCount} คน)`;
    }
  }

  document.addEventListener('change', function (e) {
    if (!e.target.matches('.perm-role')) return;
    _selRoleMap.set(e.target.dataset.login, e.target.value);
    renderGrantedPanel();
    updatePermCount();
  });

  renderGrantedPanel();
  updatePermCount();

  // รายชื่อเจ้าหน้าที่จาก HIS (โหลดมาพร้อมหน้า)
  (function renderOfficers() {
    _allOfficers = window.PAGE.officers || [];

    _allOfficers.forEach(o => {
      if (o.position_name) {
        _selPosMap.set(o.officer_login_name, o.position_name);
      }
      if (_selMap.has(o.officer_login_name)) {
        _selMap.set(o.officer_login_name, o.display_name);
      }
    });
    renderGrantedPanel();

    let listHtml = '';
    // Selectable items ของ Tabler (list-group-selectable): คลิกทั้งแถวเพื่อติ๊ก แถวที่ติ๊กเป็นสี active
    _allOfficers.forEach(o => {
      const login = o.officer_login_name || '';
      const name  = o.display_name || login;
      const pos   = (o.position_name || '').trim();
      const isMe  = (login === _currentUser);
      const attr  = escapeHtml(login);
      listHtml += `
        <label class="list-group-item officer-row">
          <span class="list-group-item-media">
            <input type="checkbox" class="form-check-input list-group-selectable-check officer-chk m-0" id="chk_${attr}" value="${attr}"${_selMap.has(login) ? ' checked' : ''}${isMe ? ' disabled' : ''}>
          </span>
          <span class="list-group-item-content">
            <span class="list-group-item-title officer-display-name">${escapeHtml(name)}</span>
            <span class="list-group-item-description">${attr}${pos ? ' · ' + escapeHtml(pos) : ''}</span>
          </span>
          ${isMe ? '<span class="list-group-item-meta"><span class="badge bg-primary-lt">คุณ</span></span>' : ''}
        </label>`;
    });
    if (!listHtml) {
      listHtml = '<div class="text-secondary p-2">ไม่พบข้อมูลผู้ใช้</div>';
    }
    document.getElementById('officersList').innerHTML = listHtml;
    updatePermCount();
  })();

  document.getElementById('officerSearch').addEventListener('input', function () {
    const query = this.value.trim().toLowerCase();
    const rows = document.querySelectorAll('#officersList .officer-row');
    let matches = 0;
    for (const row of rows) {
      const visible = row.textContent.toLowerCase().includes(query);
      row.classList.toggle('d-none', !visible);
      if (visible) matches++;
    }
    document.getElementById('noOfficerMatches').classList.toggle('d-none', !query || matches > 0);
    if (query) tabler.Collapse.getOrCreateInstance('#officerChoices', { toggle: false }).show();
  });

  document.addEventListener('change', function (e) {
    const chk = e.target;
    if (!chk.matches('.officer-chk')) return;
    const login = chk.value;
    if (chk.checked) {
      const name = chk.closest('.officer-row').querySelector('.officer-display-name').textContent.trim() || login;
      _selMap.set(login, name);
      if (!_selRoleMap.has(login)) {
        _selRoleMap.set(login, 'staff');
      }
    } else {
      _selMap.delete(login);
      _selRoleMap.delete(login);
    }
    renderGrantedPanel();
    updatePermCount();
  });

  document.addEventListener('click', function (e) {
    const button = e.target.closest('.perm-tag-remove');
    if (!button) return;
    const login = button.dataset.login;
    _selMap.delete(login);
    _selRoleMap.delete(login);
    const chk = document.getElementById('chk_' + login);
    if (chk) chk.checked = false;
    renderGrantedPanel();
    updatePermCount();
  });

  document.getElementById('btnSavePermissions').addEventListener('click', function () {
    const saveButton = this;
    const selectedUsers = [];
    let adminCount = 0;
    let staffCount = 0;

    _selMap.forEach((name, login) => {
      const role = _selRoleMap.get(login) || 'staff';
      if (role === 'admin' || role === 'admin_full') adminCount++;
      else staffCount++;
      selectedUsers.push({
        user_id: login,
        display_name: name,
        position_name: _selPosMap.get(login) || '',
        role: role
      });
    });

    if (adminCount === 0) {
      uiAlert('กรุณาเลือกผู้ดูแลระบบอย่างน้อยหนึ่งคน', '', 'warning');
      return;
    }
    const confirmHtml = `จะบันทึกสิทธิ์ <b>${selectedUsers.length} ผู้ใช้</b><br><div class="mt-2 text-start p-2 small rounded border bg-body-tertiary"><i class="ti ti-crown fs-4 me-1" aria-hidden="true"></i>Admin: <b>${adminCount} คน</b><br><i class="ti ti-user fs-4 me-1" aria-hidden="true"></i>User: <b>${staffCount} คน</b></div>`;

    uiConfirm('ยืนยันการบันทึกสิทธิ์?', confirmHtml, { confirmText: 'บันทึก' }).then(function (ok) {
      if (!ok) return;
      saveButton.disabled = true;
      uiLoading('กำลังบันทึกสิทธิ์ผู้ใช้...');
      document.getElementById('permUsersJson').value = JSON.stringify(selectedUsers);
      document.getElementById('permForm').submit();
    });
  });
});

// จับคู่เลข NAP <-> HN (api/nap_hn_sync.php)
document.addEventListener('DOMContentLoaded', function () {
  const BATCH = 10; // ส่งให้เซิร์ฟเวอร์ดึงครั้งละ 10 คน เพื่อแสดงความคืบหน้าได้
  const call = body => requestJson('api/nap_hn_sync.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  const errorText = err => err?.data?.error || 'เชื่อมต่อไม่สำเร็จ';

  function showProgress(done, total, text) {
    document.getElementById('napHnProgress').classList.remove('d-none');
    document.querySelector('#napHnProgress .progress-bar').style.width = (total ? Math.round(done / total * 100) : 100) + '%';
    document.getElementById('napHnStatus').textContent = text;
  }

  document.getElementById('btnNapHnSync').addEventListener('click', async function () {
    const sessionId = document.getElementById('napHnSession').value.trim();
    if (!sessionId) {
      uiAlert('ยังไม่ได้ใส่ JSESSIONID', 'คัดลอกค่า JSESSIONID จากเว็บ NAPPLUS ที่ล็อกอินอยู่มาวางก่อน', 'warning');
      return;
    }
    const syncButton = this;
    syncButton.disabled = true;
    let saved = 0, noHn = 0;
    try {
      showProgress(0, 0, 'กำลังดึงรายการใบส่งตรวจจาก NAP API...');
      const { pending } = await call({ action: 'pending', days: Number(document.getElementById('napHnDays').value) || 365 });
      if (!pending.length) {
        showProgress(1, 1, 'ไม่มีผู้ป่วยใหม่ที่ต้องจับคู่');
        uiToast('ข้อมูลเป็นปัจจุบันแล้ว ไม่มีผู้ป่วยใหม่', 'info');
        return;
      }
      for (let i = 0; i < pending.length; i += BATCH) {
        showProgress(i, pending.length, `กำลังดึง ${i.toLocaleString('th-TH')} / ${pending.length.toLocaleString('th-TH')} คน`);
        const res = await call({ action: 'fetch', session_id: sessionId, items: pending.slice(i, i + BATCH) });
        saved += res.saved; noHn += res.no_hn;
        if (res.expired) {
          showProgress(i, pending.length, `หยุดที่ ${i} / ${pending.length} คน`);
          uiAlert('Session ของ NAPPLUS หมดอายุ',
            `บันทึกไปแล้ว <b>${saved}</b> คน<br>ล็อกอินเว็บ NAPPLUS ใหม่ คัดลอก JSESSIONID ใหม่ แล้วกดดึงอีกครั้ง ระบบจะทำต่อจากที่ค้าง`, 'warning');
          return;
        }
      }
      showProgress(1, 1, 'เสร็จแล้ว');
      uiAlert('ดึงข้อมูลเสร็จแล้ว', `บันทึกคู่ใหม่ <b>${saved}</b> คน<br>NAPPLUS ไม่มี HN <b>${noHn}</b> คน`, 'success');
    } catch (err) {
      uiAlert('ดึงข้อมูลไม่สำเร็จ', escapeHtml(errorText(err)), 'error');
    } finally {
      syncButton.disabled = false;
      document.getElementById('napHnSession').value = ''; // ไม่เก็บค่า session ไว้ในหน้า
    }
  });
});

// เลือกรหัสแล็บจาก HOSxP ด้วย Tom Select
document.addEventListener('DOMContentLoaded', function () {
  const items = new Map((window.PAGE.labItems || []).map(i => [String(i.code), { ...i, code: String(i.code) }]));
  const label = i => `${escapeHtml(i.name)} <span class="text-secondary">${escapeHtml(i.code)}</span>`
    + (i.active ? '' : ' <span class="badge bg-warning-lt">ปิดใช้งาน</span>')
    + (i.missing ? ' <span class="badge bg-danger-lt">ไม่มีใน HOSxP</span>' : '');

  for (const select of document.querySelectorAll('[data-lab-select]')) {
    const field = select.closest('[data-lab-field]');
    const input = field.querySelector('input[type="hidden"]');
    const saved = input.value.split(/[,\s]+/).filter(Boolean);
    // รหัสที่บันทึกไว้แสดงเสมอเพื่อให้เอาออกได้: ที่ปิดใช้งาน และที่ไม่มีใน HOSxP แล้ว (ติดป้าย)
    // ต่อ HOSxP ไม่ได้ (items ว่าง) ยังแสดงรหัสที่บันทึกไว้ แต่ไม่ติดป้าย เพราะไม่รู้ว่ามีหรือไม่
    // สำเนาต่อช่อง: Tom Select เก็บรายการที่แสดงแล้วไว้ในข้อมูล ถ้าใช้ร่วมกัน ช่องหนึ่งจะได้รายการที่อีกช่องสร้าง
    const options = [
      ...[...items.values()].filter(i => i.active || saved.includes(i.code)).map(i => ({ ...i })),
      ...saved.filter(code => !items.has(code)).map(code => ({ code, name: '', active: 1, missing: items.size > 0 })),
    ].sort((a, b) => saved.includes(b.code) - saved.includes(a.code)); // ที่เลือกไว้อยู่บนสุด (dropdown แสดง 50 รายการแรก)
    const byCode = new Map(options.map(o => [o.code, o]));

    // ติ๊กเข้า/ออกใน dropdown ช่องไว้ค้นหาอย่างเดียว รายการที่เลือกเรียงเลข 1 2 3 ข้างใต้
    const renderList = codes => {
      const picked = codes.map(code => byCode.get(code)).filter(Boolean);
      field.querySelector('[data-lab-list]').innerHTML = picked.length
        ? `<ol class="list-group list-group-numbered list-group-sm">${picked.map(i => `<li class="list-group-item">${label(i)}</li>`).join('')}</ol>`
        : '<div class="text-secondary">ยังไม่ได้เลือก</div>';
    };

    new TomSelect(select, {
      copyClassesToDropdown: false,
      options,
      items: saved,
      valueField: 'code',
      labelField: 'name',
      searchField: ['name', 'code'],
      maxItems: null,
      plugins: ['checkbox_options'],
      hideSelected: false,
      render: {
        option: i => `<div>${label(i)}</div>`,
        item: () => '<div class="d-none"></div>',
        no_results: () => '<div class="no-results">ไม่พบรายการที่ตรงกัน</div>',
      },
      onChange(value) {
        const codes = [].concat(value).filter(Boolean);
        input.value = codes.join(',');
        renderList(codes);
      },
    });
    renderList(saved);
  }
});
