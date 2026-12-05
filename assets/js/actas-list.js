(() => {
  const selector = document.querySelector('.actas-new-selector');
  if (!selector) return;
  selector.addEventListener('click', event => {
    if (event.target.closest('a[href]')) selector.open = false;
  });
  document.addEventListener('click', event => {
    if (!selector.contains(event.target)) selector.open = false;
  });
  selector.addEventListener('keydown', event => {
    if (event.key === 'Escape') { selector.open = false;selector.querySelector('summary').focus(); }
  });
})();
