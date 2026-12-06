(() => {
  'use strict';
  const root = document.getElementById('acta-camera-sources');
  const direct = document.getElementById('direct-videos');
  if (!root || !direct) return;
  root.classList.add('acta-sources-tabbed');
  root.append(direct);
  const offices = [...root.querySelectorAll('.office[data-office-id]')];
  const nav = document.createElement('div');nav.className = 'acta-source-tabs';nav.setAttribute('role','tablist');nav.setAttribute('aria-label','Oficios y videos presentados');
  root.querySelector('.office')?.before(nav);
  let current = offices.find(office => office.querySelector('.disk')) || offices[0];
  const keyNavigation = (list, event) => {
    const buttons = [...list.querySelectorAll('[role=tab]')];
    const index = buttons.indexOf(event.target);
    if (index < 0 || !['ArrowRight','ArrowLeft','Home','End'].includes(event.key)) return;
    event.preventDefault();
    const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length-1 : (index+(event.key==='ArrowRight'?1:-1)+buttons.length)%buttons.length;
    buttons[next].click();buttons[next].focus();
  };
  nav.addEventListener('keydown',event=>keyNavigation(nav,event));
  const sync = () => {
    for (const office of offices) {
      const active = office === current;
      office.hidden = !active;office.open = active;
      const tab = document.getElementById(office.dataset.sourceTab);
      tab?.setAttribute('aria-selected',String(active));if(tab)tab.tabIndex = active?0:-1;
    }
    direct.hidden = current?.dataset.officeId !== '0';
  };
  const activateOffice = office => {if (offices.includes(office)) {current=office;sync();}};
  offices.forEach((office,index)=>{
    const button = document.createElement('button');button.type='button';button.id='acta-source-tab-'+index;button.setAttribute('role','tab');
    office.id ||= 'acta-source-panel-'+index;office.dataset.sourceTab=button.id;
    office.setAttribute('role','tabpanel');office.setAttribute('aria-labelledby',button.id);
    button.setAttribute('aria-controls',office.id);
    button.textContent=office.dataset.officeId==='0'?'Videos presentados':office.dataset.tabLabel||'Oficio '+office.dataset.officeId;
    button.title=office.querySelector(':scope > summary')?.textContent.trim()||button.textContent;
    button.addEventListener('click',()=>activateOffice(office));nav.append(button);
  });
  sync();

  // Each media keeps its own file tabs; hiding a panel never removes or disables its fields.
  const fileStates = new WeakMap();
  const activateFile = file => {
    const state=file && fileStates.get(file.parentElement);if(!state)return;
    state.current=file;state.sync();file.closest('.disk')?.classList.remove('collapsed');
  };
  function initFiles(container) {
    if(fileStates.has(container))return;
    container.classList.add('acta-files-tabbed');
    const list=document.createElement('div');list.className='acta-file-tabs';list.setAttribute('role','tablist');list.setAttribute('aria-label','Archivos del medio');container.prepend(list);
    const state={current:null,sync:null};fileStates.set(container,state);
    state.sync=()=>{
      const files=[...container.children].filter(node=>node.classList.contains('file'));
      if(!files.includes(state.current))state.current=files[files.length-1]||null;
      list.replaceChildren();
      files.forEach((file,index)=>{
        file.id ||= 'acta-file-panel-'+(++initFiles.sequence);
        const button=document.createElement('button');button.type='button';button.id=file.id+'-tab';button.setAttribute('role','tab');button.setAttribute('aria-controls',file.id);
        const name=file.querySelector('[data-file-field=nombre_archivo]')?.value.trim();
        button.textContent=name||'Archivo '+(index+1);button.title=button.textContent;
        const selected=file===state.current;button.setAttribute('aria-selected',String(selected));button.tabIndex=selected?0:-1;
        file.hidden=!selected;file.setAttribute('role','tabpanel');file.setAttribute('aria-labelledby',button.id);
        if(selected)file.classList.remove('collapsed');
        button.addEventListener('click',()=>activateFile(file));list.append(button);
      });
    };
    list.addEventListener('keydown',event=>keyNavigation(list,event));
    container.addEventListener('input',event=>{
      if(event.target.matches('[data-file-field=nombre_archivo]')){
        const file=event.target.closest('.file'),tab=document.getElementById(file.id+'-tab');
        if(tab){tab.textContent=event.target.value.trim()||'Archivo';tab.title=tab.textContent;}
      }
    });
    new MutationObserver(records=>{
      for(const record of records)for(const node of record.addedNodes)if(node.nodeType===1&&node.classList.contains('file'))state.current=node;
      if(records.some(record=>[...record.addedNodes,...record.removedNodes].some(node=>node.nodeType===1&&node.classList.contains('file'))))state.sync();
    }).observe(container,{childList:true});
    state.sync();
  }
  initFiles.sequence=0;
  const discover=()=>root.querySelectorAll('.files').forEach(initFiles);
  new MutationObserver(discover).observe(root,{childList:true,subtree:true});discover();
  root.addEventListener('click',event=>{if(event.target.closest('.acta-files-tabbed .file-title'))event.stopImmediatePropagation();},true);
  window.UIATActaSources={activateOffice,activateFile,sync};
})();
