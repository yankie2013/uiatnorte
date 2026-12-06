(() => {
  const form = document.getElementById('actaForm');
  if (!form) return;
  const labels = ['Datos del acta', 'Participantes', 'Medios y archivos', 'Revisión'];
  const nav = document.createElement('nav');
  nav.className = 'acta-steps';
  nav.setAttribute('aria-label', 'Pasos del acta de visualización');
  const panels = labels.map((label, i) => {
    const panel = document.createElement('section');
    panel.id = `acta-step-${i}`;
    panel.className = 'acta-step-panel';
    panel.setAttribute('aria-label', label);
    const button = document.createElement('button');
    button.type = 'button';
    button.innerHTML = `<span>${i + 1}</span><strong>${label}</strong>`;
    button.setAttribute('aria-controls', panel.id);
    button.addEventListener('click', () => go(i));
    nav.append(button);
    return panel;
  });
  panels[0].append(form.querySelector('section.panel.grid'));
  panels[1].append(form.querySelector('.participant-selection'));
  panels[2].append(document.getElementById('acta-camera-sources'));
  const direct = document.getElementById('direct-videos');
  if (!panels[2].contains(direct)) panels[2].append(direct);
  const review = document.createElement('div');
  review.className = 'acta-review panel';
  panels[3].append(review, document.getElementById('saveActaButton').closest('.actions'));
  const footer = document.createElement('div');
  footer.className = 'acta-step-footer';
  const previous = document.createElement('button');
  previous.type = 'button'; previous.className = 'btn'; previous.textContent = '← Anterior';
  const progress = document.createElement('span');
  progress.setAttribute('aria-live', 'polite');
  const next = document.createElement('button');
  next.type = 'button'; next.className = 'btn primary'; next.textContent = 'Siguiente →';
  footer.append(previous, progress, next);
  form.prepend(nav);
  form.append(...panels, footer);
  let current = 0;
  function summary() {
    review.replaceChildren();
    const title = document.createElement('h2'); title.textContent = 'Resumen del acta'; review.append(title);
    const people = [...form.querySelectorAll('[name="participantes[]"]:checked')];
    const entries = [
      ['Fecha y hora', `${form.elements.fecha_visualizacion.value || 'Sin fecha'} · ${form.elements.hora_inicio.value || 'Sin hora'}`, 0],
      [`Personas consideradas · ${people.length}`, people.map(input => input.closest('label')?.textContent.trim().replace(/\s+/g, ' ')).filter(Boolean).join(' / ') || 'Sin personas seleccionadas', 1],
      ['Medios y archivos', `${form.querySelectorAll('.disk').length} medio(s) · ${form.querySelectorAll('.file').length} archivo(s) · ${form.querySelectorAll('.description').length} momento(s) descrito(s)`, 2]
    ];
    entries.forEach(([label, value, index]) => {
      const row = document.createElement('div'); row.className = 'acta-review-row';
      const content = document.createElement('div');
      const strong = document.createElement('strong'); strong.textContent = label;
      const detail = document.createElement('p'); detail.textContent = value;
      const edit = document.createElement('button'); edit.type = 'button'; edit.className = 'btn'; edit.textContent = 'Editar'; edit.setAttribute('aria-label', `Editar ${label}`); edit.onclick = () => go(index);
      content.append(strong, detail); row.append(content, edit); review.append(row);
    });
  }
  function go(index) {
    current = index;
    panels.forEach((panel, i) => panel.hidden = i !== index);
    [...nav.children].forEach((button, i) => {
      button.classList.toggle('is-active', i === index);
      if (i === index) button.setAttribute('aria-current', 'step'); else button.removeAttribute('aria-current');
    });
    previous.disabled = index === 0;
    next.hidden = index === 3;
    progress.textContent = `Paso ${index + 1} de 4`;
    if (index === 3) summary();
  }
  previous.onclick = () => go(current - 1);
  next.onclick = () => {
    const invalid = [...panels[current].querySelectorAll('[required]')].find(field => !field.disabled && !field.checkValidity());
    if (invalid) { revealInvalid(invalid); return; }
    if (current === 1 && !form.querySelector('[name="participantes[]"]:checked')) {
      const first = panels[1].querySelector('input');
      if (first) { first.closest('details').open = true; first.focus(); }
      progress.textContent = 'Selecciona al menos una persona.';
      return;
    }
    go(current + 1);
  };
  window.UIATActaSteps = {
    reveal(node) { const index = panels.findIndex(panel => panel.contains(node)); if (index >= 0) go(index); if (node?.closest('.participant-selection')) node.closest('.participant-selection').open = true; },
    rememberForReload() { sessionStorage.setItem('uiat:acta-step:' + location.search, String(current)); }
  };
  const key = 'uiat:acta-step:' + location.search;
  let initial = 0;
  try { initial = Number(sessionStorage.getItem(key) || 0); sessionStorage.removeItem(key); } catch (_) {}
  go(initial >= 0 && initial <= 3 ? initial : 0);
})();
