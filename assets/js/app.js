(function () {
  const sidebar = document.getElementById('wmsSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const openBtn = document.getElementById('sidebarToggleBtn');
  const closeBtn = document.getElementById('sidebarCloseBtn');

  function openSidebar() {
    sidebar?.classList.add('open');
    backdrop?.classList.add('show');
  }
  function closeSidebar() {
    sidebar?.classList.remove('open');
    backdrop?.classList.remove('show');
  }
  openBtn?.addEventListener('click', openSidebar);
  closeBtn?.addEventListener('click', closeSidebar);
  backdrop?.addEventListener('click', closeSidebar);

  // Export HTML table or array of rows to Excel (.xlsx via SheetJS, fallback .csv with UTF-8 BOM)
  window.wmsExportTable = function (tableId, filename) {
    const table = document.getElementById(tableId);
    if (!table) return;
    if (typeof XLSX !== 'undefined') {
      const wb = XLSX.utils.table_to_book(table, { sheet: 'Data', raw: false });
      XLSX.writeFile(wb, filename.endsWith('.xlsx') ? filename : filename + '.xlsx');
      return;
    }
    // Fallback CSV with UTF-8 BOM
    const rows = Array.from(table.querySelectorAll('tr')).map((tr) =>
      Array.from(tr.querySelectorAll('th,td'))
        .map((td) => '"' + (td.innerText || '').replace(/"/g, '""').trim() + '"')
        .join(',')
    );
    const blob = new Blob(['\uFEFF' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename.replace(/\.xlsx$/i, '') + '.csv';
    a.click();
    URL.revokeObjectURL(a.href);
  };

  window.wmsFormatVnd = function (val) {
    const num = Number(val) || 0;
    return num.toLocaleString('vi-VN') + ' ₫';
  };
})();
