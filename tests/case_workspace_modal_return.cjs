const {JSDOM}=require('jsdom'),fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const read=file=>fs.readFileSync(path.join(__dirname,'..',file),'utf8');
const html=`<div class="case-overview-layout"><div class="case-header-people"></div><div class="tabs-shell-main"><div id="accTabs"><button id="participantes-tab" class="nav-link active" data-bs-target="#participantes">Participantes</button><button id="documentos-actas-tab" class="nav-link" data-bs-target="#documentos-actas">Actas</button><button id="itp-tab" class="nav-link" data-bs-target="#itp">ITP</button></div><div class="tab-content"><div id="participantes" class="tab-pane active show"></div><div id="documentos-actas" class="tab-pane"><a class="js-inline-open" data-workbench="documentos-workbench" href="#new">Nueva acta</a></div><div id="itp" class="tab-pane"></div></div></div></div><div id="documentos-workbench" class="inline-workbench modal-workbench"><iframe id="documentos-workbench-frame" class="inline-frame"></iframe></div>`;
function create(url){const dom=new JSDOM(html,{runScripts:'outside-only',url});const w=dom.window;w.matchMedia=()=>({matches:false,addEventListener(){}});w.eval(read('assets/js/case-workspace-state.js'));w.eval(read('assets/js/accidente-vista-tabs-layout.js'));return dom;}
const dom=create('https://example.test/accidente_vista_tabs.php?accidente_id=50');const w=dom.window,d=w.document;
assert.equal(w.UIATCaseWorkspace.active(),'participantes','Fresh case opens Participants');
d.getElementById('documentos-actas-tab').click();assert.equal(new URL(w.location.href).searchParams.get('tab'),'documentos-actas');
d.querySelector('.js-inline-open').click();assert.equal(d.getElementById('documentos-workbench').caseOriginTab,'documentos-actas');
const reloads=[];w.UIATCaseWorkspace.reload=()=>reloads.push(w.UIATCaseWorkspace.urlFor(w.UIATCaseWorkspace.active()).href);
w.requestCloseWorkbench=(workbench)=>{workbench.hidden=true;w.UIATCaseWorkspace.restore(workbench.caseOriginTab);};
const source=read('accidente_vista_tabs.php'),marker=source.indexOf("if (data.type === 'itp.saved'");
const start=source.lastIndexOf("window.addEventListener('message', (event) => {",marker),end=source.indexOf('\n    });',marker)+len('\n    });');
function len(s){return s.length;}
w.eval(source.slice(start,end));
const frame=d.getElementById('documentos-workbench-frame');
const message=type=>w.dispatchEvent(new w.MessageEvent('message',{origin:w.location.origin,source:frame.contentWindow,data:{type}}));
message('acta.close');assert.equal(w.UIATCaseWorkspace.active(),'documentos-actas');assert.equal(reloads.length,0,'Closing must not reload');
message('acta.saved');assert.equal(new URL(reloads[0]).searchParams.get('tab'),'documentos-actas','Saving returns to Actas');
const resumed=create(reloads[0]);assert.equal(resumed.window.UIATCaseWorkspace.active(),'documentos-actas');resumed.window.close();
d.getElementById('itp-tab').click();frame.id='itp-modal-frame';message('itp.saved');assert.equal(new URL(reloads[1]).searchParams.get('tab'),'itp');
const fresh=create('https://example.test/accidente_vista_tabs.php?accidente_id=50');assert.equal(fresh.window.UIATCaseWorkspace.active(),'participantes');fresh.window.close();
w.history.replaceState(null,'','?accidente_id=50&tab=documentos-actas&mobile_section=documentos-actas');assert.equal(w.UIATCaseWorkspace.urlFor('itp').searchParams.get('mobile_section'),'itp','Mobile section follows the work tab');
dom.window.close();console.log('PASS: fresh entry defaults to Participants, Actas close stays put, Actas/ITP save preserve tabs, reload restores the work tab.');
