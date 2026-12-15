(function () {
  'use strict';

  const app = document.getElementById('pi-app');
  if (!app) return;

  const $ = (selector) => app.querySelector(selector);
  const en = PrinterInventory.language === 'en';
  const tr = (es, english) => en ? english : es;
  const state = { printers: [], selected: null, probeData: null, busy: false, timer: null, filter: 'all', page: 1, pageSize: 25 };
  const modal = $('#pi-modal');
  const form = $('#pi-form');
  let modalReturnFocus = null;

  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>"']/g, (char) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[char]);
  }

  async function api(action, values) {
    const body = new URLSearchParams({ action: 'pi_' + action, nonce: PrinterInventory.nonce });
    Object.keys(values || {}).forEach((key) => body.set(key, values[key] == null ? '' : values[key]));
    const response = await fetch(PrinterInventory.ajaxUrl, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body
    });
    const json = await response.json();
    if (!json.success) throw new Error((json.data && json.data.message) || PrinterInventory.labels.networkError);
    return json.data;
  }

  function toast(message, error) {
    const node = $('#pi-toast');
    node.textContent = message;
    node.classList.toggle('is-error', !!error);
    node.classList.add('is-visible');
    window.clearTimeout(node._timer);
    node._timer = window.setTimeout(() => node.classList.remove('is-visible'), 3600);
  }

  function statusLabel(printer) {
    const status = printer.status || 'unknown';
    const label = status === 'online' ? tr('En línea', 'Online') : status === 'offline' ? tr('Sin respuesta', 'Offline') : status === 'warning' ? tr('Aviso temporal', 'Temporary issue') : tr('Pendiente', 'Pending');
    const dot = status === 'online' ? 'green' : status === 'offline' ? 'red' : status === 'warning' ? 'amber' : 'gray';
    const supplies = printer.snmp_data && Array.isArray(printer.snmp_data.consumables) ? printer.snmp_data.consumables : [];
    const low = supplies.some((item) => item.percent !== null && item.percent !== undefined && Number(item.percent) <= Number(PrinterInventory.lowSupplyThreshold || 15));
    return '<span class="pi-status"><i class="pi-status-dot ' + dot + '"></i>' + label + '</span>' + (low ? '<span class="pi-row-alert">' + tr('Consumible bajo', 'Low supply') + '</span>' : '');
  }

  function render() {
    const query = ($('#pi-search').value || '').trim().toLowerCase();
    const all = state.printers;
    const lowSupplies = (printer) => (printer.snmp_data && Array.isArray(printer.snmp_data.consumables) ? printer.snmp_data.consumables : []).some((item) => item.percent !== null && item.percent !== undefined && Number(item.percent) <= Number(PrinterInventory.lowSupplyThreshold || 15));
    const withProblems = all.filter((printer) => printer.status === 'offline' || printer.status === 'warning');
    const withSupplies = all.filter(lowSupplies);
    const affectedCount = all.filter((printer) => printer.status === 'offline' || printer.status === 'warning' || lowSupplies(printer)).length;
    $('#pi-incident-title').textContent = affectedCount
      ? affectedCount + ' ' + (en ? (affectedCount === 1 ? 'printer affected' : 'printers affected') : (affectedCount === 1 ? 'impresora afectada' : 'impresoras afectadas'))
      : tr('Sin incidencias', 'No incidents');
    const threshold = PrinterInventory.lowSupplyThreshold || 15;
    const connectionSummary = en
      ? withProblems.length + (withProblems.length === 1 ? ' printer with a connection issue' : ' printers with connection issues')
      : withProblems.length + (withProblems.length === 1 ? ' impresora con un problema de conexión' : ' impresoras con problemas de conexión');
    const supplySummary = en
      ? withSupplies.length + (withSupplies.length === 1 ? ' printer with low supplies' : ' printers with low supplies')
      : withSupplies.length + (withSupplies.length === 1 ? ' impresora con un consumible bajo' : ' impresoras con consumibles bajos');
    $('#pi-incident-detail').textContent = connectionSummary + ' · ' + supplySummary + (en ? ' (at or below ' : ' (al ') + threshold + '%).';
    const filtered = all.filter((printer) => state.filter === 'problems' ? (printer.status === 'offline' || printer.status === 'warning') : state.filter === 'supplies' ? lowSupplies(printer) : true);
    const visible = filtered.filter((printer) => [printer.location, printer.queue_name, printer.ip, printer.model].join(' ').toLowerCase().includes(query));
    const pages = Math.max(1, Math.ceil(visible.length / state.pageSize));
    state.page = Math.min(state.page, pages);
    const start = (state.page - 1) * state.pageSize;
    const pageRows = visible.slice(start, start + state.pageSize);
    $('#pi-total').textContent = all.length;
    $('#pi-online').textContent = all.filter((printer) => printer.status === 'online').length;
    $('#pi-alerts').textContent = all.filter((printer) => printer.status === 'offline' || printer.status === 'warning' || lowSupplies(printer)).length;
    $('#pi-count').textContent = visible.length + ' ' + (visible.length === 1 ? tr('impresora', 'printer') : tr('impresoras', 'printers'));
    $('#pi-page-info').textContent = visible.length ? tr('Mostrando', 'Showing') + ' ' + (start + 1) + '–' + Math.min(start + state.pageSize, visible.length) + ' ' + tr('de', 'of') + ' ' + visible.length : tr('Mostrando 0 de 0', 'Showing 0 of 0');
    $('#pi-prev').disabled = state.page <= 1;
    $('#pi-next').disabled = state.page >= pages;
    $('#pi-pagination').hidden = visible.length <= 25;

    if (!visible.length) {
      $('#pi-rows').innerHTML = '<tr><td colspan="5" class="pi-empty"><span class="pi-empty-icon">▤</span><strong>' + (all.length ? tr('No hay coincidencias', 'No matches found') : tr('Aún no hay impresoras', 'No printers yet')) + '</strong><span>' + (all.length ? tr('Prueba otra búsqueda o cambia el filtro.', 'Try another search or change the filter.') : tr('Añade la primera impresora para crear el inventario.', 'Add the first printer to start your inventory.')) + '</span>' + (all.length ? '' : '<button type="button" class="pi-text-button" data-add>＋ ' + tr('Añadir impresora', 'Add printer') + '</button>') + '</td></tr>';
      return;
    }
    $('#pi-rows').innerHTML = pageRows.map((printer) => '<tr class="pi-row" tabindex="0" role="button" data-id="' + printer.id + '" aria-label="' + tr('Abrir ficha de ', 'Open record for ') + escapeHtml(printer.queue_name) + '"><td>' + statusLabel(printer) + '</td><td>' + (escapeHtml(printer.location) || '<span class="pi-muted">—</span>') + '</td><td><strong class="pi-queue-name">' + escapeHtml(printer.queue_name) + '</strong></td><td><code>' + escapeHtml(printer.ip) + '</code></td><td><span class="pi-row-open" aria-hidden="true">›</span></td></tr>').join('');
  }

  async function load(showError) {
    try {
      state.printers = await api('list');
      render();
    } catch (error) {
      $('#pi-rows').innerHTML = '<tr><td colspan="5" class="pi-empty"><strong>' + tr('No se pudo cargar el inventario', 'Could not load the inventory') + '</strong><span>' + escapeHtml(error.message) + '</span></td></tr>';
      if (showError) toast(error.message, true);
    }
  }

  function setField(name, value) {
    const field = form.elements.namedItem(name);
    if (field && value != null && value !== '') field.value = value;
  }

  function openModal(printer) {
    modalReturnFocus = document.activeElement;
    state.selected = printer || null;
    state.probeData = null;
    form.reset();
    $('#pi-id').value = printer ? printer.id : '';
    $('#pi-snmp-version').value = printer ? (printer.snmp_version || 'manual') : 'manual';
    $('#pi-detect-ip').value = printer ? printer.ip : '';
    $('#pi-community').value = printer ? '' : 'public';
    $('#pi-community').placeholder = printer ? tr('Vacío = conservar comunidad actual', 'Leave blank to keep current community') : tr('Comunidad de lectura', 'Read-only community');
    $('#pi-monitor-group').value = printer ? (printer.monitor_group || '') : '';
    $('#pi-check-interval').value = printer ? String(printer.check_interval || 0) : '0';
    $('#pi-check-selected').hidden = !printer || printer.snmp_version === 'manual';
    $('#pi-probe-result').textContent = '';
    $('#pi-modal-eyebrow').textContent = printer ? tr('FICHA DEL DISPOSITIVO', 'DEVICE RECORD') : tr('NUEVO DISPOSITIVO', 'NEW DEVICE');
    $('#pi-dialog-title').textContent = printer ? (printer.queue_name || tr('Ficha de impresora', 'Printer record')) : tr('Añadir impresora', 'Add printer');
    $('#pi-dialog-subtitle').textContent = printer ? tr('Consulta la información, edita los campos o vuelve a detectar datos.', 'Review details, edit fields, or detect data again.') : tr('Introduce la IP para detectar datos o completa la ficha manualmente.', 'Enter an IP to detect data or fill in the record manually.');
    $('#pi-save').textContent = printer ? tr('Guardar cambios', 'Save changes') : tr('Guardar impresora', 'Save printer');
    $('#pi-delete').hidden = !printer;
    $('#pi-password-hint').textContent = printer && printer.has_password ? tr('Contraseña guardada cifrada · deja vacío para conservarla.', 'Password is encrypted · leave blank to keep it.') : tr('Se guardará cifrada en la base de datos.', 'It will be encrypted in the database.');
    $('#pi-admin-password').type = 'password';
    $('#pi-reveal').setAttribute('aria-label', tr('Mostrar contraseña', 'Show password'));
    $('#pi-admin-password').placeholder = printer && printer.has_password ? '••••••••  (sin cambios)' : '';
    $('#pi-admin-password').dataset.existing = printer && printer.has_password ? '1' : '';
    $('#pi-detail-meta').innerHTML = printer ? '<span class="pi-method-pill">' + escapeHtml(methodLabel(printer.snmp_version)) + '</span><span>' + tr('Última comprobación: ', 'Last checked: ') + escapeHtml(printer.last_check || tr('Todavía no comprobada', 'Not checked yet')) + '</span><span>' + escapeHtml(printer.status_message || tr('Sin detalle de estado', 'No status details')) + '</span>' : '';
    renderLivePanel(printer ? printer.snmp_data : null, printer ? printer.status_message : '', false);
    if (printer) {
      ['location', 'queue_name', 'ip', 'mac', 'admin_user', 'model', 'serial_number', 'notes'].forEach((key) => setField(key, printer[key]));
    }
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('pi-modal-open');
    const dialog = $('.pi-dialog');
    window.setTimeout(() => {
      dialog.scrollTop = 0;
      dialog.focus({ preventScroll: true });
    }, 0);
  }

  function methodLabel(version) {
    return ({ v1: 'SNMP v1', v2c: 'SNMP v2c', ipp: 'IPP', manual: tr('Entrada manual', 'Manual entry') })[version] || tr('Sin método', 'No method');
  }

  function renderLivePanel(data, message, fresh, selectedFields) {
    const panel = $('#pi-live-panel');
    if (!data || (!data.consumables && !data.description && !data['printer-make-and-model'] && !message)) {
      panel.hidden = true;
      panel.innerHTML = '';
      return;
    }
    const supplies = Array.isArray(data.consumables) ? data.consumables : [];
    const identity = data.description || data['printer-make-and-model'] || data.printer_name || '';
    const brand = identity.trim().split(/[\s-]+/)[0] || 'PR';
    const status = data.status_text || message || tr('Datos recibidos', 'Data received');
    const bars = supplies.length ? '<div class="pi-supply-grid">' + supplies.map((item) => {
      const hasPercent = item.percent !== null && item.percent !== undefined && item.percent !== '' && Number.isFinite(Number(item.percent));
      const percent = hasPercent ? Math.max(0, Math.min(100, Number(item.percent))) : null;
      const levelText = item.level == null ? tr('Nivel no disponible', 'Level unavailable') : Number(item.level) < 0 ? tr('El dispositivo no informa de un porcentaje.', 'The device did not report a percentage.') : escapeHtml(item.level) + (item.max > 0 ? ' / ' + escapeHtml(item.max) : '');
      return '<div class="pi-supply"><div class="pi-supply-top"><span>' + escapeHtml(item.name) + '</span><strong>' + (percent === null ? '—' : percent + '%') + '</strong></div><div class="pi-supply-track"><i style="width:' + (percent === null ? 0 : percent) + '%"></i></div><small>' + levelText + '</small></div>';
    }).join('') + '</div>' : '<p class="pi-no-supplies">' + tr('No se han recibido datos de consumibles en esta lectura.', 'No supply data was received in this check.') + '</p>';
    panel.innerHTML = '<div class="pi-live-head"><span class="pi-brand-mark">' + escapeHtml(brand.slice(0, 2).toUpperCase()) + '</span><div><strong>' + tr('Estado del dispositivo', 'Device status') + '</strong><small>' + (fresh ? tr('Lectura nueva · no se han aplicado cambios a la ficha', 'New reading · record was not changed') : tr('Últimos datos recibidos por el monitor', 'Latest data received by the monitor')) + '</small></div><span class="pi-live-state"><i></i>' + escapeHtml(status) + '</span></div>' + bars;
    panel.hidden = false;
  }

  function closeModal() {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('pi-modal-open');
    state.selected = null;
    if (modalReturnFocus && document.contains(modalReturnFocus)) modalReturnFocus.focus({ preventScroll: true });
    modalReturnFocus = null;
  }

  async function probe() {
    const ip = $('#pi-detect-ip').value.trim() || $('#pi-ip').value.trim();
    const communityField = $('#pi-community');
    let community = communityField.value;
    if (!community && state.selected) {
      try {
        const revealed = await api('reveal', { id: state.selected.id, field: 'snmp_community' });
        community = revealed.value;
      } catch (_) { /* A manual entry remains available if the saved secret cannot be read. */ }
    }
    if (!community) community = 'public';
    if (!ip) {
      $('#pi-probe-result').textContent = tr('Introduce una dirección IP para iniciar la detección.', 'Enter an IP address to start detection.');
      $('#pi-detect-ip').focus();
      return;
    }
    $('#pi-probe').disabled = true;
    $('#pi-probe').textContent = tr('Consultando…', 'Checking…');
    $('#pi-probe-result').className = 'pi-probe-result is-loading';
    $('#pi-probe-result').textContent = tr('Probando SNMP v2c, SNMP v1 e IPP…', 'Trying SNMP v2c, SNMP v1, and IPP…');
    try {
      const found = await api('probe', { ip, community });
      state.probeData = found;
      $('#pi-snmp-version').value = found.snmp_version || 'manual';
      setField('ip', ip);
      const mappings = {
        location: found.location,
        mac: found.mac,
        model: found.printer_name || found['printer-make-and-model'] || found.description,
        serial_number: found.serial_number || found['printer-serial-number'],
      };
      const changed = [];
      const suggestions = [];
      Object.keys(mappings).forEach((key) => {
        const field = form.elements.namedItem(key);
        if (mappings[key] && !field.value) {
          field.value = mappings[key];
          changed.push(key);
        } else if (mappings[key] && state.selected && field.value !== mappings[key]) {
          suggestions.push((en ? ({ location: 'Location', mac: 'MAC', model: 'Model', serial_number: 'Serial number' }) : ({ location: 'Ubicación', mac: 'MAC', model: 'Modelo', serial_number: 'Número de serie' }))[key] + ': ' + mappings[key]);
        }
      });
      if (!$('#pi-queue').value && (found.printer_name || found.system_name)) {
        $('#pi-queue').value = found.printer_name || found.system_name;
        changed.push('queue_name');
      }
      const protocol = methodLabel(found.snmp_version || 'manual');
      $('#pi-probe-result').className = 'pi-probe-result is-success';
      $('#pi-probe-result').textContent = protocol + tr(' respondió. ', ' responded. ') + (changed.length ? changed.length + tr(' campos vacíos completados.', ' empty fields filled.') : tr('No se sobrescribió ningún campo.', 'No fields were overwritten.')) + (suggestions.length ? tr(' Valores detectados: ', ' Detected values: ') + suggestions.join(' · ') + '.' : '') + tr(' Puedes modificarlos antes de guardar.', ' You can edit them before saving.');
      renderLivePanel(found, found.status_text || 'Respuesta recibida', true);
      communityField.value = community;
    } catch (error) {
      $('#pi-snmp-version').value = 'manual';
      $('#pi-probe-result').className = 'pi-probe-result is-warning';
      $('#pi-probe-result').textContent = error.message + tr(' Puedes completar y guardar la ficha manualmente.', ' You can complete and save the record manually.');
    } finally {
      $('#pi-probe').disabled = false;
      $('#pi-probe').textContent = tr('Detectar', 'Detect');
    }
  }

  async function save(event) {
    event.preventDefault();
    if (state.busy) return;
    state.busy = true;
    $('#pi-save').disabled = true;
    const values = Object.fromEntries(new FormData(form).entries());
    values.community = $('#pi-community').value;
    try {
      await api('save', values);
      closeModal();
      await load();
      toast(tr('Impresora guardada correctamente.', 'Printer saved successfully.'));
    } catch (error) {
      toast(error.message || PrinterInventory.labels.saveError, true);
    } finally {
      state.busy = false;
      $('#pi-save').disabled = false;
    }
  }

  async function revealPassword() {
    const input = $('#pi-admin-password');
    if (input.dataset.existing === '1' && !input.value && state.selected) {
      try {
        const result = await api('reveal', { id: state.selected.id, field: 'admin_password' });
        input.value = result.value;
        input.dataset.existing = '';
      } catch (error) {
        toast(error.message, true);
        return;
      }
    }
    input.type = input.type === 'password' ? 'text' : 'password';
    $('#pi-reveal').setAttribute('aria-label', input.type === 'text' ? tr('Ocultar contraseña', 'Hide password') : tr('Mostrar contraseña', 'Show password'));
  }

  async function removePrinter() {
    if (!state.selected || !window.confirm(PrinterInventory.labels.confirmDelete)) return;
    try {
      await api('delete', { id: state.selected.id });
      closeModal();
      await load();
      toast(tr('Impresora eliminada.', 'Printer deleted.'));
    } catch (error) { toast(error.message, true); }
  }

  async function checkSelected() {
    if (!state.selected) return;
    const button = $('#pi-check-selected'); button.disabled = true; button.textContent = tr('Comprobando…', 'Checking…');
    try {
      const result = await api('check', { id: state.selected.id });
      await load();
      state.selected = state.printers.find((item) => String(item.id) === String(state.selected.id)) || state.selected;
      $('#pi-detail-meta').innerHTML = '<span class="pi-method-pill">' + escapeHtml(methodLabel(state.selected.snmp_version)) + '</span><span>' + tr('Última comprobación: ', 'Last checked: ') + escapeHtml(state.selected.last_check || '—') + '</span><span>' + escapeHtml(state.selected.status_message || result.message) + '</span>';
      renderLivePanel(state.selected.snmp_data, state.selected.status_message, false);
      toast(result.message, state.selected.status === 'offline');
    } catch (error) { toast(error.message, true); }
    finally { button.disabled = false; button.textContent = tr('Comprobar ahora', 'Check now'); }
  }

  async function checkAll() {
    const button = $('#pi-check-all'); button.disabled = true; button.textContent = tr('Comprobando…', 'Checking…');
    try { const result = await api('check', { all: '1' }); await load(); toast(result.message); }
    catch (error) { toast(error.message, true); }
    finally { button.disabled = false; button.textContent = tr('Comprobar todo', 'Check all'); }
  }

  app.addEventListener('click', (event) => {
    const row = event.target.closest('[data-id]');
    const add = event.target.closest('[data-add]');
    if (row) {
      const printer = state.printers.find((item) => String(item.id) === row.dataset.id);
      if (printer) openModal(printer);
    }
    if (add || event.target.closest('#pi-add')) openModal(null);
    if (event.target.closest('[data-close]')) closeModal();
    const filterButton = event.target.closest('[data-filter]');
    if (filterButton) { state.filter = filterButton.dataset.filter; state.page = 1; app.querySelectorAll('[data-filter]').forEach((item) => item.classList.toggle('is-active', item === filterButton)); render(); }
  });
  $('#pi-rows').addEventListener('keydown', (event) => {
    if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('[data-id]')) {
      event.preventDefault();
      const printer = state.printers.find((item) => String(item.id) === event.target.dataset.id);
      if (printer) openModal(printer);
    }
  });
  $('#pi-search').addEventListener('input', () => { state.page = 1; render(); });
  $('#pi-page-size').addEventListener('change', (event) => { state.pageSize = Number(event.target.value) || 25; state.page = 1; render(); });
  $('#pi-prev').addEventListener('click', () => { if (state.page > 1) { state.page--; render(); } });
  $('#pi-next').addEventListener('click', () => { state.page++; render(); });
  $('#pi-check-selected').addEventListener('click', checkSelected);
  $('#pi-check-all').addEventListener('click', checkAll);
  $('#pi-refresh').addEventListener('click', () => load(true));
  $('#pi-import-file').addEventListener('change', async (event) => {
    const file = event.target.files && event.target.files[0];
    if (!file) return;
    const body = new FormData();
    body.append('action', 'pi_import_csv'); body.append('nonce', PrinterInventory.nonce); body.append('file', file);
    try {
      const response = await fetch(PrinterInventory.ajaxUrl, { method: 'POST', credentials: 'same-origin', body });
      const result = await response.json();
      if (!result.success) throw new Error(result.data && result.data.message || PrinterInventory.labels.networkError);
      await load(); toast(result.data.message);
    } catch (error) { toast(error.message, true); }
    event.target.value = '';
  });
  $('#pi-probe').addEventListener('click', probe);
  $('#pi-detect-ip').addEventListener('input', () => { if (!state.selected) $('#pi-ip').value = $('#pi-detect-ip').value; });
  $('#pi-reveal').addEventListener('click', revealPassword);
  $('#pi-delete').addEventListener('click', removePrinter);
  form.addEventListener('submit', save);
  document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal(); });

  load();
  state.timer = window.setInterval(() => load(), PrinterInventory.pollMs || 60000);
})();
