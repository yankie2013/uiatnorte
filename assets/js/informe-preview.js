(() => {
  if (window.uiatReportPreviewReady) return;
  window.uiatReportPreviewReady = true;
  document.addEventListener('click', event => {
    const opener = event.target.closest('[data-report-preview]');
    if (!opener) return;
    const unit = opener.dataset.reportPreview === 'unit';
    const source = unit ? opener.closest('[data-unit-panel]')?.querySelector('.uri-paper') : opener.closest('.report-analysis');
    if (!source) return;
    const dialog = document.createElement('dialog');
    dialog.className = 'informe-preview-modal';
    dialog.setAttribute('aria-labelledby', 'informe-preview-title');
    const header = document.createElement('header');
    const title = document.createElement('h2'); title.id = 'informe-preview-title';
    title.textContent = unit ? 'Vista previa · ' + opener.closest('.uri-unit-toolbar').querySelector('span').textContent : 'Vista previa · ' + source.querySelector('h3').textContent;
    const close = document.createElement('button'); close.type = 'button'; close.className = 'btn-shell'; close.textContent = 'Cerrar';
    header.append(title, close);
    const note = document.createElement('p'); note.className = 'informe-preview-note';
    note.textContent = 'Vista completa del contenido actual. Guarda los cambios antes de descargar Word. La paginación y el formato final dependen de la plantilla de Word.';
    const paper = document.createElement('div'); paper.className = 'informe-preview-paper';
    // Retain the report styles without creating another editable form.
    const scope = document.createElement('div'); scope.className = unit ? 'uri-report' : 'report-analysis';
    if (!unit) scope.dataset.section = source.dataset.section;
    const copy = source.cloneNode(true);
    const controls = [...source.querySelectorAll('input,textarea,select')];
    copy.querySelectorAll('input,textarea,select').forEach((input, index) => {
      if (input.type === 'hidden') {input.remove(); return;}
      const original = controls[index];
      const value = document.createElement('p'); value.className = 'informe-preview-value';
      value.textContent = original.tagName === 'SELECT' ? original.selectedOptions[0]?.textContent || '' : original.value;
      input.replaceWith(value);
    });
    copy.querySelectorAll('button,script,style,dialog,.uri-section-actions,.uri-source-note,.report-analysis-footer,.report-analysis-status,.report-analysis-empty,.report-row-actions').forEach(node => node.remove());
    copy.querySelectorAll('a').forEach(link => {const text = document.createElement('span'); text.textContent = link.textContent; link.replaceWith(text);});
    for (const node of [copy, ...copy.querySelectorAll('*')]) {
      for (const attr of ['id','for','form','aria-labelledby','aria-controls']) node.removeAttribute(attr);
    }
    copy.querySelectorAll('img').forEach(img => img.loading = 'eager');
    if (unit) scope.append(copy);
    else scope.append(...copy.childNodes);
    paper.append(scope); dialog.append(header, note, paper); document.body.append(dialog);
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {dialog.remove(); opener.focus({preventScroll:true});});
    dialog.showModal(); close.focus({preventScroll:true});
  });
})();
