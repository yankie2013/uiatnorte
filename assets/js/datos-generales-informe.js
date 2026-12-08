(() => {
  const report=document.querySelector('.dgi-report');if(!report)return;
  const current=new URLSearchParams(location.search);
  const restorationKey=`participant-editor-return:${location.pathname}:${current.get('accidente_id')||current.get('id')||''}`;
  let pending=null;
  const participantsPaper=report.querySelector('#dgi-intervinientes > .dgi-paper');
  const participantsAnchor=document.createComment('Contenido de intervinientes');
  const participantsModal=document.createElement('dialog');
  participantsModal.className='dgi-participants-modal';
  participantsModal.setAttribute('aria-labelledby','dgi-participants-modal-title');
  const modalHeader=document.createElement('header');
  modalHeader.className='dgi-participants-modal-header';
  const modalTitle=document.createElement('h2');
  modalTitle.id='dgi-participants-modal-title';
  modalTitle.textContent='Editar participantes · Intervinientes';
  const modalClose=document.createElement('button');
  modalClose.type='button';modalClose.className='btn-shell';modalClose.textContent='Cerrar';
  modalHeader.append(modalTitle,modalClose);participantsModal.append(modalHeader);report.append(participantsModal);
  let participantsOpener=null;
  modalClose.addEventListener('click',()=>participantsModal.close());
  participantsModal.addEventListener('close',()=>{
    if(participantsPaper&&participantsAnchor.parentNode)participantsAnchor.replaceWith(participantsPaper);
    participantsOpener?.focus({preventScroll:true});
  });
  const openParticipants=opener=>{
    if(!participantsPaper||participantsModal.open)return;
    participantsOpener=opener;participantsPaper.before(participantsAnchor);
    participantsModal.append(participantsPaper);participantsModal.showModal();modalClose.focus();
  };

  const capture=()=>({tabs:[...document.querySelectorAll('.nav-link.active[data-bs-target]')].map(node=>node.dataset.bsTarget),scroll:scrollY});
  report.addEventListener('click',event=>{
    const edit=event.target.closest('[data-dgi-edit-shell]');
    if(edit){
      const name=edit.dataset.dgiEditShell;
      const opener=[...document.querySelectorAll('.js-edit-start[data-shell]')].find(node=>node.dataset.shell===name);
      if(!opener)return;
      pending={shell:name,state:capture()};opener.click();return;
    }
    if(event.target.closest('.js-header-edit-general'))pending={shell:'general-accidente',state:capture()};
    if(event.target.closest('[data-dgi-participants]')){
      const insideSituation=event.target.closest('#dgi-situacion');
      if(insideSituation){openParticipants(event.target.closest('[data-dgi-participants]'));return;}
      if(participantsModal.open)participantsModal.close();
      const target='#participantes';
      const tab=[...document.querySelectorAll('[data-bs-target],a[href]')].find(node=>node.dataset.bsTarget===target||node.getAttribute('href')===target);
      tab?.click();
    }
  });
  const interventionForm=report.querySelector('[data-dgi-intervention]');
  const listEditors=[...report.querySelectorAll('[data-dgi-list-editor]')];
  const syncList=editor=>{
    interventionForm.elements.namedItem(editor.dataset.dgiListEditor).value=[...editor.querySelectorAll('[data-paragraph-text]')].map(node=>node.textContent).join('\n');
  };
  const commitParagraph=editor=>{
    const draft=editor.querySelector('[data-paragraph-draft]');
    const text=draft.value.replace(/\s*\r?\n\s*/g,' ').trim();if(!text)return;
    const editing=editor.querySelector('[data-paragraph-editing]');
    if(editing){editing.querySelector('[data-paragraph-text]').textContent=text;editing.removeAttribute('data-paragraph-editing');}
    else{
      const row=document.createElement('li'),content=document.createElement('span'),controls=document.createElement('span');
      content.dataset.paragraphText='';content.textContent=text;controls.className='dgi-paragraph-controls';
      for(const [action,label] of [['paragraphEdit','Editar'],['paragraphRemove','Quitar']]){const button=document.createElement('button');button.type='button';button.className='btn-shell';button.dataset[action]='';button.textContent=label;controls.append(button);}
      row.append(content,controls);editor.querySelector('ul').append(row);
    }
    draft.value='';editor.querySelector('[data-paragraph-add]').textContent='+ Agregar párrafo';syncList(editor);
  };
  listEditors.forEach(editor=>{
    editor.addEventListener('click',event=>{
      const button=event.target.closest('button');if(!button)return;
      const draft=editor.querySelector('[data-paragraph-draft]');
      if(button.hasAttribute('data-paragraph-add')){commitParagraph(editor);draft.focus();}
      if(button.hasAttribute('data-paragraph-remove')){
        const row=button.closest('li');if(row.hasAttribute('data-paragraph-editing')){draft.value='';editor.querySelector('[data-paragraph-add]').textContent='+ Agregar párrafo';}row.remove();syncList(editor);
      }
      if(button.hasAttribute('data-paragraph-edit')){
        commitParagraph(editor);const row=button.closest('li');row.dataset.paragraphEditing='';draft.value=row.querySelector('[data-paragraph-text]').textContent;
        editor.querySelector('[data-paragraph-add]').textContent='Actualizar párrafo';draft.focus();
      }
    });
  });
  interventionForm?.addEventListener('submit',async event=>{
    event.preventDefault();
    const button=event.submitter||report.querySelector('[form="dgi-intervention-form"][type="submit"]');
    const status=button.closest('.dgi-intervention-section').querySelector('[data-dgi-intervention-status]');
    listEditors.forEach(commitParagraph);
    button.disabled=true;status.textContent='Guardando…';
    try{
      const response=await fetch(interventionForm.action,{method:'POST',body:new FormData(interventionForm),credentials:'same-origin'});
      const result=await response.json();if(!response.ok||!result.ok)throw new Error(result.message||'No se pudo guardar.');
      interventionForm.elements.version.value=result.version;status.textContent='Cambios guardados. Ya están disponibles en Word.';
    }catch(error){status.textContent=error.message||'No se pudo guardar. Inténtalo nuevamente.';}
    finally{button.disabled=false;}
  });
  // Existing participant/general forms keep their validation and save handlers.
  // Restore the report location after their successful page refresh.
  document.addEventListener('submit',event=>{
    if(!pending||event.target.dataset.shell!==pending.shell)return;
    try{sessionStorage.setItem(restorationKey,JSON.stringify(pending.state));}catch{}
  },true);
})();
