# Preparación previa — estabilidad OAuth UIAT NORTE

Fecha: 10 de diciembre de 2026, America/Lima. **Documento de preparación histórica, anterior a la activación.** El despliegue posterior fue confirmado por el administrador; véase informe-despliegue-oauth.md. Base publicada: `74b1f916f1e53bb7d0a7922066361d7704e1b8d3`. La preparación administrativa fue ejecutada personalmente por el usuario y su salida fue recibida; el respaldo real quedó creado y verificado según esa evidencia. No se activaron candidatos.

## Estado de las comprobaciones

| Requisito | Resultado y límite |
|---|---|
| PHP real del VPS | Nueva consulta SSH de lectura: **8.3.6**, pdo_mysql, pdo_sqlite y curl disponibles |
| Sintaxis de cuatro candidatos | Correcta con el PHP del VPS por stdin; no se escribieron candidatos en el servidor |
| Versión OAuth actualmente desplegada | Los hashes administrativos recibidos de OAuthCore/HttpKernel/RuntimeDefinition coinciden con la base publicada |
| McpKernel/Consent y dependencias activas | Revalidación administrativa satisfactoria: el preparador completó las comprobaciones de hashes esperados |
| Biblioteca OAuth | Seis archivos críticos contrastados satisfactoriamente por el preparador; sin actualización de composer/vendor |
| MariaDB | Confirmada 10.11.14-MariaDB-0ubuntu0.24.04.1; 37 SELECT existentes correctos y cuenta SELECT/USAGE sin permisos adicionales |
| Esquema/GRANT | No hay cambios en createSchema, consultas de Users, alcance de CaseQueries ni factoría. **No se requieren migraciones ni permisos adicionales** |
| SQLite OAuth | Cuatro tablas compatibles confirmadas por imagen estable en memoria, sin escritura ni migración |
| Auditoría | Mismo JSONL privado, append y flock; conserva fecha/solicitud/usuario_id/operacion/estado. En eventos OAuth nuevos usuario_id es null. Campos adicionales controlados; sin tokens ni IDs de usuario o familia |
| Permiso de escritura de auditoría | Test -w como www-data y metadatos privados comprobados; no se modificaron permisos. Muestra de 447 registros JSONL válida |
| Herramientas | La clase McpKernel completa, después de Audit, coincide byte a byte con la base. Los 12 nombres/descriptores no cambian; el preparador verifica también el catálogo HTTPS actual y guarda su hash |
| Generadores | Intactos. Los hashes esperados remotos conservan las versiones históricas reales, que difieren de las copias locales; nunca copiar el árbol completo |
| Respaldo real | Cuatro archivos respaldados, SHA-256 verificados y activos intactos; ruta en la evidencia administrativa al pie |
| OPcache real | Reconfirmado: enable=1, validate_timestamps=1, revalidate_freq=2, file_update_protection=2, restrict_api vacío; sin overrides directos detectados. No se inspeccionó la memoria Apache |

La validación de JSONL inspecciona hasta los últimos 64 KiB completos; no certifica consumidores externos no incluidos en el repositorio ni todos los registros históricos. Los dos formatos fueron probados localmente. Una línea parcial concurrente o estado SQLite con journal/WAL no vacío exige reintentar, no cambiar permisos ni limpiar archivos. La comprobación de escritura por www-data valida acceso, no realiza una escritura de prueba en producción.

## Únicos archivos funcionales para una sustitución futura

Destinos bajo `/opt/uiat-chatgpt-connector/`:

1. `src/McpKernel.php`: solo se amplía Audit; la clase de herramientas no cambia.
2. `src/Consent.php`: condiciones de una hora/30 días y versión de consentimiento independiente.
3. `src/OAuthCore.php`: vencimientos, scope explícito y validación transaccional.
4. `src/HttpKernel.php`: auditoría del canje y tratamiento de fallos.

No sustituir CaseQueries, RuntimeDefinition, FileBudget, SessionBridge, public.php, generadores, factoría, vendor, assets ni configuración. No copiar SQL, pruebas, documentación o ejecutores al release. No alterar MariaDB, SQLite, rutas, claves ni permisos.

### Hashes para comparación administrativa

| Archivo | Activo esperado (base publicada) | Candidato local |
|---|---|---|
| `src/McpKernel.php` | `0f123e6d88e11554caa317454f1901b2be154523b0ae0b649d6c9f7231417932` | `221a5e467977ef7d971ad43b8b3df3a03961907b602a2a8bc09442948054f211` |
| `src/Consent.php` | `ff4cc666210b99f50fb6ccf0a46edcb2a40d341ca6c99678ee1a82ef820d1cf3` | `1683a2d3733eb703c54809193385fe8556764122200f2a77ee4a7b3fe75a1b09` |
| `src/OAuthCore.php` | `f83898569f7c8253a6aee3f3dd496ff15e230bd326fb362a9a466ff43adb3278` | `c97593437b67e873a4159d965c13394044209b802398134327cbdd3da7d6b245` |
| `src/HttpKernel.php` | `ae8a7f23d7662119b749631c5d2a7ed01c965313d9775ef77cf0f2e3afe9f2e7` | `2925fca3590aad4d540a04e76f7f1013d139225a4d5afdbb446f1d8e81be2ba7` |

### Ajustes de compatibilidad durante la preparación

Se detectó que Consent nuevo dependía de una constante que solo tenía OAuthCore nuevo. Eso impedía desplegar primero el consentimiento. Se trasladó su versión a `Consent::POLICY_VERSION`, autónoma; no altera los alcances. La auditoría nueva conserva además `usuario_id:null` para admitir lectores que esperan la clave histórica, sin identificar usuarios.

Se ensayaron cuatro estados intermedios con **163 comprobaciones ficticias por estado**: solo Audit nuevo; Audit y Consent nuevos con core/HTTP antiguos; core nuevo con HTTP antiguo; conjunto nuevo completo. Total: **652 comprobaciones de combinaciones**. También se repitieron estabilidad (163 de base + 38 adicionales), HTTPS (56 y 66 con cámaras), concurrencia (3), ensayo del respaldo, almacenamiento y lint. Los conteos de baterías repetidas no deben sumarse como escenarios nuevos a las 1.885 comprobaciones de la entrega anterior.

## Preparación administrativa autorizada — no es despliegue

El archivo local generado `/tmp/uiat-oauth-prepare-only.php` contiene exactamente los cuatro candidatos en base64 y sus hashes, usados **solo para lint**. No instala ni ejecuta candidatos en el contexto web. Su SHA-256 local es `9eec0a2b24f0aba2a26c7e3da4c628cce6d894af683284147a5d82a98a23c2b3`. El código revisable está en `diagnostics/oauth_prepare.template.php`; `release/build_oauth_prepare.py` construye el helper sin conectarse al VPS.

Desde una Terminal del **Mac**, ejecutar personalmente:

```sh
ssh -p 22 \
  -o StrictHostKeyChecking=yes \
  -o UpdateHostKeys=no \
  root@64.227.23.169 \
  'php' < /tmp/uiat-oauth-prepare-only.php
```

La redirección es local al Mac. No ejecutar esta ruta desde un prompt remoto. Introducir la contraseña solo en SSH y compartir exclusivamente los JSON de salida.

El preparador:

1. Exige root, PHP compatible, rutas exactas y hashes activos esperados. Comprueba propietario root:www-data y modo 0640 de los cuatro fuentes.
2. Verifica hashes nuevos y lint por stdin. Compara los generadores y archivos protegidos, además de seis fuentes de la biblioteca OAuth.
3. Lee settings privados en memoria para abrir exclusivamente la conexión lectora actual. Comprueba SELECT/USAGE sin rol ni permisos de escritura/administración; verifica 32 columnas previas de expedientes más cinco columnas de usuarios con WHERE 1=0. No ejecuta GRANT ni pruebas de escritura.
4. Comprueba las cuatro tablas OAuth desde una imagen temporal en RAM y una muestra JSONL, los modos/propietario privados (directorio 0700 y auditoría 0600 de www-data), y test -w de auditoría como www-data. No borra ni transforma registros.
5. Relee OPcache desde los ini de Apache y revisa overrides directos en los sitios/conf habilitados. No usa opcache_reset CLI ni afirma inspección directa de la caché en memoria de Apache.
6. Consulta únicamente tools/list por HTTPS verificado contra loopback y el hostname real, sin Bearer y sin invocar herramientas. Esto puede producir los registros/admisión HTTP normales del servidor, no canjes ni autorizaciones OAuth.
7. Crea un directorio exclusivo `oauth-preparacion-<UTC>-<aleatorio>` bajo `/var/backups/uiat-chatgpt-connector/`, modo 0700, con los cuatro PHP anteriores, SHA256SUMS, metadata.json, marcador VERIFICADO, hashes de candidatos y hash del catálogo. Conserva root:www-data/0640 en las copias de fuentes; archivos de control privados. Relee los hashes y confirma activos intactos.

Si informa DETENIDO, no desplegar ni cambiar nada para saltarse la comprobación. Un respaldo parcial sin VERIFICADO no se usa. La salida no imprime DSN, contraseñas, claves, tokens, client_id ni expedientes. La cuenta root se utiliza solo para estas comprobaciones y el respaldo autorizado.

## Orden seguro propuesto para activación posterior

**No ejecutado.** Debe autorizarse explícitamente después de verificar la salida administrativa. Para cada sustitución futura: revalidar hashes activos y respaldo, preparar archivo temporal en el mismo directorio/sistema de archivos, comprobar SHA-256 y php -l, fijar root:www-data/0640 y timestamp de activación distinto del activo, y hacer rename atómico de un archivo. Cuatro renames no constituyen una transacción global.

1. **McpKernel.php primero:** agrega Audit.oauth, sin cambiar las herramientas; admite el HTTP antiguo. Esperar seis segundos y cargar initialize/tools/list por HTTPS; comprobar los 12 descriptores frente al hash del respaldo.
2. **Consent.php después:** independiente del core nuevo. Revalidar del mismo modo y comprobar en navegador las condiciones nuevas, sin completar todavía el consentimiento. Formularios anteriores sin versión de política deben presentarse otra vez. Durante este intervalo, el core antiguo aún emite con su límite de siete días; eso no excede el máximo consentido de 30.
3. **Ventana de consentimiento:** coordinar un intervalo sin autorizaciones nuevas. Tras la revalidación de Consent, esperar al menos **130 segundos**, en intervalos observables de como máximo 60 segundos. Releer códigos no revocados/no expirados y comprobar ausencia de actividad de autorización en la ventana. Si siguen existiendo códigos o solicitudes de autorización en curso, posponer; no borrar códigos ni revocar conexiones. Debe evitarse cualquier petición antigua de autorización en vuelo durante el corte; si no puede confirmarse esa condición, detener la activación. La cifra recibida durante preparación no sirve como comprobación fresca de este corte.
4. **OAuthCore.php:** activar la política nueva solo superado el punto anterior. La firma exchange mantiene su argumento original y añade un callback opcional, por lo que el HttpKernel anterior sigue siendo compatible. Las familias existentes conservan sus límites almacenados. Revalidar por timestamps y carga web.
5. **HttpKernel.php al final:** depende del core nuevo y Audit.oauth. Revalidar, comprobar catálogo inalterado, descubrimiento, rechazo anónimo y que no cambian hashes protegidos.

No se necesita reiniciar Apache/PHP ni el VPS con la configuración confirmada. Los seis segundos se justifican por los dos intervalos de dos segundos y margen, pero initialize no demuestra por sí solo que se ejecutó cada método nuevo: se completa con el consentimiento visible y la prueba autenticada. Si OPcache no coincide con lo preparado, detenerse y acordar otro procedimiento antes de activar. No cambiar ini o rutas como solución automática.

Cualquier fallo funcional obliga a revertir los archivos ya sustituidos en el orden siguiente; no continuar con el próximo candidato ni debilitar verificaciones.

## Reversión propuesta

1. Comprobar la ruta exacta y VERIFICADO del respaldo que devuelva la preparación. Recalcular SHA256SUMS y contrastar cada hash con metadata.json y este informe/manifiesto. No usar el respaldo anterior de etapa 1: contiene solo dos archivos y no corresponde a esta operación.
2. Restaurar **HttpKernel.php primero**, luego **OAuthCore.php**, después **Consent.php** y **McpKernel.php al final**. Si se activó solo un subconjunto, restaurar únicamente ese subconjunto respetando este orden. Así ningún HTTP nuevo llama al core o Audit antiguos.
3. Para cada archivo: copia temporal del respaldo en src, lint y hash anterior, root:www-data/0640, rename, espera de seis segundos y comprobación web. Si un activo no coincide con el hash anterior o candidato conocido, detenerse ante un cambio ajeno y revisar; no sobrescribirlo ciegamente.
4. Confirmar los cuatro hashes anteriores, los 12 descriptores y generadores, funcionamiento de las herramientas anteriores y restricciones de lectura. No restaurar toda la carpeta ni ejecutar instaladores históricos.
5. **No restaurar oauth.sqlite**, no borrar tokens, auditoría, sesiones o borradores, no revocar permisos. Restaurar un estado viejo podría resucitar credenciales revocadas. El esquema es compatible con ambas versiones.
6. El rollback es de código, no de consentimientos ni tiempos ya emitidos: un access de una hora sigue válido hasta su vencimiento/revocación; una familia ya consentida a 30 días conserva su límite. El core antiguo vuelve a emitir refresh de hasta siete días, limitado también por el vencimiento almacenado. Ninguna revocación ni auth_version se deshace. Si se desea revocar alguna autorización, es una intervención separada y expresamente autorizada.

## Validación real desde ChatGPT, solo después del despliegue autorizado

No ejecutar ahora. No usar curl con tokens copiados ni registrar cuerpos del endpoint token. No crear usuarios, expedientes ficticios en producción o permisos nuevos para esta prueba. Usar una cuenta existente autorizada y una ventana de prueba coordinada; si hay otras conexiones activas, la evidencia agregada no permite atribuir todos los eventos a esta conexión.

1. Registrar el estado agregado inicial con `diagnostics/oauth_readonly.py`, sin IDs. Comprobar 12 herramientas y hashes protegidos. Si el tipo de conexión lo permite, Refresh y conversación nueva; no recrear cliente, URL ni credenciales. Refresh por sí solo no otorga offline_access.
2. Iniciar una conexión/consentimiento nuevo desde ChatGPT y leer la condición de renovación de hasta 30 días. El cliente debe solicitar offline_access junto con uiat:read. Confirmar en la nueva auditoría del servidor un canje `authorization_code` validado con offline_access=true, expires_in próximo a 3600 y completado, y una familia nueva con refresh vigente en el diagnóstico agregado. Eso comprueba emisión en servidor, no entrega al cliente por sí sola.
3. Si offline_access no fue solicitado/concedido, **no declarar aprobada la prueba ni añadirlo unilateralmente al token**. Revisar la configuración de la conexión y acordar una corrección aparte sin ampliar permisos de expedientes. El código ya anuncia offline_access en metadatos de autorización; no debe añadirse como requisito al recurso MCP.
4. Invocar solo `contar_expedientes` como lectura autorizada y registrar únicamente éxito/esquema, no cifras, identificadores o datos personales en el informe técnico. No generar oficios de producción para comprobar OAuth. Las regresiones y los hashes cubren los generadores sin sobrescribirlos.
5. Volver a invocar después de la expiración del último access emitido (aproximadamente 65 minutos si no hubo renovación adelantada), sin pulsar Conectar, repetir login ni llamar manualmente al endpoint token. ChatGPT puede renovar antes: aceptar también esa evidencia, sin forzar un vencimiento ni alterar el reloj.
6. Exigir eventos nuevos `grant=refresh_token`, resultado completed, respuesta HTTP 200, y una lectura MCP posterior correcta **sin intervención de autenticación**. Una segunda renovación automática da evidencia adicional de que el cliente conservó el refresh rotado. El vencimiento absoluto debe permanecer en la misma familia, no desplazarse en cada renovación; esto se prueba exactamente con fixtures, mientras el diagnóstico real solo publica agregados.
7. Comprobar que no aparecen errores nuevos inesperados; no confundir 202 con éxito ni sumar fases como renovaciones distintas. El evento previo obligatorio y completed se correlacionan dentro del servidor con un ID aleatorio por solicitud que no se publica como identificador de usuario/familia. No exponer tokens ni líneas crudas de logs.
8. Mantener las pruebas de reutilización, revocación, PKCE, auth_version y cambios de rol en fixtures. No provocar reutilización deliberada ni cambiar contraseñas o permisos de cuentas reales para esta validación sin autorización específica. Puede comprobarse el alcance con cuentas existentes autorizadas, sin guardar resultados policiales en registros técnicos.

Criterio de aceptación: consentimiento correcto, emisión de refresh vigente, al menos una renovación automática real y llamada MCP posterior exitosa sin volver a conectar, catálogo intacto y sin fallos inesperados. Si falla, investigar y aplicar reversión si afecta al servicio; no prolongar TTL, añadir tolerancia de replay o desactivar revocaciones.

Fuentes oficiales verificadas para el procedimiento: [OpenAI, autenticación](https://developers.openai.com/plugins/build/auth) y [conexión/Refresh](https://developers.openai.com/plugins/deploy/connect-chatgpt). La documentación distingue conexiones MCP directas de plugins publicados y no garantiza que anunciar un alcance baste para que el cliente lo solicite.

## Conclusión de preparación

**Conclusión al cerrar la preparación:** apta para solicitar autorización final del despliegue controlado de los cuatro archivos. En ese momento aún no se había autorizado ni ejecutado la activación; la autorización y confirmación posteriores constan al pie. Antes de cada sustitución deben revalidarse hashes activos/candidatos/respaldo y los requisitos de corte; la preparación no elimina la necesidad de esas comprobaciones frescas. La prueba real de renovación desde ChatGPT queda para después de una activación autorizada. No se hizo commit, push, sustitución activa, migración ni cambio de permisos.

### Evidencia administrativa de cierre

Fuente: salida JSON compartida por el usuario tras ejecutar el preparador como root. No es una lectura remota independiente realizada por el agente. El nombre del respaldo fecha la preparación en **10 de diciembre de 2026 a las 19:42:10 America/Lima** (`20261211T004210Z`).

- Respaldo: `/var/backups/uiat-chatgpt-connector/oauth-preparacion-20261211T004210Z-222749`.
- Cuatro PHP anteriores, con SHA-256 verificados, activos sin cambios y archivos de control del preparador. No usar el respaldo de la etapa 1 para revertir esta operación.
- Los cuatro hashes de candidatos recibidos coinciden exactamente con las fuentes locales y la tabla de este informe. Todos con lint OK en PHP 8.3.6.
- MariaDB 10.11.14; 37 SELECT existentes comprobados; cuenta de lectura y sin permisos adicionales.
- Cuatro tablas OAuth compatibles; muestra de 447 registros JSONL válida; cero códigos vigentes no revocados en esa observación. Este cero no sustituye la comprobación durante el corte futuro.
- OPcache reconfirmado con timestamps habilitados e intervalos de dos segundos. Se mantiene la estrategia de seis segundos y carga HTTPS por etapa, sin reinicio.
- Doce herramientas publicadas y generadores intactos. Hash del catálogo antes de activar: `84b9bc465a6dc2a15d78e35f8ae1067023df68e5e174f713c101d00cbe2682eb`.
- El preparador terminó sin activación, GRANT, migración, reinicio, canje o revocación OAuth. tools/list puede haber generado su admisión y logs HTTP normales.

No se detectaron incompatibilidades en las comprobaciones realizadas. Persisten los límites ya descritos de renovación del cliente, duplicados/respuestas perdidas y medición indirecta de revalidación de OPcache. Si un hash cambia antes de activar, detenerse y revisar; esta aprobación técnica no autoriza sobrescribir cambios ajenos.


## Autorización posterior de activación

El usuario autorizó expresamente el despliegue de los cuatro candidatos. El [ejecutor de despliegue e informe de ejecución](informe-despliegue-oauth.md) documenta las comprobaciones, reversión automática y comando administrativo. Posteriormente el administrador confirmó la ejecución root y su finalización satisfactoria. El informe de despliegue registra esa confirmación sin inventar una salida detallada que no se adjuntó. La prueba real de offline_access y renovación automática desde ChatGPT permanece pendiente.
