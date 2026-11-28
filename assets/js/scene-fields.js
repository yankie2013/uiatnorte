(() => {
  'use strict';
  const node=(tag,text='')=>{const n=document.createElement(tag);n.textContent=text;return n;};
  window.SceneFields={
    meters(value) {
      const text=String(value??'').trim().replace(/\s*m\.?$/i,'').replace(',','.');
      if(!/^\d+(?:\.\d+)?$/.test(text) || !Number.isFinite(Number(text)) || Number(text)>999999.99) return '';
      const [whole,decimal]=(Math.round((Number(text)+Number.EPSILON)*100)/100).toFixed(2).split('.'); return whole.padStart(2,'0')+'.'+decimal+' m.';
    },
    id:()=> 'ev_'+(crypto.randomUUID ? crypto.randomUUID().replace(/-/g,'') : Date.now().toString(36)+Math.random().toString(36).slice(2)),
    list(root,values,kind,candidates=[],change=()=>{}) {
      const list=node('div');list.className='scene-fields-list';
      const add=node('button',kind==='evidencias'?'Añadir evidencia':'Añadir posición');add.type='button';add.className='btn-shell btn';
      const draw=()=>{list.replaceChildren();values.forEach((item,index)=>{
        const card=node('div');card.className='scene-fields-card';card.dataset.kind=kind;
        const fields=kind==='evidencias'?[['tipo','Tipo de evidencia','select'],['detalle','Qué evidencia se encontró','textarea'],['ubicacion','Dónde fue ubicada','textarea']]:[['unidad','Vehículo o persona involucrada','select'],['ubicacion','Posición final y ubicación','textarea']];
        fields.forEach(([key,label,type])=>{
          const wrap=node('label',label);const input=node(type);input.setAttribute('aria-label',label);
          if(type==='select'){
            input.append(new Option('Seleccionar…',''));
            const options=key==='tipo'?['Biológica','Material','Física']:candidates.map(c=>c.label);
            if(item[key]&&!options.includes(item[key]))options.push(item[key]);
            options.forEach(option=>input.append(new Option(option,option)));
          } else {input.rows=2;input.maxLength=20000;}
          input.value=item[key]||'';input.required=true;input.addEventListener('input',()=>{item[key]=input.value;change();});wrap.append(input);card.append(wrap);
        });
        const remove=node('button','Quitar');remove.type='button';remove.className='btn-shell btn ghost';remove.addEventListener('click',()=>{values.splice(index,1);draw();change();});card.append(remove);list.append(card);
      });};
      add.addEventListener('click',()=>{if(values.length>=200)return;values.push(kind==='evidencias'?{id:window.SceneFields.id(),tipo:'',detalle:'',ubicacion:''}:{unidad:'',ubicacion:''});draw();change();list.lastChild?.querySelector('select')?.focus();});
      root.append(add,list);draw();return draw;
    }
  };
})();
