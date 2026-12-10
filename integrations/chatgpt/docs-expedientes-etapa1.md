# MCP UIAT NORTE — primera etapa de expedientes

Fecha: 10 de diciembre de 2026 (America/Lima). Implementación inicialmente local y despliegue posterior expresamente autorizados en la conversación. Base Git: `98786d0567005aa62a4554051352975c320873dd`. El despliegue del 10 de diciembre sustituyó exclusivamente dos PHP; sus resultados y reversión constan en el [registro final](informe-previo-despliegue.md#registro-final-de-preparación-y-despliegue). Este conjunto se prepara para el commit autorizado, sin push.

## 1. Archivos creados y modificados

Modificados:

- `src/CaseQueries.php`: contrato, validación, filtros compartidos, listado, conteo y último expediente; reutiliza `scope()` y `rows()`.
- `src/McpKernel.php`: tres herramientas adicionales y su despacho; conserva las seis herramientas de lectura y los generadores opcionales.
- `tests/security.php`: fixture sintética con fecha de creación, pruebas MCP de autenticación, argumentos, minimización y contrato; nueve herramientas básicas.
- `tests/camera_drafts.php`: recuento actualizado y comprobación por nombre del generador opcional.
- `tests/office_drafts.php`: doce herramientas cuando están habilitados ambos generadores.
- `tests/https_flow.py`: nuevas llamadas HTTPS autenticadas y anónimas; recuentos de 9/10 herramientas según la opción de cámaras.
- `README.md`: referencia al contrato y verificador de esta etapa.

Creados:

- `tests/expedientes_fixture.sql`: extensión ficticia para fechas de creación, estados, permisos y relaciones múltiples. No ejecutar sobre una base existente.
- `tests/expedientes_queries.php`: pruebas de servicios, SQLite y MySQL ficticios de lectura.
- `tests/expedientes_mysql.py`: inicializa su propio MySQL temporal, ejecuta las pruebas nuevas y las regresiones MySQL/HTTPS de API, y elimina la instancia.
- `docs-expedientes-etapa1.md`: este informe y procedimientos.
- `release/etapa1-manifest.json`: hashes de los cambios y vínculo con la versión histórica.
- `release/verify_stage1.py`: verifica el conjunto ampliado y los archivos v6, distinguiendo las dos diferencias previas del commit inicial, sin acceder a bases de datos.

No se modificaron OAuth, rutas, factoría, instaladores, configuración del VPS, credenciales, esquema de negocio ni manifiesto histórico v6. Los cambios de esquema durante las pruebas pertenecen exclusivamente a bases ficticias. En la preparación de producción el administrador concedió, con autorización separada, solo SELECT sobre `accidentes_activos.creado_en`; no se concedió acceso adicional a tablas base.

## 2. Funcionalidades y autorización

Las herramientas nuevas consultan exclusivamente `accidentes_activos`. Todas reutilizan `CaseQueries::scope()`:

| Rol autenticado | Alcance |
|---|---|
| admin | Expedientes activos |
| jefe_emi | `responsable_id` igual al usuario |
| adjunto | Colaboración vigente, sin revocación |
| secretaria / administracion | Transferencia tipo archivo aceptada dirigida al usuario |
| Otro rol o identificador inválido | Sin expedientes |

La identidad procede de OAuth; no hay argumentos para cambiar usuario, responsable o permisos. Los listados, conteos y consulta del último usan exactamente el mismo constructor de alcance y filtros. No se ejecuta SQL aportado por el solicitante. Valores enlazados mediante PDO; columnas, dirección y tablas salen de mapas internos cerrados.

`Pendiente`, `Con diligencias`, `Resuelto` y `Desestimado` son estados independientes. `estado` aplica uno; `estados` acepta cualquiera de varios mediante OR. Los demás filtros se combinan con AND. No se inventa una categoría que reúna pendientes y expedientes con diligencias.

Los conteos usan los valores almacenados en `estado`, no una lista de categorías rellenadas con ceros. Un nuevo estado futuro aparecería en el agrupamiento; para admitirlo como filtro habría que actualizar explícitamente el contrato y las pruebas.

Modalidad y consecuencia usan `EXISTS`, por lo que varios vínculos coincidentes no duplican expedientes ni conteos. Distrito usa departamento, provincia y distrito conjuntamente. Solo se devuelven identificador, SIDPOL, registro SIDPOL, fecha del accidente, fecha de creación y estado. No se devuelven nombres de personas, placas, documentos de identidad, teléfonos, domicilios, datos médicos ni narrativas.

Las consultas de negocio son SELECT. La infraestructura existente sigue escribiendo su auditoría y estado OAuth, como antes; no se alteró ese comportamiento.

## 3. Esquema de argumentos

Todos los argumentos son opcionales. Se rechaza cualquier argumento desconocido. Los tipos, límites, opciones, fechas y combinaciones se validan explícitamente también en el servicio.

Filtros comunes a las tres herramientas:

| Argumento | Tipo y valores |
|---|---|
| `estado` | String exacto: `Pendiente`, `Con diligencias`, `Resuelto` o `Desestimado` |
| `estados` | Lista de 1 a 4 estados válidos distintos; no se admite junto con `estado` |
| `fecha_desde` | Fecha ISO `YYYY-MM-DD`, inclusiva |
| `fecha_hasta` | Fecha ISO `YYYY-MM-DD`, inclusiva, incluye todo el día |
| `campo_fecha` | `fecha_accidente` (predeterminado) o `creado_en` |
| `distrito` | Nombre o parte del nombre, 3–100 caracteres |
| `comisaria` | Nombre o parte del nombre, 3–100 caracteres |
| `modalidad` | Nombre exacto del catálogo, 3–100 caracteres |
| `consecuencia` | Nombre exacto del catálogo, 3–100 caracteres |

Las fechas deben ser válidas entre `1000-01-01` y `9999-12-31`, sin horas, espacios ni formatos alternativos; desde no puede superar hasta. El límite superior se implementa mediante el día siguiente exclusivo, salvo la última fecha representable, que se compara contra su final. No se aplica una función SQL a la columna de fecha. Los valores se interpretan según las fechas almacenadas; no se modifica la zona horaria de la conexión existente. `consultado_en` conserva UTC ISO-8601, como el conector actual.

Distrito/comisaría reutilizan la búsqueda por palabras y su validación: hasta 8 palabras, letras, números, espacios y puntuación permitida, sin comodines SQL. Modalidad/consecuencia usan igualdad con la intercalación existente de MySQL (`utf8mb4_unicode_ci`). SQLite solo aproxima ese comportamiento en sus fixtures; las consultas también se probaron con MySQL nativo.

Solo `listar_expedientes` añade:

| Argumento | Tipo y valores |
|---|---|
| `pagina` | Entero 1–100000; predeterminado 1 |
| `limite` | Entero 1–50; predeterminado 20 |
| `ordenar_por` | `id`, `fecha_accidente`, `creado_en`; predeterminado `creado_en` |
| `direccion` | `asc` o `desc`; predeterminado `desc` |

Orden determinista: campo elegido e `id` en la misma dirección; fechas nulas al final. La paginación devuelve `total_registros`, `pagina_actual`, `limite`, `total_paginas`, `hay_pagina_siguiente` y `pagina_siguiente`. En un conjunto vacío: total 0, páginas 0, siguiente false/null. Una página fuera del rango devuelve lista vacía y conserva los totales del filtro. Repetir filtros y orden entre páginas. No se modificó la paginación por `siguiente_id` de las herramientas anteriores.

`contar_expedientes`: devuelve `total_registros` y `por_estado` con elementos `{estado,total}`. No acepta paginación ni ordenamiento.

`consultar_ultimo_expediente`: devuelve `registro` y `criterio`. Orden fijo `creado_en DESC, id DESC`, fechas nulas al final. Si todos los registros carecen de `creado_en`, prevalece el mayor id. No usa fecha del accidente ni actualización. Sin coincidencias: `registro: null`. No acepta paginación ni ordenamiento.

Las herramientas se anuncian con `readOnlyHint=true`, `destructiveHint=false`, `idempotentHint=true`, `openWorldHint=false` y scope `uiat:read`. El contrato exterior conserva `origen`, `consultado_en`, `datos`. MCP devuelve ese mismo objeto tanto en `structuredContent` como en el texto JSON de `content`. Los rechazos siguen el contrato de errores anterior: sin datos parciales, sin SQL ni mensajes internos expuestos.

## 4. Solicitudes y respuestas ficticias

Todas las solicitudes siguientes son cuerpos JSON-RPC enviados al endpoint MCP existente con Bearer válido. Los resultados mostrados son el contenido de `result.structuredContent` (y del texto JSON de `result.content`), no una ruta REST nueva. No se incluyen tokens reales.

### Listar por varios estados

```json
{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"listar_expedientes","arguments":{"estados":["Pendiente","Con diligencias"],"ordenar_por":"id","direccion":"asc","pagina":1,"limite":1}}}
```

```json
{"origen":"UIAT_NORTE","consultado_en":"2026-12-10T15:00:00+00:00","datos":{"registros":[{"id":1,"sidpol":"FIC-001","registro_sidpol":"TEST-001","fecha_accidente":"2000-01-01 10:00:00","creado_en":"2026-12-01 08:00:00","estado":"Pendiente"}],"paginacion":{"total_registros":2,"pagina_actual":1,"limite":1,"total_paginas":2,"hay_pagina_siguiente":true,"pagina_siguiente":2}}}
```

### Contar sin mezclar estados

```json
{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"contar_expedientes","arguments":{}}}
```

```json
{"origen":"UIAT_NORTE","consultado_en":"2026-12-10T15:00:00+00:00","datos":{"total_registros":4,"por_estado":[{"estado":"Con diligencias","total":1},{"estado":"Desestimado","total":1},{"estado":"Pendiente","total":1},{"estado":"Resuelto","total":1}]}}
```

### Último por fecha de creación y desempate

```json
{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"consultar_ultimo_expediente","arguments":{}}}
```

```json
{"origen":"UIAT_NORTE","consultado_en":"2026-12-10T15:00:00+00:00","datos":{"registro":{"id":5,"sidpol":"FIC-005","registro_sidpol":"TEST-005","fecha_accidente":"1990-01-01 10:00:00","creado_en":"2026-12-02 08:00:00","estado":"Desestimado"},"criterio":{"principal":"creado_en","desempate":"id","direccion":"desc","fechas_nulas":"al_final"}}}
```

### Filtros combinados y vacío

```json
{"jsonrpc":"2.0","id":4,"method":"tools/call","params":{"name":"listar_expedientes","arguments":{"estado":"Pendiente","fecha_desde":"2026-12-01","fecha_hasta":"2026-12-10","campo_fecha":"creado_en","distrito":"Ficticio","comisaria":"Prueba","modalidad":"Colisión ficticia","consecuencia":"Daños ficticios","pagina":1,"limite":20}}}
```

Para un usuario ficticio sin expedientes, las tres respuestas de `datos` son respectivamente:

```json
{"registros":[],"paginacion":{"total_registros":0,"pagina_actual":1,"limite":20,"total_paginas":0,"hay_pagina_siguiente":false,"pagina_siguiente":null}}
```

```json
{"total_registros":0,"por_estado":[]}
```

```json
{"registro":null,"criterio":{"principal":"creado_en","desempate":"id","direccion":"desc","fechas_nulas":"al_final"}}
```

Ejemplos de rechazo: `estado` y `estados` juntos; `estado:"Archivado"`; fecha `2026-02-30`; `pagina:true`; `ordenar_por:"id;DROP"`; `usuario_id:99`; argumentos `sql`, `responsable_id` o filtros no definidos. MCP responde `isError:true` sin `structuredContent`. Token ausente, inválido o revocado conserva el rechazo OAuth 401.

## 5. Pruebas y regresión

Todas las pruebas ejecutadas usan fixtures: SQLite en memoria o temporal, claves y sesiones efímeras y, para MySQL, un daemon propio con datadir, socket, puerto loopback y usuarios temporales. No se cargó el bootstrap ni la configuración de la base del proyecto. Esta batería ficticia fue local; las comprobaciones posteriores de producción se distinguen en el registro final.

| Prueba | Resultado |
|---|---|
| `php tests/read_api.php` | 43 comprobaciones correctas |
| `php tests/read_api_request_limit.php` | 311 correctas |
| `php integrations/chatgpt/tests/security.php` | 163 correctas |
| `php integrations/chatgpt/tests/camera_drafts.php` | 75 correctas |
| `php integrations/chatgpt/tests/office_drafts.php` | 82 correctas |
| `php integrations/chatgpt/tests/necropsia_fidelity.php` | 23 correctas |
| `php integrations/chatgpt/tests/search_queries.php` | 59 correctas |
| `php integrations/chatgpt/tests/integral_queries.php` | 129 correctas |
| `php integrations/chatgpt/tests/expedientes_queries.php` | 201 correctas en SQLite de lectura |
| `python3 integrations/chatgpt/tests/https_flow.py` | 48 correctas |
| `UIAT_TEST_CAMERA_FEATURE=1 python3 integrations/chatgpt/tests/https_flow.py` | 58 correctas |
| `python3 integrations/chatgpt/tests/expedientes_mysql.py --isolated-local` | 201 comprobaciones nuevas correctas en MySQL 8.0.44; incluye las dos regresiones siguientes |
| `tests/read_api_mysql.php --isolated-local`, dentro del runner | 15 correctas, MySQL 8.0.44 aislado |
| `tests/read_api_https.py --isolated-local`, dentro del runner | 31 peticiones HTTPS correctas y login ficticio por CIP/correo |
| `python3 integrations/chatgpt/tests/deployment.py` | No ejecutó sus casos: exige contenedor root desechable; Docker no está disponible |

La prueba nueva cubre roles, usuario inválido, colaboración revocada, archivo pendiente/cancelado, archivos de investigación no aceptados como archivo, exclusión de eliminados, estados múltiples, fechas inclusivas y límites, ubigeo completo, relaciones repetidas, conteos coherentes, orden y desempates, nulos, páginas vacías/fuera de rango, argumentos inválidos e intentos de inyección, proyección mínima y bloqueo efectivo de escritura en PDO. Las pruebas MCP/HTTPS ejercitan la envoltura y autenticación de cada herramienta nueva.

Los fallos iniciales del arnés se corrigieron: recuentos fijos de herramientas y nombre de usuario temporal MySQL demasiado largo. No se ocultaron fallos funcionales cambiando expectativas sobre permisos o datos. El instalador histórico y sus pruebas root no se modificaron.

Revisión previa al commit del 10 de diciembre: se repitieron lint de los dos PHP, verificación de integridad de 49 archivos y 569 comprobaciones ficticias (201 de colecciones, 163 de seguridad, 75 de cámaras, 82 de oficios y 48 HTTPS), todas satisfactorias. La revisión de los 14 archivos y del SQL no identificó secretos ni datos policiales reales; las credenciales de los arneses son ficticias o efímeras. No se repitió el despliegue ni se accedió a producción durante esta revisión.

## 6. Riesgos, limitaciones y pendientes

- La inspección posterior detectó y resolvió el SELECT de columna ausente mediante la intervención administrativa autorizada. Se verificaron 32/32 campos y una cuenta sin privilegios de escritura ni rol activo; no hay permisos ni migraciones pendientes para esta etapa. El instalador histórico permanece intacto.
- La paginación OFFSET tiene coste creciente y puede desplazarse entre solicitudes si se crean o eliminan expedientes. El orden es determinista para el conjunto consultado, pero no es una instantánea entre páginas. El COUNT y el SELECT del listado tampoco garantizan una única instantánea ante cambios concurrentes. No se introducen transacciones o bloqueos de escritura.
- No se crearon índices. No se certificó el rendimiento a gran escala: EXPLAIN fue rechazado por los permisos de la vista, sin ampliar el acceso del lector. Las consultas SELECT sí se comprobaron en producción; cualquier cambio de esquema necesita autorización aparte.
- Los campos de creación nulos se ordenan al final. No se deduce una fecha de creación de la fecha del accidente o actualización.
- Los estados válidos de entrada son los cuatro soportados actualmente; la agrupación conserva cualquier otro valor almacenado. Los estados no se fusionan.
- Las fechas se interpretan con la zona temporal ya configurada en la base; esta entrega no cambia configuraciones horarias.
- No se ejecutó la prueba root del instalador. La verificación posterior del VPS cubrió servicios PDO con dos roles reales, catálogo HTTP y rechazo anónimo. Sigue pendiente confirmar Refresh y llamadas autenticadas desde ChatGPT; no se afirma una validación integral de todos los roles reales.
- Se identificaron dos diferencias previas respecto de los hashes v6 en `src/CameraDrafts.php` y `src/OfficeDrafts.php`. Ambos coinciden con el commit inicial `98786d0567005aa62a4554051352975c320873dd`, no tienen diff en esta tarea y no se modificaron. Sus hashes históricos y de partida constan como `preexisting_deviations` en el manifiesto nuevo. Las regresiones de cámaras, oficios y necropsia se ejecutaron sobre estas fuentes reales.
- El verificador histórico `release/verify.py` detectará diferencias esperadas en los archivos ampliados. Para esta etapa se usa `release/verify_stage1.py`; el manifiesto original permanece inalterado.

## 7. Despliegue y reversión

El despliegue autorizado ya se completó. El [registro final](informe-previo-despliegue.md#registro-final-de-preparación-y-despliegue) conserva hashes anteriores y activos, ruta del respaldo, comprobaciones y procedimiento definitivo de activación y reversión. No ejecutar instaladores históricos ni copiar todo el repositorio: los generadores locales difieren de producción y deben preservarse.

Este commit documenta la intervención existente; no inicia otro despliegue. No hay migración SQL. Una eventual reversión restaura primero el kernel anterior y luego las consultas; conserva el SELECT de columna ya autorizado y no modifica OAuth ni datos.

## 8. Actualización de las herramientas en ChatGPT

El despliegue ya está completado; queda pendiente confirmar la actualización de metadatos y la prueba autenticada desde ChatGPT. Una edición local no cambia el complemento conectado al VPS. No se creó un endpoint nuevo ni se modificó la configuración de la app.

Para una conexión MCP personalizada directa: abrir la conexión UIAT NORTE en **Plugins** de ChatGPT y seleccionar **Refresh** después de que el servidor aprobado publique las tres herramientas. Confirmar que sus nombres, esquemas y anotaciones de lectura aparecen. Abrir una conversación nueva, seleccionar el complemento con `@` y probar listado paginado, conteo y último expediente con un usuario ficticio y acceso limitado. Si el flujo pide OAuth, usar el flujo existente y el mismo alcance `uiat:read`; no ampliar acceso.

En la administración heredada de apps de workspace, el administrador puede actualizar la lista de herramientas desde la configuración de la app sin recrearla. Para un plugin publicado, se aplica el proceso de revisión continua de herramientas y las políticas del workspace; no debe asumirse que el botón de refresh de conexiones directas publica una nueva versión de un plugin.

Fuentes oficiales consultadas el 10 de diciembre de 2026:

- [OpenAI: Connect and test your plugin — Refresh metadata](https://developers.openai.com/plugins/deploy/connect-chatgpt#refresh-metadata).
- [OpenAI Help: Connecting custom MCP servers in ChatGPT](https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt).

La interfaz y disponibilidad dependen del tipo de conexión y de los permisos de la cuenta. No se cambian URL, cliente OAuth, redirect URI ni credenciales para refrescar las herramientas.
