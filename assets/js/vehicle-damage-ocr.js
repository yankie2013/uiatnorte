(function () {
  'use strict';
  const systemLabels = [
    ['sistema_electrico_peritaje', 'Sistema eléctrico', 'SISTEMA\\s+ELECTRICO'],
    ['sistema_frenos_peritaje', 'Sistema de frenos', 'SISTEMA\\s+(?:DE\\s+)?FRENOS'],
    ['sistema_direccion_peritaje', 'Sistema de dirección', 'SISTEMA\\s+(?:DE\\s+)?DIRECCION'],
    ['sistema_transmision_peritaje', 'Sistema de transmisión', 'SISTEMA\\s+(?:DE\\s+)?TRANSMISION'],
    ['sistema_suspension_peritaje', 'Sistema de suspensión', 'SISTEMA\\s+(?:DE\\s+)?SUSPENSION'],
    ['planta_motriz_peritaje', 'Planta motriz', 'PLANTA\\s+MOTRIZ'],
    ['otros_peritaje', 'Otros', 'OTROS']
  ];
  function parseSystems(text) {
    const original = String(text || '').replace(/\r/g, '');
    const normalized = original.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
    const patterns = systemLabels.map(item => item[2]).join('|');
    const re = new RegExp('(?:^|\\n|[;]\\s*|\\s+[1-7][.)]\\s*)(?:[1-7][.)]?\\s*)?(' + patterns + ')\\s*[:.\\-]', 'g');
    const matches = [...normalized.matchAll(re)];
    const values = {};
    for (let i = 0; i < matches.length; i++) {
      const match = matches[i];
      const label = systemLabels.find(item => new RegExp('^' + item[2] + '$').test(match[1]));
      const end = i + 1 < matches.length ? matches[i + 1].index : original.length;
      let value = original.slice(match.index + match[0].length, end).trim();
      // A following numbered section, signature or seal does not belong to the last system.
      value = value.split(/\n\s*(?:[8-9][.)]|OBSERVACIONES\s*:|CONCLUSIONES\s*:|FIRMA\b|EL PERITO\b)/i)[0];
      value = value.replace(/^da[ñn]os\s*:\s*/i, '').replace(/\s+/g, ' ').trim();
      if (value && !values[label[0]]) values[label[0]] = value;
    }
    return values;
  }
  window.UIATDamageOCR = {
    parseSystems,
    systemLabels,
    review(form, textBox, reviewed, applyBtn) {
      const panel = document.createElement('section');
      panel.className = 'damage-system-preview';panel.hidden = true;
      panel.setAttribute('aria-label', 'Sistemas detectados para revisar');
      textBox.before(panel);
      let fields = {};
      return {
        clear() { fields = {};panel.replaceChildren();panel.hidden = true; },
        render() {
          fields = parseSystems(textBox.value);panel.replaceChildren();
          panel.hidden = Object.keys(fields).length === 0;
          if (panel.hidden) return;
          const title = document.createElement('h4');title.textContent = 'Sistemas detectados: revisa cada valor';panel.append(title);
          const help = document.createElement('p');help.textContent = 'Se aplicarán solo los campos marcados. Los que ya tienen datos quedan sin marcar para conservarlos.';panel.append(help);
          for (const [name, label] of systemLabels) {
            if (!fields[name]) continue;
            const target = form.elements.namedItem(name);
            if (!target) continue;
            const section = document.createElement('div');section.className = 'damage-system-item';
            const caption = document.createElement('label');
            const check = document.createElement('input');check.type = 'checkbox';check.checked = !target.value.trim();check.dataset.system = name;
            caption.append(check, document.createTextNode(label + (target.value.trim() ? ' · ya tiene datos' : '')));
            const value = document.createElement('textarea');value.rows = 2;value.value = fields[name];value.dataset.systemValue = name;value.setAttribute('aria-label', label + ' detectado');
            for (const node of [check, value]) node.addEventListener('input', () => { reviewed.checked = false;applyBtn.disabled = true; });
            section.append(caption,value);panel.append(section);
          }
        },
        hasSystems() {return Object.keys(fields).length > 0;},
        apply() {
          let count = 0;
          for (const check of panel.querySelectorAll('input[data-system]:checked')) {
            const value = panel.querySelector('[data-system-value="' + check.dataset.system + '"]').value.trim();
            const target = form.elements.namedItem(check.dataset.system);
            if (!target || !value) continue;
            target.value = value;
            target.dispatchEvent(new Event('input', {bubbles:true}));
            target.dispatchEvent(new Event('change', {bubbles:true}));count++;
          }
          return count;
        },
        looksLikeFullDocument() {return /POLIC[IÍ]A NACIONAL|INFORMACI[OÓ]N (?:DEL ACCIDENTE|DE LA AUTORIDAD)|AUTORIDAD SOLICITANTE/i.test(textBox.value);}
      };
    },
    attach(wrap, preview, changed) {
      const canvas = document.createElement('canvas');
      canvas.className = 'damage-crop-canvas';
      canvas.setAttribute('aria-label', 'Arrastra sobre la imagen para seleccionar el bloque de sistemas y daños');
      const help = document.createElement('p');
      help.className = 'damage-crop-help';
      help.textContent = 'Arrastra sobre la imagen para marcar el bloque de sistemas y daños. Excluye sellos, membretes y datos del vehículo.';
      const reset = document.createElement('button');
      reset.type = 'button'; reset.className = 'btn'; reset.textContent = 'Usar imagen completa';
      preview.after(help, canvas, reset);
      preview.style.display = 'none';
      let image = null, rect = null, start = null;
      const draw = () => {
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
        if (rect) {
          ctx.fillStyle = '#14283d77';ctx.fillRect(0, 0, canvas.width, canvas.height);
          ctx.drawImage(image, rect.x / canvas.width * image.naturalWidth, rect.y / canvas.height * image.naturalHeight,
            rect.w / canvas.width * image.naturalWidth, rect.h / canvas.height * image.naturalHeight, rect.x, rect.y, rect.w, rect.h);
          ctx.strokeStyle = '#1688e8';ctx.lineWidth = 3;ctx.strokeRect(rect.x, rect.y, rect.w, rect.h);
        }
      };
      preview.addEventListener('load', () => {
        image = preview;rect = null;start = null;
        canvas.width = Math.min(1000, image.naturalWidth);
        canvas.height = Math.round(image.naturalHeight * canvas.width / image.naturalWidth);
        draw();help.textContent = 'Marca el bloque de sistemas y daños arrastrando sobre la imagen, o usa la imagen completa si ya está recortada.';
      });
      const point = event => {
        const box = canvas.getBoundingClientRect();
        return {x:Math.max(0, Math.min(canvas.width, (event.clientX - box.left) * canvas.width / box.width)),
          y:Math.max(0, Math.min(canvas.height, (event.clientY - box.top) * canvas.height / box.height))};
      };
      canvas.addEventListener('pointerdown', event => {
        if (!image) return;
        event.preventDefault();start = point(event);canvas.setPointerCapture(event.pointerId);
      });
      canvas.addEventListener('pointermove', event => {
        if (!start) return;
        const end = point(event);
        rect = {x:Math.min(start.x,end.x), y:Math.min(start.y,end.y), w:Math.abs(start.x-end.x), h:Math.abs(start.y-end.y)};
        draw();
      });
      const finish = () => {
        if (!start) return;
        start = null;
        if (!rect || rect.w < 8 || rect.h < 8) rect = null;
        draw();changed();help.textContent = rect ? 'Zona de daños seleccionada. Procesa la imagen para leer este recorte.' : 'Selección demasiado pequeña. Vuelve a marcar el párrafo de daños.';
      };
      canvas.addEventListener('pointerup', finish);
      canvas.addEventListener('pointercancel', finish);
      reset.addEventListener('click', () => {rect = null;if(image)draw();changed();help.textContent = 'Se leerá la imagen completa. Asegúrate de que contenga los sistemas o daños que deseas importar.';});
      return {
        async prepare(data) {
          const source = new Image();source.src = data;await source.decode();
          const area = rect ? {x:rect.x/canvas.width*source.naturalWidth,y:rect.y/canvas.height*source.naturalHeight,w:rect.w/canvas.width*source.naturalWidth,h:rect.h/canvas.height*source.naturalHeight}
            : {x:0,y:0,w:source.naturalWidth,h:source.naturalHeight};
          // Preserve detail while enlarging small text; add a clean margin around the crop.
          const scale = Math.min(2, 4000 / Math.max(area.w,area.h));
          const out = document.createElement('canvas');out.width = Math.ceil(area.w*scale)+40;out.height = Math.ceil(area.h*scale)+40;
          const ctx = out.getContext('2d');ctx.fillStyle = '#fff';ctx.fillRect(0,0,out.width,out.height);
          ctx.filter = 'grayscale(1) contrast(1.15)';ctx.drawImage(source,area.x,area.y,area.w,area.h,20,20,area.w*scale,area.h*scale);
          return out.toDataURL('image/png');
        }
      };
    }
  };
})();
