# Despliegue OAuth — finalización satisfactoria confirmada por el administrador

Fecha: 10 de diciembre de 2026, America/Lima. El usuario autorizó expresamente sustituir solo OAuthCore.php, Consent.php, HttpKernel.php y McpKernel.php. **Despliegue completado según confirmación expresa del administrador en la conversación.** El usuario confirmó haber ejecutado el procedimiento y su finalización satisfactoria. No adjuntó en esta confirmación la salida JSON detallada; no se inventan horas, tiempos observados o incidencias de consola. El agente no realizó otra lectura remota ni otro despliegue para preparar este commit.

## Ejecutor acotado

Archivo generado en el Mac: `/tmp/uiat-oauth-deploy-controlled.php` (modo 0600).
SHA-256: `7a9a0e02a0d90732efe3a401839dcbfe9b0975bb37717d423d99e010bf011d55`.

Fuentes revisables: `diagnostics/oauth_deploy.body.php` y `release/build_oauth_deploy.py`; se reutilizan las comprobaciones de lectura de la preparación sin invocar la función de creación de otro respaldo. No incluye contraseñas, claves, tokens reales ni configuración privada: los cuatro candidatos y los tests ficticios se transportan como datos base64.

El ejecutor se construye localmente; construirlo no conecta ni despliega. No hay cambios funcionales adicionales en los cuatro candidatos aprobados. Los hashes definitivos se registran a partir de los candidatos previamente contrastados con PHP del VPS y de la confirmación de finalización satisfactoria del ejecutor, que exige su coincidencia activa antes de terminar. No representan una nueva lectura SSH independiente:

| Archivo desplegado | SHA-256 definitivo |
|---|---|
| src/OAuthCore.php | `c97593437b67e873a4159d965c13394044209b802398134327cbdd3da7d6b245` |
| src/Consent.php | `1683a2d3733eb703c54809193385fe8556764122200f2a77ee4a7b3fe75a1b09` |
| src/HttpKernel.php | `2925fca3590aad4d540a04e76f7f1013d139225a4d5afdbb446f1d8e81be2ba7` |
| src/McpKernel.php | `221a5e467977ef7d971ad43b8b3df3a03961907b602a2a8bc09442948054f211` |

Respaldo obligatorio ya preparado: `/var/backups/uiat-chatgpt-connector/oauth-preparacion-20261211T004210Z-222749`.
Catálogo esperado: `84b9bc465a6dc2a15d78e35f8ae1067023df68e5e174f713c101d00cbe2682eb`.

## Procedimiento ejecutado — referencia histórica, no repetir

Coordinar una ventana sin nuevas conexiones ni solicitudes OAuth pendientes. Durante la ejecución no pulsar Conectar ni autorizar desde ChatGPT u otros navegadores, y no iniciar nuevas autenticaciones. Si no puede asegurarse esa condición operativa, posponer la ejecución; observar una auditoría quieta no constituye inspección directa de solicitudes antiguas en vuelo.

Desde la Terminal del **Mac**:

```sh
ssh -p 22 \
  -o StrictHostKeyChecking=yes \
  -o UpdateHostKeys=no \
  root@64.227.23.169 \
  'php' < /tmp/uiat-oauth-deploy-controlled.php
```

La ruta es del Mac y se envía por stdin; no ejecutar la redirección desde el prompt remoto. El administrador introduce la contraseña solo en SSH. La operación tarda varios minutos y publica avances JSON; incluye la espera de 130 segundos en tramos de 60, 60 y 10 segundos. No ejecutar otra copia ni interrumpir deliberadamente la intervención.

## Controles del ejecutor

1. Comprueba root, PHP, extensiones, hashes y permisos activos, biblioteca OAuth, archivos protegidos y lectura SELECT/USAGE sin rol adicional. Verifica de nuevo los 37 SELECT existentes y el almacenamiento; no aplica cambios de esquema o GRANT.
2. Revalida candidatos y lint, los cuatro originales del respaldo, SHA256SUMS, metadata, hashes de candidatos preparados y catálogo de 12 herramientas. Usa un bloqueo privado dentro del respaldo para evitar ejecuciones simultáneas.
3. Prepara y verifica temporales en src en el mismo sistema de archivos, root:www-data/0640; solo los cuatro destinos aprobados pueden recibir un rename. Los temporales propios se eliminan al terminar.
4. Antes de activar, ejecuta 163 comprobaciones de seguridad, 38 de estabilidad y 13 de alcance (214) con PHP/dependencias del VPS y candidatos. **Solo bases SQLite en memoria, claves efímeras y archivos de auditoría ficticia temporales**, sin configuración ni estado OAuth real. Los temporales ficticios se limpian; no se crean usuarios o expedientes en producción.
5. Activa McpKernel/Audit, Consent, espera y comprueba quietud/códigos, después OAuthCore y finalmente HttpKernel. Tras cada archivo espera seis segundos y comprueba initialize y el mismo hash del catálogo HTTPS. Si detecta autorizaciones, códigos vigentes, auditoría no interpretable, rotación/truncado o incompatibilidad, revierte el subconjunto ya activado. Esta observación se complementa con la coordinación operativa de no tener solicitudes anteriores en vuelo.
6. Repite las 214 comprobaciones aisladas sobre los archivos activos, verifica las duraciones de 3.600 y 2.592.000 segundos, consentimiento explícito offline, coherencia de expiraciones, rotación, reutilización, revocación, auth_version, PKCE, alcances y auditoría.
7. Por HTTPS real prueba un canje incompleto (invalid_request), un refresh inequívocamente ficticio e inválido (invalid_grant) y una llamada MCP sin Bearer (401). No usa un token real, no puede identificar una familia real con ese refresh inválido y no invoca canjes positivos contra el estado OAuth de producción. El rechazo comprueba también la revalidación del nuevo adaptador/core/Audit y la escritura normal de su auditoría.
8. Verifica nuevamente los hashes finales, root:www-data/0640, generadores, configuración privada, dependencias y catálogo. No imprime credenciales, DSN, tokens, IDs reales ni resultados policiales.

Los únicos efectos adicionales esperados son los temporales propios, un archivo de bloqueo privado dentro del respaldo y las escrituras normales de admisión/auditoría HTTP de las comprobaciones. No se cambian permisos existentes fuera de los cuatro archivos sustituidos, que conservan sus metadatos. No se toca el esquema, OAuth SQLite real ni sus autorizaciones, salvo las lecturas y los intentos inválidos que se revierten transaccionalmente; tampoco se eliminan auditorías.

## Fallos y reversión

Ante un fallo después de cualquier rename, el ejecutor restaura los originales en este orden: HttpKernel, OAuthCore, Consent y McpKernel, solo para el subconjunto activado. Verifica hashes, lint y metadatos de cada restauración. Un fallo de salud HTTP durante la reversión no impide intentar restaurar los otros archivos. Si detecta un activo ajeno al hash anterior/candidato, no lo sobrescribe ciegamente y emite ALERTA para revisión administrativa.

SIGINT/SIGTERM/SIGHUP y el cierre ordinario incluyen manejo de reversión; SIGKILL, pérdida total del sistema, disco averiado u otros fallos externos pueden necesitar recuperación manual desde el respaldo. El respaldo no se elimina ni se restaura SQLite: eso podría resucitar credenciales revocadas. Las autorizaciones ya existentes conservan su estado y auth_version.

## Pruebas previas del ejecutor y estado del informe

- Cinco ensayos locales de restauración, con fallo tras cada uno de los cuatro renames y restauración del conjunto completo. Solo copias temporales, propietarios del usuario local, sin llamadas de red.
- Tres guardas probadas: código vigente, actividad OAuth y truncado de auditoría impiden el corte.
- El mismo camino php -r/eval/entrada JSON que usará el ejecutor pasó las 214 comprobaciones aisladas, con fixture de colaboración revocada y restricciones de administrador/jefe/archivo/identidad inválida.
- Lint del ejecutor generado correcto tanto localmente como con PHP del VPS por stdin, **sin ejecutarlo ni instalarlo**.

No hubo cambios en los cuatro candidatos después de su aprobación. Las pruebas anteriores de 12 herramientas y generadores permanecen respaldadas por la verificación de integridad de la clase y archivos protegidos.

## Resultado registrado y alcance de la evidencia

**El administrador confirmó la ejecución y finalización satisfactoria.** Se registra production_deployed=true con esa procedencia explícita. Los resultados siguientes son los controles obligatorios del ejecutor cuyo éxito se confirmó; no se presentan como observaciones adicionales de consola:

| Verificación del procedimiento completado | Resultado registrado |
|---|---|
| Activos anteriores, candidatos y respaldo SHA-256 | Coincidencia exigida antes de activar y hashes finales exigidos al terminar |
| Sintaxis y metadatos | Lint correcto; root:www-data y 0640 conservados |
| Orden y caché | Audit/McpKernel, Consent, ventana de 130 segundos, OAuthCore y HttpKernel; revalidación de seis segundos y HTTPS por archivo |
| Duraciones | 3.600 segundos y 2.592.000 segundos de familia, comprobados con fixtures del runtime del VPS |
| Seguridad aislada | 214 comprobaciones por fase: 163 de seguridad, 38 de estabilidad y 13 de alcance; antes y después de activar |
| Seguridad HTTPS | Rechazo de canje incompleto (400 invalid_request), refresh ficticio inválido (400 invalid_grant) y MCP sin Bearer (401) |
| Catálogo | **12 herramientas MCP**; hash exigido: `84b9bc465a6dc2a15d78e35f8ae1067023df68e5e174f713c101d00cbe2682eb` |
| Generadores y componentes protegidos | Conservados por los controles de integridad del ejecutor; sin sustitución |
| Bases y permisos | Sin migración ni GRANT; sin revocación masiva ni restauración del estado OAuth |
| Incidencias | No se comunicaron incidencias; no se dispone del log detallado para afirmar más |

No se atribuye al despliegue una prueba de recepción del refresh por ChatGPT: los canjes positivos del ejecutor utilizaron exclusivamente datos ficticios aislados. **Permanecen pendientes la concesión real de offline_access y la renovación automática desde ChatGPT**, siguiendo el procedimiento del informe de preparación. La duración ampliada no demuestra que el cliente haya solicitado el alcance, conservado el refresh rotado o renovado automáticamente.

La confirmación de terminación satisfactoria implica el estado final nuevo exigido por el ejecutor. No se ha comunicado una reversión ni se infiere un historial de fallos intermedios sin su salida JSON. El respaldo y la reversión documentados se conservan como contingencia; no se ejecutan de nuevo para este commit.

Durante el despliegue no se hizo commit ni push, no se ejecutaron migraciones ni reinicios y no se otorgaron permisos adicionales. El usuario autorizó posteriormente el commit exclusivo de esta etapa con el mensaje `fix(mcp): mejorar estabilidad y renovación de conexiones OAuth`, sin push ni nuevo despliegue.


## Revisión local previa al commit autorizado

Se revisaron los 24 archivos de esta etapa; todos corresponden a fuentes OAuth, pruebas, diagnóstico, preparación/despliegue controlado y documentación. No se incluyen cambios de UI, generadores, CaseQueries, rutas, configuración, vendor ni SQL de migración. Las cuatro fuentes funcionales conservan exactamente los hashes aprobados y registrados arriba.

La revisión de contenido y patrones de secretos no identificó contraseñas, tokens, claves privadas ni datos policiales reales. La única coincidencia de asignación de credencial es el marcador ficticio INCORRECTO-FICTICIO de una prueba negativa. Los ejecutores generados con payload no se incluyen desde /tmp; se versionan sus fuentes auditables sin credenciales. Las claves y tokens de los tests se generan de forma efímera en fixtures.

En esta revisión se repitieron satisfactoriamente: lint de los cuatro PHP; integridad del manifiesto y 14 archivos protegidos/clase MCP; ocho comprobaciones del diagnóstico; ensayo de respaldo y almacenamiento; cinco ensayos de reversión, tres guardas y 214 comprobaciones aisladas del ejecutor; 56 comprobaciones HTTPS. No se repitió ninguna operación en el VPS. No se afirma con ello validación de offline_access o renovación automática real de ChatGPT: ambas permanecen pendientes.
