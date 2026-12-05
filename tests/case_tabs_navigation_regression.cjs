// Run with jsdom available through NODE_PATH; no server or database required.
const { JSDOM } = require('jsdom');
const { readFileSync } = require('node:fs');
const assert = require('node:assert/strict');
const { join } = require('node:path');
const dom = new JSDOM(`
<div class="case-overview-layout">
  <div class="case-header-facts-list"><div class="case-registration-block">SIDPOL de prueba</div><div class="case-facts-scroll">Datos del accidente y fiscalía</div></div>
  <div class="case-header-people"><div class="case-header-people-heading"><h2>Participantes <span>1</span></h2></div></div>
  <div class="tabs-shell-main">
    <div id="accTabs">
      <button id="participantes-tab" class="nav-link active" data-bs-target="#participantes" hidden>Participantes</button>
      <button id="itp-tab" class="nav-link" data-bs-target="#itp">ITP</button>
    </div>
    <div class="tab-content">
      <div id="participantes" class="tab-pane active show">
        <div class="tab-content"><div id="persona" class="tab-pane active show">
          <div class="tab-content"><div id="datos-personales" class="tab-pane active show">Ficha</div></div>
        </div></div>
      </div>
      <div id="itp" class="tab-pane">ITP</div>
    </div>
  </div>
</div>`, { runScripts: 'outside-only', url: 'https://example.test/accidente_vista_tabs.php' });
const { window } = dom;
const doc = window.document;
const mediaQueries = new Map();
window.matchMedia = query => {
  if (!mediaQueries.has(query)) mediaQueries.set(query, {
    matches: false, listeners: [],
    addEventListener(type, listener) { this.listeners.push(listener); },
    removeEventListener() {},
    change(matches) { this.matches = matches; this.listeners.forEach(listener => listener()); }
  });
  return mediaQueries.get(query);
};
let shown = 0;
doc.getElementById('participantes-tab').addEventListener('shown.bs.tab', () => shown++);
window.eval(readFileSync(join(__dirname, '../assets/js/accidente-vista-tabs-layout.js'), 'utf8'));
function checkPerson() {
  for (const id of ['persona', 'datos-personales']) {
    assert(doc.getElementById(id).classList.contains('active'), `${id} must retain its active state`);
    assert(doc.getElementById(id).classList.contains('show'), `${id} must retain its visibility`);
  }
}
checkPerson();
assert.equal(doc.getElementById('participantes-tab').hidden,false,'Participants is a regular visible tab');
assert.equal(doc.querySelector('.case-participants-disclosure'),null,'No separate participant disclosure');
assert(doc.getElementById('participantes').classList.contains('active'),'Entering the case shows participants');
doc.getElementById('itp-tab').click();
assert(doc.getElementById('itp').classList.contains('active'));
assert(!doc.getElementById('participantes').classList.contains('active'));
doc.getElementById('participantes-tab').click();
assert(doc.getElementById('participantes').classList.contains('active'));
checkPerson();
assert.equal(shown, 2, 'Tab lifecycle events must be dispatched on the trigger');
const facts = doc.querySelector('.case-facts-scroll');
const factsToggle = doc.querySelector('.case-facts-toggle');
const compact = mediaQueries.get('(min-width:761px) and (max-width:1100px)');
assert.equal(facts.hidden, false, 'Desktop facts remain visible');
compact.change(true);
assert.equal(facts.hidden, true, 'Medium windows initially collapse the general facts');
assert.equal(factsToggle.getAttribute('aria-expanded'), 'false');
assert.equal(doc.getElementById('accTabs').getAttribute('aria-orientation'), 'horizontal');
factsToggle.click();
assert.equal(facts.hidden, false, 'General facts can be expanded');
assert.equal(factsToggle.getAttribute('aria-expanded'), 'true');
factsToggle.click();
assert.equal(facts.hidden, true);
compact.change(false);
assert.equal(facts.hidden, false, 'Returning to desktop restores all facts');
assert.equal(doc.getElementById('accTabs').getAttribute('aria-orientation'), 'vertical');
const mobile = mediaQueries.get('(max-width:760px)');
mobile.change(true);
assert(doc.querySelector('.case-overview-layout').classList.contains('case-mobile-section'),'Mobile opens participant content directly');
assert.equal(doc.getElementById('participantes-tab').hidden,false);
assert.equal(doc.querySelector('.case-overview-layout').classList.contains('case-mobile-hub'),false);
console.log('PASS: module navigation, nested panes and expandable facts across medium and desktop layouts.');
window.close();
