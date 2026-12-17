(() => {
  'use strict';
  const context=document.getElementById('office-welcome-context');
  const form=document.getElementById('frmOficio'), type=document.getElementById('tipo'), template=document.getElementById('plantilla_nombre');
  if(!context||!form||!type||!template)return;
  const {name}=JSON.parse(context.textContent);
  document.body.classList.add('office-editorial');
  const el=(tag,text='',className='')=>{const node=document.createElement(tag);node.textContent=text;node.className=className;return node;};
  const btn=(text,action,className='btn')=>{const node=el('button',text,className);node.type='button';node.addEventListener('click',action);return node;};
  const fields=el('div','','office-welcome-fields');while(form.firstChild)fields.append(form.firstChild);
  const welcome=el('section','','office-welcome');welcome.setAttribute('aria-labelledby','office-welcome-title');
  const eyebrow=el('p','NUEVO OFICIO','office-welcome-eyebrow');
  const heading=el('h2',name?`Hola, ${name}`:'Hola');heading.id='office-welcome-title';heading.tabIndex=-1;
  const intro=el('p','Bienvenido a Oficios. ¿Qué deseas hacer hoy?','office-welcome-intro');
  const choices=el('div','','office-welcome-choices');
  const step=el('div','','office-welcome-template');step.hidden=true;
  const stepTitle=el('h3');stepTitle.hidden=true;const slot=el('div','','office-welcome-template-slot');
  const templateField=template.closest('.c8,.c12'), placeholder=document.createComment('Categoría / plantilla');templateField.before(placeholder);
  const typeField=type.closest('.c4');
  const back=btn('← Volver',()=>showWelcome());
  const next=btn('Continuar →',()=>{if(!template.reportValidity())return;template.dispatchEvent(new Event('change',{bubbles:true}));placeholder.after(templateField);templateField.hidden=true;if(typeField)typeField.hidden=true;welcome.hidden=true;fields.hidden=false;change.hidden=false;form.querySelector('#fecha_emision')?.focus();},'btn primary');
  const actions=el('div','','office-welcome-actions');actions.append(back,next);step.append(stepTitle,slot,actions);
  const choose=value=>{
    if(type.value!==value){type.value=value;type.dispatchEvent(new Event('change',{bubbles:true}));}
    choices.hidden=true;step.hidden=false;intro.textContent=value==='SOLICITAR'?'Elige qué deseas solicitar.':'Elige qué deseas remitir.';
    stepTitle.textContent='Categoría o plantilla';slot.append(templateField);template.focus();
  };
  for(const [value,label,description,icon] of [['SOLICITAR','Solicitar','Pide documentos, información o diligencias.','↗'],['REMITIR','Remitir','Envía documentos, informes o diligencias.','↗']]){
    const card=btn('',()=>choose(value),'office-welcome-choice');card.append(el('span',icon,'office-welcome-icon'),el('strong',label),el('span',description));choices.append(card);
  }
  const change=btn('← Cambiar tipo o plantilla',()=>showWelcome(),'btn office-welcome-change');change.hidden=true;
  const showWelcome=()=>{placeholder.after(templateField);templateField.hidden=false;fields.hidden=true;welcome.hidden=false;change.hidden=true;choices.hidden=false;step.hidden=true;intro.textContent='Bienvenido a Oficios. ¿Qué deseas hacer hoy?';heading.focus();};
  welcome.append(eyebrow,heading,intro,choices,step);form.append(welcome,change,fields);
  form.addEventListener('submit',event=>{if(!welcome.hidden){event.preventDefault();if(!step.hidden)next.click();}});
  showWelcome();
})();
