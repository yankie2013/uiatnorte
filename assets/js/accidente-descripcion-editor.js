(() => {
  'use strict';
  const clone = value => JSON.parse(JSON.stringify(value));
  const el = (tag, text = '', className = '') => {const node = document.createElement(tag); node.textContent = text; if (className) node.className = className; return node;};
  const button = (text, action) => {const node = el('button', text, 'btn-shell'); node.type = 'button'; node.addEventListener('click', action); return node;};
  const roadFields = [['nombre','Nombre de la vía'],['descripcion','Descripción de la vía'],['configuracion','a. Configuración'],['material','b. Material y estado de la calzada'],['control','c. Dispositivos de control de tránsito'],['ordenamiento','d. Ordenamiento del tránsito'],['maniobrabilidad','e. Área de maniobrabilidad'],['iluminacion','f. Iluminación'],['visibilidad','g. Visibilidad'],['intensidad','h. Intensidad vehicular'],['fluidez','i. Fluidez vehicular'],['medidas','Medidas'],['observaciones','Observaciones'],['fotografia','URL de fotografía (opcional)'],['pie','Pie de fotografía']];
  const seed = (itp = {}, previous = {}) => {
    const result = {medidas: previous.medidas || [], evidencias: previous.evidencias || [], inspeccion: {...(previous.inspeccion || {}), fecha: itp.fecha_itp || '', hora: (itp.hora_itp || '').slice(0,5), lugar: previous.inspeccion?.lugar || '', llegada: itp.llegada_lugar || '', referencia: itp.punto_referencia || ''}, vias: [], consideraciones: previous.consideraciones || [], aproximaciones: previous.aproximaciones || [], posiciones: []};
    for (const i of [1,2]) {
      const suffix = '_via' + i;
      if (i === 2 && !Object.keys(itp).some(key => key.endsWith(suffix) && itp[key])) continue;
      const road = {nombre: i === 1 ? (itp.forma_via || 'Vía 1') : 'Vía 2', descripcion: itp['descripcion' + suffix] || ''};
      for (const key of ['configuracion','material','ordenamiento','iluminacion','visibilidad','intensidad','fluidez','medidas','observaciones']) road[key] = itp[key + suffix] || '';
      road.control = itp['senializacion' + suffix] || itp['señalizacion' + suffix] || '';
      result.vias.push(road);
    }
    for (const line of (itp.localizacion_unidades || '').split(/\r?\n|,(?=\s*[-–•])/).map(line => line.replace(/^\s*[-–•]\s*/, '').trim()).filter(Boolean)) {
      const separator = line.indexOf(':');
      result.posiciones.push({unidad: separator >= 0 ? line.slice(0,separator).trim() : 'Unidad involucrada', ubicacion: separator >= 0 ? line.slice(separator+1).trim() : line});
    }
    return result;
  };
  window.ReportDescriptionEditor = ({context, rows, head, heading, empty, add, save, status}) => {
    const first='La Inspección Técnico Policial, realizada en el lugar del evento.', last='Parte de la secuencia del accidente.';
    const key=text=>String(text||'').toLocaleLowerCase('es').replace(/[^\p{L}\p{N}]+/gu,' ').trim();
    const automatic=()=>context.conflictConsiderations||[{texto:first},{texto:last}];
    const extras=items=>{const seen=new Set([...automatic(),{texto:first},{texto:last}].map(item=>key(item.texto)));return items.filter(item=>{const value=key(item.texto);if(!value||seen.has(value))return false;seen.add(value);return true;});};
    const considered=items=>[{texto:first},...automatic().filter(item=>![key(first),key(last)].includes(key(item.texto))),...extras(items),{texto:last}];
    const dashList=items=>{const list=el('ul','','description-conflict-bullets');items.forEach(item=>list.append(el('li',item.texto)));return list;};
    const withDefaults = data => {
      data.inspeccion ||= {};
      for(const key of ['medidas','evidencias','vias','consideraciones','aproximaciones','posiciones']) data[key] ||= [];
      data.consideraciones=extras(data.consideraciones);
      data.vias.forEach(road=>{
        const remaining=[];
        for(const raw of String(road.medidas||'').split(/\r?\n|,(?=\s*[-–•])/)){
          const line=raw.replace(/^\s*[-–•]\s*/,'').trim();if(!line)continue;
          const separator=line.indexOf(':');const formatted=separator>=0?SceneFields.meters(line.slice(separator+1)):'';
          if(!formatted){remaining.push(line);continue;}
          const detail=(road.nombre||'').trim()+' — '+line.slice(0,separator).trim();
          if(!data.medidas.some(item=>item.detalle===detail&&item.valor===formatted))data.medidas.push({detalle:detail,valor:formatted});
        }
        road.medidas=remaining.join('\n');
      });
      for (const [key, value] of Object.entries(context.descriptionDefaults || {})) {
        if (!String(data.inspeccion[key] || '').trim()) data.inspeccion[key] = value;
      }
      return data;
    };
    const saved = context.saved.descripcion?.data?.contenido;
    let values = saved ? clone(saved) : (context.inspectionSources?.length ? seed(context.inspectionSources[0]) : {inspeccion:{},vias:[],consideraciones:[],aproximaciones:[],posiciones:[]});
    values = withDefaults(values);
    const applyScene=()=>{if(!context.scene)return;const scene=context.scene.data;values.inspeccion.referencia=scene.referencia;values.posiciones=clone(scene.posiciones);values.evidencias=clone(scene.evidencias);};
    applyScene();
    if (!values.inspeccion.lugar) values.inspeccion.lugar = context.accidentPlace || '';
    const section = (title, parent = rows) => {const node = el('section','', 'description-report-section'); node.append(el('h4',title)); parent.append(node); return node;};
    const paragraph = (parent, text) => {if (text) parent.append(el('p',text));};
    const bullets = (parent, text) => {const list = el('ul'); for (const line of (text || '').split(/\r?\n/).map(line=>line.replace(/^\s*[-–•]\s*/,'').trim()).filter(Boolean)) list.append(el('li',line)); if(list.children.length)parent.append(list);};
    const render = () => {
      rows.replaceChildren(); heading.hidden = true; empty.hidden = true; head.style.justifyContent = 'flex-end';
      const inspection = values.inspeccion;
      const intro = section('A. INSPECCIÓN TÉCNICO POLICIAL');
      const date = inspection.fecha ? inspection.fecha.split('-').reverse().join('/') : '';
      const pieces = [date ? 'Realizada el ' + date : '', inspection.hora ? 'a las ' + inspection.hora + ' horas aproximadamente' : '', inspection.lugar ? 'en ' + inspection.lugar : ''].filter(Boolean);
      if(pieces.length)paragraph(intro,pieces.join(', ') + ', constatándose lo siguiente:');
      paragraph(section('1. Llegada al lugar del evento'), inspection.llegada);
      paragraph(section('2. Método utilizado de ingreso a la escena del evento'), inspection.metodo);
      bullets(section('3. Perennización'), inspection.perennizacion);
      const roads = section('4. Referente a la vía');
      for (const road of values.vias) {
        const article = el('article','', 'description-road'); article.append(el('h5',road.nombre || 'Vía')); paragraph(article,road.descripcion);
        const details = el('dl'); for (const [key,label] of roadFields.slice(2,11)) if(road[key])details.append(el('dt',label),el('dd',road[key])); article.append(details);
        if(road.observaciones) {article.append(el('h5','Observaciones')); paragraph(article,road.observaciones);}
        if(road.fotografia && /^(https?:\/\/|uploads\/)/.test(road.fotografia)) {const figure=el('figure');const img=el('img');img.src=road.fotografia;img.alt=road.pie || road.nombre || 'Vista de la vía';img.loading='lazy';img.referrerPolicy='no-referrer';figure.append(img);if(road.pie)figure.append(el('figcaption',road.pie));article.append(figure);}
        roads.append(article);
      }
      const measures=section('5. Medidas de la vía');measures.classList.add('description-measure-section');
      const measureList=el('ul');values.medidas.forEach(item=>measureList.append(el('li',item.detalle+' : '+(SceneFields.meters(item.valor)||item.valor))));if(measureList.children.length)measures.append(measureList);
      values.vias.filter(road=>road.medidas).forEach(road=>{measures.append(el('h5',road.nombre||'Vía'));bullets(measures,road.medidas.replace(/,\s*/g,'\n'));});
      paragraph(section('6. Condiciones climatéricas'),inspection.clima);
      paragraph(section('7. Punto de Referencia (P.R.)'),inspection.referencia);
      const findings=section('8. Referente a las Evidencias');
      ['Biológica','Material','Física'].forEach((type,index)=>{findings.append(el('h5',String.fromCharCode(97+index)+'. Evidencia '+type));values.evidencias.filter(item=>item.tipo===type).forEach(item=>{paragraph(findings,item.detalle);paragraph(findings,item.ubicacion);});});
      const conflict=section('9. Zona de conflicto');
      conflict.append(el('h5','a. Teniendo en consideración lo siguiente:'),dashList(considered(values.consideraciones)));
      conflict.append(el('h5','b. Se establece por aproximación:','description-conflict-heading'));
      const labels={impacto:'Área de impacto de las unidades participantes',despiste:'Punto de despiste',volcadura:'Área de volcadura',caida:'Área de caída'};
      values.aproximaciones.forEach((item,index)=>{const area=el('article','','description-conflict-area');area.append(el('h6',`${index+1}) ${String(item.titulo||'').trim()||labels[item.tipo]||'Área establecida por aproximación'}`));paragraph(area,item.descripcion);conflict.append(area);});
      const positions=section('10. Posiciones finales');values.posiciones.forEach((item,i)=>{positions.append(el('h5',`${String.fromCharCode(97+i)}. ${item.unidad}`));paragraph(positions,item.ubicacion);});
    };
    const openModal = () => {
      if(!context.editable)return;
      applyScene();
      let draft=clone(values), baseline=clone(values), activeIndex=0;
      const dialog=el('dialog','', 'report-risk-dialog report-damage-dialog report-integral-dialog description-dialog');
      const title=el('h3','Descripción analítica');title.id='description-dialog-title';dialog.setAttribute('aria-labelledby',title.id);
      const toolbar=el('div','', 'description-import');
      const source=el('select');source.setAttribute('aria-label','ITP de origen');
      for(const itp of context.inspectionSources || [])source.append(new Option('ITP #'+itp.id+' · '+(itp.fecha_itp || 'Sin fecha'),String(itp.id)));
      const message=el('p');message.setAttribute('role','status');
      const editor=el('div','', 'description-editor');
      const tabs=el('div','', 'report-reference-tabs');tabs.setAttribute('role','tablist');
      const reviewArea=el('div','', 'description-review-area');
      const reviewHolders=[];
      const reviewParts=['inspeccion','vias','medidas','evidencias','conflicto','posiciones'];
      const panel=el('div','', 'description-edit-panel');panel.id='description-edit-panel';panel.setAttribute('role','tabpanel');
      const field = (object,key,label,type='textarea') => {
        const wrap=el('label',label);const input=el(type==='textarea'?'textarea':'input');if(type!=='textarea')input.type=type;
        input.value=object[key] || '';input.maxLength=20000;input.setAttribute('aria-label',label);if(type==='textarea')input.rows=3;
        if(type==='select-zone') {input.type='hidden';const select=el('select');select.append(new Option('Seleccionar tipo de zona…',''));for(const [value,label] of [['impacto','Área de impacto de las unidades participantes'],['despiste','Punto de despiste'],['volcadura','Área de volcadura'],['caida','Área de caída']])select.append(new Option(label,value));select.value=object[key]||'';select.addEventListener('change',()=>object[key]=select.value);wrap.append(select);return wrap;}
        if(type==='measurement'){input.type='text';input.inputMode='decimal';input.placeholder='05.60 m.';input.addEventListener('blur',()=>{const formatted=SceneFields.meters(input.value);input.setCustomValidity(formatted?'':'Introduce una medida válida, por ejemplo 5.6');if(formatted){input.value=formatted;object[key]=formatted;}});}
        input.addEventListener('input',()=>{input.setCustomValidity('');object[key]=input.value;});wrap.append(input);return wrap;
      };
      const cards = (key, fields, addLabel) => {
        const list=el('div','', 'description-edit-cards');list.dataset.kind=key;
        const draw=()=>{list.replaceChildren();draft[key].forEach((item,index)=>{const card=el('section','', 'description-edit-card');const header=el('div','', 'description-card-head');header.append(el('strong',key==='consideraciones'?'-':key==='aproximaciones'?`${index+1})`:`${index+1}.`),button('Quitar',()=>{draft[key].splice(index,1);draw();}));card.append(header);const grid=el('div','', 'description-fields');fields.filter(([name])=>name!=='medidas'||item.medidas).forEach(([name,label,type])=>grid.append(field(item,name,name==='medidas'?'Medidas anteriores sin estructura (revisar)':label,type || 'textarea')));card.append(grid);list.append(card);});};
        const add=button(addLabel,()=>{if(draft[key].length>=200){message.textContent='Máximo 200 registros.';return;}draft[key].push({});draw();list.lastElementChild?.querySelector('input,textarea')?.focus();});panel.append(add,list);draw();
      };
      const entries=[['Inspección',()=>{
        const grid=el('div','', 'description-fields');for(const [key,label,type] of [['fecha','Fecha de inspección','date'],['hora','Hora','time'],['lugar','Lugar de inspección y distrito','text'],['llegada','1. Llegada al lugar del evento'],['metodo','2. Método utilizado para ingresar a la escena'],['perennizacion','3. Perennización (una técnica por línea)'],['clima','6. Condiciones climatéricas'],['referencia','7. Punto de Referencia (P.R.)']])grid.append(field(draft.inspeccion,key,label,type || 'textarea'));panel.append(grid);
      }],['Vías',()=>cards('vias',roadFields,'Añadir vía')],['Medidas',()=>cards('medidas',[['detalle','Qué se está midiendo','text'],['valor','Medida (m.)','measurement']],'Añadir medida')],['Evidencias',()=>{panel.append(el('p','Tipo, hallazgo y ubicación compartidos con ITP y Análisis de evidencias.'));SceneFields.list(panel,draft.evidencias,'evidencias');}],['Zona de conflicto',()=>{panel.append(el('h4','a. Teniendo en consideración lo siguiente:'),el('p','La inspección y la secuencia se incluyen siempre. Los desplazamientos se reutilizan de las unidades participantes guardadas.'),dashList(considered([]).slice(0,-1)));cards('consideraciones',[['texto','Consideración adicional']],'Añadir consideración adicional');panel.append(dashList([{texto:last}]));panel.append(el('h4','b. Se establece por aproximación:'));cards('aproximaciones',[['tipo','Tipo de zona','select-zone'],['titulo','Título del área: indica las unidades, placas o personas involucradas','text'],['descripcion','Descripción, medidas y ubicación respecto al punto de referencia']],'Añadir área');}],['Posiciones finales',()=>{panel.append(el('p','Corresponde a Localización de unidades en ITP.'));SceneFields.list(panel,draft.posiciones,'posiciones',context.positionCandidates||[]);}]];
      const activate=index=>{activeIndex=index;reviewHolders.forEach((holder,i)=>{holder.hidden=i!==index;});[...tabs.children].forEach((tab,i)=>{tab.setAttribute('aria-selected',String(i===index));tab.tabIndex=i===index?0:-1;});panel.setAttribute('aria-labelledby','description-edit-tab-'+index);panel.replaceChildren();entries[index][1]();window.uiatReportReview?.paint();};
      entries.forEach(([label],index)=>{const tab=button(label,()=>activate(index));tab.id='description-edit-tab-'+index;tab.setAttribute('role','tab');tab.setAttribute('aria-controls',panel.id);tab.addEventListener('keydown',event=>{let next;if(event.key==='ArrowRight')next=(index+1)%entries.length;if(event.key==='ArrowLeft')next=(index+entries.length-1)%entries.length;if(next!==undefined){event.preventDefault();activate(next);tabs.children[next].focus();}});tabs.append(tab);});
      if(source.options.length)toolbar.append(el('span','Reutilizar datos de ITP:'),source,button('Usar esta ITP',()=>{const itp=context.inspectionSources.find(item=>String(item.id)===source.value);const shared=clone({evidencias:draft.evidencias,posiciones:draft.posiciones,referencia:draft.inspeccion.referencia});draft=withDefaults(seed(itp,draft));draft.evidencias=shared.evidencias;draft.posiciones=shared.posiciones;draft.inspeccion.referencia=shared.referencia;draft.inspeccion.lugar=context.accidentPlace || '';activate(0);message.textContent='Se copiaron la llegada y las vías de la ITP. Evidencias, punto de referencia y posiciones finales se mantienen compartidos.';}));
      else toolbar.append(el('p','No hay ITP registrada. Puedes completar los campos manualmente.'));
      editor.append(toolbar,tabs,reviewArea,panel);
      const actions=el('div','', 'report-risk-actions');
      const cancel=button('Cancelar',()=>dialog.close());
      const saveDraft=async(closeAfter)=>{
        if(![...dialog.querySelectorAll('input,select,textarea')].every(input=>input.reportValidity()))return false;
        if(draft.medidas.some(item=>!String(item.detalle||'').trim()||!SceneFields.meters(item.valor))){message.textContent='Completa qué se mide y una medida válida en cada registro.';activate(2);return false;}
        draft.medidas.forEach(item=>item.valor=SceneFields.meters(item.valor));
        if(draft.evidencias.some(item=>!item.tipo||!String(item.detalle||'').trim()||!String(item.ubicacion||'').trim())){message.textContent='Completa tipo, hallazgo y ubicación de cada evidencia.';activate(3);return false;}
        if(draft.posiciones.some(item=>!String(item.unidad||'').trim()||!String(item.ubicacion||'').trim())){message.textContent='Completa la unidad y su posición final.';activate(5);return false;}
        const previous=values;values=withDefaults(clone(draft));render();submit.disabled=true;cancel.disabled=true;editor.inert=true;
        const prevent=event=>event.preventDefault();dialog.addEventListener('cancel',prevent);
        try{if(await save()){draft=clone(values);baseline=clone(values);cancel.textContent='Cerrar';if(closeAfter)dialog.close();else activate(activeIndex);return true;}values=previous;render();message.textContent=status.textContent;return false;}finally{submit.disabled=false;cancel.disabled=false;editor.inert=false;dialog.removeEventListener('cancel',prevent);}

      };
      const submit=button('Guardar descripción',()=>saveDraft(true));
      const slice=(data,part)=>{
        if(part==='conflicto')return [data.consideraciones,data.aproximaciones];
        if(part==='vias')return data.vias.map(road=>{const copy={...road};delete copy.medidas;return copy;});
        if(part==='medidas')return [data.medidas,data.vias.filter(road=>road.medidas).map(road=>({nombre:road.nombre,medidas:road.medidas}))];
        return data[part];
      };
      [...tabs.children].forEach((tab,index)=>{
        const holder=el('div');holder.dataset.descriptionReviewPanel=reviewParts[index];reviewHolders.push(holder);reviewArea.append(holder);
        window.uiatReportReview?.register('descripcion:'+reviewParts[index],tab,holder,{
          message,
          isDirty:()=>JSON.stringify(slice(draft,reviewParts[index]))!==JSON.stringify(slice(baseline,reviewParts[index])),
          beforeChange:async reviewed=>!reviewed||await saveDraft(false)
        });
      });
      editor.addEventListener('input',()=>window.uiatReportReview?.paint());
      editor.addEventListener('change',()=>window.uiatReportReview?.paint());
      editor.addEventListener('click',()=>queueMicrotask(()=>window.uiatReportReview?.paint()));
      actions.append(cancel,submit);dialog.append(title,editor,message,actions);
      const refreshReferences=()=>{if(activeIndex===4)activate(4);};
      document.addEventListener('report-review-references',refreshReferences);
      dialog.addEventListener('close',()=>{document.removeEventListener('report-review-references',refreshReferences);[...tabs.children].forEach((tab,index)=>window.uiatReportReview?.unregister('descripcion:'+reviewParts[index],tab));dialog.remove();});
      document.body.append(dialog);activate(0);dialog.showModal();

    };
    document.addEventListener('report-review-references',event=>{if(Array.isArray(event.detail.conflictConsiderations)){context.conflictConsiderations=event.detail.conflictConsiderations;render();}});
    document.addEventListener('case-scene-updated',()=>{applyScene();render();});
    render();add.addEventListener('click',openModal);return()=>clone(values);
  };
})();
