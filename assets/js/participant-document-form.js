(() => {
  const page = location.pathname.split('/').pop();
  const type = page.startsWith('doc_lc_') ? 'lc' : page.match(/^documento_(occiso|rml|dosaje|manifestacion)_/)?.[1];
  if (!type) return;
  document.body.classList.add('participant-document-form');
  document.body.dataset.documentType=type;
  const embedded = new URLSearchParams(location.search).get('case_embed') === '1' || document.querySelector('meta[name=participant-embedded]')?.content === '1';
  if (embedded) document.body.classList.add('participant-document-embedded');
  const form = [...document.forms].find(form => form.method.toLowerCase() === 'post');
  if (!form) return;
  if (embedded && !form.elements.namedItem('case_embed')) {
    const input = document.createElement('input'); input.type = 'hidden'; input.name = 'case_embed'; input.value = '1'; form.append(input);
  }
  if(embedded&&!form.elements.namedItem('_csrf')){const token=document.querySelector('meta[name=participant-csrf]')?.content;if(token){const input=document.createElement('input');input.type='hidden';input.name='_csrf';input.value=token;form.append(input);}}
  const configs = {
    lc: [['licencia','Licencia',['clase','categoria','numero','expedido_por']],['vigencia','Vigencia y restricciones',['vigente_desde','vigente_hasta','restricciones']]],
    rml: [['documento','Documento',['numero','fecha']],['evaluacion','Evaluación médica',['incapacidad_medico','atencion_facultativo','observaciones','lesiones','nosocomio','oficio_solicitud']]],
    dosaje: [['certificado','Certificado y extracción',['numero','numero_registro','fecha','hora','fecha_extraccion']],['resultado','Resultado',['resultado_cualitativo','resultado_cuantitativo','leer_cuantitativo','leer_cuantitativo_view','observaciones']]],
    manifestacion: [['diligencia','Fecha y horario',['fecha','horario_inicio','hora_termino']],['modalidad','Modalidad',['modalidad']]]
  };
  const groups = [];
  if (type === 'occiso') {
    const cols = form.querySelector('.cols');
    const definitions = [['levantamiento','Levantamiento'],['protocolo','Protocolo de necropsia'],['epicrisis','Epicrisis'],['pericial','Informe pericial']];
    for (const [key,label] of definitions) {
      const card = [...(cols?.querySelectorAll('.card') || [])].find(card => card.querySelector(`[name$="_${key}"]`) || (key === 'pericial' && card.querySelector('[name="numero_pericial"]')));
      if (card) groups.push({key,label,content:card});
    }
    // Context (person and case) stays visible above every tab.
    if (cols && groups.length) {
      const selected = new Set(groups.map(group => group.content));
      const context = [...cols.children].filter(child => !selected.has(child) && ![...selected].some(card => child.contains(card)));
      const holder = document.createElement('div'); holder.className = 'participant-form-context'; context.forEach(node => holder.append(node));
      cols.before(holder);
    }
  } else {
    const grid = form.matches('.grid') ? form : form.querySelector('.grid');
    if (grid) {
      for (const [key,label,names] of configs[type]) {
        const content = document.createElement('div'); content.className = 'participant-form-grid';
        for (const child of [...grid.children]) {
          if (child.matches('input[type="hidden"],.actions')) continue;
          const fields = [...child.querySelectorAll('input,select,textarea')];
          if (fields.some(field => names.includes(field.name) || names.includes(field.id))) content.append(child);
        }
        if (content.children.length) groups.push({key,label,content});
      }
      // Any future fields remain accessible; never discard fields outside the known groups.
      const remaining = [...grid.children].filter(child => !child.matches('input[type="hidden"],.actions') && child.querySelector('input:not([type="hidden"]):not([readonly]),select,textarea'));
      if (remaining.length && groups.length) remaining.forEach(child => groups[groups.length-1].content.append(child));
      if (form === grid) form.classList.add('participant-grid-form');
    }
  }
  const nav = document.createElement('div'); nav.className = 'participant-form-tabs'; nav.setAttribute('role','tablist'); nav.setAttribute('aria-label','Secciones del documento');
  const panels = document.createElement('div'); panels.className = 'participant-form-panels';
  const summary = document.createElement('p'); summary.className = 'participant-form-summary'; summary.setAttribute('aria-live','polite');
  const idPrefix = 'participant-document';
  let active = 0;
  const activate = index => {
    active = index;
    groups.forEach((group,i) => {
      group.button.setAttribute('aria-selected',String(i===index)); group.button.tabIndex = i===index ? 0 : -1; group.panel.hidden = i!==index;
    });
    previous.disabled = index===0; next.hidden = index===groups.length-1;
    summary.textContent = `Paso ${index+1} de ${groups.length} · ${groups[index].label}`;
  };
  const previous = document.createElement('button'); previous.type='button'; previous.className='btn participant-previous'; previous.textContent='Anterior';
  const next = document.createElement('button'); next.type='button'; next.className='btn participant-next'; next.textContent='Siguiente';
  groups.forEach((group,index) => {
    const button=document.createElement('button'); button.type='button'; button.id=`${idPrefix}-tab-${group.key}`; button.setAttribute('role','tab'); button.setAttribute('aria-controls',`${idPrefix}-panel-${group.key}`);
    const label=document.createElement('span'); label.textContent=group.label;
    const count=document.createElement('small'); button.append(label,count); group.counter=count;
    button.addEventListener('click',()=>activate(index));
    button.addEventListener('keydown',event=>{let target;if(event.key==='ArrowRight')target=(index+1)%groups.length;if(event.key==='ArrowLeft')target=(index+groups.length-1)%groups.length;if(event.key==='Home')target=0;if(event.key==='End')target=groups.length-1;if(target!==undefined){event.preventDefault();activate(target);groups[target].button.focus();}});
    const panel=document.createElement('section');panel.id=`${idPrefix}-panel-${group.key}`;panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',button.id);panel.append(group.content);
    group.button=button;group.panel=panel;nav.append(button);panels.append(panel);
  });
  if (groups.length) {
    const anchor=form.querySelector('.actions');
    if(anchor)anchor.before(nav,summary,panels);else form.append(nav,summary,panels);
    form.querySelector('.cols')?.remove();
    let actions=form.querySelector('.actions');
    if(!actions){actions=document.createElement('div');actions.className='actions';form.append(actions);}
    actions.prepend(previous,next);
    previous.addEventListener('click',()=>activate(Math.max(0,active-1)));
    next.addEventListener('click',()=>{const invalid=[...groups[active].panel.querySelectorAll('input,select,textarea')].find(input=>!input.checkValidity());if(invalid){invalid.reportValidity();return;}activate(Math.min(groups.length-1,active+1));groups[active].button.focus();});
    const requested=new URLSearchParams(location.search).get('section');
    activate(Math.max(0,groups.findIndex(group=>group.key===requested)));
    let firstInvalid=null;
    form.addEventListener('invalid',event=>{if(firstInvalid)return;firstInvalid=event.target;queueMicrotask(()=>{firstInvalid=null;});const index=groups.findIndex(group=>group.panel.contains(event.target));if(index!==-1)activate(index);},true);
  }
  // Associate labels to fields and retain all existing input widgets and calculation handlers.
  form.querySelectorAll('label').forEach((label,index)=>{if(label.htmlFor||label.querySelector('input,textarea,select'))return;const field=label.parentElement.querySelector('input:not([type="hidden"]),select,textarea');if(field){field.id ||= `participant-field-${index}`;label.htmlFor=field.id;}});
  const update = () => groups.forEach(group=>{const fields=[...group.panel.querySelectorAll('input:not([type="hidden"]):not([readonly]),select,textarea:not([hidden])')].filter(field=>!field.disabled);const filled=fields.filter(field=>field.value.trim()!=='').length;group.counter.textContent=`${filled} de ${fields.length} campos`;});
  update();
  const fingerprint=()=>JSON.stringify([...new FormData(form)].filter(([key])=>!['_csrf','case_embed'].includes(key)));
  let initial=fingerprint();
  const notify=message=>{if(embedded&&parent!==window)parent.postMessage(message,location.origin);};
  form.addEventListener('input',()=>{update();notify({type:'participant.dirty',dirty:fingerprint()!==initial});});
  form.addEventListener('change',()=>{update();notify({type:'participant.dirty',dirty:fingerprint()!==initial});});
  form.addEventListener('submit',()=>{notify({type:'participant.saving'});});
  if (embedded) {
    document.addEventListener('click',event=>{const link=event.target.closest('a');if(link&&/^(cancelar|cerrar|volver)/i.test(link.textContent.trim())){event.preventDefault();notify({type:'participant.cancel'});}});
    document.querySelectorAll('button').forEach(button=>{if(button.type!=='submit'&&/^cerrar$/i.test(button.textContent.trim())){button.removeAttribute('onclick');button.addEventListener('click',()=>notify({type:'participant.cancel'}));}});
    notify({type:'participant.ready'});
  }
})();
