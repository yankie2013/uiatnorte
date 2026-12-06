const {JSDOM}=require('jsdom');
const fs=require('node:fs'),assert=require('node:assert/strict');
const source=fs.readFileSync('accidente_vista_tabs.php','utf8');
const start=source.indexOf('      const formParent = form.parentNode;',source.indexOf('function openEditShell('));
const end=source.indexOf('      view.hidden = true;',start);
const move=new Function('shell','form','document',source.slice(start,end));
for(const inDialog of [true,false]) {
 const dom=new JSDOM(inDialog?'<dialog open><div data-edit-shell><form class="persona-edit-modal"></form></div></dialog>':'<div data-edit-shell><form class="persona-edit-modal"></form></div>');
 const d=dom.window.document,shell=d.querySelector('[data-edit-shell]'),form=d.querySelector('form');
 move(shell,form,d);
 assert.equal(form.parentElement,inDialog?d.querySelector('dialog'):d.body);
 assert(form.isConnected);
 dom.window.close();
}
console.log('PASS: participation editor stays in the open dialog; standalone editor uses body.');
