(() => {
  document.querySelectorAll('textarea[name="ocurrencia_policial"]').forEach(source=>{
    if(source.dataset.occurrencesReady)return;source.dataset.occurrencesReady='1';
    const editor=document.createElement('div');editor.className='police-occurrences';
    const list=document.createElement('div'),add=document.createElement('button');add.type='button';add.className='btn btn-shell';add.textContent='+ Agregar ocurrencia';editor.append(list,add);source.after(editor);source.hidden=true;
    const sync=()=>{source.value=[...list.querySelectorAll('textarea')].map(field=>field.value.trim()).filter(Boolean).join('\n\n\n');source.dispatchEvent(new Event('input',{bubbles:true}));};
    const renumber=()=>[...list.children].forEach((row,i)=>{row.querySelector('label').textContent=`Ocurrencia ${i+1}`;row.querySelector('textarea').setAttribute('aria-label',`Ocurrencia policial ${i+1}`);});
    const row=value=>{
      const wrap=document.createElement('div');wrap.className='police-occurrence';const heading=document.createElement('div'),label=document.createElement('label'),remove=document.createElement('button'),field=document.createElement('textarea');
      heading.className='police-occurrence-heading';remove.type='button';remove.className='btn btn-shell';remove.textContent='Quitar';field.rows=6;field.value=value;field.placeholder='Pega o escribe la transcripción de esta ocurrencia';
      heading.append(label,remove);wrap.append(heading,field);list.append(wrap);field.addEventListener('input',sync);
      remove.addEventListener('click',()=>{if(field.value.trim()&&!confirm('¿Quitar esta ocurrencia del formulario?'))return;wrap.remove();if(!list.children.length)row('');renumber();sync();});renumber();return field;
    };
    const values=source.value.replace(/\r\n?/g,'\n').split(/\n[\t ]*\n[\t ]*\n+/).map(value=>value.trim()).filter(Boolean);(values.length?values:['']).forEach(row);
    add.addEventListener('click',()=>{const field=row('');field.focus();});source.form?.addEventListener('submit',sync,true);
    // Source links focus the first editable occurrence instead of its storage field.
    if(new URLSearchParams(location.search).get('focus')==='ocurrencia_policial')list.querySelector('textarea')?.focus();
  });
})();
