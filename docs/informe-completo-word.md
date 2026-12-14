# Informe policial completo en Word

En la cabecera de **Informe Policial**, el botón **Descargar informe completo (.docx)** reúne la información guardada del expediente. Permanece disponible al cambiar entre Datos Generales, Unidades participantes y Análisis. Las descargas individuales siguen disponibles. Antes de descargar se deben guardar los formularios abiertos.

El documento usa las mismas plantillas y generadores que las descargas individuales. Su orden es:

1. Transcripción de la ocurrencia y Datos de la intervención, incluidos antecedentes, diligencias y documentos recibidos.
2. Unidades de tránsito en el orden del informe, incluidos combinados, peatones y otras unidades que devuelve `UnidadesInformeService`.
3. Descripción analítica.
4. Análisis del accidente: velocidad, comparación de daños y lesiones, evidencias e integral.
5. Causalidad e infracciones administrativas.
6. Documentos anexos, como último capítulo romano (VII), con la lista guardada en el apartado de infracciones y anexos. Si no hay anexos guardados, se conserva el título y se indica que falta registrarlos.

La numeración de los capítulos I–VII es multinivel nativa de Word, basada en la plantilla de Datos Generales. Los apartados de las unidades continúan A, B… dentro de un único capítulo. Las listas locales del análisis conservan sus reinicios, por ejemplo a–i para las características de cada vía. No se escriben los números como texto ni se usa `altChunk`.

`InformeDocxMerger` importa estilos con identificadores propios, propiedades de párrafo y texto, numeración, tablas, fotografías y partes relacionadas de encabezados y pies. Conserva la configuración de página de los componentes y usa transiciones continuas para reunirlos sin imponer una página nueva por cada descarga individual. La paginación continúa entre secciones.

Solo se importan las relaciones realmente utilizadas por el cuerpo de cada componente. Así no se duplican partes únicas de Word, como notas al pie o notas finales. Las plantillas actuales comparten un mismo tema; si se reemplaza una plantilla por otra con un tema distinto o con notas/referencias vinculadas no compatibles, la exportación se detiene para evitar entregar un documento dañado.

El endpoint `word_informe_completo.php` comprueba sesión y acceso al expediente, lee un conjunto consistente de datos y elimina los archivos temporales al terminar. No modifica registros ni necesita migración SQL. Los indicadores de información pendiente de los generadores originales se conservan; descargar no completa ni inventa información.

## Comprobaciones

```sh
php tests/informe_completo_word.php
php tests/datos_generales_informe_regression.php
php tests/unidades_informe_regression.php
php tests/analisis_word_regression.php
```

La prueba sintética reúne un vehículo y un peatón, información en los siete apartados y una fotografía, y verifica contenido, orden, capítulos, estilos, justificación y relaciones internas. El resultado está en `tmp/informe-completo-qa/completo.docx` para revisión; no debe publicarse ese directorio. Se verificó también la apertura en Microsoft Word sin reparación y el renderizado de todas las páginas con LibreOffice del runtime.

El cierre se incorpora después del último anexo con la fecha de descarga en horario de Lima y los dos sellos originales de `analisis_del_informe.docx`. El instructor usa el perfil del responsable del expediente (incluido el investigador de origen de un expediente archivado); ES CONFORME conserva el jefe y cargo del modelo. Los párrafos se mantienen juntos y reservan espacio para los sellos flotantes, pasando a la siguiente página cuando no caben.

`Vista previa completa` aparece junto a la descarga y abre una ventana de solo lectura, con descarga de Word dentro de ella. `informe_completo_preview.php` aplica los mismos permisos del expediente y genera el mismo DOCX antes de leer su contenido para mostrarlo en HTML. No usa formularios ni cambios sin guardar. Conserva orden, niveles de numeración, justificación, tablas y fotografías; el cierre se representa para el navegador. La paginación y el dibujo final de los sellos dependen de Word, como indica la vista. No utiliza visores externos ni guarda copias públicas del informe. La respuesta no se almacena en caché y solo puede enmarcarse desde el mismo sitio.

Validación: `php tests/informe_completo_preview.php` (incluye la composición completa del Word).

La presentación completa del navegador sigue el criterio de las vistas por apartados: tipografía uniforme negra, encabezados subrayados con jerarquía visible, párrafos justificados y campos en columnas `nombre : valor`. No suma las tabulaciones de Word como sangrías CSS. El peritaje usa dos columnas legibles (sistema y resultado), sin columnas aisladas de guiones o dos puntos. Estos ajustes son de presentación y no modifican el DOCX.

Los párrafos automáticos de Diligencias efectuadas y Documentos recibidos permiten «Editar» y «Restaurar original». Los ajustes se guardan por huella del párrafo original en `automaticOverrides`, dentro de `datos-intervencion`. Cambian la redacción del informe y se reflejan en ambos previews y en Word sin alterar la ITP, manifestación, acta, peritaje ni dosaje de origen. Los párrafos manuales siguen siendo independientes y no reciben copias duplicadas de los automáticos. Si cambia el texto del registro de origen, deja de aplicarse el ajuste anterior; un guardado de un párrafo de origen desactualizado devuelve 409. El cambio de texto invalida la revisión del apartado conforme al mecanismo existente.
