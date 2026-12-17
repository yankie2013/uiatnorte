(() => {
  'use strict';
  const welcome=document.getElementById('office-welcome');
  const form=document.getElementById('frmOficio'), type=document.getElementById('tipo'), template=document.getElementById('plantilla_nombre');
  if(!welcome||!form||!type||!template)return;
  const el=(tag,text='',className='')=>{const node=document.createElement(tag);node.textContent=text;node.className=className;return node;};
  const btn=(text,action,className='btn')=>{const node=el('button',text,className);node.type='button';node.addEventListener('click',action);return node;};
  const fields=el('div','','office-welcome-fields');while(form.firstChild)fields.append(form.firstChild);
  const heading=welcome.querySelector('h2');
  const intro=welcome.querySelector('.office-welcome-intro');
  const choices=welcome.querySelector('.office-welcome-choices');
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
  choices.querySelectorAll('[data-welcome-type]').forEach(card=>card.addEventListener('click',()=>choose(card.dataset.welcomeType)));
  const change=btn('← Cambiar tipo o plantilla',()=>showWelcome(),'btn office-welcome-change');change.hidden=true;
  const showWelcome=()=>{placeholder.after(templateField);templateField.hidden=false;fields.hidden=true;welcome.hidden=false;change.hidden=true;choices.hidden=false;step.hidden=true;intro.textContent='Bienvenido a Oficios. ¿Qué deseas hacer hoy?';heading.focus();};
  welcome.append(step);form.append(welcome,change,fields);
  form.addEventListener('submit',event=>{if(!welcome.hidden){event.preventDefault();if(!step.hidden)next.click();}});
  showWelcome();
  form.removeAttribute('data-welcome-pending');
})();
