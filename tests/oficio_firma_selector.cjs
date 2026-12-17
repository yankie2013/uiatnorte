const assert=require('node:assert/strict');const fs=require('node:fs');const {execFileSync}=require('node:child_process');const {JSDOM}=require('jsdom');
(async()=>{
 const html=execFileSync('php',['-r',`require 'bootstrap/app.php';function h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}$pdo=App\\Database\\Database::connection();$data=['fecha_emision'=>'2026-12-17'];include 'app/Views/oficio_firma.php';`],{encoding:'utf8'});
 const dom=new JSDOM('<form><input id="fecha_emision" value="2026-12-17">'+html+'</form>',{runScripts:'outside-only',url:'https://fixture.test/'});const w=dom.window,d=w.document;
 let rows=[{id:1001,nombre:'Oficial QA uno',grado:'COMANDANTE',cip:'OA-QA1',cargo:'Jefe',vigente_desde:'2026-01-01',vigente_hasta:null},{id:1002,nombre:'Oficial QA dos',grado:'MAYOR',cip:'OA-QA2',cargo:'Jefe encargado',vigente_desde:'2026-01-01',vigente_hasta:null}];
 w.fetch=async()=>({ok:true,json:async()=>({ok:true,firmantes:rows})});
 for(const script of d.querySelectorAll('script'))w.eval(script.textContent);
 const tick=()=>new Promise(resolve=>setTimeout(resolve,0));d.querySelector('#oficio-firma-refresh').click();await tick();
 const select=d.querySelector('#oficio_firmante_id');assert.equal(select.tagName,'SELECT');assert.equal(select.options.length,3);
 select.value='1002';select.dispatchEvent(new w.Event('change'));assert.equal(d.querySelector('[data-office-signer-name]').textContent,'Oficial QA dos');
 assert.equal(new w.FormData(d.querySelector('form')).get('oficio_firmante_id'),'1002','Se envía el oficial escogido');
 rows=rows.slice(0,1);d.querySelector('#oficio-firma-refresh').click();await tick();assert.equal(select.value,'1001','Un retirado de la lista no continúa seleccionado');
 rows=[];d.querySelector('#oficio-firma-refresh').click();await tick();assert.equal(select.value,'');assert.equal(select.checkValidity(),false,'Sin oficiales no se permite guardar una firma inexistente');
 assert.equal(d.querySelectorAll('#oficio_firmante_id').length,1);dom.window.close();console.log('PASS: selector, cambio de vista previa, FormData, actualización de activos y lista vacía.');
})().catch(e=>{console.error(e);process.exit(1);});
