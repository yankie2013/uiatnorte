(() => {
  const page = location.pathname.split('/').pop();
  const type = page.startsWith('itp_') ? 'itp' : page==='vehiculo_editar.php' ? 'vehiculo' : page.startsWith('doc_lc_') ? 'lc' : page.match(/^documento_(occiso|rml|dosaje|manifestacion|vehiculo)_/)?.[1];
  if (!type) return;
  const vehicleDocument=page.startsWith('documento_vehiculo_');
  document.body.classList.add('participant-document-form');
  document.body.dataset.documentType=type;
  const embedded = new URLSearchParams(location.search).get('case_embed') === '1' || document.querySelector('meta[name=participant-embedded]')?.content === '1';
  if (embedded) document.body.classList.add('participant-document-embedded');
  const form = document.querySelector('#frmItp,#frmEdit,#formDocVeh') || [...document.forms].find(form => form.method.toLowerCase() === 'post');
  if (!form) return;
  if (embedded && !form.elements.namedItem('case_embed')) {
    const input = document.createElement('input'); input.type = 'hidden'; input.name = 'case_embed'; input.value = '1'; form.append(input);
  }
  if(embedded&&!form.elements.namedItem('_csrf')){const token=document.querySelector('meta[name=participant-csrf]')?.content;if(token){const input=document.createElement('input');input.type='hidden';input.name='_csrf';input.value=token;form.append(input);}}
  if(embedded&&!form.elements.namedItem('accidente_id')){const value=new URLSearchParams(location.search).get('accidente_id');if(value){const input=document.createElement('input');input.type='hidden';input.name='accidente_id';input.value=value;form.append(input);}}
  // Native time widgets can show AM/PM according to the device locale.
  // Text controls keep the visible 24-hour notation consistent on every device.
  form.querySelectorAll('[data-time24]').forEach(input=>{
    const normalize=value=>{
      value=value.trim();
      if(/^\d{3,4}$/.test(value)){value=value.padStart(4,'0');value=value.slice(0,2)+':'+value.slice(2);}
      value=value.replace(/^(\d):/,'0$1:');
      return value.replace(/:00$/,(match,offset)=>offset===5?'':match);
    };
    input.value=normalize(input.value);
    const apply=()=>{const value=normalize(input.value);if(value!==input.value){input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));}};
    input.addEventListener('blur',apply);
    input.addEventListener('input',()=>{if(/^\d{4}$/.test(input.value))apply();});
  });
  const spanishNumber=n=>{
    const small=['cero','un','dos','tres','cuatro','cinco','seis','siete','ocho','nueve','diez','once','doce','trece','catorce','quince','dieciséis','diecisiete','dieciocho','diecinueve','veinte','veintiún','veintidós','veintitrés','veinticuatro','veinticinco','veintiséis','veintisiete','veintiocho','veintinueve'];
    if(n<30)return small[n];
    if(n<100)return ['','','','treinta','cuarenta','cincuenta','sesenta','setenta','ochenta','noventa'][Math.floor(n/10)]+(n%10?' y '+spanishNumber(n%10):'');
    if(n===100)return 'cien';return ['','ciento','doscientos','trescientos','cuatrocientos','quinientos','seiscientos','setecientos','ochocientos','novecientos'][Math.floor(n/100)]+(n%100?' '+spanishNumber(n%100):'');
  };
  form.querySelectorAll('.necropsy-specimen').forEach(section=>{
    const quality=section.querySelector('[data-dosaje-quality]'),amount=section.querySelector('[data-dosaje-amount]');
    const reading=section.querySelector('[data-dosaje-reading]'),conclusion=section.querySelector('[data-dosaje-conclusion]');
    const update=()=>{
      const positive=quality.value==='positivo';amount.required=positive;amount.disabled=!positive;section.querySelector('[data-dosaje-amount-label]').hidden=!positive;
      reading.textContent='';conclusion.textContent='';amount.setCustomValidity('');
      if(!positive){amount.value='';if(quality.value==='negativo')conclusion.textContent='Conclusiones: La muestra analizada no presenta alcohol etilico';return;}
      const raw=amount.value.trim().replace(',','.');
      if(!raw)return;
      if(!/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/.test(raw)||Number(raw)<=0){amount.setCustomValidity('Ingresa un resultado positivo con hasta dos decimales.');return;}
      const value=Number(raw).toFixed(2),total=Math.round(Number(value)*100),grams=Math.floor(total/100),cents=total%100;
      let words=(grams===1?'Un':spanishNumber(grams).replace(/^./,c=>c.toUpperCase()))+(grams===1?' gramo':' gramos');
      if(cents)words+=' '+spanishNumber(cents)+(cents===1?' centigramo':' centigramos');
      reading.textContent='Lectura: '+words+' de alcohol por litro de '+section.dataset.specimen;
      conclusion.textContent='Conclusiones: La muestra analizada presenta '+value+' g 0/00 de Alcohol Etilico';
    };
    quality.addEventListener('change',update);amount.addEventListener('input',update);
    amount.addEventListener('blur',()=>{const value=amount.value.trim().replace(',','.');if(/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/.test(value)&&Number(value)>0)amount.value=Number(value).toFixed(2);update();});update();
  });
  const configs = {
    vehiculo: [['caracteristicas','Características',['placa','serie_vin','nro_motor','anio','categoria_id','tipo_id','carroceria_id','marca_id','modelo_id','color','notas']],['medidas','Medidas',['largo_mm','ancho_mm','alto_mm']]],
    lc: [['licencia','Licencia',['clase','categoria','numero','expedido_por']],['vigencia','Vigencia y restricciones',['vigente_desde','vigente_hasta','restricciones']]],
    rml: [['documento','Documento',['numero','fecha']],['evaluacion','Evaluación médica',['incapacidad_medico','atencion_facultativo','observaciones','lesiones','nosocomio','oficio_solicitud']]],
    dosaje: [['certificado','Certificado y extracción',['numero','numero_registro','fecha','hora','fecha_extraccion']],['resultado','Resultado',['resultado_cualitativo','resultado_cuantitativo','leer_cuantitativo','leer_cuantitativo_view','observaciones']]],
    manifestacion: [['diligencia','Fecha y horario',['fecha','horario_inicio','hora_termino']],['modalidad','Modalidad',['modalidad']]]
  };
  let groups = [];
  if (type === 'itp') {
    const fieldsets=[...form.querySelectorAll(':scope > .fieldset')];
    const general=fieldsets.find(node=>node.querySelector('[name="fecha_itp"]'));
    if(general){
      const grid=general.querySelector('.grid');
      const make=(key,label)=>{const content=document.createElement('div');content.className='itp-tab-content';groups.push({key,label,content});return content;};
      const data=make('datos','Datos generales'),occurrences=make('ocurrencias','Ocurrencias'),positions=make('posiciones','Ubicación de unidades'),roads=make('vias','Vías'),evidence=make('evidencias','Evidencias');
      const dataGrid=document.createElement('div');dataGrid.className='grid';data.append(dataGrid);
      for(const field of [...grid.children]){
        if(field.querySelector('[name="ocurrencia_policial"],[name="llegada_lugar"]'))occurrences.append(field);
        else if(field.querySelector('#scene-positions'))positions.append(field);
        else dataGrid.append(field);
      }
      general.remove();
      for(const card of fieldsets){
        if(card===general)continue;
        if(card.querySelector('#scene-evidence'))evidence.append(card);
        else if(card.querySelector('[name="descripcion_via1"],[name="descripcion_via2"]'))roads.append(card);
      }
      const roadActions=form.querySelector('#btnAddVia2')?.closest('.actions');
      if(roadActions){roadActions.classList.add('itp-road-actions');const second=roads.querySelector('#fs_via2');if(second)second.before(roadActions);else roads.append(roadActions);}
    }
  } else if (vehicleDocument) {
    const scope=document.querySelector('meta[name=participant-document-scope]')?.content;
    for(const card of form.querySelectorAll('[data-doc-section]')) {
      if(scope&&scope!==card.dataset.docSection){card.hidden=true;continue;}
      card.style.display='block';
      groups.push({key:card.dataset.docSection,label:card.querySelector('.card-h')?.textContent.trim()||card.dataset.docSection,content:card});
    }
    form.querySelector('.cards-2col')?.classList.remove('single-card-mode');
    const actions=form.querySelector('.form-actions');if(actions)actions.classList.add('actions');
  } else if (type === 'occiso') {
    const cols = form.querySelector('.cols');
    const definitions = [['levantamiento','Levantamiento'],['protocolo','Protocolo de necropsia'],['epicrisis','Epicrisis'],['pericial','Informe pericial']];
    for (const [key,label] of definitions) {
      const card = [...(cols?.querySelectorAll('.card') || [])].find(card => card.querySelector(`[name$="_${key}"]`) || (key === 'pericial' && card.querySelector('[name="numero_pericial"]')));
      if (card) groups.push({key,label,content:card});
    }
    const allOccisoGroups = groups.slice();
    const scope = form.elements.namedItem('section')?.value || new URLSearchParams(location.search).get('section');
    if (definitions.some(([key]) => key === scope)) {
      groups = groups.filter(group => group.key === scope);
      form.classList.add('participant-section-form');
    }
    // Context (person and case) stays visible above every tab.
    if (cols && groups.length) {
      const selected = new Set(allOccisoGroups.map(group => group.content));
      const context = [...cols.children].filter(child => !selected.has(child) && ![...selected].some(card => child.contains(card)));
      const holder = document.createElement('div'); holder.className = 'participant-form-context'; context.forEach(node => holder.append(node));
      cols.before(holder);
    }
  } else {
    const grid = form.matches('.grid') ? form : form.querySelector('.grid');
    if (grid && configs[type]) {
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
  if(type==='vehiculo'&&!vehicleDocument){const actions=form.querySelector('.col-12.row');if(actions)actions.classList.add('actions');}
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
    previous.disabled = index===0; previous.hidden = groups.length === 1; next.hidden = index===groups.length-1;
    summary.textContent = groups.length === 1 ? groups[index].label : `Paso ${index+1} de ${groups.length} · ${groups[index].label}`;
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
    const requested=new URLSearchParams(location.search).get('section')||form.elements.namedItem('section')?.value;
    activate(Math.max(0,groups.findIndex(group=>group.key===requested)));
    let firstInvalid=null;
    form.addEventListener('invalid',event=>{if(firstInvalid)return;firstInvalid=event.target;queueMicrotask(()=>{firstInvalid=null;});const index=groups.findIndex(group=>group.panel.contains(event.target));if(index!==-1)activate(index);},true);
  }
  const focusName=new URLSearchParams(location.search).get('focus');
  if(focusName){const field=[...form.elements].find(field=>field.name===focusName);if(field){const index=groups.findIndex(group=>group.panel.contains(field));if(index>=0)activate(index);const target=field.hidden?field.parentElement.querySelector('.police-occurrences textarea'):field;(target||field).focus();(target||field).scrollIntoView?.({block:'center'});}}
  // Associate labels to fields and retain all existing input widgets and calculation handlers.
  form.querySelectorAll('label').forEach((label,index)=>{if(label.htmlFor||label.querySelector('input,textarea,select'))return;const field=label.parentElement.querySelector('input:not([type="hidden"]),select,textarea');if(field){field.id ||= `participant-field-${index}`;label.htmlFor=field.id;}});
  const update = () => groups.forEach(group=>{const fields=[...group.panel.querySelectorAll('input:not([type="hidden"]):not([readonly]),select,textarea:not([hidden])')].filter(field=>!field.disabled);const filled=fields.filter(field=>field.value.trim()!=='').length;group.counter.textContent=`${filled} de ${fields.length} campos`;});
  update();
  const fingerprint=()=>JSON.stringify([...new FormData(form)].filter(([key])=>!['_csrf','case_embed'].includes(key)).map(([key,value])=>[key,value instanceof File?[value.name,value.size,value.lastModified]:value]));
  let initial=fingerprint();
  const notify=message=>{if(embedded&&parent!==window)parent.postMessage(message,location.origin);};
  form.addEventListener('input',()=>{update();notify({type:'participant.dirty',dirty:fingerprint()!==initial});});
  form.addEventListener('change',()=>{update();notify({type:'participant.dirty',dirty:fingerprint()!==initial});});
  const originalFields=new Map([...form.querySelectorAll('[name]')].map(field=>[field.name,field.value]));
  form.addEventListener('submit',()=>{
    if(vehicleDocument){
      // Presence of this marker also covers a submit with no modified fields.
      form.querySelectorAll('[data-changed-field]').forEach(node=>node.remove());
      const names=JSON.parse(document.querySelector('meta[name=participant-retry-changes]')?.content||'[]');names.push('');for(const field of form.querySelectorAll('[name]'))if(originalFields.get(field.name)!==field.value)names.push(field.name);
      for(const name of names){const input=document.createElement('input');input.type='hidden';input.name='changed_fields[]';input.value=name;input.dataset.changedField='';form.append(input);}
    }
    notify({type:'participant.saving'});
  });
  if (embedded) {
    document.addEventListener('click',event=>{const link=event.target.closest('a');if(link&&/^(cancelar|cerrar|volver)/i.test(link.textContent.trim())){event.preventDefault();notify({type:'participant.cancel'});}});
    document.querySelectorAll('button').forEach(button=>{if(button.type!=='submit'&&/^(cerrar|cancelar)$/i.test(button.textContent.trim())){button.removeAttribute('onclick');button.addEventListener('click',()=>notify({type:'participant.cancel'}));}});
    notify({type:'participant.ready'});
  }
})();
