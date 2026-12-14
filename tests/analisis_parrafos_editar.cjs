// Run with jsdom through NODE_PATH. Exercises the actual editor without a server.
const {JSDOM} = require('jsdom');
const {readFileSync} = require('node:fs');
const assert = require('node:assert/strict');
const script = readFileSync(require('node:path').join(__dirname, '../assets/js/accidente-analisis-informe.js'), 'utf8');
function setup(section, data, extraContext = {}) {
  const context = {caseId: 1, saved: {[section]: {version: 1, data}}, vehicles: [{id: 7, placa: 'TEST-123', label: 'Automóvil TEST-123'}], people: [], editable: true, csrf: 'fixture', ...extraContext};
  const dom = new JSDOM(`<script type="application/json" id="report-analysis-context">${JSON.stringify(context)}</script><form class="report-analysis" data-section="${section}"><h3>Análisis</h3><fieldset><div class="report-analysis-groups"></div></fieldset><p role="status"></p></form>`, {runScripts: 'outside-only', url: 'https://example.test/accidente_vista_tabs.php'});
  const {window: w} = dom;
  w.HTMLDialogElement.prototype.showModal = function () {this.open = true;};
  w.HTMLDialogElement.prototype.close = function () {this.open = false; this.dispatchEvent(new w.Event('close'));};
  const saves = [];
  w.fetch = async (_, options) => {saves.push(JSON.parse(options.body.get('contenido'))); return {ok: true, json: async () => ({ok: true, version: 2})};};
  w.eval(script);
  return {dom, w, doc: w.document, saves};
}
const clickText = (root, label) => {
  const button = [...root.querySelectorAll('button')].find(b => b.textContent === label);
  assert(button, `Falta el botón ${label}`); button.click();
};
const tick = () => new Promise(resolve => setImmediate(resolve));
(async () => {
  {
    const {dom,doc}=setup('integral',{parrafos:[]});
    const source=doc.createElement('div');source.className='uri-report';source.innerHTML='<button id="unit-test-a">UT-1 TEST-A</button><button id="unit-test-b">Peatón TEST-B</button><article class="uri-unit-panel" aria-labelledby="unit-test-a"><div class="uri-paper">Desplazamiento guardado A<button>Editar</button></div></article><article class="uri-unit-panel" hidden aria-labelledby="unit-test-b"><div class="uri-paper">Desplazamiento guardado B</div></article>';doc.body.append(source);
    clickText(doc.querySelector('[data-group="parrafos"]'),'Añadir párrafo');
    const dialog=doc.querySelector('dialog');clickText(dialog,'Unidades participantes del informe');
    const content=dialog.querySelector('.report-reference-unit-content');assert.match(content.textContent,/Desplazamiento guardado A/);assert.equal(content.querySelector('button'),null);
    const select=dialog.querySelector('.report-reference-unit-select');assert.equal(select.options.length,2);select.value='1';select.dispatchEvent(new dom.window.Event('change'));assert.match(content.textContent,/Desplazamiento guardado B/);assert.equal(content.firstElementChild.hidden,false);assert.equal(source.lastElementChild.hidden,true);
    dom.window.close();console.log('Referencias del informe: selector por unidad, texto vigente y consulta sin alterar origen OK');
  }
  {
    const {dom,doc}=setup('danos-lesiones',{parrafos:[]},{deceasedReferences:[
      {label:'Persona de prueba A',sources:{levantamiento:'Lesiones del acta A',protocolo:'Lesiones de necropsia A'}},
      {label:'Persona de prueba B',sources:{levantamiento:'Lesiones del acta B',protocolo:''}}
    ]});
    clickText(doc.querySelector('[data-group="parrafos"]'),'Añadir párrafo');
    const panel=doc.querySelectorAll('.report-damage-reference')[1];
    const detail=panel.querySelector('[role="tabpanel"]');
    assert.equal(detail.textContent,'Lesiones del acta A');
    clickText(panel,'Protocolo de necropsia');assert.equal(detail.textContent,'Lesiones de necropsia A');
    const select=panel.querySelector('select');select.value='1';select.dispatchEvent(new dom.window.Event('change'));
    assert.match(detail.textContent,/Sin lesiones registradas en el protocolo/);
    clickText(panel,'Acta de levantamiento');assert.equal(detail.textContent,'Lesiones del acta B');
    assert.equal(panel.querySelectorAll('[aria-selected="true"]').length,1);
    dom.window.close();console.log('Lesiones: pestañas por documento, selección de persona y estado vacío OK');
  }

  for (const section of ['velocidad', 'danos-lesiones', 'integral']) {
    const {dom, doc, saves} = setup(section, {parrafos: [{texto: 'Primer párrafo'}, {texto: 'Segundo párrafo'}]});
    clickText(doc.querySelector('[data-group="parrafos"]'), 'Añadir párrafo');
    const dialog = doc.querySelector('dialog');
    const items = () => [...dialog.querySelectorAll('.report-risk-draft > li')];
    assert.equal(dialog.querySelectorAll('.report-draft-item-actions button').length, 4);
    clickText(items()[1], 'Editar');
    const input = dialog.querySelector('textarea');
    assert.equal(input.value, 'Segundo párrafo');
    input.value = 'Segundo corregido'; clickText(dialog, 'Actualizar');
    assert.equal(items().length, 2, 'Editar no debe duplicar el párrafo.');
    assert.match(items()[1].textContent, /Segundo corregido/);
    clickText(items()[0], 'Editar'); input.value = 'Cambio descartado'; clickText(dialog, 'Cancelar edición');
    assert.match(items()[0].textContent, /Primer párrafo/);
    clickText(items()[1], 'Editar');
    clickText(items()[0], 'Eliminar');
    input.value = 'Párrafo restante corregido'; clickText(dialog, 'Actualizar');
    assert.equal(items().length, 1, 'Eliminar antes del elemento editado debe ajustar su índice.');
    clickText(dialog, 'Guardar párrafos'); await tick();
    assert.deepEqual(saves[0].parrafos, [{texto: 'Párrafo restante corregido'}]);
    assert.equal(doc.querySelector('dialog'), null);
    dom.window.close();
    console.log(`${section}: editar, cancelar, eliminar, orden y guardar OK`);
  }
  {
    const {dom, doc, saves} = setup('velocidad', {estimaciones: [{vehiculo_id: 7, desplazamiento: 'Estimación anterior'}]});
    clickText(doc.querySelector('[data-group="estimaciones"]'), 'Añadir estimación');
    const dialog = doc.querySelector('dialog'); clickText(dialog.querySelector('li'), 'Editar');
    assert.equal(dialog.querySelector('select').value, '7');
    dialog.querySelector('textarea').value = 'Estimación corregida';
    clickText(dialog, 'Guardar estimaciones'); await tick();
    assert.deepEqual(saves[0].estimaciones, [{vehiculo_id: '7', desplazamiento: 'Estimación corregida'}]);
    dom.window.close(); console.log('Estimaciones: edición directa al guardar conserva el vehículo OK');
  }
  {
    const {dom, doc, saves} = setup('integral', {parrafos: Array.from({length: 200}, (_, i) => ({texto: 'Párrafo ' + i}))});
    clickText(doc.querySelector('[data-group="parrafos"]'), 'Añadir párrafo');
    const dialog = doc.querySelector('dialog'); clickText(dialog.querySelector('li'), 'Editar');
    const input = dialog.querySelector('textarea'); input.value = '';
    clickText(dialog, 'Guardar párrafos'); await tick(); assert.equal(saves.length, 0, 'No guardar una edición vacía.');
    input.value = 'Corregido en lista completa'; clickText(dialog, 'Actualizar');
    assert.equal(dialog.querySelectorAll('li').length, 200);
    clickText(dialog, 'Guardar párrafos'); await tick(); assert.equal(saves[0].parrafos.length, 200);
    dom.window.close(); console.log('Lista completa: permite editar 200 registros y rechaza párrafo vacío OK');
  }
})().catch(error => {console.error(error); process.exitCode = 1;});
