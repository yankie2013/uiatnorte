(() => {
  const form = document.getElementById('formatos-filters');
  if (!form) return;
  const search = form.elements.q, category = form.elements.categoria;
  const rows = [...document.querySelectorAll('.formato-row')];
  const results = document.getElementById('formatos-results-wrap');
  const status = document.getElementById('formatos-result');
  const normalize = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
  const filter = () => {
    const query = normalize(search.value.trim());let count = 0;
    const hasSearch = Boolean(query || category.value);
    for (const row of rows) {
      row.hidden = !hasSearch || Boolean((category.value && row.dataset.category !== category.value) || !normalize(row.dataset.search).includes(query));
      if (!row.hidden) count++;
    }
    results.hidden = !hasSearch || count === 0;
    status.textContent = !hasSearch ? 'Escribe un nombre o selecciona una categoría para buscar formatos.' : count ? `${count} formato${count === 1 ? '' : 's'} encontrado${count === 1 ? '' : 's'}` : 'No se encontraron formatos. Prueba otra búsqueda o categoría.';
  };
  search.addEventListener('input', filter);
  category.addEventListener('change', filter);
  form.addEventListener('submit', event => {event.preventDefault();filter();});
  filter();
})();
