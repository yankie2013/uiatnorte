// Delegated so newly inserted document rows retain the disclosure behavior.
document.addEventListener('click', (event) => {
  const button = event.target.closest('.received-content-toggle');
  if (!button) return;
  const expanded = button.getAttribute('aria-expanded') !== 'true';
  button.setAttribute('aria-expanded', String(expanded));
  button.title = expanded ? 'Haz clic para contraer el contenido' : 'Haz clic para leer el contenido completo';
});

(() => {
  document.querySelectorAll('.received-annex-trigger').forEach(button => {
    const panel = document.getElementById(button.getAttribute('popovertarget'));
    if (!panel || !panel.showPopover) return;
    let timer;
    const position = () => {
      const rect = button.getBoundingClientRect();
      panel.style.left = Math.max(12, Math.min(rect.left, innerWidth - panel.offsetWidth - 12)) + 'px';
      const below = rect.bottom + 8;
      panel.style.top = Math.max(12, below + panel.offsetHeight <= innerHeight - 12 ? below : rect.top - panel.offsetHeight - 8) + 'px';
    };
    const open = () => { clearTimeout(timer); if (!panel.matches(':popover-open')) panel.showPopover(); position(); };
    const close = () => { timer = setTimeout(() => { if (!panel.matches(':hover') && !button.matches(':focus')) panel.hidePopover(); }, 180); };
    button.addEventListener('pointerenter', event => { if (event.pointerType === 'mouse') open(); });
    button.addEventListener('pointerleave', close);
    button.addEventListener('blur', close);
    panel.addEventListener('pointerenter', () => clearTimeout(timer));
    panel.addEventListener('pointerleave', close);
    panel.addEventListener('toggle', () => { if (panel.matches(':popover-open')) position(); });
    window.addEventListener('resize', () => { if (panel.matches(':popover-open')) position(); });
  });
})();
