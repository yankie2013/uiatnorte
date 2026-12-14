(() => {
  const root = document.querySelector('.uri-report');
  if (!root || root.dataset.ready) return;
  root.dataset.ready = 'true';
  const tabs = [...root.querySelectorAll('[data-unit-key]')];
  const storageKey = `uiat_unit_report_${root.dataset.caseId}`;
  const activateUnit = key => {
    if (!tabs.some(t => t.dataset.unitKey === key)) return;
    tabs.forEach(t => {const active = t.dataset.unitKey === key; t.setAttribute('aria-selected', String(active)); t.classList.toggle('active', active); t.tabIndex = active ? 0 : -1;});
    root.querySelectorAll('[data-unit-panel]').forEach(p => {p.hidden = p.dataset.unitPanel !== key;});
    try {localStorage.setItem(storageKey, key);} catch {}
  };
  tabs.forEach((button, index) => {
    button.addEventListener('click', () => activateUnit(button.dataset.unitKey));
    button.addEventListener('keydown', event => {
      if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
      event.preventDefault();
      const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
      activateUnit(tabs[next].dataset.unitKey); tabs[next].focus();
    });
  });
  let saved;
  try {saved = localStorage.getItem(storageKey);} catch {}
  activateUnit(tabs.some(t => t.dataset.unitKey === saved) ? saved : tabs[0]?.dataset.unitKey);
  const context = document.getElementById('uri-report-context');
  const blocks = context ? JSON.parse(context.textContent) : {};
  const dialog = root.querySelector('.uri-report-dialog');
  if (!dialog) return;
  const form = dialog.querySelector('form');
  const fields = dialog.querySelector('.uri-dialog-fields');
  const status = dialog.querySelector('.uri-save-status');
  let current = null, opener = null, busy = false, restoring = false, initial = '';
  const values = () => current.type === 'table'
    ? [...fields.querySelectorAll('[data-table-row]')].map(row => Object.fromEntries([...row.querySelectorAll('textarea')].map(t => [t.name, t.value])))
    : current.type === 'pairs' ? Object.fromEntries([...fields.querySelectorAll('textarea')].map(t => [t.name, t.value])) : fields.querySelector('textarea').value;
  const snapshot = () => current ? JSON.stringify(values()) : '';
  const setStatus = (text, error = false) => {status.textContent = text; status.dataset.error = String(error);};
  const populate = value => {
    fields.replaceChildren();
    if (current.type === 'table') {
      const list = document.createElement('div'); list.className = 'uri-draft-rows';
      const addRow = data => {
        const row = document.createElement('div'); row.dataset.tableRow = ''; row.className = 'uri-draft-row';
        for (const column of current.columns) {
          const label = document.createElement('label'); label.textContent = column;
          const input = document.createElement('textarea'); input.name = column; input.value = data[column] || ''; input.rows = 1; input.maxLength = 2000; label.append(input); row.append(label);
        }
        const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn-shell'; remove.textContent = 'Eliminar fila'; remove.addEventListener('click', () => {row.remove(); fields.dispatchEvent(new Event('input', {bubbles: true}));}); row.append(remove); list.append(row);
      };
      value.forEach(addRow);
      const add = document.createElement('button'); add.type = 'button'; add.className = 'btn-shell uri-add-row'; add.textContent = 'Añadir papeleta'; add.addEventListener('click', () => {if (list.children.length >= 200) {setStatus('La tabla admite hasta 200 filas.', true); return;} addRow({}); fields.dispatchEvent(new Event('input', {bubbles: true})); list.lastElementChild.querySelector('textarea').focus();});
      fields.append(list, add); return;
    }
    const entries = current.type === 'pairs' ? Object.entries(value) : [['texto', value]];
    for (const [key, text] of entries) {
      const label = document.createElement('label'); label.textContent = current.type === 'pairs' ? key : 'Texto del apartado';
      const input = document.createElement('textarea'); input.name = key; input.value = text ?? ''; input.maxLength = 20000; input.rows = current.type === 'pairs' ? (String(text).includes('\n') ? 3 : 1) : 12;
      label.append(input); fields.append(label);
    }
  };
  root.querySelectorAll('[data-edit-block]').forEach(button => button.addEventListener('click', () => {
    current = blocks[button.dataset.editBlock]; if (!current) return;
    opener = button; restoring = false; populate(current.values); initial = snapshot(); setStatus('');
    dialog.querySelector('h3').textContent = current.title;
    dialog.showModal(); fields.querySelector('textarea')?.focus();
  }));
  const close = () => {if (busy) return; dialog.close(); opener?.focus();};
  dialog.querySelector('.uri-cancel').addEventListener('click', close);
  dialog.querySelector('.uri-dialog-close').addEventListener('click', close);
  dialog.addEventListener('cancel', event => {if (busy) event.preventDefault();});
  dialog.querySelector('.uri-generated').addEventListener('click', () => {
    populate(current.generated); restoring = true; setStatus('Se usarán los datos del expediente al guardar.');
  });
  fields.addEventListener('input', () => {restoring = false; setStatus(snapshot() === initial ? '' : 'Cambios sin guardar.');});
  const render = (id, value) => {
    const section = [...root.querySelectorAll('[data-block-id]')].find(n => n.dataset.blockId === id);
    if (!section) return;
    const content = section.querySelector('.uri-block-content'); content.replaceChildren();
    let empty;
    if (current.type === 'table') {
      const wrap = document.createElement('div'); wrap.className = 'uri-table-wrap';
      const table = document.createElement('table'); table.className = 'uri-papeletas';
      const head = table.createTHead().insertRow(); current.columns.forEach(column => {const th = document.createElement('th'); th.scope = 'col'; th.textContent = column; head.append(th);});
      const body = table.createTBody(); value.forEach(row => {const tr = body.insertRow(); current.columns.forEach(column => {tr.insertCell().textContent = row[column] || '';});});
      wrap.append(table); content.append(wrap); empty = value.length === 0;
      if (empty) {const p = document.createElement('p'); p.className = 'uri-missing'; p.textContent = 'Pendiente de completar.'; content.append(p);}
    } else if (current.type === 'pairs') {
      const dl = document.createElement('dl'); dl.className = 'uri-report-pairs'; empty = true;
      for (const [label, text] of Object.entries(value)) {
        const row = document.createElement('div'), dt = document.createElement('dt'), dd = document.createElement('dd');
        dt.textContent = label; dd.textContent = text || 'Sin registrar'; if (!text) dd.className = 'uri-missing'; else empty = false;
        row.append(dt, dd); dl.append(row);
      }
      content.append(dl);
    } else {
      empty = !value; const p = document.createElement('p'); p.className = 'uri-report-text' + (empty ? ' uri-missing' : ''); p.textContent = value || 'Pendiente de completar.'; content.append(p);
    }
    section.querySelector('[data-edit-block]').textContent = section.querySelector('[data-participant-document]') ? 'Ajustar texto' : (empty ? 'Completar' : 'Editar');
  };
  form.addEventListener('submit', async event => {
    event.preventDefault(); if (busy || !current) return;
    busy = true; dialog.querySelectorAll('button').forEach(b => {b.disabled = true;});
    const value = values();
    const trimFields = row => Object.fromEntries(Object.entries(row).map(([k,v]) => [k, v.trim()]));
    const normalized = typeof value === 'string' ? value.trim() : Array.isArray(value) ? value.map(trimFields) : trimFields(value);
    const draft = restoring ? null : current.type === 'pairs' ? {campos: normalized} : current.type === 'table' ? {filas: normalized} : {texto: normalized};
    const body = new FormData();
    body.set('_csrf', root.dataset.csrf); body.set('accidente_id', root.dataset.caseId); body.set('tipo', current.kind); body.set('registro_id', current.recordId); body.set('version', root.dataset.version); body.set('contenido', JSON.stringify({apartados: {[current.key]: draft}}));
    setStatus('Guardando…');
    try {
      const response = await fetch('accidente_unidades_informe_guardar.php', {method: 'POST', body, headers: {'X-Requested-With': 'XMLHttpRequest'}});
      let data;
      try {data = await response.json();} catch {throw Error('No se pudo guardar. Verifica tu sesión y vuelve a intentarlo.');}
      if (!response.ok || !data.ok) throw Error(data.message || 'No se pudo guardar el apartado.');
      const reviewedUnit = opener.closest('[data-unit-panel]')?.dataset.unitPanel;
      if (reviewedUnit) document.dispatchEvent(new CustomEvent('report-content-saved',{detail:{keys:['unidad:'+reviewedUnit]}}));
      root.dataset.version = String(data.version);
      current.values = restoring ? current.generated : normalized;
      render(opener.dataset.editBlock, current.values); initial = JSON.stringify(current.values);
      dialog.close(); opener.focus();
    } catch (error) {setStatus(error.message || 'No se pudo conectar con el servidor.', true);}
    finally {busy = false; dialog.querySelectorAll('button').forEach(b => {b.disabled = false;});}
  });
  root.querySelectorAll('.uri-download').forEach(link => link.addEventListener('click', event => {if (busy || (dialog.open && snapshot() !== initial)) {event.preventDefault(); setStatus('Guarda o cancela los cambios antes de descargar.', true);}}));
  window.addEventListener('beforeunload', event => {if (busy || (dialog.open && snapshot() !== initial)) {event.preventDefault(); event.returnValue = '';}});
})();
