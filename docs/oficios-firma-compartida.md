# Firma compartida del jefe de unidad

En Nuevo oficio y Editar oficio aparece al final **Firma del jefe de unidad**. Se muestra el sello, la imagen manuscrita y los datos de quien firma. El botón **Configurar jefe y firma** abre el catálogo compartido para la unidad.

El instructor que prepara el expediente y el jefe que firma son personas diferentes. Los datos del instructor permanecen como perfil documental y se utilizan para sus iniciales; la firma visible de los oficios se genera desde el catálogo del jefe.

## Configuración

La pueden gestionar Administrador, JEFE EMI, Secretaría y Administración. Todos los usuarios autenticados pueden consultar la firma que corresponde al oficio. El registro contiene nombre, grado, código/CIP, cargo, unidad, inicio y fin de vigencia e imagen de firma. Se admite:

- PNG o JPG, hasta 5 MB y 6000 píxeles por dimensión.
- Pegar una imagen desde el portapapeles.
- Subir un DOCX de hasta 15 MB, extraer sus imágenes y elegir la que contiene únicamente la firma manuscrita. No se extraen archivos al disco con rutas del ZIP ni se ejecuta el contenido del Word.

El sello redondo es una imagen común conservada a partir de la plantilla de peritaje. Las imágenes iniciales de firma y sello se extrajeron sin alteración de esa plantilla, que ya contenía la firma de José Antonio SUASNABAR VIDARTE, OA-337651, COMANDANTE PNP. El registro inicial tiene vigencia del 1 de enero al 31 de diciembre de 2026. No se sintetizó una firma.

Guardar crea una versión, sin sobrescribir la anterior. Si cambia la identidad del jefe se exige cargar su imagen; no se hereda silenciosamente la de otra persona. Para el año siguiente se registra la nueva vigencia. En caso de versiones con la misma fecha inicial se usa la más reciente. No se infiere automáticamente un jefe de otro año.

## Conservación histórica

`oficio_firmantes` es el catálogo por vigencias. `oficio_firmas` almacena una copia de los datos y rutas de imágenes del firmante de cada oficio dentro de la misma transacción de guardado. Al editar se recupera esa copia; al cambiar la fecha se puede actualizar el firmante. Cambiar el catálogo no modifica las copias existentes.

La migración incorpora las copias iniciales de los oficios cuya fecha tiene una vigencia conocida. No altera datos de la tabla `oficios`. Fechas anteriores sin jefe configurado conservan la plantilla anterior hasta registrar una vigencia válida.

Los archivos cargados usan nombres por hash, se guardan sin sobreescritura en `storage/oficio-firmas`, y se sirven mediante `oficio_firma_archivo.php` tras autenticación. Los directorios de firmas tienen `.htaccess` de acceso directo denegado; el directorio de cargas está excluido de Git.

## Word

`ResponsibleTemplateProcessor::saveAs()` aplica `OficioSignatureWord` únicamente a la lista explícita de plantillas de oficio. Consulta el oficio solicitado, usa su copia de firmante y sustituye el bloque de firma anterior después de rellenar el documento. Retira las formas e imágenes antiguas del cierre, conserva la despedida, el texto, la cabecera, el pie y la marca de agua, e inserta un grupo flotante común con imágenes, código, nombre, grado y cargo. El grupo usa el formato Delante del texto, permite mover todos sus elementos juntos y no contiene tablas ni imágenes en línea. Una raya vectorial independiente aparece inmediatamente encima del CIP. El sello conserva su proporción. Un párrafo reserva espacio para evitar que el bloque se superponga al texto de cierre; el grupo no se divide entre páginas. Las plantillas de informe, actas y manifestaciones no reciben esta sustitución.

Incluye cámaras, peritaje, necropsia, remitir diligencias, dosaje, informe médico, RENIEC, SUNARP, certificado UPER, diligencias de comisaría e identificación de cadáver. La identificación de vehículo está contemplada cuando se incorpore su archivo pendiente. La generación de borradores con IA selecciona el jefe por la fecha actual.

## Instalación y pruebas

Respaldar código, `oficios` y tablas de firmas si existen; luego ejecutar:

`php docs/scripts/migrar_firma_oficios.php --database=BASE_REAL --apply`

Preparar `storage/oficio-firmas` para escritura del usuario PHP (750; archivos 640). Los originales de plantilla y activos iniciales solo necesitan lectura.

- `php tests/oficio_firmantes.php`: catálogo compartido, vigencias, versiones, copia histórica, recuperación y rutas; usa tablas temporales.
- `php tests/oficio_firma_word.php`: las 11 plantillas disponibles, firma única, sello común, iniciales, grupo editable sin tablas, formato delante del texto, raya encima del CIP y ausencia de nombres/códigos anteriores; genera documentos en `tmp/oficio-firma-qa`.
- Se verificaron la carga multipart de PNG y la extracción real de DOCX, sin cambios permanentes en el catálogo.
- Se renderizaron peritaje e identificación para comprobar el bloque; con contenido de longitud habitual el peritaje mantiene una página. El bloque fluye a la página siguiente si el contenido no cabe, sin superponerse al texto.
