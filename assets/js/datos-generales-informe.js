(() => {
  const report=document.querySelector('.dgi-report');if(!report)return;
  const current=new URLSearchParams(location.search);
  const restorationKey=`participant-editor-return:${location.pathname}:${current.get('accidente_id')||current.get('id')||''}`;
  let pending=null;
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
      const target=insideSituation?'#dgi-intervinientes':'#participantes';
      const tab=[...document.querySelectorAll('[data-bs-target],a[href]')].find(node=>node.dataset.bsTarget===target||node.getAttribute('href')===target);
      tab?.click();
    }
  });
  // Existing participant/general forms keep their validation and save handlers.
  // Restore the report location after their successful page refresh.
  document.addEventListener('submit',event=>{
    if(!pending||event.target.dataset.shell!==pending.shell)return;
    try{sessionStorage.setItem(restorationKey,JSON.stringify(pending.state));}catch{}
  },true);
})();
