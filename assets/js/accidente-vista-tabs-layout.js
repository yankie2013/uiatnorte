// Layout and navigation for the accident tab workspace.
(() => {
  const page = document.querySelector('.case-overview-layout');
  const people = page?.querySelector('.case-header-people');
  const tabs = document.getElementById('accTabs');
  const participantTab = document.getElementById('participantes-tab');
  const participantPane = document.getElementById('participantes');
  // La columna lateral y las pestañas no deben depender del botón de pestaña
  // Participantes: en algunas versiones del marcado ese botón está ausente.
  if (!page || !people || !tabs) return;
  const sidebar = document.createElement('aside');
  sidebar.className = 'case-module-sidebar';
  sidebar.setAttribute('aria-label', 'Secciones del accidente');
  // Keep the legacy participant index available to existing handlers, outside navigation.
  const legacyPeople = document.createElement('div');
  legacyPeople.hidden = true;
  legacyPeople.className = 'case-legacy-people';
  legacyPeople.append(people);
  sidebar.append(tabs, legacyPeople);
  page.append(sidebar);
  const menuToggle = document.createElement('button');
  menuToggle.type = 'button';
  menuToggle.className = 'case-module-menu-toggle';
  menuToggle.innerHTML = '<span aria-hidden="true">☰</span>';
  menuToggle.setAttribute('aria-label', 'Mostrar secciones del expediente');
  menuToggle.setAttribute('aria-controls', tabs.id);
  sidebar.prepend(menuToggle);
  const setMenuOpen = (open) => {
    sidebar.classList.toggle('is-menu-open', open);
    menuToggle.setAttribute('aria-expanded', String(open));
    tabs.inert = !open;
  };
  setMenuOpen(false);
  sidebar.addEventListener('pointerenter', (event) => {
    if (event.pointerType === 'mouse') setMenuOpen(true);
  });
  sidebar.addEventListener('pointerleave', (event) => {
    if (event.pointerType === 'mouse') setMenuOpen(false);
  });
  menuToggle.addEventListener('click', () => setMenuOpen(!sidebar.classList.contains('is-menu-open')));
  sidebar.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') { menuToggle.focus(); setMenuOpen(false); }
    if (event.key === 'ArrowDown' && event.target === menuToggle) {
      event.preventDefault();
      setMenuOpen(true);
      tabs.querySelector('.nav-link.active, .nav-link')?.focus();
    }
  });
  sidebar.addEventListener('focusout', (event) => {
    if (!sidebar.contains(event.relatedTarget)) setMenuOpen(false);
  });
  document.addEventListener('pointerdown', (event) => {
    if (!sidebar.contains(event.target)) setMenuOpen(false);
  });
  tabs.addEventListener('click', (event) => {
    if (event.target.closest('button, a')) setMenuOpen(false);
  });
  const generalButton = document.createElement('button');
  generalButton.type = 'button';
  generalButton.className = 'case-mobile-general-button';
  generalButton.innerHTML = '<span class="main-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z M8 8h8 M8 12h8 M8 16h4"/></svg></span><span class="main-tab-title">Datos generales</span>';
  const navigateMobileSection = (section) => {
    const url = new URL(window.location.href);
    url.searchParams.set('mobile_section', section);
    if (section === 'datos-generales') url.searchParams.delete('tab');
    else url.searchParams.set('tab', section);
    window.location.assign(url.href);
  };
  generalButton.addEventListener('click', () => navigateMobileSection('datos-generales'));
  tabs.addEventListener('click', event => {
    if (!mobileLayout.matches) return;
    const trigger = event.target.closest('.nav-link[data-bs-target]');
    if (!trigger) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    navigateMobileSection(trigger.dataset.bsTarget.slice(1));
  }, true);
  tabs.prepend(generalButton);
  const registration = page.querySelector('.case-registration-block');
  const registrationAnchor = document.createComment('Registro del expediente');
  registration?.before(registrationAnchor);
  const mobileLayout = window.matchMedia('(max-width:760px)');
  const generalRecord = document.getElementById('datos-generales');
  const generalAnchor = document.createComment('Datos generales');
  generalRecord?.before(generalAnchor);
  const generalScreen = document.createElement('section');
  generalScreen.className = 'case-mobile-general-screen';
  page.append(generalScreen);
  const screenHeading = document.createElement('div');
  screenHeading.className = 'case-mobile-screen-heading';
  const backLink = document.createElement('a');
  const backUrl = new URL(window.location.href);
  backUrl.searchParams.delete('mobile_section');
  backUrl.searchParams.delete('tab');
  backUrl.hash = '';
  backLink.href = backUrl.href;
  backLink.textContent = '← Atrás';
  const screenTitle = document.createElement('h1');
  screenHeading.append(backLink, screenTitle);
  page.append(screenHeading);
  const adaptCaseMobile = () => {
    if (participantTab) participantTab.hidden = false;
    tabs.setAttribute('aria-orientation', mobileLayout.matches ? 'horizontal' : 'vertical');
    const generalContent = document.querySelector('#general-details-modal .general-modal-content');
    if (registration && generalContent) {
      if (mobileLayout.matches) {
        generalScreen.append(registration);
        if (generalRecord) generalScreen.append(generalRecord);
      } else {
        registrationAnchor.after(registration);
        if (generalRecord) generalAnchor.after(generalRecord);
      }
    }
  };
  const syncMobileScreen = () => {
    const params = new URLSearchParams(window.location.search);
    const requested = params.get('mobile_section') || params.get('tab') || '';
    const selected = requested === 'datos-generales' || document.getElementById(requested + '-tab') ? requested : 'participantes';
    page.classList.toggle('case-mobile-hub', mobileLayout.matches && !selected);
    page.classList.toggle('case-mobile-section', mobileLayout.matches && !!selected);
    page.classList.toggle('case-mobile-general-active', mobileLayout.matches && selected === 'datos-generales');
    screenTitle.textContent = selected === 'datos-generales' ? 'Datos generales' : (document.getElementById(selected + '-tab')?.querySelector('.main-tab-title')?.textContent || 'Expediente');
  };
  mobileLayout.addEventListener('change', () => { adaptCaseMobile(); syncMobileScreen(); });
  adaptCaseMobile();
  // Medium windows keep the case identity visible and disclose the full facts on demand.
  const compactLayout = window.matchMedia('(min-width:761px) and (max-width:1100px)');
  const factsList = page.querySelector('.case-facts-scroll');
  if (factsList) {
    const factsToggle = document.createElement('button');
    factsToggle.type = 'button';
    factsToggle.className = 'case-facts-toggle';
    factsList.id ||= 'case-general-facts';
    factsToggle.setAttribute('aria-controls', factsList.id);
    factsList.before(factsToggle);
    let expanded = false;
    const syncFacts = () => {
      factsList.hidden = compactLayout.matches && !expanded;
      factsToggle.setAttribute('aria-expanded', String(!factsList.hidden));
      factsToggle.textContent = expanded ? 'Ocultar datos del accidente ▴' : 'Ver datos del accidente y fiscalía ▾';
      tabs.setAttribute('aria-orientation', mobileLayout.matches || compactLayout.matches ? 'horizontal' : 'vertical');
    };
    factsToggle.addEventListener('click', () => { expanded = !expanded; syncFacts(); });
    compactLayout.addEventListener('change', syncFacts);
    mobileLayout.addEventListener('change', syncFacts);
    syncFacts();
  }
  // Measure the actual header: wrapped text and zoom change its height.
  const caseFacts = page.querySelector('.case-header-facts-list');
  if (caseFacts) {
    const updateStickyLayout = () => {
      const headerHeight = Math.ceil(caseFacts.getBoundingClientRect().height);
      const accountbar = document.querySelector('.uiat-global-topbar');
      const accountbarHeight = Math.ceil(accountbar?.getBoundingClientRect().height || 0);
      const enoughSpace = window.innerWidth > 1200 && window.innerHeight > 720
        && window.innerHeight - headerHeight - accountbarHeight >= 320;
      page.classList.toggle('case-sticky-ready', enoughSpace);
      page.style.setProperty('--case-accountbar-height', accountbarHeight + 'px');
      page.style.setProperty('--case-sticky-offset', (enoughSpace ? headerHeight + accountbarHeight + 20 : 12) + 'px');
    };
    if ('ResizeObserver' in window) {
      new ResizeObserver(updateStickyLayout).observe(caseFacts);
    }
    window.addEventListener('resize', updateStickyLayout);
    updateStickyLayout();
  }

  tabs.setAttribute('aria-orientation', mobileLayout.matches || compactLayout.matches ? 'horizontal' : 'vertical');
  participantPane?.classList.add('show-participants-overview');
  const activateModuleTab = (trigger) => {
    if (!trigger) return;
    const targetSelector = trigger.getAttribute('data-bs-target');
    const targetPane = targetSelector ? page.querySelector(targetSelector) : null;
    if (!targetPane) return;
    const previous = tabs.querySelector('.nav-link.active');
    tabs.querySelectorAll('.nav-link').forEach((button) => {
      const selected = button === trigger;
      button.classList.toggle('active', selected);
      button.setAttribute('aria-selected', String(selected));
      button.tabIndex = selected ? 0 : -1;
    });
    page.querySelectorAll('.tabs-shell-main > .tab-content > .tab-pane').forEach((pane) => pane.classList.remove('show', 'active'));
    targetPane.classList.add('show', 'active');
    trigger.dispatchEvent(new CustomEvent('shown.bs.tab', {
      bubbles: true,
      detail: { relatedTarget: previous && previous !== trigger ? previous : null }
    }));
  };
  // Cambiar paneles localmente: la vista sigue funcionando aunque Bootstrap JS
  // no cargue en producción o su CDN esté inaccesible.
  tabs.addEventListener('click', (event) => {
    const trigger = event.target.closest('.nav-link[data-bs-target]');
    if (!trigger || !tabs.contains(trigger)) return;
    event.preventDefault();
    event.stopPropagation();
    if (trigger === participantTab) showParticipants();
    else activateModuleTab(trigger);
  });
  const requestedTab = new URLSearchParams(window.location.search).get('tab') || '';
  const tabAliases = { documentos: 'documentos-recibidos', resumen: 'resumen-integral' };
  const requestedTabId = tabAliases[requestedTab] || requestedTab;
  const requestedTrigger = requestedTabId ? document.getElementById(requestedTabId + '-tab') : null;
  activateModuleTab(requestedTrigger || participantTab);
  syncMobileScreen();
  function showParticipants() {
    // Citaciones y las listas embebidas ocultan el resumen dentro de esta pestaña.
    // Al volver desde el menú lateral hay que restaurar también ese estado interno.
    const content = document.getElementById('case-participants-content');
    if (content) content.hidden = false;
    for (const id of ['case-citations-panel', 'case-participant-list-panel']) {
      const panel = document.getElementById(id);
      if (panel) panel.hidden = true;
    }
    document.querySelector('.js-citations-panel')?.setAttribute('aria-expanded', 'false');
    participantPane?.classList.add('show-participants-overview');
    activateModuleTab(participantTab);
  }
  document.addEventListener('click', (event) => {
    if (event.target.closest('.js-sidebar-view-person')) participantPane?.classList.remove('show-participants-overview');
  }, true);

})();
