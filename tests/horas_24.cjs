const {JSDOM}=require('jsdom');
const {readFileSync}=require('node:fs');
const assert=require('node:assert/strict');
(async()=>{
const dom=new JSDOM('<form><input type="time" name="hora" value="23:59" required><input type="datetime-local" name="fecha" value="2026-12-13T19:55" required><input type="datetime-local" name="opcional"></form>',{runScripts:'outside-only'});
const w=dom.window,d=w.document;
w.eval(readFileSync(__dirname+'/../assets/js/horas-24.js','utf8'));
const form=d.querySelector('form'),time=form.elements.hora,date=form.elements.fecha;
assert.equal(time.type,'text');assert.equal(time.value,'23:59');
for(const value of ['24:00','12 am','07:55 PM','23:60']){time.value=value;assert(!time.checkValidity(),value);}
time.value='1955';time.dispatchEvent(new w.Event('input'));assert.equal(time.value,'19:55');
assert.equal(date.value,'2026-12-13T19:55');
const group=date.nextElementSibling,day=group.querySelector('input[type=date]'),hour=group.querySelector('input[type=text]');
assert.equal(day.value,'2026-12-13');assert.equal(hour.value,'19:55');
hour.value='00:05';hour.dispatchEvent(new w.Event('input'));assert.equal(new w.FormData(form).get('fecha'),'2026-12-13T00:05');
date.value='2026-12-14T21:30';assert.equal(day.value,'2026-12-14');assert.equal(hour.value,'21:30');
assert(form.checkValidity());day.value='';day.dispatchEvent(new w.Event('input'));assert(!form.checkValidity());
form.reset();await new Promise(resolve=>setTimeout(resolve,10));assert.equal(hour.value,'19:55');
const dynamic=d.createElement('input');dynamic.type='time';form.append(dynamic);
await new Promise(resolve=>setTimeout(resolve,10));assert.equal(dynamic.type,'text');
dom.window.close();console.log('PASS: 24-hour notation, validation, datetime submission, programmatic editing, reset and dynamic fields.');
})();
