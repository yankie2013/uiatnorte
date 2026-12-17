(() => {
  'use strict';
  const form = document.getElementById('frmOficio');
  if (!form || form.dataset.flowReady) return;
  form.dataset.flowReady = '1';
  const sections = [...form.querySelectorAll('.office-section')];
  if (!sections.length) return;
  const make = (tag, text, className) => { const n = document.createElement(tag); n.textContent = text || ''; if (className) n.className = className; return n; };
  const button = (text, fn, className = 'btn') => { const n = make('button', text, className); n.type = 'button'; n.addEventListener('click', fn); return n; };
  const shortNames = {'Datos del oficio':'Datos', 'Destinatario':'Destino', 'Asunto y contenido':'Contenido', 'Vinculos del caso':'Caso', 'Firma del jefe de unidad':'Firma', 'Firma del oficio':'Firma'};
  const tips = {'Datos':'Define el número y la fecha de emisión.', 'Destino':'Elige la entidad y la persona a quien se dirige.', 'Contenido':'Revisa el asunto, el texto y la referencia.', 'Caso':'Confirma la persona, el vehículo o el rango solicitado.', 'Firma':'Confirma quién firma antes de revisar el oficio.'};
  const panels = sections.map((node, index) => {
    const title = node.querySelector('.section-head h2')?.textContent.trim() || 'Expediente';
    node.classList.add('office-flow-panel'); node.id ||= `office-flow-panel-${index}`;
    return {node, title:shortNames[title] || 'Expediente'};
  });
  const year = form.querySelector('.office-year-banner');
  const dataPanel = panels.find(p => p.title === 'Datos');
  const header = make('header', '', 'office-flow-header');
  header.append(make('span', 'Redacción de documentos', 'office-flow-kicker'));
  const title = make('h1', 'Prepara tu oficio');
  const context = make('p', '', 'office-flow-context');
  const nav = make('nav', '', 'office-flow-nav'); nav.setAttribute('aria-label', 'Pasos del oficio');
  const progress = make('div', '', 'office-flow-progress');
  const counter = make('span'); counter.setAttribute('aria-live','polite');
  const track = make('div', '', 'office-flow-progress-track'); const fill = make('div', '', 'office-flow-progress-fill'); track.append(fill); progress.append(counter,track);
  header.append(title, context, nav, progress);
  if(year)header.append(year);
  const fields = form.querySelector('.office-welcome-fields') || form;
  fields.prepend(header);
  const footer = form.querySelector('.office-actions'); if (!footer) return;
  const saves = [...footer.querySelectorAll('[type="submit"]')];
  const note = make('span', '', 'office-flow-footer-note');
  let current = panels[0], live = [], invalidCycle = false;
  const back = button('← Anterior', () => activate(live[live.indexOf(current)-1], true)); back.dataset.flowBack='';
  const next = button('Continuar →', () => { if (validCurrent()) activate(live[live.indexOf(current)+1],true); }, 'btn primary');
  footer.prepend(note,back); footer.append(next);
  const visiblePanels = () => panels.filter(p => !p.node.hidden && p.node.style.display !== 'none');
  function validCurrent() {
    for (const field of [...current.node.querySelectorAll('input,select,textarea'), ...(current===dataPanel && year ? year.querySelectorAll('input,select') : [])]) {
      if (!field.willValidate || field.disabled || field.type==='hidden' || !field.getClientRects().length) continue;
      if (!field.checkValidity()) { field.reportValidity(); field.focus(); return false; }
    }
    return true;
  }
  function activate(panel, focus = false) {
    if (!panel) return;
    current=panel;
    panels.forEach(p => p.node.classList.toggle('is-flow-current', p===panel));
    if (typeof window.openAccordionSection === 'function') window.openAccordionSection(panel.node.hasAttribute('data-accordion-section') ? panel.node : null);
    sections.forEach(section => { const head=section.querySelector(':scope > .section-head'); if(head){ head.removeAttribute('tabindex'); head.removeAttribute('role'); head.removeAttribute('aria-expanded'); }});
    render();
    if(focus){ const heading=panel.node.querySelector('h2'); heading?.setAttribute('tabindex','-1'); heading?.focus({preventScroll:true}); header.scrollIntoView({block:'start',behavior:'instant'}); }
  }
  function render() {
    live=visiblePanels(); if (!live.length) return;
    if (!live.includes(current)) { activate(live[0]); return; }
    const index=live.indexOf(current), last=index===live.length-1;
    const template=document.getElementById('plantilla_nombre')?.value.trim();
    const type=document.getElementById('tipo')?.value==='REMITIR'?'Remisión':'Solicitud';
    title.textContent='Nuevo oficio';
    context.textContent=template ? `${type} · ${template}` : 'Completa cada paso. Podrás revisar todo antes de guardar.';
    nav.replaceChildren();
    live.forEach((panel,i) => {
      const tab=button('', () => { if(i<=index || validCurrent()) activate(panel,true); }, 'office-flow-tab');
      tab.setAttribute('aria-controls',panel.node.id); if(panel===current)tab.setAttribute('aria-current','step');
      const number=make('span',String(i+1).padStart(2,'0'),'office-flow-number'); number.setAttribute('aria-hidden','true');
      tab.append(number,make('span',panel.title)); nav.append(tab);
    });
    if(nav.scrollWidth>nav.clientWidth){const active=nav.querySelector('[aria-current]');nav.scrollLeft=active.offsetLeft-nav.offsetLeft-(nav.clientWidth-active.offsetWidth)/2;}
    if(year){const select=year.querySelector('select');if(select)select.title=select.selectedOptions[0]?.textContent || '';}
    counter.textContent=`Paso ${index+1} de ${live.length}`; fill.style.width=`${((index+1)/live.length)*100}%`;
    note.textContent=tips[current.title] || 'Confirma el expediente y su encargado.';
    back.hidden=index===0; next.hidden=last;
    saves.forEach(save => { save.toggleAttribute('data-flow-save-hidden',!last); if(!save.name) save.textContent='Revisar oficio →'; });
  }
  form.addEventListener('invalid', event => {
    if(invalidCycle)return; invalidCycle=true;setTimeout(()=>{invalidCycle=false;},0);
    const panel=panels.find(p => p.node.contains(event.target)); if(panel)activate(panel);
  }, true);
  ['change','office.flow.enter'].forEach(name => form.addEventListener(name,render));
  document.getElementById('caseLinksSection') && new MutationObserver(render).observe(document.getElementById('caseLinksSection'),{attributes:true,attributeFilter:['hidden']});
  const welcome=form.querySelector('#office-welcome');
  form.addEventListener('submit', event => {
    if(welcome && !welcome.hidden)return;
    const index=live.indexOf(current);
    if(index<live.length-1){event.preventDefault();event.stopImmediatePropagation();if(validCurrent())activate(live[index+1],true);}
  },true);
  const syncWelcome = () => { header.hidden=!!welcome && !welcome.hidden; if(header.hidden) return; render(); };
  if(welcome)new MutationObserver(syncWelcome).observe(welcome,{attributes:true,attributeFilter:['hidden']});
  document.body.classList.add('office-flow-ready');
  activate(current); syncWelcome();
})();
