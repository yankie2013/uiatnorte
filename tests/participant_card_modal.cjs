const {JSDOM}=require('jsdom');const fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const types=['persona','expediente-vehiculo','propietario-registro','familiar-registro','sidebar-abogado'];
const dom=new JSDOM(`<div id="participantes" class="show-participants-overview"><section class="participants-overview">${types.map((type,i)=>`<button class="js-sidebar-view-person" data-person-target="${type}-1" data-vehicle-only="${i===1?1:0}" aria-label="Abrir ficha de ${type}"></button>`).join('')}<button id="wa">WhatsApp</button></section><div id="original">${types.map(type=>`<article id="${type}-1" class="tab-pane fade" hidden><input value="guardado"><button class="test-action">Editar</button></article>`).join('')}</div></div>`,{runScripts:'outside-only'});
const w=dom.window,d=w.document;
w.HTMLDialogElement.prototype.showModal=function(){this.setAttribute('open','');};
w.HTMLDialogElement.prototype.close=function(){this.removeAttribute('open');this.dispatchEvent(new w.Event('close'));};
d.body.insertAdjacentHTML('beforeend','<button id="itp-open" data-detail-target="itp-detail-9" data-detail-title="ITP #9">ITP #9</button><div class="itp-detail-store" hidden><article id="itp-detail-9"><input value="Inspección"></article></div>');
w.eval(fs.readFileSync(path.join(__dirname,'../assets/js/participant-card-modal.js'),'utf8'));
const dialog=d.querySelector('.participant-card-dialog');let actionCount=0;let legacyCalls=0;
for(const type of types){
 const source=d.getElementById(type+'-1'),opener=d.querySelector(`[data-person-target="${type}-1"]`);
 source.querySelector('.test-action').addEventListener('click',()=>actionCount++);
 opener.addEventListener('click',()=>legacyCalls++);
 opener.click();assert(dialog.open);assert.equal(dialog.querySelector('#'+type+'-1'),source,'Move the original live node');
 assert(d.getElementById('participantes').classList.contains('show-participants-overview'),'Overview stays visible');
 source.querySelector('input').value='cambio sin perder';source.querySelector('.test-action').click();
 dialog.querySelector('header button').click();assert(!dialog.open);assert.equal(source.parentElement.id,'original');assert.equal(source.hidden,true);assert.equal(source.className,'tab-pane fade');
 assert.equal(source.querySelector('input').value,'cambio sin perder');assert.equal(d.activeElement,opener);
}
assert.equal(actionCount,5,'Existing action handlers survive the modal');assert.equal(legacyCalls,0,'Old inline navigation must not run');
d.getElementById('wa').click();assert(!dialog.open,'Contact actions do not open detail modal');
const itp=d.getElementById('itp-detail-9');d.getElementById('itp-open').click();assert(dialog.open);assert.equal(dialog.querySelector('#itp-detail-9'),itp);assert.equal(dialog.querySelector('h2').textContent,'ITP #9');dialog.querySelector('header button').click();assert(itp.parentElement.hidden,'ITP detail returns to hidden storage');
dom.window.close();console.log('PASS: five card types open in modal, preserve live forms and handlers, restore state/focus, keep overview and isolate contacts.');
