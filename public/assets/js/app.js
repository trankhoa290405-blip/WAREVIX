(function () {
  'use strict';

  /* ---------- Sidebar ---------- */
  const sidebar = document.getElementById('wmsSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const openBtn = document.getElementById('sidebarToggleBtn');
  const closeBtn = document.getElementById('sidebarCloseBtn');
  const openSidebar = () => { sidebar?.classList.add('open'); backdrop?.classList.add('show'); };
  const closeSidebar = () => { sidebar?.classList.remove('open'); backdrop?.classList.remove('show'); };
  openBtn?.addEventListener('click', openSidebar);
  closeBtn?.addEventListener('click', closeSidebar);
  backdrop?.addEventListener('click', closeSidebar);

  /* ---------- Utilities ---------- */
  window.wmsEsc = function (s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  };

  window.wmsFormatVnd = function (val) {
    const num = Number(val) || 0;
    return num.toLocaleString('vi-VN') + ' ₫';
  };
  window.wmsFormatNumber = function (val) {
    const num = Number(val) || 0;
    return num.toLocaleString('vi-VN');
  };
  window.wmsFormatDateTime = function (s) {
    if (!s) return '—';
    const d = new Date(String(s).replace(' ', 'T') + 'Z');
    if (isNaN(d.getTime())) return s;
    try {
      return d.toLocaleString('vi-VN', { timeZone: 'Asia/Ho_Chi_Minh', hour12: false });
    } catch (e) { return d.toLocaleString('vi-VN'); }
  };

  window.wmsExportTable = function (tableId, filename) {
    const table = document.getElementById(tableId);
    if (!table) return;
    if (typeof XLSX !== 'undefined') {
      const wb = XLSX.utils.table_to_book(table, { sheet: 'Data', raw: false });
      XLSX.writeFile(wb, filename.endsWith('.xlsx') ? filename : filename + '.xlsx');
      return;
    }
    const rows = Array.from(table.querySelectorAll('tr')).map((tr) =>
      Array.from(tr.querySelectorAll('th,td')).map((td) => '"' + (td.innerText || '').replace(/"/g, '""').trim() + '"').join(',')
    );
    const blob = new Blob(['\uFEFF' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename.replace(/\.xlsx$/i, '') + '.csv';
    a.click();
    URL.revokeObjectURL(a.href);
  };

  /* ---------- Dynamic rows ---------- */
  window.wmsAddRow = function (containerId, tplId) {
    const tbody = document.getElementById(containerId);
    const tpl = document.getElementById(tplId);
    if (!tbody || !tpl) return null;
    const frag = tpl.content.cloneNode(true);
    tbody.appendChild(frag);
    return tbody.lastElementChild;
  };

  /* ---------- Image preview ---------- */
  window.wmsPreviewImage = function (input, previewId) {
    const img = document.getElementById(previewId);
    if (!img || !input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = (e) => { img.src = e.target.result; img.classList.remove('d-none'); };
    reader.readAsDataURL(input.files[0]);
  };

  /* ---------- Signature pads ---------- */
  function initSignaturePad(canvas) {
    if (canvas.dataset.sigReady) return;
    canvas.dataset.sigReady = '1';
    const ctx = canvas.getContext('2d');
    let drawing = false;
    let hasInk = false;
    let last = null;

    function reset() {
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.lineWidth = 2.4;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
      ctx.strokeStyle = '#0f172a';
      hasInk = false;
    }
    reset();

    function pos(e) {
      const rect = canvas.getBoundingClientRect();
      const sx = canvas.width / rect.width;
      const sy = canvas.height / rect.height;
      return { x: (e.clientX - rect.left) * sx, y: (e.clientY - rect.top) * sy };
    }
    canvas.addEventListener('pointerdown', (e) => {
      e.preventDefault();
      drawing = true;
      hasInk = true;
      last = pos(e);
      try { canvas.setPointerCapture(e.pointerId); } catch (_) {}
      ctx.beginPath();
      ctx.moveTo(last.x, last.y);
      ctx.lineTo(last.x + 0.1, last.y + 0.1);
      ctx.stroke();
    });
    canvas.addEventListener('pointermove', (e) => {
      if (!drawing) return;
      e.preventDefault();
      const p = pos(e);
      ctx.beginPath();
      ctx.moveTo(last.x, last.y);
      ctx.lineTo(p.x, p.y);
      ctx.stroke();
      last = p;
    });
    const end = () => { drawing = false; };
    canvas.addEventListener('pointerup', end);
    canvas.addEventListener('pointercancel', end);
    canvas.addEventListener('pointerleave', end);

    canvas._wmsReset = reset;
    canvas._wmsHasInk = () => hasInk;

    const form = canvas.closest('form');
    if (form && canvas.dataset.input) {
      if (!form._wmsSigBound) {
        form._wmsSigBound = true;
        form.addEventListener('submit', () => {
          form.querySelectorAll('.wms-sig-pad[data-input]').forEach((cv) => {
            const target = document.querySelector(cv.dataset.input);
            if (!target) return;
            target.value = cv._wmsHasInk && cv._wmsHasInk() ? cv.toDataURL('image/png') : '';
          });
        });
      }
    }
  }

  function initSignatures(root) {
    (root || document).querySelectorAll('.wms-sig-pad').forEach(initSignaturePad);
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-clear-sig]');
    if (!btn) return;
    const scope = btn.closest('.wms-sig-wrap')?.parentElement || btn.closest('form') || document;
    scope.querySelectorAll('.wms-sig-pad').forEach((cv) => {
      if (cv._wmsReset) cv._wmsReset();
      if (cv.dataset.input) {
        const target = document.querySelector(cv.dataset.input);
        if (target) target.value = '';
      }
    });
  });

  /* ---------- Dashboard charts ---------- */
  function initDashboard() {
    const data = window.WMS_DASHBOARD;
    if (!data || typeof Chart === 'undefined') return;
    const flow = document.getElementById('chartFlow');
    if (flow) {
      new Chart(flow, {
        type: 'line',
        data: {
          labels: data.labels || [],
          datasets: [
            { label: 'Giá trị nhập', data: data.inbound || [], borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,0.10)', fill: true, tension: 0.35, pointRadius: 2, borderWidth: 2 },
            { label: 'Giá trị xuất', data: data.outbound || [], borderColor: '#f59e0b', backgroundColor: 'rgba(245,158,11,0.10)', fill: true, tension: 0.35, pointRadius: 2, borderWidth: 2 }
          ]
        },
        options: {
          responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
          plugins: { legend: { position: 'top', labels: { usePointStyle: true, boxWidth: 8, font: { size: 11 } } },
            tooltip: { callbacks: { label: (c) => c.dataset.label + ': ' + window.wmsFormatVnd(c.parsed.y) } } },
          scales: { y: { beginAtZero: true, ticks: { callback: (v) => Number(v).toLocaleString('vi-VN'), font: { size: 11 } }, grid: { color: '#eef2f7' } },
            x: { grid: { display: false }, ticks: { font: { size: 11 }, maxTicksLimit: 14 } } }
        }
      });
    }
    const cat = document.getElementById('chartCategory');
    if (cat && (data.catLabels || []).length) {
      const palette = ['#2563eb', '#0891b2', '#059669', '#d97706', '#dc2626', '#7c3aed', '#db2777', '#64748b'];
      new Chart(cat, {
        type: 'doughnut',
        data: { labels: data.catLabels, datasets: [{ data: data.catQty, backgroundColor: palette, borderWidth: 2, borderColor: '#fff' }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '62%',
          plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, font: { size: 11 } } },
            tooltip: { callbacks: { label: (c) => c.label + ': ' + window.wmsFormatNumber(c.parsed) } } } }
      });
    }
  }

  /* ---------- Barcode / QR scanner modal ---------- */
  function initScanner() {
    const modalEl = document.getElementById('scannerModal');
    if (!modalEl) return;
    const input = document.getElementById('scannerManualInput');
    const btn = document.getElementById('scannerLookupBtn');
    const result = document.getElementById('scannerResult');
    const camEl = document.getElementById('scannerCamera');
    let qr = null;
    let scanning = false;

    function renderProduct(p) {
      if (!p) return;
      const img = p.image_path ? '<img src="/' + window.wmsEsc(p.image_path) + '" class="wms-thumb-lg me-2" alt="">' : '';
      result.innerHTML =
        '<div class="wms-card p-3 d-flex align-items-center gap-2">' + img +
        '<div class="min-w-0 flex-grow-1"><div class="fw-bold">' + window.wmsEsc(p.product_name) + '</div>' +
        '<div class="small text-secondary">' + window.wmsEsc(p.sku) + ' · ' + window.wmsEsc(p.unit || '') + '</div>' +
        '<div class="small mt-1">Giá bán: <strong>' + window.wmsFormatVnd(p.sale_price) + '</strong></div></div>' +
        '<a href="/products/' + Number(p.product_id) + '" class="btn btn-sm btn-primary flex-shrink-0">Xem chi tiết</a></div>';
    }

    function lookup(code) {
      code = String(code || '').trim();
      if (!code) return;
      result.innerHTML = '<div class="text-center text-secondary small py-3"><div class="spinner-border spinner-border-sm me-1"></div>Đang tìm...</div>';
      fetch('/api/products/lookup?code=' + encodeURIComponent(code), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then((r) => r.json())
        .then((j) => {
          if (j.ok && j.product) { renderProduct(j.product); }
          else { result.innerHTML = '<div class="alert alert-warning mb-0 py-2 small"><i class="bi bi-exclamation-triangle me-1"></i>' + window.wmsEsc(j.error || 'Không tìm thấy sản phẩm.') + '</div>'; }
        })
        .catch(() => { result.innerHTML = '<div class="alert alert-danger mb-0 py-2 small">Lỗi kết nối máy chủ.</div>'; });
    }

    btn?.addEventListener('click', () => lookup(input?.value));
    input?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); lookup(input.value); } });

    function startCamera() {
      if (scanning || typeof Html5Qrcode === 'undefined' || !camEl) return;
      try {
        qr = new Html5Qrcode('scannerCamera');
        scanning = true;
        qr.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 220, height: 220 } },
          (text) => {
            if (text) { stopCamera(); lookup(text); }
          },
          () => {}
        ).catch(() => { scanning = false; if (camEl) camEl.innerHTML = ''; });
      } catch (e) { scanning = false; }
    }
    function stopCamera() {
      if (!qr || !scanning) return;
      scanning = false;
      try { qr.stop().then(() => qr.clear()).catch(() => {}); } catch (e) {}
      qr = null;
    }

    modalEl.addEventListener('shown.bs.modal', () => {
      startCamera();
      input?.focus();
    });
    modalEl.addEventListener('hidden.bs.modal', () => {
      stopCamera();
      if (camEl) camEl.innerHTML = '';
      if (result) result.innerHTML = '';
      if (input) input.value = '';
    });
    document.getElementById('scannerOpenBtn')?.addEventListener('click', () => {
      if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
  }

  /* ---------- Support chat widget ---------- */
  function initChat() {
    const fab = document.getElementById('chatFab');
    const panel = document.getElementById('chatPanel');
    const body = document.getElementById('chatBody');
    const closeBtn = document.getElementById('chatCloseBtn');
    if (!fab || !panel || !body) return;
    const csrf = window.WMS_CSRF || document.querySelector('meta[name="csrf-token"]')?.content || '';
    let currentTicket = null;
    let pollTimer = null;

    const jsonHeaders = { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf };

    function priorityBadge(p) {
      return { low: 'badge-soft-slate', normal: 'badge-soft-info', high: 'badge-soft-warning', urgent: 'badge-soft-danger' }[p] || 'badge-soft-slate';
    }
    function statusBadge(s) {
      return { open: 'badge-soft-primary', pending: 'badge-soft-warning', in_progress: 'badge-soft-info', resolved: 'badge-soft-success', closed: 'badge-soft-slate' }[s] || 'badge-soft-slate';
    }
    function statusLabel(s) {
      return { open: 'Mới', pending: 'Chờ phản hồi', in_progress: 'Đang xử lý', resolved: 'Đã giải quyết', closed: 'Đã đóng' }[s] || s;
    }

    function showList() {
      currentTicket = null;
      body.innerHTML = '<div class="text-center text-secondary small py-4"><div class="spinner-border spinner-border-sm"></div> Đang tải...</div>';
      fetch('/api/support/tickets', { headers: jsonHeaders })
        .then((r) => r.json())
        .then((j) => {
          if (!j.ok) { body.innerHTML = '<div class="alert alert-danger small">' + window.wmsEsc(j.error || 'Không thể tải.') + '</div>'; return; }
          let html = '<button type="button" class="btn btn-primary btn-sm w-100 mb-3" id="chatNewBtn"><i class="bi bi-plus-lg me-1"></i>Gửi yêu cầu hỗ trợ mới</button>';
          if (!j.tickets.length) {
            html += '<div class="text-center text-secondary py-4"><i class="bi bi-chat-square-text fs-1 d-block mb-2"></i>Chưa có yêu cầu nào.<br>Hãy gửi yêu cầu để được hỗ trợ.</div>';
          } else {
            html += j.tickets.map((t) =>
              '<a class="wms-chat-ticket-item" data-ticket="' + Number(t.ticket_id) + '">' +
                '<div class="d-flex justify-content-between gap-2"><span class="fw-semibold text-truncate">' + window.wmsEsc(t.subject) + '</span>' +
                '<span class="wms-badge ' + statusBadge(t.status) + '">' + window.wmsEsc(statusLabel(t.status)) + '</span></div>' +
                '<div class="small text-secondary mt-1">' + window.wmsEsc(t.ticket_code) + ' · ' + window.wmsEsc(t.category) + '</div>' +
                (t.last_message ? '<div class="small text-dark mt-1 text-truncate">' + window.wmsEsc(t.last_message) + '</div>' : '') +
              '</a>'
            ).join('');
          }
          body.innerHTML = html;
          document.getElementById('chatNewBtn')?.addEventListener('click', showCreateForm);
          body.querySelectorAll('.wms-chat-ticket-item').forEach((el) => {
            el.addEventListener('click', () => openTicket(Number(el.dataset.ticket)));
          });
        })
        .catch(() => { body.innerHTML = '<div class="alert alert-danger small">Lỗi kết nối.</div>'; });
    }

    function showCreateForm() {
      currentTicket = null;
      body.innerHTML =
        '<div class="fw-semibold mb-2"><i class="bi bi-pencil-square text-primary me-1"></i>Tạo yêu cầu hỗ trợ</div>' +
        '<div class="mb-2"><input class="form-control form-control-sm" id="chatSubject" placeholder="Tiêu đề ngắn gọn *" maxlength="200"></div>' +
        '<div class="row g-2 mb-2"><div class="col-6"><select class="form-select form-select-sm" id="chatCategory">' +
          '<option value="general">Chung</option><option value="inventory">Tồn kho</option><option value="inbound">Nhập kho</option>' +
          '<option value="outbound">Xuất kho</option><option value="transfer">Chuyển kho</option><option value="account">Tài khoản</option><option value="bug">Báo lỗi</option></select></div>' +
          '<div class="col-6"><select class="form-select form-select-sm" id="chatPriority"><option value="low">Thấp</option><option value="normal" selected>Bình thường</option><option value="high">Cao</option><option value="urgent">Khẩn cấp</option></select></div></div>' +
        '<div class="mb-2"><textarea class="form-control form-control-sm" id="chatMessage" rows="3" placeholder="Mô tả chi tiết vấn đề... *"></textarea></div>' +
        '<div class="mb-2"><input type="file" class="form-control form-control-sm" id="chatFile"></div>' +
        '<div id="chatFormAlert" class="small mb-2"></div>' +
        '<div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-light" id="chatBackBtn">Quay lại</button>' +
        '<button type="button" class="btn btn-sm btn-primary flex-grow-1" id="chatSendNewBtn"><i class="bi bi-send me-1"></i>Gửi yêu cầu</button></div>';
      document.getElementById('chatBackBtn')?.addEventListener('click', showList);
      document.getElementById('chatSendNewBtn')?.addEventListener('click', () => {
        const subject = document.getElementById('chatSubject').value.trim();
        const message = document.getElementById('chatMessage').value.trim();
        const alertEl = document.getElementById('chatFormAlert');
        if (!subject || !message) { alertEl.innerHTML = '<span class="text-danger">Vui lòng nhập tiêu đề và nội dung.</span>'; return; }
        const fd = new FormData();
        fd.set('csrf', csrf);
        fd.set('subject', subject);
        fd.set('message', message);
        fd.set('category', document.getElementById('chatCategory').value);
        fd.set('priority', document.getElementById('chatPriority').value);
        const file = document.getElementById('chatFile').files[0];
        if (file) fd.set('attachment', file);
        const btnEl = document.getElementById('chatSendNewBtn');
        btnEl.disabled = true;
        fetch('/api/support/tickets', { method: 'POST', body: fd, headers: jsonHeaders })
          .then((r) => r.json())
          .then((j) => {
            if (j.ok) { openTicket(j.ticket_id); }
            else { alertEl.innerHTML = '<span class="text-danger">' + window.wmsEsc(j.error || 'Không thể gửi.') + '</span>'; btnEl.disabled = false; }
          })
          .catch(() => { alertEl.innerHTML = '<span class="text-danger">Lỗi kết nối.</span>'; btnEl.disabled = false; });
      });
    }

    function openTicket(id) {
      currentTicket = id;
      body.innerHTML = '<div class="text-center text-secondary small py-4"><div class="spinner-border spinner-border-sm"></div> Đang tải...</div>';
      fetch('/api/support/tickets/' + id, { headers: jsonHeaders })
        .then((r) => r.json())
        .then((j) => {
          if (!j.ok) { showList(); return; }
          renderTicket(j.ticket, j.messages || [], j.attachments || []);
        })
        .catch(() => { body.innerHTML = '<div class="alert alert-danger small">Lỗi kết nối.</div>'; });
    }

    function renderTicket(ticket, messages, attachments) {
      const closed = ticket.status === 'closed';
      const attHtml = attachments.length
        ? '<div class="mb-2 d-flex flex-wrap gap-1">' + attachments.map((a) =>
            '<a href="/' + window.wmsEsc(a.file_path) + '" target="_blank" class="badge bg-light text-dark border text-decoration-none"><i class="bi bi-paperclip me-1"></i>' + window.wmsEsc(a.file_name) + '</a>').join('') + '</div>'
        : '';
      let html =
        '<div class="d-flex justify-content-between align-items-center mb-2">' +
          '<button type="button" class="btn btn-sm btn-light" id="chatListBtn"><i class="bi bi-arrow-left me-1"></i>Danh sách</button>' +
          '<span class="wms-badge ' + statusBadge(ticket.status) + '">' + window.wmsEsc(statusLabel(ticket.status)) + '</span>' +
        '</div>' +
        '<div class="fw-semibold">' + window.wmsEsc(ticket.subject) + '</div>' +
        '<div class="small text-secondary mb-2">' + window.wmsEsc(ticket.ticket_code) + ' · ' + window.wmsEsc(ticket.category) + '</div>' +
        attHtml +
        '<div class="wms-chat-thread" id="chatMessages" style="max-height:none">' +
          messages.map((m) => {
            const bot = Number(m.is_bot) === 1;
            const mine = !bot && Number(m.sender_id) === Number(window.WMS_USER_ID || 0);
            const cls = bot ? 'wms-msg-bot' : (mine ? 'wms-msg-staff' : 'wms-msg-user');
            const who = bot ? '<i class="bi bi-robot me-1"></i>Trợ lý tự động' : '<i class="bi bi-person-circle me-1"></i>' + window.wmsEsc(m.sender_name || 'Người dùng');
            return '<div class="wms-msg ' + cls + '"><div class="wms-msg-meta">' + who + ' <span class="ms-2">' + window.wmsEsc(window.wmsFormatDateTime(m.created_at)) + '</span></div>' +
              '<div class="wms-msg-bubble">' + window.wmsEsc(m.message) + '</div></div>';
          }).join('') +
        '</div>' +
        '<div id="chatReplyArea" class="mt-2 pt-2 border-top">' +
          (closed
            ? '<div class="small text-secondary mb-2"><i class="bi bi-lock me-1"></i>Ticket đã đóng. Gửi tin nhắn mới để mở lại.</div>'
            : '') +
          '<div class="mb-2"><textarea class="form-control form-control-sm" id="chatReplyInput" rows="2" placeholder="Nhập tin nhắn..."></textarea></div>' +
          '<div class="d-flex gap-2 align-items-center">' +
            '<input type="file" class="form-control form-control-sm" id="chatReplyFile" style="max-width:160px">' +
            '<button type="button" class="btn btn-sm btn-primary flex-grow-1" id="chatReplySend"><i class="bi bi-send me-1"></i>Gửi</button>' +
            (!closed ? '<button type="button" class="btn btn-sm btn-outline-secondary" id="chatCloseTicket" title="Đóng ticket"><i class="bi bi-x-circle"></i></button>' : '') +
          '</div>' +
          '<div id="chatReplyAlert" class="small mt-1"></div>' +
        '</div>';
      body.innerHTML = html;
      body.scrollTop = body.scrollHeight;
      const msgBox = document.getElementById('chatMessages');
      if (msgBox) msgBox.scrollTop = msgBox.scrollHeight;

      document.getElementById('chatListBtn')?.addEventListener('click', showList);
      document.getElementById('chatReplyArea')?.querySelector('#chatMessages');
      // Move reply area outside the scrollable messages for easier typing
      const replyArea = document.getElementById('chatReplyArea');
      const thread = document.getElementById('chatMessages');
      if (replyArea && thread && thread.parentElement === body) {
        thread.style.maxHeight = '340px';
        thread.style.overflowY = 'auto';
      }
      document.getElementById('chatReplySend')?.addEventListener('click', () => {
        const text = document.getElementById('chatReplyInput').value.trim();
        const alertEl = document.getElementById('chatReplyAlert');
        if (!text) { alertEl.innerHTML = '<span class="text-danger">Nhập nội dung tin nhắn.</span>'; return; }
        const fd = new FormData();
        fd.set('csrf', csrf);
        fd.set('message', text);
        const file = document.getElementById('chatReplyFile').files[0];
        if (file) fd.set('attachment', file);
        const btnEl = document.getElementById('chatReplySend');
        btnEl.disabled = true;
        fetch('/api/support/tickets/' + ticket.ticket_id + '/messages', { method: 'POST', body: fd, headers: jsonHeaders })
          .then((r) => r.json())
          .then((j) => {
            if (j.ok) { openTicket(Number(ticket.ticket_id)); }
            else { alertEl.innerHTML = '<span class="text-danger">' + window.wmsEsc(j.error || 'Không thể gửi.') + '</span>'; btnEl.disabled = false; }
          })
          .catch(() => { alertEl.innerHTML = '<span class="text-danger">Lỗi kết nối.</span>'; btnEl.disabled = false; });
      });
      document.getElementById('chatReplyInput')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) document.getElementById('chatReplySend')?.click();
      });
      document.getElementById('chatCloseTicket')?.addEventListener('click', () => {
        if (!confirm('Đóng ticket này?')) return;
        const fd = new FormData();
        fd.set('csrf', csrf);
        fetch('/api/support/tickets/' + ticket.ticket_id + '/close', { method: 'POST', body: fd, headers: jsonHeaders })
          .then((r) => r.json())
          .then((j) => { if (j.ok) openTicket(Number(ticket.ticket_id)); });
      });
    }

    function openPanel() {
      panel.classList.remove('d-none');
      document.getElementById('chatBadge')?.classList.add('d-none');
      if (!currentTicket) showList();
      else openTicket(currentTicket);
    }
    function closePanel() {
      panel.classList.add('d-none');
      if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }
    fab.addEventListener('click', () => { panel.classList.contains('d-none') ? openPanel() : closePanel(); });
    closeBtn?.addEventListener('click', closePanel);
  }

  /* ---------- Boot ---------- */
  document.addEventListener('DOMContentLoaded', function () {
    initSignatures(document);
    initDashboard();
    initScanner();
    initChat();
  });
})();
