const {JSDOM}=require('jsdom');
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
(async()=>{
for(const page of ['documento_vehiculo_editar.php','documento_vehiculo_nuevo.php']){
 const source=fs.readFileSync(path.join(__dirname,'..',page),'utf8');
 const script=[...source.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m=>m[1]).find(s=>s.includes("const wrap = document.getElementById('danosWrap')"));
 assert(script,'Damage editor script exists');
 const dom=new JSDOM(`<form id="formDocVeh"><div id="danosWrap"></div><button id="btnAddDanio" type="button"></button><input id="danos_peritaje"></form><button id="btnSubirImagenDanios"></button><div id="daniosOcrModalMask" aria-hidden="true"><input id="daniosOcrImageInput" type="file"><div id="daniosOcrPasteZone" tabindex="0"></div><div id="daniosOcrPreviewWrap"><img id="daniosOcrPreview"></div><div id="daniosOcrStatus"></div><textarea id="daniosOcrTextBox"></textarea><input id="daniosOcrReviewed" type="checkbox"><button id="btnDaniosOcrCancel"></button><button id="btnDaniosOcrProcesar"></button><button id="btnDaniosOcrAplicar"></button></div>`,{runScripts:'outside-only',url:'http://localhost/uiatnorte/documento_vehiculo_editar.php'});
 const w=dom.window,d=w.document;let received=null;
 w.eval(fs.readFileSync(path.join(__dirname,'../assets/js/vehicle-damage-ocr.js'),'utf8'));
 w.UIATDamageOCR.attach=()=>({prepare:async image=>image});
 w.Tesseract={createWorker:async()=>({setParameters:async()=>{},terminate:async()=>{},recognize:async image=>{received=image;return {data:{text:'daño uno; daño dos',confidence:45}}}})};
 w.eval(script);d.getElementById('btnSubirImagenDanios').click();
 assert(d.getElementById('btnDaniosOcrProcesar').disabled);
 const file=new w.File([Uint8Array.from([137,80,78,71])],'clipboard.png',{type:'image/png'});
 const event=new w.Event('paste',{bubbles:true,cancelable:true});Object.defineProperty(event,'clipboardData',{value:{items:[{kind:'file',type:'image/png',getAsFile:()=>file}]}});
 d.getElementById('daniosOcrPasteZone').dispatchEvent(event);
 await new Promise(r=>w.setTimeout(r,30));
 const data=d.getElementById('daniosOcrPreview').src;
 assert(data.startsWith('data:image/png;base64,'));assert.equal(d.getElementById('daniosOcrPreviewWrap').style.display,'block');
 d.getElementById('btnDaniosOcrProcesar').click();await new Promise(r=>w.setTimeout(r,0));
 assert.equal(received,data,'OCR uses retained bytes rather than rereading the clipboard file');
 assert.equal(d.getElementById('daniosOcrTextBox').value,'daño uno; daño dos');
 assert(d.getElementById('btnDaniosOcrAplicar').disabled,'OCR must require explicit review');
 assert(d.getElementById('daniosOcrStatus').textContent.includes('poco fiable'),'Low-confidence OCR must be flagged');
 const reviewed=d.getElementById('daniosOcrReviewed');reviewed.checked=true;reviewed.dispatchEvent(new w.Event('change'));
 assert.equal(d.getElementById('btnDaniosOcrAplicar').disabled,false);
 d.getElementById('btnDaniosOcrAplicar').click();assert.equal(d.querySelectorAll('.danio-input').length,2);
 dom.window.close();console.log('PASS: '+page+' clipboard preview, retained OCR image and applying damage fields.');
}
})().catch(e=>{console.error(e);process.exitCode=1});
