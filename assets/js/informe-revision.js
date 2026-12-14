(() => {
  'use strict';
  const root = document.querySelector('[data-report-review]');
  if (!root || window.uiatReportReview) return;
  const entries = new Map(), dirty = new Set();
  let states = {}, editable = false, busy = false, requestId = 0;
  const message = root.querySelector('[data-review-message]');
  const register = (key, tab, panel, options = {}) => {
    if (!tab || !panel) return;
    const controls = document.createElement('div');
    controls.className = 'report-review-controls'; controls.dataset.reportReviewControls = '';
    const button = document.createElement('button');
    button.type = 'button'; button.className = 'report-review-check';
    button.setAttribute('role', 'checkbox'); button.setAttribute('aria-checked', 'false');
    const circle = document.createElement('span'); circle.className = 'report-review-circle'; circle.setAttribute('aria-hidden', 'true');
    const label = document.createElement('span'); label.textContent = 'Marcar como revisado';
    button.append(circle, label);
    const detail = document.createElement('span'); detail.className = 'report-review-detail';
    controls.append(button, detail); panel.prepend(controls);
    tab.dataset.reviewState = 'pending';
    entries.set(key, {tab, panel, button, circle, label, detail, options});
    button.addEventListener('click', () => change(key));
  };
  for (const tab of root.querySelectorAll('#datos-generales-informe-tabs [data-bs-target]')) {
    const id = tab.dataset.bsTarget.slice(1); register('generales:' + id.replace('dgi-', ''), tab, document.getElementById(id));
  }
  for (const tab of root.querySelectorAll('.uri-unit-nav [data-unit-key]')) register('unidad:' + tab.dataset.unitKey, tab, document.getElementById(tab.getAttribute('aria-controls')));
  for (const tab of root.querySelectorAll('#analisis-tabs [data-bs-target]')) {
    const id = tab.dataset.bsTarget.slice(1); register('analisis:' + id.replace('analisis-', ''), tab, document.getElementById(id));
  }
  const paint = () => {
    for (const [key, item] of entries) {
      const state = states[key], changed = dirty.has(key) || Boolean(item.options.isDirty?.()), checked = Boolean(state?.reviewed && !changed);
      item.tab.dataset.reviewState = checked ? 'reviewed' : 'pending';
      item.tab.title = checked ? 'Revisado y confirmado' : 'Pendiente de revisión';
      item.button.setAttribute('aria-checked', String(checked));
      item.button.disabled = busy || !editable || !state;
      item.circle.textContent = checked ? '✓' : '';
      item.label.textContent = checked ? 'Revisado' : 'Marcar como revisado';
      item.detail.textContent = changed ? (item.options.beforeChange ? 'Al confirmar la revisión se guardarán los cambios de la descripción.' : 'Guarda los cambios antes de confirmar la revisión.') : checked ? 'Confirmado por ' + state.by + (state.at ? ' · ' + new Date(state.at).toLocaleString('es-PE') : '') : 'Pendiente de revisión';
    }
    for (const [prefix, selector] of [['generales:', '#datos-generales-informe-tab'], ['unidad:', '#unidades-informe-tab'], ['analisis:', '#analisis-tab']]) {
      const tab = document.querySelector(selector), keys = [...entries.keys()].filter(key => key.startsWith(prefix));
      const checked = keys.filter(key => states[key]?.reviewed && !dirty.has(key)).length;
      if (tab) {tab.dataset.reviewState = keys.length > 0 && checked === keys.length ? 'reviewed' : 'pending'; tab.title = `${checked} de ${keys.length} apartados revisados`;}
    }
  };
  const references=data=>{if(Array.isArray(data.conflictConsiderations))document.dispatchEvent(new CustomEvent('report-review-references',{detail:{conflictConsiderations:data.conflictConsiderations}}));};
  const read = async () => {
    const request = ++requestId;
    const response = await fetch('informe_revision.php?accidente_id=' + encodeURIComponent(root.dataset.caseId), {credentials:'same-origin', cache:'no-store'});
    const data = await response.json(); if (!response.ok || !data.ok) throw Error(data.message || 'No se pudo cargar la revisión.');
    if (request !== requestId) return;
    states = data.states; editable = data.editable; references(data); paint();
  };
  async function change(key) {
    if (busy || !editable) return;
    const item = entries.get(key), message = item?.options.message || root.querySelector('[data-review-message]');
    if (dirty.has(key) && !item?.options.beforeChange) {message.textContent = 'Guarda los cambios del apartado antes de marcarlo como revisado.'; return;}
    busy = true; requestId++; paint(); message.textContent = 'Guardando revisión…';
    try {
      const reviewed = !(states[key]?.reviewed && !item.options.isDirty?.());
      if (item.options.beforeChange && !await item.options.beforeChange(reviewed)) return;
      if (item.options.beforeChange) await read();
      const body = new FormData();
      Object.entries({accidente_id:root.dataset.caseId, apartado:key, revisado:reviewed ? '1':'0', hash:states[key]?.hash || '', _csrf:root.dataset.csrf}).forEach(([k,v]) => body.append(k,v));
      const response = await fetch('informe_revision.php', {method:'POST', body, credentials:'same-origin'});
      const data = await response.json(); if (!response.ok || !data.ok) throw Error(data.message || 'No se pudo guardar la revisión.');
      requestId++; states = data.states; references(data); message.textContent = 'Revisión guardada.';
    } catch (error) {message.textContent = error instanceof SyntaxError ? 'Verifica tu sesión y vuelve a intentar.' : error.message;}
    finally {busy = false; paint();}
  }
  window.uiatReportReview = {paint, register, refresh:read, unregister:(key,tab)=>{if(entries.get(key)?.tab===tab)entries.delete(key);}};
  document.addEventListener('report-review-dirty', event => {dirty.add(event.detail.key); paint();});
  root.querySelector('.dgi-report')?.addEventListener('input', event => {
    const panel = event.target.closest('[id^="dgi-"][role="tabpanel"]');
    if (panel) {dirty.add('generales:' + panel.id.replace('dgi-', '')); paint();}
  });
  document.addEventListener('report-content-saved', event => {
    for (const key of event.detail.keys) dirty.delete(key);
    read().catch(error => {message.textContent = error.message;});
  });
  document.addEventListener('case-scene-updated', () => {read().catch(error => {message.textContent = error.message;});});
  paint(); read().catch(error => {message.textContent = 'No se pudo cargar la revisión. Recarga la página para volver a intentar.';});
})();
