# Estabilidad OAuth — implementación local y evidencia administrativa recibida

Fecha: 10 de diciembre de 2026 (America/Lima). Base publicada: `74b1f916f1e53bb7d0a7922066361d7704e1b8d3`. La implementación fue inicialmente local, seguida de preparación administrativa y despliegue controlado expresamente autorizados. El administrador confirmó su finalización satisfactoria; véase el [informe de despliegue](informe-despliegue-oauth.md). Se autoriza ahora su commit exclusivo, sin push ni nuevo despliegue. No se modificaron esquema, permisos ni configuración de producción.

## Fase 1: diagnóstico administrativo de solo lectura

Desde la Terminal del Mac (no desde el prompt remoto), ejecutar personalmente:

```sh
ssh -p 22 -o StrictHostKeyChecking=yes -o UpdateHostKeys=no root@64.227.23.169 \
  'python3 -B -' < /Applications/MAMP/htdocs/uiatnorte/integrations/chatgpt/diagnostics/oauth_readonly.py
```

Se ejecuta como root por entrada estándar; no se copia ningún archivo al VPS. Introducir la contraseña únicamente en el prompt SSH. No pegar contraseñas en la conversación. El script usa solo Python estándar; no carga la aplicación, no abre PDO ni invoca OAuth, no llama al MCP ni inicia servicios. No necesita GRANT, sudo para otra cuenta, paquetes nuevos ni cambios de configuración.

Si se desea usar una sesión root ya abierta: ejecutar `python3 -B - <<'PY'`, pegar el contenido completo del script local revisado y cerrar con `PY` en una línea propia. No intentar redirigir una ruta del Mac desde el shell del VPS: no existe allí.

Compartir únicamente el JSON agregado. No ejecutar `cat` sobre settings.json, oauth.sqlite, claves, logs crudos o cabeceras HTTP. La salida solo incluye cantidades, enums conocidos y hashes del código; no IDs de usuario, cliente, familia, token, pseudónimos persistentes, IP, consultas, nombres ni datos policiales.

### Qué comprueba y límites de la evidencia

- Familias totales, con refresh histórico, con refresh no revocado y vigente temporalmente, sin refresh histórico, y con límite absoluto vencido.
- Access tokens no revocados y no vencidos; refresh revocados y expirados. No se exige que el access asociado siga vigente para que un refresh sea válido.
- Operaciones/estados HTTP de la auditoría de los últimos siete días, incluidas rotaciones JSONL no comprimidas. El script acepta tanto el formato histórico como el nuevo. `202` representa intento; no es renovación completada. En el nuevo formato distingue validación previa al commit de operación completada.
- Hashes SHA-256 de OAuthCore, RuntimeDefinition y HttpKernel para contrastar la versión inspeccionada.
- **El esquema desplegado no guarda los alcances exactos**: no es posible recuperarlos de los hashes de tokens. La existencia de un refresh es evidencia de emisión con offline_access según el código revisado; su ausencia no prueba por sí sola qué pidió el cliente. Tampoco identifica individualmente la conexión afectada, porque la salida es agregada.
- **No guarda motivos históricos de revocación.** `revoked=1` puede significar rotación normal, revocación expresa o reutilización. El histórico de auditoría tampoco distingue grant ni invalid_grant/invalid_client. No se inventan esos datos. No se descifran tokens ni se examinan credenciales para reconstruirlos.
- La vigencia indicada es la del estado OAuth, no una certificación de usuario activo/auth_version: no se abre la base policial. Los controles efectivos se mantienen en el servidor.
- SQLite nunca abre el archivo activo: se compara una imagen leída dos veces, con metadatos estables, y se deserializa exclusivamente en memoria. El autorizador admite solo SELECT/READ/FUNCTION. Si hay WAL o journal no vacío, cambios durante la lectura, más de 64 MiB o Python sin deserialize, se rehúsa el diagnóstico y se pide reintentar o acordar otro procedimiento. No se crean archivos SHM, journals ni copias en disco. La imagen es un punto de observación, no una transacción que bloquee el servicio.
- No certifica la ausencia de cron externos ni todos los logs personalizados de Apache. Los motivos nuevos solo serán observables prospectivamente, después de un despliegue autorizado.

### Evidencia administrativa recibida

Fuente: JSON ejecutado personalmente por el administrador y compartido en la conversación. Fecha de observación: **10 de diciembre de 2026, 19:26:16, America/Lima** (`2026-12-11T00:26:16Z`). No se efectuó una nueva lectura remota desde esta revisión.

| Estado agregado | Cantidad |
|---|---:|
| Familias totales | 10 |
| Familias con refresh histórico | 2 |
| Familias con refresh temporalmente vigente y no revocado | 0 |
| Familias sin refresh histórico | 8 |
| Familias con límite absoluto vencido | 6 |
| Access tokens vigentes y no revocados | 0 |
| Refresh revocados | 69 |
| Refresh expirados, no revocados | 2 |

En los últimos siete días: seis intentos oauth/token (202), cuatro respuestas oauth/token satisfactorias (200), dos rechazos OAuth (400), tres solicitudes oauth/revoke respondidas con 200 y doce tools/call rechazadas con 401. Los 202 y los resultados son fases distintas, no deben sumarse como solicitudes independientes. Los eventos históricos no comparten necesariamente correlación y no permiten asociar inequívocamente cada intento y respuesta. Los dos rechazos no permiten identificar invalid_grant, invalid_client ni siquiera asegurar que fueran renovaciones. Las cuatro respuestas 200 pueden ser canjes iniciales o refresh. Las tres respuestas revoke 200 no demuestran tres revocaciones efectivas: el endpoint también responde correctamente ante tokens desconocidos.

**Conclusión demostrada:** en ese momento no había ninguna credencial de acceso utilizable ni ninguna familia disponible para renovar según el estado inspeccionado. Esto explica la necesidad de una nueva autenticación en esa observación. Dos familias sí habían recibido refresh históricamente bajo la condición offline_access del código revisado; en ocho no existe constancia de refresh. No puede atribuirse cada desconexión previa a ausencia de offline_access, agotamiento de siete días, revocación manual o reutilización. Los 69 registros revocados pueden incluir rotaciones normales; no equivalen a 69 incidentes.

Los tres hashes compartidos coinciden exactamente con los blobs de la base publicada `74b1f916f1e53bb7d0a7922066361d7704e1b8d3`:

- OAuthCore.php: `f83898569f7c8253a6aee3f3dd496ff15e230bd326fb362a9a466ff43adb3278`.
- RuntimeDefinition.php: `488e30b8bc712c95bcdf32b6a9a2990220e59310635733aa18d195f19cf5ea50`.
- HttpKernel.php: `ae8a7f23d7662119b749631c5d2a7ed01c965313d9775ef77cf0f2e3afe9f2e7`.

En el momento de ese diagnóstico las mejoras OAuth todavía no estaban activas en producción. El diagnóstico agregado de fase 1 queda recibido; sus límites históricos no pueden resolverse retroactivamente. Posteriormente se completaron la preparación y la activación autorizadas; sigue pendiente la prueba real del cliente ChatGPT.

## Fase 2: comportamiento implementado localmente

| Elemento | Comportamiento |
|---|---|
| Nuevos access tokens | 3.600 segundos, o menos si resta menos vida de familia |
| Nuevas familias/refresh | 2.592.000 segundos: 30 días absolutos desde la autorización inicial |
| Familias preexistentes | Conservan su fecha límite; no se amplían sin consentimiento nuevo |
| Offline | Solo se emite refresh si offline_access fue concedido; no se añade durante renovación |
| Respuesta token | Campo scope explícito con exactamente los alcances concedidos |
| Reducción de alcances | Permitida; quitar offline_access deja de emitir refresh |
| Renovación | Token de un solo uso; familia conservada y sin extensión de su límite absoluto |
| Expiración | Se limita la entidad antes de serializar JWT, refresh cifrado y expires_in; coincide con SQLite |
| Sesión PHP | No se abre para renovar; solo corresponde al login/consentimiento y operaciones web que ya la requerían |

Se conserva la biblioteca OAuth actual, sin cambios en vendor, rutas, RuntimeDefinition, factoría, configuración ni esquema. El consentimiento indica una hora sin renovación y hasta 30 días con offline_access. Sus tickets nuevos quedan vinculados a la versión de política; un formulario pendiente de la versión anterior se rechaza y debe presentarse de nuevo. Los 30 días son absolutos, no una ventana renovable indefinidamente.

### Transacciones, concurrencia y respuestas perdidas

Se conserva BEGIN IMMEDIATE para serializar el canje de códigos y refresh. La validación del nuevo token y la auditoría mínima obligatoria ocurren **antes** del commit. Si fallan, se revierten la rotación y la emisión; el grant legítimo sigue disponible. Después del commit, un fallo al añadir el evento complementario `completed` no sustituye la respuesta ya emitida por un error; permanece el evento obligatorio `validated_before_commit`.

No hay atomicidad distribuida entre SQLite, auditoría JSONL y red: un evento previo no prueba commit ni recepción, y un evento completed no prueba entrega al cliente. No se conservan copias recuperables de tokens en cachés nuevas ni se modifica el esquema para guardarlas.

Se conserva la detección estricta de reutilización: dos peticiones simultáneas con el mismo refresh producen una emisión y un invalid_grant; la segunda revoca la familia, incluidos los descendientes. Si una respuesta ya confirmada se pierde en la red, reutilizar el token antiguo tiene el mismo resultado. No se introduce una ventana de tolerancia que haga reutilizable un token consumido. Ese caso necesita nueva autorización. Cambiarlo requeriría otro diseño, evidencia de comportamiento del cliente y revisión de seguridad; no se promete una reconexión transparente en todos los fallos de red.

El cliente debe serializar renovaciones y conservar el nuevo refresh de forma segura. La implementación local no puede imponer cómo ChatGPT coordina sus peticiones. La prueba HTTPS reproduce el contrato de ChatGPT, pero **no sustituye una prueba real desde ChatGPT**. No se alteró la conexión existente para probarlo.

### Auditoría mínima y anónima

Los eventos de canje solo contienen fecha, correlación aleatoria por solicitud, operación, grant normalizado, fase, HTTP, código OAuth y motivo controlados, indicador offline_access y expires_in. No se registran cuerpos, tokens ni hashes de tokens, claves, client_id, usuario, familia, IP o datos de expedientes. Las otras operaciones OAuth del adaptador dejan de incluir usuario_id identificable; la auditoría MCP anterior mantiene su comportamiento.

Motivos nuevos disponibles cuando el repositorio puede determinarlos: refresh desconocido; reutilizado o previamente revocado (sin inventar su causa histórica); familia expirada; refresh expirado; usuario invalidado. Los rechazos de la biblioteca previos a consultar el repositorio pueden carecer de motivo detallado. Invalid_client e invalid_grant se registran como códigos normalizados; no se guarda el mensaje interno.

Se mantienen revocación por posesión y por usuario, auth_version, usuario activo, roles, PKCE S256, estado, redirect exacto, issuer, audiencia/recurso y límites de solicitudes. Nunca se amplían alcances en una renovación.

## Archivos de esta etapa

Modificados:

- `src/OAuthCore.php`: política de tiempos, límite de entidades, respuesta scope explícita, validación transaccional, callback de auditoría y motivos controlados.
- `src/Consent.php`: consentimiento de una hora/30 días y alcance realmente solicitado.
- `src/HttpKernel.php`: canje auditado antes del commit, errores normalizados y respuesta protegida ante fallo de auditoría posterior.
- `src/McpKernel.php`: extensión de la clase Audit exclusivamente; el cuerpo completo de McpKernel y sus 12 herramientas se mantiene idéntico al commit publicado.
- `tests/security.php`: expectativas de 30 días y consentimiento actualizado.
- `tests/https_flow.py`: añade consentimiento offline, canje y renovación sin cookie, rotación, reutilización y privacidad de auditoría.
- `README.md`: referencia a esta etapa local.

Nuevos:

- `diagnostics/oauth_readonly.py`: diagnóstico administrativo agregado.
- `tests/oauth_diagnostic.py`: prueba de privacidad e inmutabilidad del diagnóstico.
- `tests/oauth_stability.php`: escenarios de expiración, scopes, errores y auditoría sobre fixtures.
- `tests/oauth_concurrency.php`: dos procesos reales y una base SQLite ficticia compartida.
- `tests/oauth_integrity.py`: hashes de la etapa local y comparación de las herramientas y archivos protegidos con la base publicada.
- `release/oauth-stability-manifest.json`: trazabilidad local, sin declarar despliegue.
- `docs-oauth-estabilidad.md`: este informe.

No se cambia CaseQueries, CameraDrafts, OfficeDrafts, OAuth desplegado, manifiestos históricos ni el fixture SQL de expedientes. El verificador de etapa 1 describe su release histórico y detectará diferencias intencionales: para esta etapa se añade un verificador separado.

## Validación y riesgos pendientes

Resultados ejecutados, todos satisfactorios (sin contar repeticiones de la misma batería):

| Batería | Comprobaciones |
|---|---:|
| Seguridad OAuth previa, actualizada | 163 |
| Estabilidad OAuth adicional | 38 |
| Concurrencia real con dos procesos | 3 |
| Privacidad/inmutabilidad del diagnóstico | 8 |
| HTTPS normal / con cámaras, incluyendo renovación | 56 / 66 |
| API de lectura / límite de admisión | 43 / 311 |
| Cámaras / oficios / necropsia | 75 / 82 / 23 |
| Búsquedas / consulta integral | 59 / 129 |
| Colecciones SQLite / MySQL aislado | 201 / 201 |
| Regresiones API MySQL / HTTPS MySQL | 15 / 31 |
| Total de esa batería | **1.504** |
| Adicional con los dos blobs históricos de generadores identificados en producción | **381** |
| Total incluyendo esa variante de compatibilidad | **1.885** |

Las 381 adicionales son cámaras (75), oficios (82), necropsia (23) y colecciones (201), con los blobs `aa817abf` colocados exclusivamente en un directorio temporal junto con las clases nuevas. No se sobrescribieron fuentes de trabajo ni archivos remotos. También pasaron lint de los cuatro PHP funcionales y git diff --check. El verificador local comprueba el manifiesto vigente, 14 archivos protegidos y la clase McpKernel completa sin diferencias respecto de la base publicada. Los tests usan SQLite en memoria, SQLite temporal multiproceso, CGI/HTTPS loopback y MySQL desechable; nunca la base MAMP activa o producción. Las pruebas del instalador histórico requieren contenedor root desechable, no disponible; no se ejecutan en el anfitrión.

Riesgos y límites: una hora amplía la ventana de exposición de un access robado, aunque su revocación sigue comprobándose en cada solicitud. Las autorizaciones nuevas pueden durar 30 días; las antiguas no cambian y podrían necesitar un consentimiento nuevo. La rotación estricta puede exigir reconexión ante duplicados o respuesta perdida; no está solucionada por ampliar TTL. La nueva auditoría aumenta volumen, sin introducir limpieza automática. En un despliegue futuro se debe activar primero el consentimiento nuevo, comprobar su carga web y dejar expirar los códigos de autorización anteriores (TTL de dos minutos, con margen), antes de activar la política de emisión de 30 días. Esto evita canjear un código obtenido bajo el consentimiento antiguo con una duración mayor; no se eliminan códigos ni se amplían familias existentes. Se recibieron la evidencia administrativa y la confirmación de despliegue satisfactorio. Sigue pendiente la validación real de offline_access y renovación automática desde ChatGPT; no se presume aprobada con el autotest aislado.

## Referencias

- [OpenAI: autenticación del complemento](https://developers.openai.com/plugins/build/auth).
- [MCP: autorización y refresh](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization).
- [RFC 9700: protección de refresh tokens](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14).

Las referencias se contrastaron durante el diagnóstico previo. No se presume que anunciar offline_access obligue a ChatGPT a pedirlo; se respeta el consentimiento efectivo.

## Preparación posterior

La preparación de compatibilidad y respaldo se detalla en [informe previo OAuth](informe-preparacion-oauth.md). Durante esa revisión se hizo autónoma la constante de versión de Consent para permitir activarlo antes del core, y se conservó usuario_id:null en el JSONL nuevo. No cambia la clase McpKernel ni sus herramientas. Los hashes vigentes se mantienen en release/oauth-stability-manifest.json; la tabla siguiente se actualiza con los candidatos revisados.

## Hashes funcionales definitivos de la etapa desplegada (confirmación administrativa)

| Archivo | SHA-256 |
|---|---|
| `src/OAuthCore.php` | `c97593437b67e873a4159d965c13394044209b802398134327cbdd3da7d6b245` |
| `src/Consent.php` | `1683a2d3733eb703c54809193385fe8556764122200f2a77ee4a7b3fe75a1b09` |
| `src/HttpKernel.php` | `2925fca3590aad4d540a04e76f7f1013d139225a4d5afdbb446f1d8e81be2ba7` |
| `src/McpKernel.php` | `221a5e467977ef7d971ad43b8b3df3a03961907b602a2a8bc09442948054f211` |
