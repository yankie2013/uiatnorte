(() => {
  const form=document.getElementById('accidente-inline-form');if(!form)return;
  const sections=[...form.children].filter(node=>node.classList.contains('section-block'));
  const definitions=[['evento','Evento',['Clasificación del evento','Identificación']],['ubicacion','Ubicación',['Ubicación']],['fechas','Fechas y comunicación',['Fechas','Comunicación']],['autoridades','Autoridades',['Autoridades','Carpeta Fiscal']],['descripcion','Descripción',['Descripción']]];
  const nav=document.createElement('div');nav.className='general-form-tabs';nav.setAttribute('role','tablist');nav.setAttribute('aria-label','Datos del accidente');
  const panels=document.createElement('div');panels.className='general-form-panels';
  const groups=[];
  for(const [key,label,titles] of definitions){
    const matched=sections.filter(section=>titles.includes(section.querySelector('.section-title')?.textContent.trim()));if(!matched.length)continue;
    const panel=document.createElement('section');panel.id=`general-panel-${key}`;panel.setAttribute('role','tabpanel');
    const button=document.createElement('button');button.type='button';button.id=`general-tab-${key}`;button.setAttribute('role','tab');button.setAttribute('aria-controls',panel.id);
    panel.setAttribute('aria-labelledby',button.id);button.textContent=label;panel.append(...matched);nav.append(button);panels.append(panel);groups.push({button,panel});
  }
  if(!groups.length)return;
  // Future sections stay visible in the last tab; no controls are removed or disabled.
  sections.filter(section=>!panels.contains(section)).forEach(section=>groups.at(-1).panel.append(section));
  form.append(nav,panels);
  let active=0;
  const activate=index=>{active=index;groups.forEach((group,i)=>{group.panel.hidden=i!==index;group.button.setAttribute('aria-selected',String(i===index));group.button.tabIndex=i===index?0:-1;});};
  const reveal=control=>{const index=groups.findIndex(group=>group.panel.contains(control));if(index>=0)activate(index);};
  groups.forEach((group,index)=>{
    group.button.addEventListener('click',()=>activate(index));
    group.button.addEventListener('keydown',event=>{let next;if(event.key==='ArrowRight')next=(index+1)%groups.length;if(event.key==='ArrowLeft')next=(index+groups.length-1)%groups.length;if(event.key==='Home')next=0;if(event.key==='End')next=groups.length-1;if(next!==undefined){event.preventDefault();activate(next);groups[next].button.focus();}});
  });
  form.addEventListener('general:reveal',event=>reveal(event.detail.control));
  let firstInvalid=null;
  form.addEventListener('invalid',event=>{if(firstInvalid)return;firstInvalid=event.target;reveal(firstInvalid);queueMicrotask(()=>{firstInvalid=null;});},true);
  activate(0);
})();
