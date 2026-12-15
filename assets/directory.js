(function () {
  'use strict';

  const root = document.getElementById('pi-directory');
  if (!root) return;
  const $ = (selector) => root.querySelector(selector);
  const en = PrinterDirectory.language === 'en';
  const tr = (es, english) => en ? english : es;
  const collator = new Intl.Collator(PrinterDirectory.language === 'en' ? 'en' : 'es', { numeric: true, sensitivity: 'base' });
  const state = { rows: [], sort: 'location', direction: 1, selectedId: null, revealed: {}, page: 1, pageSize: 25 };

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, (char) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);
  }

  function searchable(value) {
    if (value == null) return '';
    if (Array.isArray(value)) return value.map(searchable).join(' ');
    if (typeof value === 'object') return Object.values(value).map(searchable).join(' ');
    return String(value);
  }

  async function load() {
    const body = new URLSearchParams({ action: 'pi_directory', nonce: PrinterDirectory.nonce });
    try {
      const response = await fetch(PrinterDirectory.ajaxUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body
      });
      const result = await response.json();
      if (!result.success) throw new Error(result.data && result.data.message ? result.data.message : PrinterDirectory.networkError);
      state.rows = result.data;
      state.page = Math.min(state.page, Math.max(1, Math.ceil(state.rows.length / state.pageSize)));
      if (state.selectedId !== null && !state.rows.some((printer) => String(printer.id) === String(state.selectedId))) closeModal(false);
      render();
    } catch (error) {
      $('#pid-rows').innerHTML = '<tr><td colspan="4" class="pid-empty">' + escapeHtml(error.message || PrinterDirectory.networkError) + '</td></tr>';
      $('#pid-count').textContent = '';
    }
  }

  function statusLabel(status) {
    return status === 'online' ? PrinterDirectory.i18n.online : status === 'offline' ? PrinterDirectory.i18n.offline : status === 'warning' ? PrinterDirectory.i18n.warning : PrinterDirectory.i18n.pending;
  }

  function statusMarkup(printer) {
    const value = printer.status || 'unknown';
    const color = value === 'online' ? 'green' : value === 'offline' ? 'red' : value === 'warning' ? 'amber' : 'gray';
    return '<span class="pid-status"><i class="pid-dot ' + color + '"></i>' + statusLabel(value) + '</span>';
  }

  function methodLabel(version) {
    return ({ v1: 'SNMP v1', v2c: 'SNMP v2c', ipp: 'IPP', manual: tr('Entrada manual', 'Manual entry') })[version] || tr('Sin método', 'No method');
  }

  function infoField(label, value, extraClass) {
    const rendered = value == null || value === ''
      ? '<span class="pid-detail-empty">—</span>'
      : '<span>' + escapeHtml(value) + '</span>';
    return '<div class="pid-info-field ' + (extraClass || '') + '"><small>' + label + '</small>' + rendered + '</div>';
  }

  function consumablesMarkup(data) {
    const items = Array.isArray(data.consumables) ? data.consumables : [];
    if (!items.length) return '<p class="pid-no-supplies">' + tr('No hay datos de consumibles disponibles para esta impresora.', 'No supply data is available for this printer.') + '</p>';
    return '<div class="pid-supply-grid">' + items.map((item) => {
      const hasPercent = item.percent !== null && item.percent !== undefined && item.percent !== '' && Number.isFinite(Number(item.percent));
      const percent = hasPercent ? Math.max(0, Math.min(100, Number(item.percent))) : null;
      const detail = item.level == null ? tr('Nivel no disponible', 'Level unavailable') : Number(item.level) < 0
        ? tr('El dispositivo no informa de un porcentaje.', 'The device did not report a percentage.')
        : escapeHtml(item.level) + (item.max > 0 ? ' / ' + escapeHtml(item.max) : '');
      return '<div class="pid-supply"><div class="pid-supply-top"><span>' + escapeHtml(item.name) + '</span><strong>' + (percent === null ? '—' : percent + '%') + '</strong></div><div class="pid-supply-track"><i style="width:' + (percent === null ? 0 : percent) + '%"></i></div><small>' + detail + '</small></div>';
    }).join('') + '</div>';
  }

  function brandBadge(model, data) {
    const source = [data.description, data['printer-make-and-model'], data.printer_name, model].filter(Boolean).join(' ');
    const brands = [
      { key: 'canon', label: 'CANON', test: /canon/i },
      { key: 'kyocera', label: 'KYOCERA', test: /kyocera/i },
      { key: 'konica', label: 'KONICA MINOLTA', test: /konica\s*minolta|minolta/i },
      { key: 'hp', label: 'hp', test: /hewlett[\s-]*packard|\bhp\b/i },
      { key: 'brother', label: 'brother', test: /brother/i },
      { key: 'epson', label: 'EPSON', test: /epson/i },
      { key: 'ricoh', label: 'RICOH', test: /ricoh/i },
      { key: 'xerox', label: 'Xerox', test: /xerox/i },
      { key: 'sharp', label: 'SHARP', test: /sharp/i },
      { key: 'samsung', label: 'SAMSUNG', test: /samsung/i },
      { key: 'lexmark', label: 'LEXMARK', test: /lexmark/i },
      { key: 'toshiba', label: 'TOSHIBA', test: /toshiba/i },
      { key: 'oki', label: 'OKI', test: /(?:^|\W)oki(?:$|\W)/i },
      { key: 'pantum', label: 'PANTUM', test: /pantum/i },
      { key: 'fujifilm', label: 'FUJIFILM', test: /fujifilm/i },
    ];
    const brand = brands.find((item) => item.test.test(source));
    if (!brand) return '<span class="pid-brand-mark pid-logo-generic" role="img" aria-label="' + tr('Marca no identificada', 'Unknown brand') + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8V3h12v5M6 18H4a2 2 0 0 1-2-2v-5a3 3 0 0 1 3-3h14a3 3 0 0 1 3 3v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/><path d="M18 11h.01"/></svg></span>';
    return '<span class="pid-brand-mark pid-logo-' + brand.key + '" role="img" aria-label="' + tr('Marca ', 'Brand ') + brand.label + '">' + brand.label + '</span>';
  }

  function detailMarkup(printer) {
    const data = printer.snmp_data || {};
    const model = printer.model || data.printer_name || data['printer-make-and-model'] || data.description || '';
    const password = printer.has_password
      ? (Object.prototype.hasOwnProperty.call(state.revealed, printer.id) ? '<span>' + escapeHtml(state.revealed[printer.id]) + '</span><button type="button" class="pid-reveal" data-hide-password="' + printer.id + '">' + tr('Ocultar', 'Hide') + '</button>' : '<span class="pid-masked">••••••••</span><button type="button" class="pid-reveal" data-reveal-password="' + printer.id + '">' + tr('Mostrar', 'Show') + '</button>')
      : '<span class="pid-detail-empty">' + tr('No registrada', 'Not recorded') + '</span>';
    const credentials = Object.prototype.hasOwnProperty.call(printer, 'admin_user')
      ? infoField(tr('Usuario de administración', 'Administrator username'), printer.admin_user) + '<div class="pid-info-field"><small>' + tr('Contraseña de administración', 'Administrator password') + '</small><div class="pid-password-value">' + password + '</div></div>'
      : '';
    const status = printer.status_message || data.status_text || statusLabel(printer.status);
    return '<section class="pid-detail" aria-label="' + tr('Ficha de ', 'Record for ') + escapeHtml(printer.queue_name) + '">' +
      '<header class="pid-detail-head">' + brandBadge(model, data) + '<div><strong>' + (escapeHtml(model) || tr('Modelo sin especificar', 'Model not specified')) + '</strong><small>' + escapeHtml(printer.queue_name) + ' · ' + tr('Serie ', 'Serial ') + (escapeHtml(printer.serial_number) || tr('no indicada', 'not provided')) + '</small></div><span class="pid-detail-status">' + statusMarkup(printer) + '</span></header>' +
      '<div class="pid-info-grid">' +
      infoField(tr('Ubicación', 'Location'), printer.location) + infoField(tr('Nombre de cola', 'Queue name'), printer.queue_name) +
      infoField(tr('Dirección IP', 'IP address'), printer.ip) + infoField(tr('Dirección MAC', 'MAC address'), printer.mac) +
      infoField(tr('Fabricante / modelo', 'Manufacturer / model'), model) + infoField(tr('Número de serie', 'Serial number'), printer.serial_number) +
      credentials +
      infoField(tr('Estado reportado por la impresora', 'Printer-reported state'), status) + infoField(tr('Método de comprobación', 'Check method'), methodLabel(printer.snmp_version)) +
      infoField(tr('Última comprobación', 'Last checked'), printer.last_check) +
      '<div class="pid-info-field pid-notes"><small>' + tr('Observaciones', 'Notes') + '</small>' + (printer.notes ? '<span>' + escapeHtml(printer.notes) + '</span>' : '<span class="pid-detail-empty">—</span>') + '</div>' +
      '</div><div class="pid-consumables"><h3>' + tr('Consumibles', 'Supplies') + '</h3>' + consumablesMarkup(data) + '</div>' +
      '</section>';
  }

  function render() {
    const term = ($('#pid-search').value || '').trim().toLocaleLowerCase(en ? 'en' : 'es');
    const visible = state.rows.filter((printer) => searchable(printer).toLocaleLowerCase(PrinterDirectory.language === 'en' ? 'en' : 'es').includes(term));
    const statusRank = { online: 0, unknown: 1, warning: 2, offline: 3 };
    visible.sort((a, b) => {
      let left = a[state.sort] || '';
      let right = b[state.sort] || '';
      if (state.sort === 'status') {
        left = statusRank[a.status || 'unknown'] ?? 3;
        right = statusRank[b.status || 'unknown'] ?? 3;
        return (left - right) * state.direction;
      }
      return collator.compare(String(left), String(right)) * state.direction;
    });
    root.querySelectorAll('[data-sort]').forEach((button) => {
      const active = button.dataset.sort === state.sort;
      button.closest('th').setAttribute('aria-sort', active ? (state.direction === 1 ? 'ascending' : 'descending') : 'none');
      button.querySelector('span').textContent = active ? (state.direction === 1 ? '↑' : '↓') : '↕';
    });
    const pages = Math.max(1, Math.ceil(visible.length / state.pageSize));
    state.page = Math.min(state.page, pages);
    const start = (state.page - 1) * state.pageSize;
    const pageRows = visible.slice(start, start + state.pageSize);
    $('#pid-count').textContent = visible.length + ' ' + (visible.length === 1 ? PrinterDirectory.i18n.printer : PrinterDirectory.i18n.printers);
    $('#pid-page-info').textContent = visible.length ? PrinterDirectory.i18n.showing + ' ' + (start + 1) + '–' + Math.min(start + state.pageSize, visible.length) + ' ' + PrinterDirectory.i18n.of + ' ' + visible.length : '';
    $('#pid-prev').disabled = state.page <= 1;
    $('#pid-next').disabled = state.page >= pages;
    root.querySelector('.pid-pagination').hidden = visible.length <= 25;
    if (!visible.length) {
      $('#pid-rows').innerHTML = '<tr><td colspan="4" class="pid-empty">' + (state.rows.length ? tr('No hay impresoras que coincidan con la búsqueda.', 'No printers match your search.') : tr('No hay impresoras en este subsite.', 'There are no printers on this site.')) + '</td></tr>';
      return;
    }
    $('#pid-rows').innerHTML = pageRows.map((printer) => '<tr class="pid-row" tabindex="0" data-id="' + escapeHtml(printer.id) + '" aria-label="' + (PrinterDirectory.language === 'en' ? 'Open record for ' : 'Abrir ficha de ') + escapeHtml(printer.queue_name) + '"><td>' + statusMarkup(printer) + '</td><td>' + (escapeHtml(printer.location) || '<span class="pid-muted">—</span>') + '</td><td><strong>' + escapeHtml(printer.queue_name) + '</strong><span class="pid-chevron">›</span></td><td><code>' + escapeHtml(printer.ip) + '</code></td></tr>').join('');
    renderModal();
  }

  function renderModal() {
    const modal = $('#pid-detail-modal');
    const printer = state.rows.find((row) => String(row.id) === String(state.selectedId));
    if (!printer) {
      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
      $('#pid-detail-content').innerHTML = '';
      document.body.classList.remove('pid-modal-open');
      return;
    }
    $('#pid-dialog-title').textContent = printer.queue_name || tr('Detalles del dispositivo', 'Device details');
    $('#pid-detail-content').innerHTML = detailMarkup(printer);
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('pid-modal-open');
  }

  function openModal(id) {
    state.selectedId = id;
    renderModal();
    window.setTimeout(() => root.querySelector('.pid-modal-close').focus(), 0);
  }

  function closeModal(restoreFocus) {
    const id = state.selectedId;
    if (id !== null) delete state.revealed[id];
    state.selectedId = null;
    renderModal();
    if (restoreFocus !== false && id !== null) {
      const row = root.querySelector('.pid-row[data-id="' + id + '"]');
      if (row) row.focus();
    }
  }

  async function revealPassword(id) {
    const body = new URLSearchParams({ action: 'pi_reveal', nonce: PrinterDirectory.nonce, id, field: 'admin_password' });
    try {
      const response = await fetch(PrinterDirectory.ajaxUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body
      });
      const result = await response.json();
      if (!result.success) throw new Error(result.data && result.data.message ? result.data.message : PrinterDirectory.networkError);
      state.revealed[id] = result.data.value;
      renderModal();
    } catch (error) {
      window.alert(error.message || PrinterDirectory.networkError);
    }
  }

  root.addEventListener('click', (event) => {
    if (event.target.closest('[data-modal-close]')) {
      closeModal();
      return;
    }
    const reveal = event.target.closest('[data-reveal-password]');
    if (reveal) {
      event.stopPropagation();
      revealPassword(reveal.dataset.revealPassword);
      return;
    }
    const hide = event.target.closest('[data-hide-password]');
    if (hide) {
      event.stopPropagation();
      delete state.revealed[hide.dataset.hidePassword];
      renderModal();
      return;
    }
    const row = event.target.closest('.pid-row');
    if (row) {
      openModal(row.dataset.id);
    }
  });
  root.addEventListener('keydown', (event) => {
    if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('.pid-row')) {
      event.preventDefault();
      openModal(event.target.dataset.id);
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && state.selectedId !== null) closeModal();
  });
  $('#pid-search').addEventListener('input', () => { state.page = 1; render(); });
  $('#pid-page-size').addEventListener('change', (event) => { state.pageSize = Number(event.target.value) || 25; state.page = 1; render(); });
  $('#pid-prev').addEventListener('click', () => { if (state.page > 1) { state.page--; render(); } });
  $('#pid-next').addEventListener('click', () => { state.page++; render(); });
  root.querySelectorAll('[data-sort]').forEach((button) => button.addEventListener('click', () => {
    if (state.sort === button.dataset.sort) state.direction *= -1;
    else { state.sort = button.dataset.sort; state.direction = 1; }
    state.page = 1;
    render();
  }));
  $('#pid-refresh').addEventListener('click', load);
  load();
  window.setInterval(load, PrinterDirectory.pollMs || 60000);
})();
