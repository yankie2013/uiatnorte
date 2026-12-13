(() => {
  const dialog=document.createElement('dialog');dialog.className='participant-document-modal';dialog.setAttribute('aria-labelledby','participant-document-title');
  const header=document.createElement('header'),heading=document.createElement('div'),title=document.createElement('h2'),subtitle=document.createElement('p'),close=document.createElement('button');
  title.id='participant-document-title';subtitle.textContent='Los cambios se guardan en el registro y se reflejan en el informe.';heading.append(title,subtitle);
  close.type='button';close.className='btn-shell';close.textContent='Cerrar';header.append(heading,close);
  const status=document.createElement('p');status.className='participant-modal-status';status.setAttribute('role','status');
  const frame=document.createElement('iframe');frame.title='Formulario del participante';dialog.append(header,status,frame);document.body.append(dialog);
  const allowed=/^(?:itp|doc_lc|documento_(?:rml|dosaje|manifestacion|occiso|vehiculo))_(?:nuevo|editar)\.php$|^(?:vehiculo_editar|persona_identificar_nn)\.php$/;
  let opener=null,dirty=false,saving=false,loaded=false;
  const restorationKey=`participant-editor-return:${location.pathname}:${new URLSearchParams(location.search).get('accidente_id')||new URLSearchParams(location.search).get('id')||''}`;
  let restore;try{restore=sessionStorage.getItem(restorationKey);}catch{}
  if(restore){
    try{sessionStorage.removeItem(restorationKey);}catch{}
    try{const state=JSON.parse(restore);requestAnimationFrame(()=>requestAnimationFrame(()=>{
      for(const target of state.tabs){const button=[...document.querySelectorAll('[data-bs-target]')].find(button=>button.dataset.bsTarget===target);button?.click();}
      const source=state.block&&[...document.querySelectorAll('[data-block-id]')].find(node=>node.dataset.blockId===state.block);
      if(source)source.scrollIntoView({block:'center'});else window.scrollTo(0,state.scroll);
      if(source){source.classList.add('uri-source-updated');setTimeout(()=>source.classList.remove('uri-source-updated'),3500);}
    }));}catch{}
  }
  const requestClose=()=>{if(saving){status.textContent='Guardando el registro. Espera un momento.';return;}if(dirty&&!confirm('Tienes cambios sin guardar. ¿Deseas descartarlos?'))return;dialog.close();};
  close.addEventListener('click',requestClose);
  dialog.addEventListener('cancel',event=>{event.preventDefault();requestClose();});
  dialog.addEventListener('close',()=>{frame.src='about:blank';opener?.focus();});
  document.addEventListener('click',event=>{
    const link=event.target.closest('a[href]');if(!link)return;
    if(!link.matches('.js-inline-open,[data-participant-document]'))return;
    const url=new URL(link.href,location.href);
    if(url.origin!==location.origin||!allowed.test(url.pathname.split('/').pop()))return;
    if(event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
    event.preventDefault();event.stopImmediatePropagation();
    if(dialog.open)return;
    const current=new URLSearchParams(location.search);
    const caseId=current.get('accidente_id')||current.get('id')||document.querySelector('.uri-report')?.dataset.caseId;
    if(caseId)url.searchParams.set('accidente_id',caseId);
    url.searchParams.set('embed','1');url.searchParams.set('case_embed','1');
    // The current unit and participant tabs remain selected while the editor is open.
    opener=link;dirty=false;saving=false;loaded=false;
    title.textContent=link.dataset.title||link.dataset.documentTitle||'Editar registro del participante';
    frame.title=title.textContent;status.textContent='Cargando formulario…';frame.src=url.href;dialog.showModal();close.focus();
  },true);
  frame.addEventListener('load',()=>{
    if(!dialog.open)return;
    if(loaded&&saving){saving=false;status.textContent='Revisa los campos indicados e intenta guardar nuevamente.';}else status.textContent='';
    loaded=true;
  });
  window.addEventListener('message',event=>{
    if(event.origin!==location.origin||event.source!==frame.contentWindow)return;
    const type=event.data?.type;
    if(type==='participant.ready'){saving=false;status.textContent='';}
    if(type==='participant.dirty')dirty=Boolean(event.data.dirty);
    if(type==='participant.saving'){saving=true;status.textContent='Guardando…';}
    if(type==='participant.cancel')requestClose();
    if(type==='participant.saved'){
      dirty=false;saving=false;
      const state={tabs:[...document.querySelectorAll('.nav-link.active[data-bs-target]')].map(node=>node.dataset.bsTarget),scroll:scrollY,block:opener?.closest('[data-block-id]')?.dataset.blockId};
      try{sessionStorage.setItem(restorationKey,JSON.stringify(state));}catch{}
      status.textContent='Guardado. Actualizando el informe…';
      if(window.UIATCaseWorkspace)window.UIATCaseWorkspace.reload();else location.reload();
    }
  });
  window.addEventListener('beforeunload',event=>{if(dialog.open&&(dirty||saving)){event.preventDefault();event.returnValue='';}});
})();
