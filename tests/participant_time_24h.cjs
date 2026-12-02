const {JSDOM}=require('jsdom');
const {readFileSync}=require('node:fs');
const assert=require('node:assert/strict');
const script=readFileSync(__dirname+'/../assets/js/participant-document-form.js','utf8');
for(const stem of ['documento_occiso','documento_manifestacion','documento_dosaje'])for(const action of ['nuevo','editar']){
 const source=readFileSync(`${__dirname}/../${stem}_${action}.php`,'utf8');
 assert(!source.includes('type="time"'),'Native time selectors must not introduce locale-specific AM/PM');assert(source.includes('data-time24'));
 const dom=new JSDOM('<form method="post"><div class="grid"><div><input type="text" name="hora" data-time24 value="21:30:00" pattern="([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?"></div></div><div class="actions"></div></form>',{runScripts:'outside-only',url:`https://example.test/${stem}_${action}.php`});
 const w=dom.window;w.eval(script);const input=w.document.querySelector('[data-time24]');
 assert.equal(input.value,'21:30');assert.equal(input.type,'text');
 for(const [value,expected] of [['0930','09:30'],['2359','23:59'],['0000','00:00'],['9:05','09:05'],['21:30:45','21:30:45']]){input.value=value;input.dispatchEvent(new w.Event('blur'));assert.equal(input.value,expected);assert(input.checkValidity());assert.equal(new w.FormData(input.form).get('hora'),expected);}
 for(const value of ['24:00','23:60','09:30 PM','12 am','9:5']){input.value=value;assert.equal(input.checkValidity(),false,value);}
 input.value='2130';input.dispatchEvent(new w.Event('input',{bubbles:true}));assert.equal(input.value,'21:30');
 dom.window.close();
}
console.log('PASS: six new/edit forms show 24-hour text, preserve seconds, normalize numeric entry and reject invalid hours or AM/PM.');
