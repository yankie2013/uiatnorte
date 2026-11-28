# Escena compartida entre ITP y análisis

Descripción analítica conserva los diez puntos del formulario y de la exportación Word. Las medidas del punto 5 se guardan como pares `detalle` y `valor`, normalizado a dos decimales, mínimo dos dígitos enteros y sufijo ` m.`. Las medidas estructuradas anteriores de las vías se reutilizan en este punto; el texto anterior que no se puede interpretar se conserva para revisión.

Los hallazgos básicos (`id`, `tipo`, `detalle`, `ubicacion`), el punto de referencia y las posiciones finales pertenecen al expediente. `CaseSceneService` mantiene su fuente común en `accidente_analisis_informe`, sección `escena`. Se utiliza la tabla existente: no hay migración SQL nueva. Es necesaria la migración previa `docs/sql/2026-11-24_accidente_analisis_informe.sql`.

Al abrir un expediente anterior sin esta sección, se recuperan los datos previos de ITP, Descripción y Análisis de evidencias sin escribir en la base de datos. El primer guardado autorizado crea la fuente común. Los hallazgos anteriores sin ubicación separada se conservan y el usuario puede completar su ubicación. No se infieren ubicaciones ni conclusiones.

Análisis de evidencias selecciona el hallazgo por su identificador estable y guarda aparte sus características, consecuencia y determinación. Modificar los datos básicos desde ITP o Descripción mantiene estos campos adicionales. Quitar un elemento del análisis no elimina el hallazgo del inventario; quitarlo del inventario en ITP o Descripción lo retira de las vistas, sin resucitar sus textos anteriores. Las posiciones finales corresponden a Localización de unidades de ITP.

Cada formulario envía la versión compartida que cargó. El guardado del formulario y de la escena ocurre en una transacción; una versión obsoleta se rechaza para no sobrescribir cambios de otro usuario. Se conservan los controles de acceso y CSRF de los endpoints existentes. Los formularios de ITP y las exportaciones existentes leen los datos comunes mediante las proyecciones del servicio.

Pruebas locales:

```sh
php tests/case_scene_regression.php
php tests/analisis_word_regression.php
node tests/scene_editors_regression.cjs
node tests/analisis_parrafos_editar.cjs
```

Las dos pruebas JavaScript requieren `jsdom` disponible en `NODE_PATH`. Las pruebas PHP usan SQLite en memoria y documentos de prueba en `tmp/analisis-word-qa`; no modifican los expedientes reales.
