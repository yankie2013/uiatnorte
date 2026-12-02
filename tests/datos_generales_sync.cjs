const {JSDOM}=require('jsdom'),fs=require('node:fs'),assert=require('node:assert/strict');
const dom=new JSDOM(`<button class="nav-link active" data-bs-target="#datos-generales"></button><button class="nav-link active" data-bs-target="#dgi-intervinientes"></button><div class="dgi-report"><button data-dgi-edit-shell="persona-7">Editar persona</button><button data-dgi-edit-shell="participacion-7">Editar participación</button><button class="js-header-edit-general">Editar accidente</button><section id="dgi-situacion"><button data-dgi-participants>Editar participantes</button></section></div><button class="js-edit-start" data-shell="persona-7"></button><button class="js-edit-start" data-shell="participacion-7"></button><form data-shell="persona-7"><input name="involucrado_id" value="7"></form>`,{url:'https://example.test/accidente_vista_tabs.php?accidente_id=50',runScripts:'outside-only'});
const w=dom.window,d=w.document;let opens=[];
d.querySelectorAll('.js-edit-start').forEach(button=>button.addEventListener('click',()=>opens.push(button.dataset.shell)));
w.eval(fs.readFileSync('assets/js/datos-generales-informe.js','utf8'));
d.querySelector('[data-dgi-edit-shell="persona-7"]').click();assert.deepEqual(opens,['persona-7']);
const form=d.querySelector('form');form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));
const state=JSON.parse(w.sessionStorage.getItem('participant-editor-return:/accidente_vista_tabs.php:50'));assert.deepEqual(state.tabs,['#datos-generales','#dgi-intervinientes']);assert.equal(form.elements.involucrado_id.value,'7');
d.querySelector('[data-dgi-edit-shell="participacion-7"]').click();assert.deepEqual(opens,['persona-7','participacion-7']);dom.window.close();
for(const action of ['editar','nuevo']){
 const itp=new JSDOM('<meta name="participant-csrf" content="token"><form method="post" id="frmItp"><div class="grid"><textarea name="ocurrencia_policial">Original</textarea><input name="forma_via" value="Carretera"><input name="hora_itp" data-time24 value="21:30:00"></div><button type="button" onclick="history.back()">Cancelar</button></form>',{url:`https://example.test/itp_${action}.php?case_embed=1&accidente_id=50&focus=ocurrencia_policial`,runScripts:'outside-only'});
 const x=itp.window;x.eval(fs.readFileSync('assets/js/participant-document-form.js','utf8'));const data=new x.FormData(x.document.querySelector('form'));
 assert.equal(data.get('ocurrencia_policial'),'Original');assert.equal(data.get('forma_via'),'Carretera');assert.equal(data.get('_csrf'),'token');assert.equal(data.get('accidente_id'),'50');assert.equal(data.get('hora_itp'),'21:30');assert.equal(x.document.activeElement.name,'ocurrencia_policial');itp.window.close();
}
console.log('PASS: general report reuses original participant forms, retains report location, and shares ITP fields, CSRF, case context and 24-hour time.');
