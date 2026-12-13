(() => {
  if (window.uiatHoras24) return;
  window.uiatHoras24 = true;
  const normalize = value => {
    value = value.trim();
    if (/^\d{3,4}$/.test(value)) {value = value.padStart(4, '0'); value = value.slice(0, 2) + ':' + value.slice(2);}
    return value.replace(/^(\d):/, '0$1:');
  };
  const timeInput = input => {
    input.type = 'text'; input.dataset.time24 = '';
    input.placeholder = input.step === '1' ? 'HH:mm:ss' : 'HH:mm';
    input.pattern = '([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?';
    input.title = 'Hora en formato de 24 horas: 00:00 a 23:59';
    input.maxLength = 8;
    const apply = () => {const value = normalize(input.value); if (value !== input.value) {input.value = value; input.dispatchEvent(new Event('input', {bubbles:true}));}};
    input.addEventListener('blur', apply);
    input.addEventListener('input', () => {if (/^\d{4}$/.test(input.value)) apply();});
  };
  const enhance = root => {
    const inputs = [...(root.matches?.('input') ? [root] : []), ...root.querySelectorAll('input')];
    for (const input of inputs) {
      if (input.type === 'time') {timeInput(input); continue;}
      if (input.type !== 'datetime-local') continue;
      const initial = input.value, required = input.required;
      const group = document.createElement('span');
      group.style.cssText = 'display:flex;gap:8px;align-items:center;min-width:0;flex-wrap:wrap';
      const date = document.createElement('input'), time = document.createElement('input');
      date.type = 'date'; time.step = input.step;
      for (const part of [date,time]) {
        part.className = input.className; part.required = required; part.disabled = input.disabled;
        part.style.cssText = 'flex:1;min-width:130px;width:0';
        part.setAttribute('aria-label', (input.getAttribute('aria-label') || input.name || 'Fecha y hora') + (part === date ? ' · Fecha' : ' · Hora (24 horas)'));
      }
      timeInput(time);
      input.type = 'hidden'; input.required = false;
      input.after(group); group.append(date,time);
      const syncVisible = () => {
        const [day, hour = ''] = input.value.replace(' ', 'T').split('T');
        date.value = day || ''; time.value = hour;
      };
      // Keep existing editors that assign values programmatically working.
      const descriptor = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
      Object.defineProperty(input, 'value', {configurable:true,get(){return descriptor.get.call(this);},set(value){descriptor.set.call(this,value);syncVisible();}});
      const sync = () => {
        date.required = required || !!time.value; time.required = required || !!date.value;
        descriptor.set.call(input, date.value && time.value ? date.value + 'T' + time.value : '');
        input.dispatchEvent(new Event('input', {bubbles:true}));
        input.dispatchEvent(new Event('change', {bubbles:true}));
      };
      date.addEventListener('input',sync); time.addEventListener('input',sync);
      input.addEventListener('change',syncVisible);
      input.value = initial;
      input.form?.addEventListener('reset', () => setTimeout(() => {input.value = initial; date.required = required; time.required = required;},0));
    }
  };
  enhance(document);
  new MutationObserver(records => {for (const record of records) for (const node of record.addedNodes) if (node.nodeType === 1) enhance(node);}).observe(document.documentElement, {childList:true,subtree:true});
})();
