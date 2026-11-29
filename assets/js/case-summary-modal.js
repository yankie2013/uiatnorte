// Reuse the case summary, including above a still-open analysis editor.
(() => {
  'use strict';
  const modal = document.getElementById('case-summary-modal');
  if (!modal) return;
  const close = modal.querySelector('.js-case-summary-close');
  let opener = null;
  const reset = () => {
    modal.hidden = true;
    document.querySelectorAll('[aria-controls="case-summary-modal"]').forEach(link => link.setAttribute('aria-expanded', 'false'));
    if (opener?.isConnected) opener.focus();
    opener = null;
  };
  const dismiss = () => {if (modal.open) modal.close(); reset();};
  const show = trigger => {
    if (modal.open) {close?.focus(); return;}
    opener = trigger;
    modal.hidden = false;
    modal.showModal();
    trigger?.setAttribute('aria-expanded', 'true');
    close?.focus();
  };
  document.addEventListener('click', event => {
    const trigger = event.target.closest('.js-case-summary-open, .report-summary-link');
    if (!trigger) return;
    event.preventDefault();
    show(trigger);
  });
  close?.addEventListener('click', dismiss);
  modal.addEventListener('click', event => {if (event.target === modal) dismiss();});
  modal.addEventListener('cancel', event => {event.preventDefault(); dismiss();});
  modal.addEventListener('close', reset);
  document.addEventListener('keydown', event => {
    if (event.ctrlKey && event.altKey && event.key.toLowerCase() === 's') {
      event.preventDefault(); show(document.activeElement);
    } else if (event.key === 'Escape' && modal.open) {
      event.preventDefault(); event.stopImmediatePropagation(); dismiss();
    }
  }, true);
  const decorate = () => {
    if (!document?.body) return;
    document.querySelectorAll('.report-analysis h3, .report-risk-dialog h3').forEach(heading => {
      if (heading.querySelector('.report-summary-link')) return;
      const link = document.createElement('a');
      link.href = '#case-summary-modal';
      link.className = 'report-summary-link';
      link.textContent = 'Resumen SIDPOL ↗';
      link.setAttribute('aria-controls', modal.id);
      link.setAttribute('aria-expanded', 'false');
      link.setAttribute('aria-haspopup', 'dialog');
      heading.classList.add('report-summary-heading');
      heading.append(link);
    });
  };
  decorate();
  const observer = new MutationObserver(decorate);
  observer.observe(document.body, {childList: true, subtree: true});
  window.addEventListener('pagehide', () => observer.disconnect(), {once: true});
})();
