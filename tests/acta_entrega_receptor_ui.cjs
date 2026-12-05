const {JSDOM}=require('jsdom'),fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const source=fs.readFileSync(path.join(__dirname,'../acta_entrega_vehiculo_form.php'),'utf8');
const script=source.match(/<script>\s*\(\(\) => \{([\s\S]*?)<\/script>/)[0].replace(/^<script>/,'').replace(/<\/script>$/,'').replace(/<\?= [\s\S]*?\?>/g,'false');
const dom=new JSDOM('<select id="vehicle"><option value="">Seleccionar</option><option value="1">Vehículo</option></select><select id="receptor-tipo"><option value="propietario">Propietario</option><option value="conductor">Conductor</option><option value="otra">Otra</option></select><p id="receptor-info"></p><fieldset id="receptor-manual"><input name="receptor_nombre"><input name="receptor_dni"><input name="receptor_calidad"><input name="receptor_domicilio"></fieldset>',{runScripts:'outside-only'});
const w=dom.window,d=w.document,vehicle=d.getElementById('vehicle'),mode=d.getElementById('receptor-tipo'),manual=d.querySelector('fieldset');
w.eval(script);
const person={nombre:'Persona de prueba',tipo_documento:'DNI',numero_documento:'12345678',calidad:'Propietario',fallecido:false};
function selectPeople(people){vehicle.options[1].dataset.receptores=JSON.stringify(people);vehicle.value='1';vehicle.dispatchEvent(new w.Event('change'));}
selectPeople({propietario:person,conductor:person});assert.equal(mode.value,'propietario');assert(manual.hidden&&manual.disabled);
selectPeople({conductor:person});assert.equal(mode.value,'conductor');
selectPeople({propietario:{...person,fallecido:true},conductor:{...person,fallecido:true}});assert.equal(mode.value,'otra');assert(!manual.hidden&&!manual.disabled);assert(d.querySelector('[name=receptor_dni]').required);assert(!d.querySelector('[name=receptor_domicilio]').required);
selectPeople({propietario:person,conductor:person});mode.value='otra';mode.dispatchEvent(new w.Event('change'));assert(!manual.disabled);mode.value='propietario';mode.dispatchEvent(new w.Event('change'));assert(manual.disabled);
dom.window.close();console.log('PASS: owner default, driver fallback, deceased alternatives and conditional recipient fields.');
