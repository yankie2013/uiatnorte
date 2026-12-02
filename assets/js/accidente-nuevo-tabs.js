(() => {
  const form=document.querySelector('form.accident-form');if(!form)return;
  const definitions=[['evento','Registro y evento',['registro-title','clasificacion-title']],['ubicacion','Ubicación',['ubicacion-title']],['fechas','Fechas y comunicación',['fechas-title','comunicacion-title']],['autoridades','Autoridades',['fiscalia-title']],['descripcion','Descripción',['relato-title']]];
  const sections=[...form.querySelectorAll(':scope > .form-block')];
  const nav=document.createElement('div');nav.className='new-case-tabs';nav.setAttribute('role','tablist');nav.setAttribute('aria-label','Nuevo expediente');
  const panels=document.createElement('div');panels.className='new-case-panels';const groups=[];
  for(const [key,label,ids] of definitions){
    const nodes=sections.filter(node=>ids.includes(node.getAttribute('aria-labelledby')));if(!nodes.length)continue;
    const button=document.createElement('button');button.type='button';button.id=`new-case-tab-${key}`;button.textContent=label;button.setAttribute('role','tab');
    const panel=document.createElement('section');panel.id=`new-case-panel-${key}`;panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',button.id);button.setAttribute('aria-controls',panel.id);panel.append(...nodes);nav.append(button);panels.append(panel);groups.push({button,panel});
  }
  if(!groups.length)return;
  sections.filter(node=>!panels.contains(node)).forEach(node=>groups.at(-1).panel.append(node));
  const actions=form.querySelector('.accident-form-actions');actions.before(nav,panels);
  const previous=document.createElement('button'),next=document.createElement('button');previous.type=next.type='button';previous.className=next.className='btn';previous.textContent='Anterior';next.textContent='Siguiente';actions.prepend(previous,next);
  let active=0;
  const activate=index=>{active=index;groups.forEach((group,i)=>{group.panel.hidden=i!==index;group.button.setAttribute('aria-selected',String(i===index));group.button.tabIndex=i===index?0:-1;});previous.disabled=index===0;next.hidden=index===groups.length-1;};
  const reveal=control=>{const index=groups.findIndex(group=>group.panel.contains(control));if(index>=0)activate(index);};
  groups.forEach((group,index)=>{group.button.addEventListener('click',()=>activate(index));group.button.addEventListener('keydown',event=>{let target;if(event.key==='ArrowRight')target=(index+1)%groups.length;if(event.key==='ArrowLeft')target=(index+groups.length-1)%groups.length;if(event.key==='Home')target=0;if(event.key==='End')target=groups.length-1;if(target!==undefined){event.preventDefault();activate(target);groups[target].button.focus();}});});
  previous.addEventListener('click',()=>activate(Math.max(0,active-1)));
  next.addEventListener('click',()=>{const invalid=[...groups[active].panel.querySelectorAll('input,select,textarea')].find(input=>!input.checkValidity());if(invalid){invalid.reportValidity();return;}activate(Math.min(groups.length-1,active+1));groups[active].button.focus();});
  let firstInvalid=null;form.addEventListener('invalid',event=>{if(firstInvalid)return;firstInvalid=event.target;reveal(firstInvalid);queueMicrotask(()=>{firstInvalid=null;});},true);
  const validate=window.validarForm;
  if(typeof validate==='function')window.validarForm=()=>{
    const names=['lugar','cod_dep','cod_prov','cod_dist','comisaria_id','accidente_fecha','accidente_hora'];
    const missing=names.map(name=>form.elements.namedItem(name)).find(input=>input&&!input.value.trim());
    const missingGroup=['modalidad_ids[]','consecuencia_ids[]'].find(name=>!form.querySelector(`input[name="${name}"]:checked`));
    if(missing)reveal(missing);else if(missingGroup)reveal(form.querySelector(`input[name="${missingGroup}"]`));
    return validate();
  };
  activate(0);
  if(document.body.dataset.guidedEmbed==='1')return;
  const dialog=document.createElement('dialog');dialog.className='new-case-dialog';dialog.setAttribute('aria-labelledby','new-case-dialog-title');
  const header=document.createElement('header'),heading=document.createElement('div'),title=document.createElement('h2'),description=document.createElement('p'),close=document.createElement('button');
  title.id='new-case-dialog-title';title.textContent='Nuevo expediente';description.textContent='Completa los datos en las pestañas y guarda el expediente.';heading.append(title,description);close.type='button';close.className='btn';close.textContent='Cerrar';header.append(heading,close);
  const body=document.createElement('div');body.className='new-case-dialog-body';const wrap=document.querySelector('.accident-form-wrap');const error=document.querySelector('.accident-create > .wrap > .error');if(error)body.append(error);body.append(wrap);
  dialog.append(header,body);document.body.append(dialog);
  // Catalog and map dialogs must stay in the same top layer as the source form.
  document.querySelectorAll('body > .modal').forEach(modal=>dialog.append(modal));
  const original=()=>JSON.stringify([...new FormData(form)]);const initial=original();let submitting=false,touched=false;
  for(const type of ['input','change'])form.addEventListener(type,event=>{if(event.isTrusted)touched=true;});
  form.addEventListener('click',event=>{if(event.isTrusted&&event.target.closest('.plus'))touched=true;});
  const leave=()=>{if(touched&&original()!==initial&&!confirm('Tienes datos sin guardar. ¿Deseas salir del registro?'))return;location.href='accidente_listar.php';};
  close.addEventListener('click',leave);dialog.addEventListener('cancel',event=>{event.preventDefault();if(dialog.querySelector('.modal.active'))return;leave();});
  form.addEventListener('submit',event=>{if(!event.defaultPrevented)submitting=true;});
  window.addEventListener('beforeunload',event=>{if(!submitting&&touched&&original()!==initial){event.preventDefault();event.returnValue='';}});
  const reopen=document.createElement('button');reopen.type='button';reopen.className='btn primary';reopen.textContent='Abrir formulario de nuevo expediente';reopen.addEventListener('click',()=>dialog.showModal());document.querySelector('.accident-create > .wrap')?.append(reopen);
  dialog.showModal();
})();
