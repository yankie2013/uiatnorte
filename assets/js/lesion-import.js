/* Text-only parser shared by the editor and regression tests. No medical inference. */
(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;else root.UIATLesionText=api;})(typeof window==='object'?window:globalThis,function(){
  const clean=text=>String(text||'').replace(/\u00a0/g,' ').replace(/\s+/gu,' ').trim();
  const isHeading=line=>{
    if(/^[•●▪◦‣*\-–—]\s*/u.test(clean(line)))return false;
    const text=clean(line).replace(/^#{1,6}\s*/u,'').replace(/:$/,'');
    if(/^(?:\d{1,2}\s+)?(?:herida|excoriaci[oó]n|excoriaciones|equimosis|hematoma|fractura|contusi[oó]n|lesi[oó]n|laceraci[oó]n|escoriaci[oó]n)\b/iu.test(text))return false;
    if(!text||text.length>110||/^\d/.test(text)||/[.!?;,]/.test(text))return false;
    return /^(?:EXAMEN\s+(?:EXTERNO|INTERNO)|CABEZA|CUELLO|T[ÓO]RAX|ABDOMEN|PELVIS|MIEMBROS(?:\s+(?:SUPERIORES|INFERIORES))?|EXTREMIDADES|REGI[ÓO]N\s+.+)$/iu.test(text)||(/\p{L}/u.test(text)&&text===text.toLocaleUpperCase('es'))||(/:$/.test(line)&&text.split(' ').length<=9);
  };
  const parse=(text,headings=true)=>{
    const groups=[];let group={heading:'',items:[]},pending='';
    const flush=()=>{if(pending.trim())group.items.push(clean(pending));pending='';};
    const next=heading=>{flush();if(group.items.length)groups.push(group);group={heading:headings?clean(heading).replace(/^#{1,6}\s*/u,'').replace(/:$/,''):'',items:[]};};
    for(const raw of String(text||'').replace(/\r\n?/g,'\n').split('\n')){
      const line=clean(raw);if(!line){flush();continue;}
      if(/^(?:LESIONES\s+TRAUM[ÁA]TICAS|DESCRIPCI[ÓO]N\s+DE\s+LESIONES|LESIONES)\s*:?$/iu.test(line))continue;
      if(/^Con el cad[áa]ver sobre la mesa de necropsias/iu.test(line))continue;
      if(isHeading(line)){next(line);continue;}
      const marker=/^(?:[•●▪◦‣*\-–—]\s*|\d{1,3}[.)]\s+)/u;
      const itemStart=/^(?:\d{1,2}\s+)?(?:herida|excoriaci[oó]n|excoriaciones|equimosis|hematoma|fractura|contusi[oó]n|lesi[oó]n|laceraci[oó]n|escoriaci[oó]n|escoriaciones|abrasiones|abrasi[oó]n)\b/iu;
      if(marker.test(line)||itemStart.test(line)){flush();pending=line.replace(marker,'');}
      else pending+=(pending?' ':'')+line;
    }
    flush();if(group.items.length)groups.push(group);
    return headings?groups:[{heading:'',items:groups.flatMap(group=>group.items)}].filter(group=>group.items.length);
  };
  const serialize=(groups,headings=true)=>groups.filter(group=>group.items.some(item=>clean(item))).map(group=>{
    const heading=headings?clean(group.heading).replace(/:$/,''):'';
    return (heading?heading+':\n':'')+group.items.map(clean).filter(Boolean).map(item=>'- '+item.replace(/^[-•]\s*/, '')).join('\n');
  }).join('\n');
  return {parse,serialize,isHeading};
});

if(typeof document==='object')(()=>{
  const api=window.UIATLesionText;if(!api)return;
  const script=document.currentScript;
  const vendor=new URL('../vendor/tesseract/',script?.src||new URL('assets/js/lesion-import.js',location.href));
  let library;
  const loadLibrary=()=>library ||= new Promise((resolve,reject)=>{
    if(window.Tesseract){resolve(window.Tesseract);return;}
    const tag=document.createElement('script');tag.src=new URL('tesseract.min.js',vendor);tag.onload=()=>resolve(window.Tesseract);tag.onerror=()=>{library=null;tag.remove();reject(Error('No se pudo cargar la lectura de imágenes. Puedes pegar el texto.'));};document.head.append(tag);
  });
  const el=(tag,text,className)=>{const node=document.createElement(tag);if(text!==undefined)node.textContent=text;if(className)node.className=className;return node;};
  const button=(text,handler)=>{const node=el('button',text,'lesion-button');node.type='button';node.addEventListener('click',handler);return node;};
  document.querySelectorAll('[data-lesion-editor]').forEach(container=>{
    const hidden=container.querySelector('textarea[hidden]');if(!hidden)return;
    const headings=container.dataset.name==='lesiones_protocolo';
    let groups=api.parse(hidden.value,headings);if(!groups.length)groups=[{heading:'',items:['']}];
    container.classList.add('lesion-editor');container.classList.remove('multi');
    const editor=el('div',undefined,'lesion-groups');
    const detail=el('details',undefined,'lesion-import');const summary=el('summary','Pegar texto o imagen de lesiones');detail.append(summary);
    const instructions=el('p',headings?'Conserva los encabezados del documento y coloca cada lesión en su propio campo.':'Coloca cada lesión en su propio campo, sin encabezados.','lesion-help');
    const pasted=el('textarea');pasted.rows=5;pasted.placeholder='Pega aquí el texto completo o una imagen (Ctrl+V / ⌘V).';pasted.setAttribute('aria-label','Texto o imagen de lesiones para importar');
    const upload=el('input');upload.type='file';upload.accept='image/png,image/jpeg,image/webp';upload.hidden=true;
    const status=el('p',undefined,'lesion-import-status');status.setAttribute('role','status');
    const preview=el('div',undefined,'lesion-import-preview');let imported=[];let working=false;let request=0;
    const mode=el('select');mode.setAttribute('aria-label','Cómo incorporar las lesiones');
    for(const [value,label] of [['append','Añadir a las existentes'],['replace','Reemplazar las existentes']]){const option=el('option',label);option.value=value;mode.append(option);}
    const sync=()=>{hidden.value=api.serialize(groups,headings);hidden.dispatchEvent(new Event('input',{bubbles:true}));};
    const buildGroups=(target,data,change)=>{
      target.replaceChildren();
      data.forEach((group,index)=>{
        const section=el('section',undefined,'lesion-group');
        if(headings){
          const row=el('div',undefined,'lesion-group-heading');const input=el('input');input.type='text';input.value=group.heading;input.placeholder='Encabezado (ej.: Examen externo o Cabeza)';input.setAttribute('aria-label',`Encabezado del grupo ${index+1}`);input.addEventListener('input',()=>{group.heading=input.value;change();});
          row.append(input,button('Quitar grupo',()=>{data.splice(index,1);if(!data.length)data.push({heading:'',items:['']});buildGroups(target,data,change);change();}));section.append(row);
        }
        const list=el('div',undefined,'lesion-rows');
        group.items.forEach((text,itemIndex)=>{
          const row=el('div',undefined,'lesion-row');const dash=el('span','-','lesion-dash');dash.setAttribute('aria-hidden','true');
          const input=el('textarea');input.rows=2;input.value=text;input.placeholder='Escribe una lesión';input.setAttribute('aria-label',`Lesión ${itemIndex+1}${group.heading?' · '+group.heading:''}`);input.addEventListener('input',()=>{group.items[itemIndex]=input.value;change();});
          const remove=button('×',()=>{group.items.splice(itemIndex,1);if(!group.items.length)group.items.push('');buildGroups(target,data,change);change();});remove.setAttribute('aria-label',`Quitar lesión ${itemIndex+1}`);
          row.append(dash,input,remove);list.append(row);
        });
        section.append(list,button('+ Añadir lesión',()=>{group.items.push('');buildGroups(target,data,change);change();target.querySelectorAll('.lesion-row textarea')[target.querySelectorAll('.lesion-row textarea').length-1]?.focus();}));target.append(section);
      });
      if(headings)target.append(button('+ Añadir encabezado',()=>{data.push({heading:'',items:['']});buildGroups(target,data,change);change();}));
    };
    const render=()=>buildGroups(editor,groups,sync);
    const apply=button('Incorporar lesiones',()=>{
      const valid=imported.map(group=>({heading:group.heading,items:group.items.map(text=>text.trim()).filter(Boolean)})).filter(group=>group.items.length);
      if(!valid.length){status.textContent='No hay lesiones para incorporar.';return;}
      groups=mode.value==='replace'?valid:[...groups.filter(group=>group.items.some(item=>item.trim())),...valid];
      if(!headings)groups=[{heading:'',items:groups.flatMap(group=>group.items)}];
      render();sync();detail.open=false;status.textContent='';preview.replaceChildren();imported=[];apply.hidden=true;editor.querySelector('textarea')?.focus();
    });apply.hidden=true;
    const separate=()=>{imported=api.parse(pasted.value,headings);buildGroups(preview,imported,()=>{});const count=imported.reduce((total,group)=>total+group.items.length,0);apply.hidden=count===0;status.textContent=count?`${count} lesiones para revisar. Corrige el texto antes de incorporarlas.`:'No se encontró texto de lesiones. Pega el contenido e intenta otra vez.';};
    const image=async file=>{
      if(working)return;
      if(!['image/png','image/jpeg','image/webp'].includes(file.type)||file.size>12*1024*1024){status.textContent='Usa una imagen PNG, JPG o WebP de hasta 12 MB.';return;}
      working=true;const current=++request;status.textContent='Leyendo la imagen en este navegador…';apply.hidden=true;let worker;
      try{
        const tesseract=await loadLibrary();
        worker=await tesseract.createWorker('spa',1,{workerPath:new URL('worker.min.js',vendor).href,corePath:new URL('core/',vendor).href,langPath:new URL('lang/',vendor).href,workerBlobURL:false,logger:message=>{if(current===request&&message.status==='recognizing text')status.textContent=`Leyendo imagen… ${Math.round(message.progress*100)} %`;}});
        const result=await worker.recognize(file);if(current!==request)return;
        pasted.value=result.data.text;separate();
      }catch(error){status.textContent='No se pudo leer la imagen. Prueba con una captura más nítida o pega el texto.';}
      finally{working=false;if(worker)await worker.terminate();}
    };
    pasted.addEventListener('paste',event=>{const item=[...(event.clipboardData?.items||[])].find(item=>item.type.startsWith('image/'));if(item){event.preventDefault();const file=item.getAsFile();if(file)image(file);}});
    upload.addEventListener('change',()=>{if(upload.files[0])image(upload.files[0]);upload.value='';});
    const controls=el('div',undefined,'lesion-import-controls');controls.append(button('Elegir imagen',()=>upload.click()),button('Separar lesiones del texto',()=>{if(!working)separate();}));
    detail.append(instructions,pasted,upload,controls,status,preview,mode,apply);
    container.replaceChildren(hidden,detail,editor);render();
    hidden.closest('form').addEventListener('submit',()=>{hidden.value=api.serialize(groups,headings);});
    window.addEventListener('pagehide',()=>{request++;});
  });
})();
