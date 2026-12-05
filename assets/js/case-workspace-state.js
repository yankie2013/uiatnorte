(() => {
  const tabs = document.getElementById('accTabs');
  if (!tabs) return;
  const buttonFor = id => [...tabs.querySelectorAll('.nav-link[data-bs-target]')].find(button => button.dataset.bsTarget === '#' + id);
  const active = () => tabs.querySelector('.nav-link.active[data-bs-target]')?.dataset.bsTarget.slice(1) || 'participantes';
  const urlFor = id => {
    const url = new URL(location.href);
    if (!buttonFor(id)) return url;
    url.searchParams.set('tab', id);
    if (url.searchParams.has('mobile_section') && url.searchParams.get('mobile_section') !== 'datos-generales') url.searchParams.set('mobile_section', id);
    return url;
  };
  const remember = (id = active()) => {
    if (buttonFor(id)) history.replaceState(history.state, '', urlFor(id));
    return id;
  };
  const restore = id => {
    const button = buttonFor(id);
    if (!button) return;
    if (!button.classList.contains('active')) button.click();
    remember(id);
  };
  window.UIATCaseWorkspace = {active, remember, restore, urlFor, reload: () => location.assign(urlFor(active()).href)};
  document.addEventListener('shown.bs.tab', event => {
    if (event.target.parentElement === tabs) remember(event.target.dataset.bsTarget.slice(1));
  });
  // Record the actual origin before an iframe or dialog changes focus or DOM location.
  document.addEventListener('click', event => {
    const link = event.target.closest('.js-inline-open,[data-participant-document]');
    if (!link) return;
    const tab = remember();
    const workbench = link.dataset.workbench && document.getElementById(link.dataset.workbench);
    if (workbench) workbench.caseOriginTab = tab;
  }, true);
})();
