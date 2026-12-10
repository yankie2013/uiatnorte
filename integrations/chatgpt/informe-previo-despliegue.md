# Verificación previa MCP UIAT NORTE — 10 de diciembre de 2026

> Las secciones iniciales conservan el diagnóstico anterior a la autorización. Sus bloqueos fueron resueltos posteriormente: véase el registro final al pie. No representan tareas aún pendientes.

## Alcance y evidencias

Diagnóstico exclusivamente de lectura. Se analizaron la salida administrativa compartida por el usuario en `Texto pegado.txt`, la consulta de `information_schema` pegada en la conversación, los hashes locales aprobados y las fuentes históricas Git. No se desplegó, no se creó un commit ni se hizo push. No se modificaron archivos, permisos, esquema, servicios, configuración o autorizaciones OAuth del VPS.

La cuenta SSH `codex-uiat` permitió consultar versiones y realizar lint de los dos PHP por entrada estándar, sin copiarlos al servidor. No permitía leer el release ni la configuración privada. El usuario ejecutó personalmente el diagnóstico administrativo con root y compartió únicamente metadatos. No se recibieron ni se solicitaron contraseñas, tokens o claves.

## Resultados

| Comprobación | Resultado |
|---|---|
| PHP CLI del VPS | 8.3.6; `pdo_mysql` y `mbstring` disponibles |
| Sintaxis de los dos archivos nuevos con el PHP del VPS | Correcta; se transmitieron al linter por stdin, sin instalación |
| Motor de base de datos | 10.11.14-MariaDB-0ubuntu0.24.04.1, confirmado por conexión con la cuenta MCP y consulta administrativa |
| Cuenta efectiva del conector | `uiat_chatgpt_reader@localhost` |
| Base y zona de la conexión | `uiatnorte`, zona `SYSTEM` |
| Campo de registro | `accidentes.creado_en` y `accidentes_activos.creado_en`: timestamp nullable |
| Fecha del accidente | datetime nullable; el código contempla valores nulos |
| Estados | Pendiente, Resuelto, Con diligencias y Desestimado; coinciden con el contrato |
| Vista de consulta | `accidentes_activos`, SQL SECURITY DEFINER, CHECK_OPTION NONE |
| Campos de consulta comprobados con el lector real | 31 de 32 con SELECT correcto |
| Campo pendiente | `accidentes_activos.creado_en`, SQLSTATE 42000, error 1143 |
| Otros permisos adicionales identificados | Ninguno dentro de los 32 campos probados |
| Privilegios de escritura/administración en SHOW GRANTS | No detectados por el resumen del diagnóstico; no se imprimieron las cláusulas de autenticación |
| EXPLAIN con el lector real | Error 1345 en las 12 combinaciones; limitación diagnóstica de privilegios sobre vistas, no prueba de incompatibilidad SQL |
| Backups | Directorio existente `/var/backups/uiat-chatgpt-connector`, modo 0700, accesible a root |
| Almacenamiento | Release y backups en dispositivo 64769, unos 9.56 GB libres en el momento de la consulta |

El error 1143 es un bloqueo real para listar y obtener el último expediente, porque ambas operaciones seleccionan `creado_en`. También afecta a los conteos cuando se filtra por esa columna. No significa que el campo falte: su existencia quedó confirmada administrativamente.

El error 1345 significa que EXPLAIN/SHOW no puede consultar el plan por falta de privilegios sobre las tablas subyacentes. No se recomienda conceder acceso a tablas base ni SHOW VIEW solo para hacer pasar ese diagnóstico. Las operaciones de negocio usan SELECT, no EXPLAIN. Fuente: [MariaDB, error 1345](https://mariadb.com/docs/server/reference/error-codes/mariadb-error-codes-1300-to-1399/e1345).

Las construcciones utilizadas no presentan una incompatibilidad identificada con MariaDB 10.11: SELECT parametrizado, EXISTS, COUNT, GROUP BY, LIMIT/OFFSET, conversión utf8mb4 y ordenamientos. La validación ejecutable completa con la cuenta de producción sigue condicionada al permiso de `creado_en`; los EXPLAIN rechazados no deben contarse como pruebas satisfactorias de ejecución ni como fallos de sintaxis.

## Correspondencia de archivos

Todos los hashes recibidos del VPS coinciden con la referencia v6: entrada pública, lock de dependencias, factoría, OAuthCore, HttpKernel, RuntimeDefinition, Consent, SessionBridge, OfficeQueries, IntegralQueries, catálogo y los dos generadores. Las dos clases que se ampliarán coinciden actualmente en el VPS con sus versiones anteriores a la etapa 1.

| Archivo | SHA-256 actual VPS | SHA-256 local aprobado |
|---|---|---|
| `src/CaseQueries.php` | `365defeaef8433dc09defc64b2c6fd3ba8919d6f0df24ea1c4bc981d4f7eedc6` | `7b544ea11d993b4b437a0c4ee9ba061736f7b00312f08a5320ec9e2040c99b90` |
| `src/McpKernel.php` | `dd9c9ce673c2b9277cd319f48454432577c0af80757901d7c65301f003ef6d72` | `0f123e6d88e11554caa317454f1901b2be154523b0ae0b649d6c9f7231417932` |

Generadores que se deben conservar exactamente como están en el VPS:

- `src/CameraDrafts.php`: `f5982252c07fe282fa781c57020a0a58052676c8711f14b6e641b794e685adee`.
- `src/OfficeDrafts.php`: `c1fabd252cb81928a6ecfa3f36d4ac23102cdaa2a0bc59455e13dbab24ab70c1`.

Estos hashes corresponden a los blobs del commit histórico `aa817abf`. Se recuperaron esos dos blobs exclusivamente en un directorio temporal local y se probaron junto con las clases nuevas y fixtures, sin usar la base de producción:

- Cámaras: 75 comprobaciones correctas.
- Oficios: 82 correctas.
- Fidelidad de necropsia: 23 correctas.
- Listados/conteos/último: 201 correctas.

Total adicional: 381 comprobaciones correctas. No se sobrescribieron las copias de trabajo ni los archivos remotos de los generadores.

## Restricciones de acceso

La ampliación no cambia `CaseQueries::scope()`: administrador ve activos; JEFE EMI solo sus expedientes; adjunto con colaboración vigente; Secretaría/Administración con transferencia de archivo aceptada. Identidades o roles no admitidos no obtienen registros. El mismo constructor de filtros y alcance se utiliza para listado, conteo y último expediente.

La conservación del alcance está verificada por comparación de código y pruebas ficticias, incluidos permisos revocados y resultados vacíos. El diagnóstico recibido comprueba permisos de columnas con el usuario SQL real, pero no constituye una prueba OAuth de cada usuario real ni una ejecución completa de las tres herramientas en producción. No se crearon tokens ni se alteraron autorizaciones para intentar esa prueba.

## Cambios estrictamente necesarios — pendientes de autorización

1. Conceder SELECT exclusivamente sobre `creado_en` de la vista utilizada por el MCP. No hace falta alterar el esquema ni dar acceso a la tabla base:

   ```sql
   -- Referencia para una tarea posterior autorizada. NO ejecutado.
   GRANT SELECT (creado_en)
   ON uiatnorte.accidentes_activos
   TO 'uiat_chatgpt_reader'@'localhost';
   ```

2. Comprobar de nuevo el permiso con la conexión lectora y mediante SELECT sin devolver registros, sin exigir EXPLAIN a esa cuenta.
3. Desplegar únicamente estos destinos, después de respaldo verificado y autorización:
   - `/opt/uiat-chatgpt-connector/src/CaseQueries.php`
   - `/opt/uiat-chatgpt-connector/src/McpKernel.php`

No copiar el directorio completo del proyecto ni todo `integrations/chatgpt`: se sobrescribirían generadores locales que no coinciden con producción. No ejecutar los instaladores históricos ni aplicar permisos más amplios, migraciones o cambios SSH.

## Sistema web, OAuth y activación

Las dos clases pertenecen al conector independiente `/opt/uiat-chatgpt-connector`; no se desplegarán archivos de `/var/www/uiatnorte`. Los componentes OAuth y la factoría coinciden con las fuentes de referencia y no forman parte del cambio. No se sustituirán claves, configuración, SQLite de OAuth, sesiones ni auditoría. No hay motivo técnico identificado para invalidar tokens o repetir consentimientos por esta ampliación de herramientas bajo el alcance existente.

No puede garantizarse impacto cero de una activación aún no ejecutada. Debe controlarse OPcache en el contexto de Apache: el lint de CLI no comprueba la caché web y un `opcache_reset()` en CLI no garantiza invalidar la de Apache. Antes de autorizar la activación se debe confirmar el mecanismo de actualización de caché aplicable, sin modificarlo durante este diagnóstico. No se propone reiniciar globalmente Apache ni modificar rutas.

## Procedimiento de despliegue y reversión

Procedimiento acotado; no ejecutado. La estrategia de activación de OPcache queda por confirmar antes de llamarlo definitivo.

1. Revalidar los hashes remotos para detectar cambios posteriores a este diagnóstico. Si no coinciden con los valores anteriores, detenerse y revisar diferencias.
2. Respaldar los dos archivos realmente desplegados, conservando propietario root, grupo www-data y modo 0640; guardar SHA-256 y metadatos de los archivos protegidos. Usar el directorio privado de backups. El respaldo debe comprobarse por lectura y hash antes de sustituir nada. Actualmente solo se verificó que el directorio existe y tiene espacio; no se ha creado ni probado un respaldo nuevo.
3. Aplicar únicamente el GRANT de columna si existe autorización específica y continúa ausente; verificarlo mediante la cuenta real. No hace falta FLUSH PRIVILEGES por un GRANT normal.
4. Preparar los dos archivos aprobados fuera del destino activo; verificar sus hashes y lint con el PHP del VPS. No copiar generadores, vendor, claves ni configuración.
5. Activar primero `CaseQueries.php`, que conserva los métodos anteriores; garantizar que el contexto web utiliza esa nueva clase antes de activar `McpKernel.php`. Sustituir cada archivo mediante rename en el mismo sistema de archivos. No basta asumir que dos renames son una transacción atómica: se debe resolver el posible intervalo de clases mezcladas y la caché de Apache antes de proceder.
6. Verificar catálogo de herramientas y consultas con una identidad autorizada, y conservar las verificaciones de rechazo y minimización. Las solicitudes reales pueden escribir auditoría y estado OAuth conforme al funcionamiento normal; no se realizarán bajo la autorización limitada al diagnóstico sin cambios.
7. Comparar de nuevo los hashes protegidos —generadores y componentes OAuth—, comprobar el sistema web y actualizar los metadatos de la conexión en ChatGPT cuando se autorice.

Reversión:

1. Restaurar primero el `McpKernel.php` anterior, que no anuncia las herramientas nuevas; después restaurar `CaseQueries.php` desde el respaldo verificado. Controlar OPcache para evitar mezclar el kernel nuevo con la clase de consultas antigua.
2. Confirmar los hashes originales, modos y propietarios y verificar las herramientas previas.
3. Retirar únicamente el SELECT de `creado_en` si se concedió en esta intervención y no existía previamente. No revocar permisos anteriores ni restaurar una lista genérica de privilegios.
4. Refrescar los metadatos en ChatGPT. No borrar OAuth, tokens, sesiones, auditoría ni datos. No requiere restaurar la base porque no habrá migraciones.

La ubicación y espacio del respaldo son adecuados para estos archivos pequeños. La recuperación inmediata no se puede declarar ensayada: no se ha escrito, sustituido o restaurado ningún archivo del VPS, tal como exigió el usuario.

## Conclusión

**NO APTO TODAVÍA para desplegar las tres herramientas completas.** El bloqueo demostrado es el SELECT ausente sobre `accidentes_activos.creado_en`. Los otros 31 campos comprobados están autorizados. PHP y la estructura MariaDB son compatibles con lo inspeccionado; las diferencias de generadores quedaron identificadas y pueden preservarse con una lista de despliegue de exactamente dos archivos.

Antes de proceder: autorización expresa para el permiso mínimo y despliegue, repetición de SELECT de lectura tras el permiso, confirmación de OPcache/activación coherente y respaldo con hashes verificados. Ninguna de esas acciones de cambio está autorizada o ejecutada por este informe. Commit/push no son necesarios para completar el diagnóstico; tampoco equivalen a autorización para desplegar.


## Registro final de preparación y despliegue

Actualización: 10 de diciembre de 2026, America/Lima. Evidencia: salida administrativa del script ejecutado personalmente por el usuario y compartida en la conversación; no se dispone de una nueva lectura SSH independiente en esta revisión documental. Los hashes locales se compararon de nuevo con esa evidencia antes del commit. No se incorporan contraseñas, tokens, configuraciones privadas ni registros de expedientes.

### Permisos y compatibilidad confirmados

El administrador aplicó únicamente el GRANT de columna descrito arriba sobre la vista `accidentes_activos`. La preparación y el despliegue verificaron **32/32 permisos SELECT**, cuenta sin privilegios de escritura/administración y sin rol activo. No se concedieron privilegios generales ni permisos adicionales sobre tablas base. No existe una migración de esquema pendiente. `tests/expedientes_fixture.sql` contiene ALTER/INSERT/UPDATE/DROP exclusivamente para bases ficticias desechables y **no debe ejecutarse en producción**.

PHP 8.3.6 y MariaDB 10.11.14: lint correcto y servicios PDO ejecutados con dos roles reales disponibles, incluidas regresiones anteriores. Listado, conteo y último conservaron el alcance; no se imprimieron identificadores, nombres ni resultados policiales. No se certifican roles ausentes en esa prueba ni rendimiento a gran escala.

### Archivos activos y respaldo

Solo se sustituyeron estos destinos bajo `/opt/uiat-chatgpt-connector/`, modo `0640`, propietario `root:www-data`:

| Archivo | SHA-256 activo, coincidente con la fuente local |
|---|---|
| `src/CaseQueries.php` | `7b544ea11d993b4b437a0c4ee9ba061736f7b00312f08a5320ec9e2040c99b90` |
| `src/McpKernel.php` | `0f123e6d88e11554caa317454f1901b2be154523b0ae0b649d6c9f7231417932` |

Respaldo privado verificado: `/var/backups/uiat-chatgpt-connector/etapa1-preparacion-20261210T232155Z-6ad890`. Contiene ambos PHP anteriores, `SHA256SUMS`, `metadata.json` y marcador `VERIFICADO`. Los hashes anteriores son los de la tabla histórica de este informe. Se verificaron la integridad del respaldo y que los archivos activos seguían intactos antes de activar. Los dos generadores conservaron los hashes de producción indicados arriba; OAuth, rutas, factoría, configuración y esquema quedaron intactos.

### Activación y comprobaciones realizadas

1. Revalidación de hashes activos, payload nuevo, respaldo y archivos protegidos; comprobación de permisos y sintaxis antes de activar.
2. Preparación temporal en el mismo sistema de archivos; rename de `CaseQueries.php` primero y `McpKernel.php` después.
3. Configuración comprobada: `opcache.enable=1`, `opcache.validate_timestamps=1`, `opcache.revalidate_freq=2`, `opcache.file_update_protection=2`. Después de cada activación se esperaron seis segundos y se realizó initialize HTTPS satisfactorio. La revalidación se apoya en timestamps y carga del endpoint; no es una inspección directa de la memoria OPcache de Apache. No se reinició ningún servicio.
4. Catálogo HTTP: **12 herramientas publicadas**, las **9 anteriores con descriptores intactos**, más `listar_expedientes`, `contar_expedientes` y `consultar_ultimo_expediente`. Rechazo sin OAuth correcto. Autorizaciones existentes sin alterar.
5. Regresiones PDO anteriores satisfactorias con los dos roles reales comprobados. No hubo fallo posterior a la autenticación SSH ni fue necesaria la reversión. Los intentos de contraseña rechazados precedieron a la ejecución del script.

No se ejecutaron reinicios, actualizaciones, nuevas concesiones, migraciones, commit o push durante el despliegue. Este registro documental y el commit posterior son una autorización separada. La comprobación autenticada de extremo a extremo desde ChatGPT y Refresh siguen pendientes de confirmación.

### Procedimiento definitivo de despliegue y reversión

El despliegue anterior ya está ejecutado; no repetirlo desde este commit. Para una futura intervención se requiere autorización específica y revalidar los hashes y OPcache, sin asumir que el servidor sigue en el mismo estado. Lista permitida: únicamente los dos PHP de la tabla. Nunca copiar el árbol completo, los generadores ni ejecutar los instaladores históricos.

Reversión de esta etapa, solo ante fallo y con el procedimiento administrativo autorizado:

1. Verificar `SHA256SUMS` y los dos hashes anteriores en el respaldo identificado. Comprobar que los activos son los hashes nuevos de la tabla; ante un cambio de terceros, detenerse y revisar para no sobrescribirlo.
2. Crear una copia temporal de `McpKernel.php` del respaldo dentro del directorio `src` activo, conservando `root:www-data` y `0640`. Verificar su hash y ejecutar `php -l` antes de hacer rename sobre `src/McpKernel.php`.
3. Esperar seis segundos con la configuración OPcache confirmada y comprobar initialize HTTPS y el catálogo anterior. Así se retiran las herramientas nuevas antes de restaurar la clase de consultas.
4. Restaurar `CaseQueries.php` del mismo modo: copia temporal, hash anterior, lint, rename, espera de seis segundos e initialize HTTPS. Confirmar los dos hashes anteriores, modos y propietarios y las nueve herramientas anteriores, sus regresiones y rechazo sin OAuth. El ensayo de restauración se realizó en directorios temporales locales; no se ejecutó una reversión innecesaria en producción.
5. Limpiar solo los temporales de esa intervención; conservar el respaldo. Refrescar metadatos de ChatGPT si procede. No restaurar la base, borrar auditoría ni alterar OAuth. Mantener el SELECT mínimo ya autorizado; revocarlo sería otra intervención de permisos y necesita autorización específica.

El ejecutor usado incluía reversión automática en el orden kernel/consultas y verificaciones de integridad. No se añade al repositorio un ejecutor con acceso administrativo ni se activa automatización de despliegue.

**Conclusión final: despliegue completado**, con integridad y verificaciones de servicios/catálogo satisfactorias según la evidencia administrativa. La limitación pendiente es la prueba autenticada desde ChatGPT y el ensayo del instalador histórico en contenedor root desechable; ninguno implica un SQL pendiente en producción.
