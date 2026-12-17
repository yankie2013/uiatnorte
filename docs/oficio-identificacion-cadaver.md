# Solicitar identificación de cadáver

Referencia recibida: `Identificacion cadaver NN- DIRCRI.docx`. La plantilla integrada es `plantillas/identificacion_cadaver_UTANFOR.docx`; se mantiene el destinatario UTANFOR del contenido original, editable en el formulario. Se conservaron la cabecera, marca de agua, sellos, párrafos, sangrías y justificación. Se sustituyeron las personas, fechas y números antiguos por marcadores.

## Formulario

En el expediente, Nuevo oficio → Solicitar → Identificación de cadáver. Seleccionar el fallecido/NN del propio expediente y completar:

- Número de protocolo de necropsia: se propone el último registrado para esa persona y expediente; se puede corregir.
- Fecha de ingreso a la morgue: obligatoria y explícita, independiente de la fecha de necropsia y del accidente.
- Morgue: editable, inicialmente Morgue Central de Lima.

La fecha de emisión usa la fecha actual de Lima al crear; año y número corresponden al oficio. Destinatario y nombre oficial del año usan los valores seleccionados. El cuerpo incorpora la identidad/NN, número de protocolo, ingreso y lugar/fecha/hora del accidente. La referencia utiliza el campo del formulario; si está vacío se propone Informe Pericial con el número indicado. Firma, cargo, unidad y CIP usan el responsable documentado del oficio. No se conserva el antiguo firmante del ejemplo.

Los datos específicos se guardan en `oficio_identificacion_cadaver`, en la misma transacción que el oficio; editar los recupera. Cambiar a otra plantilla retira estos datos del oficio. No modifica los documentos de necropsia o la identidad de la persona.

## Instalación

`php docs/scripts/migrar_oficio_identificacion_cadaver.php --database=BASE_REAL --apply`

La migración es CLI, exige confirmar la base, crea la tabla y solo agrega el catálogo si falta. No modifica oficios anteriores. Antes de producción se respalda código y base.

## Verificación

- `php tests/oficio_identificacion_cadaver.php`: valida datos y fechas, generación Word, ausencia de textos de ejemplo, conservación de cabecera/pie, prioridad de descarga y ciclo de guardado/edición en tablas temporales.
- `NODE_PATH=RUTA_CON_JSDOM node tests/oficio_identificacion_cadaver_form.cjs`: campos por plantilla, referencia de protocolo, fechas explícitas y conservación de correcciones manuales.

El Word de prueba se genera en `tmp/identificacion-cadaver-qa`. Su revisión visual comparó una página del original y una del documento actualizado. LibreOffice representa de forma distinta el texto curvo de los sellos VML del original; las formas se conservan sin reconstruirlas.
