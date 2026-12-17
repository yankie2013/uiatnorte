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
