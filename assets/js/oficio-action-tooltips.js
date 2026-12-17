(() => {
  'use strict';
  const root = document.getElementById('oficios');
  if (!root) return;
  const tooltip = document.createElement('div');
  tooltip.id = 'oficio-action-tooltip'; tooltip.className = 'oficio-action-tooltip';
  tooltip.setAttribute('role', 'tooltip'); tooltip.hidden = true; document.body.append(tooltip);
  let active = null;
  const hide = () => {
    if (active) {
      const ids = (active.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== tooltip.id);
      if (ids.length) active.setAttribute('aria-describedby', ids.join(' ')); else active.removeAttribute('aria-describedby');
    }
    active = null; tooltip.hidden = true;
  };
  const show = target => {
    if (!target || target === active) return;
    hide(); active = target;
    tooltip.textContent = target.getAttribute('title') || target.getAttribute('aria-label');
    if (!tooltip.textContent) {hide(); return;}
    target.setAttribute('aria-describedby', [target.getAttribute('aria-describedby'), tooltip.id].filter(Boolean).join(' '));
    tooltip.hidden = false;
    const box = target.getBoundingClientRect(), tip = tooltip.getBoundingClientRect();
    tooltip.style.left = Math.max(8, Math.min(innerWidth - tip.width - 8, box.left + box.width / 2 - tip.width / 2)) + 'px';
    tooltip.style.top = (box.top >= tip.height + 12 ? box.top - tip.height - 8 : box.bottom + 8) + 'px';
  };
  const action = target => target.closest('.module-actions a[title], .module-actions button[title], .module-actions select[aria-label]');
  root.addEventListener('mouseover', event => show(action(event.target)));
  root.addEventListener('focusin', event => show(action(event.target)));
  root.addEventListener('mouseout', event => {if (active && !active.contains(event.relatedTarget)) hide();});
  root.addEventListener('focusout', hide);
  root.addEventListener('click', hide);
  document.addEventListener('keydown', event => {if (event.key === 'Escape') hide();});
  window.addEventListener('scroll', hide, true); window.addEventListener('resize', hide);
})();
