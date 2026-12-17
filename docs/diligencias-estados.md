# Estado efectivo de diligencias

La bandeja **Diligencias** muestra únicamente Pendiente (rojo), En proceso (amarillo) y Realizadas (verde), encima del listado de la columna derecha. Al entrar sin filtro se selecciona Pendiente. La URL anterior se conserva para no romper enlaces. Cada filtro y su contador usa el mismo estado calculado y el alcance del expediente asignado al JEFE EMI.

`App\Support\DiligenciaEstado` calcula el estado al leer, sin migraciones ni actualizaciones masivas:

- Un oficio activo y no anulado, vinculado directamente a la diligencia y al mismo expediente, indica **En proceso**.
- Una respuesta recibida vinculada a ese oficio y al mismo expediente indica **Realizado**. También se respeta la respuesta registrada en el campo existente `documentos_recibidos`.
- Una citación vinculada pendiente de realización indica **En proceso**. Se admite tanto `citacion_id` como el campo opcional `citacion_ids`.
- Se requiere que todas las citaciones vinculadas estén realizadas para completar la diligencia por esa vía.
- Citaciones suspendidas, canceladas, no realizadas, reprogramadas o eliminadas no completan la diligencia. Si no queda otra actuación válida, vuelve a **Pendiente**.
- Un documento realizado o acta vinculada indica **En proceso**, sin asumir que su mera creación completa el trámite.
- Se conservan los estados manuales Realizado y Cancelado; la invalidación de citaciones sin otra evidencia válida reabre la tarea. Las canceladas no aparecen en los tres filtros de trabajo.
- Un documento de otro expediente no es evidencia válida. No se asocian oficios o citaciones únicamente por compartir expediente.

La lectura se aplica a la bandeja, al repositorio usado por la consulta modal y al listado dentro del expediente. Los datos almacenados conservan el enum existente. Las respuestas o cambios de citación posteriores se reflejan en la próxima consulta, incluso para diligencias antiguas.

El cálculo de estados no genera diligencias ni confirma cargos de remisión. La generación de pendientes de peritaje se integra por separado al registrar vehículos, como se describe abajo.

## Cambio desde el chip de estado

El selector de cada fila guarda el estado mediante POST con token CSRF y comprueba tanto el alcance de la bandeja como el permiso de edición del expediente. La operación es transaccional y refresca lista, contadores y colores conservando el filtro activo. Si la diligencia pasa a otro estado, deja de aparecer en el filtro anterior.

Los documentos siguen determinando el estado efectivo: si el estado solicitado contradice esa evidencia, se rechaza el cambio y se conserva el valor anterior, indicando el motivo. No se muestra una confirmación de guardado si el cambio no pudo persistirse.

## Peritaje pendiente al registrar vehículos

Cada vehículo identificado que se vincula al expediente genera una diligencia **Solicitar peritaje de constatación de daños**, inicialmente Pendiente. Los dos componentes de un combinado generan tareas separadas. Un Fugado con placa desconocida (`SPLACA…`) espera hasta ser identificado: sustituir el vehículo en su participación, cambiarlo a Unidad o registrar su placa en la ficha activa la misma regla. Un Fugado con placa conocida ya cuenta como identificado.

`PeritajePendienteVehiculo` se ejecuta dentro de la transacción de registro/edición. La tabla `peritajes_pendientes_vehiculos` conserva un vínculo único por expediente y vehículo, incluso si cambia la observación, se vuelve a guardar o se retira y agrega la participación. La creación del oficio no completa por sí sola esta obligación. Se mantienen las opciones existentes para vincular actuaciones y registrar su resultado. Si la participación ya tiene número o fecha de peritaje, no se crea un pendiente nuevo.

Instalar antes de publicar el código con `php docs/scripts/migrar_peritajes_pendientes_vehiculos.php --database=NOMBRE_REAL --apply`. La migración solo crea la tabla de vínculos; no genera tareas masivas ni modifica diligencias anteriores. En registros existentes se evalúa la regla cuando se edita el vehículo o su participación.

## Vinculación automática desde Oficios

`PeritajeOficioLink` vincula las tareas automáticas al guardar un oficio desde la pestaña Oficios, incluso si no se abrió desde Diligencias pendientes. Exige asunto de tipo SOLICITAR reconocido como peritaje de constatación de daños, oficio activo y no anulado, y coincidencia de expediente y vehículo real mediante su participación. No usa solo el número UT ni coincidencias de texto de placa. Para vehículos anteriores a la generación automática, guardar una solicitud también crea su pendiente si aún corresponde.

La solicitud deja la tarea **En proceso**. Registrar una respuesta del mismo expediente referida a esa solicitud permite el estado **Realizado**. Registrar el número o fecha de peritaje en el documento del mismo vehículo también completa la obligación, aunque el resultado se haya registrado directamente desde la ficha del vehículo. SOAT, propiedad y revisión técnica no cuentan como peritaje.

Si existen varias solicitudes, se prioriza la que tiene respuesta; de lo contrario se vincula la más reciente. Editar el asunto, vehículo o expediente del oficio, anularlo o eliminarlo reconcilia sus vínculos. Editar o eliminar la respuesta también vuelve a evaluar la solicitud correcta. Eliminar un resultado devuelve la tarea a En proceso si aún hay solicitud, o a Pendiente si no queda evidencia. No se sobrescriben estados manuales explícitos ni tareas canceladas; se conserva la precedencia descrita antes.

La actualización del oficio y su vínculo se guarda en una misma transacción. No se duplican pendientes ni se crea una carga retroactiva al desplegar. La lectura del estado se comparte entre bandeja, detalle, contadores y pestaña del expediente. No requiere otra migración después de instalar `peritajes_pendientes_vehiculos`.

## Personas fallecidas y NN

Al registrar una persona con condición Fallecido/Occiso, o cambiar su participación a esa condición, `FallecidoPendientePersona` crea una obligación de **Solicitar protocolo de necropsia**. Si es una persona no identificada (`es_nn=1` sin identificación registrada), crea además **Solicitar identificación de cadáver**. No se generan estas tareas para personas vivas, aunque sean NN. Cada combinación de expediente, participación y tipo de obligación tiene un vínculo único en `fallecidos_pendientes_personas`.

`DiligenciaOficioAutoLink` reúne las reglas de vehículos y fallecidos. Un oficio guardado desde Oficios vincula la diligencia correcta por expediente, participación de la persona y asunto SOLICITAR. Identificación y necropsia se distinguen expresamente, aunque el detalle de identificación mencione el protocolo. Se mantienen la prioridad de solicitudes con respuesta y la reconciliación por edición, anulación, eliminación o cambio de respuesta.

Una respuesta del mismo expediente vinculada al oficio deja Realizado su propio trámite. Además, el protocolo registrado en `documento_occiso` completa la obligación de necropsia de esa persona y expediente; el acta de levantamiento o la epicrisis no la completan. Identificar un NN mediante el flujo existente también completa su identificación. Los vínculos usan el ID estable de participación, por lo que se conservan al identificar al NN o vincularlo con una persona ya registrada. La necropsia permanece independiente. Se respetan los estados manuales y cancelaciones existentes.

Instalar `php docs/scripts/migrar_fallecidos_pendientes_personas.php --database=NOMBRE_REAL --apply` antes de activar el código. La migración únicamente crea la tabla de vínculos y no modifica personas, documentos ni diligencias anteriores. Las participaciones anteriores se evalúan al editarlas o guardar su solicitud; no se hace carga masiva retroactiva. Si el protocolo ya está registrado, no se genera un nuevo pendiente de necropsia.

Pruebas: `tests/fallecidos_pendientes_flujo.php` cubre repositorios, oficios, respuestas, protocolo, NNs separados y rollback en SQLite; `tests/fallecidos_pendientes_mysql.php` verifica el cálculo y vínculos en tablas temporales MySQL. `tests/personas_nn.php` comprueba en desarrollo la identificación/fusión real con sus diligencias, dentro de una transacción revertida.

## Solicitud municipal de cámaras obligatoria

`MunicipalidadCamarasPendiente` crea una tarea de **Solicitar copia de grabaciones de cámaras de videovigilancia a la Municipalidad del distrito** al registrar un expediente con distrito válido, o al editarlo. `municipalidad_camaras_pendientes` garantiza un único vínculo por expediente. En el circuito de Guardia se crea al aceptar el caso como JEFE EMI, junto con la asignación de responsabilidad; el borrador no intenta registrar documentos operativos con permisos de Guardia.

El oficio debe ser SOLICITAR, corresponder a cámaras de videovigilancia y estar dirigido a la municipalidad del distrito completo del accidente. Se normalizan mayúsculas, acentos y los prefijos Municipalidad / Distrital / Provincial / Metropolitana. No se admiten empresas municipales, coincidencias parciales ni otro municipio. El distrito proviene del ubigeo del expediente; la entidad se comprueba por su nombre completo porque el catálogo actual no tiene ubigeo de entidad.

Se reutiliza el seguimiento de las otras tareas: solicitud válida → En proceso; respuesta del mismo expediente vinculada a esa solicitud → Realizado. Se priorizan solicitudes con respuesta y se reconcilian ediciones, anulaciones y eliminaciones. Corregir el distrito revisa el destinatario y actualiza la descripción automática, conservando el contenido si el usuario lo personalizó. Se respetan los estados manuales, cancelaciones y eliminaciones deliberadas de tareas.

Instalación: `php docs/scripts/migrar_municipalidad_camaras_pendientes.php --database=NOMBRE_REAL --apply`. Solo crea la tabla de vínculos, sin carga retroactiva ni cambios masivos. Los expedientes anteriores se evalúan al editarlos, recibirlos o guardar su solicitud municipal. Pruebas aisladas: `tests/municipalidad_camaras_flujo.php`; integración MySQL de desarrollo con rollback: `tests/municipalidad_camaras_mysql.php`.
