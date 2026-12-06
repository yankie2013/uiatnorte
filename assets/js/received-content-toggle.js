// Delegated so newly inserted document rows retain the disclosure behavior.
document.addEventListener('click', (event) => {
  const button = event.target.closest('.received-content-toggle');
  if (!button) return;
  const expanded = button.getAttribute('aria-expanded') !== 'true';
  button.setAttribute('aria-expanded', String(expanded));
  button.title = expanded ? 'Haz clic para contraer el contenido' : 'Haz clic para leer el contenido completo';
});
