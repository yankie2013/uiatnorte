# Fecha y hora en epicrisis

Epicrisis incorpora `fecha_fallecimiento_epicrisis` como fecha opcional. La hora existente `hora_alta_epicrisis` se conserva y se presenta como «Hora de alta o fallecimiento». No se infieren fechas para registros anteriores.

La fecha se guarda únicamente desde la sección Epicrisis, se valida como una fecha real y se muestra en la ficha del occiso, en el resumen del expediente, en Unidades participantes, en los previews y en Word. Las demás secciones conservan sus valores.

Aplicar `php docs/scripts/migrar_epicrisis_fallecimiento.php --database=NOMBRE_REAL --apply`, después de respaldar la tabla y la definición de la vista. La migración agrega una columna DATE NULL y actualiza la proyección de `documento_occiso_activos`, preservando su filtro, definidor y seguridad. Es idempotente; sin `--apply` muestra el plan.

Validación: `php tests/participant_document_persistence.php` y `php tests/unidades_informe_regression.php`.
