(() => {
  'use strict';
  const dialog = document.createElement('dialog');
  dialog.className = 'participant-card-dialog';
  dialog.setAttribute('aria-labelledby', 'participant-card-dialog-title');
  const header = document.createElement('header');
  const title = document.createElement('h2');title.id = 'participant-card-dialog-title';
  const close = document.createElement('button');close.type = 'button';close.className = 'btn-shell';close.textContent = 'Cerrar';
  header.append(title, close);
  const body = document.createElement('div');body.className = 'participant-card-dialog-body main-panel-participantes';
  dialog.append(header, body);document.body.append(dialog);
  let source = null, anchor = null, opener = null, originalClass = '', originallyHidden = false;
  const activate = trigger => {
    if (!trigger) return;
    if (window.bootstrap?.Tab) {window.bootstrap.Tab.getOrCreateInstance(trigger).show();return;}
    const id = trigger.dataset.bsTarget;
    const pane = id?.startsWith('#') ? document.getElementById(id.slice(1)) : null;
    if (!pane) return;
    for (const sibling of pane.parentElement.children) if (sibling.classList.contains('tab-pane')) sibling.classList.remove('show','active');
    for (const sibling of trigger.parentElement.children) if (sibling.matches('[data-bs-target]')) {
      sibling.classList.toggle('active', sibling === trigger);sibling.setAttribute('aria-selected', String(sibling === trigger));
    }
    pane.classList.add('show','active');
  };
  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', event => {
    if (event.target !== dialog) return;
    const rect = dialog.getBoundingClientRect();
    if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
  });
  dialog.addEventListener('close', () => {
    if (source && anchor?.parentNode) {
      source.className = originalClass;source.hidden = originallyHidden;anchor.replaceWith(source);
    }
    document.body.classList.remove('has-participant-card-dialog');
    source = null;anchor = null;opener?.focus();opener = null;
  });
  document.addEventListener('click', event => {
    const button = event.target.closest('.js-sidebar-view-person, [data-detail-target]');
    if (!button || button.disabled) return;
    const target = document.getElementById(button.dataset.detailTarget || button.dataset.personTarget);
    if (!target) return;
    event.preventDefault();event.stopImmediatePropagation();
    if (dialog.open) return;
    source = target;opener = button;originalClass = target.className;originallyHidden = target.hidden;
    anchor = document.createComment('Ubicación de la ficha del participante');target.before(anchor);
    body.replaceChildren(target);
    target.hidden = false;
    if (target.classList.contains('tab-pane')) target.classList.add('show','active');
    const vehicleOnly = button.dataset.vehicleOnly === '1';
    target.classList.toggle('sidebar-vehicle-only', vehicleOnly);
    const tabs = target.querySelectorAll(':scope > .tab-panel > .inner-tabs > [data-bs-target], :scope > .inner-panel > .inner-tabs > [data-bs-target]');
    const first = [...tabs].find(tab => vehicleOnly ? tab.dataset.bsTarget.includes('-vehiculo') : tab.dataset.bsTarget.endsWith('-persona'));
    activate(first);
    title.textContent = button.dataset.detailTitle || (button.getAttribute('aria-label') || '').replace(/^Abrir ficha(?: del| de)?\s*/i, '')
      || target.querySelector('h3,h4,strong')?.textContent.trim() || (vehicleOnly ? 'Ficha del vehículo' : 'Ficha del participante');
    dialog.showModal();body.scrollTop = 0;close.focus();document.body.classList.add('has-participant-card-dialog');
  }, true);
})();
