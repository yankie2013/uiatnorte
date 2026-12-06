const fs = require('node:fs');
const assert = require('node:assert/strict');
const source = fs.readFileSync('documento_recibido_nuevo.php', 'utf8');
const start = source.indexOf('  function parseLocalDocument(');
const end = source.indexOf('  async function analyzeWithLocalOcr', start);
const parse = new Function(source.slice(start, end) + '; return parseLocalDocument;')();
const text = `Tengo el agrado de dirigirme a usted para solicitar actos de investigación.
Caso Fiscal N° 123-2026. Disposición de ampliación N° 02.
Se dispone realizar actos de investigación por un plazo de 60 días.
En cuyo vencimiento deberá remitir el respectivo Informe Policial.
Bajo apercibimiento de remitir copias a Inspectoría de la PNP.
Investigación por homicidio culposo. Sin otro en particular.`;
const result = parse(text);
for (const value of ['solicitar actos', '60 días', 'Informe Policial', 'Inspectoría']) assert.ok(result.contenido.includes(value), value);
assert.ok(result.contenido.startsWith('Tengo el agrado'));
const long = parse(text + '\n' + 'Información relevante adicional. '.repeat(40));
assert.ok(long.contenido.endsWith('Información relevante adicional.'));
assert.ok(long.advertencias[0].includes('no es un resumen'));
console.log('OK: OCR conserva el pedido, plazo, informe, apercibimiento y texto completo.');
