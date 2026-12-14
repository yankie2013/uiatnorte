# Revisión explícita del informe

Cada uno de los seis apartados de Datos generales, cada unidad participante y los siete análisis tiene un control circular «Marcar como revisado». La pestaña pasa a verde únicamente cuando se confirma la revisión del contenido guardado actual; sin confirmación permanece roja. Las tres pestañas principales del menú resumen el conjunto: solo están verdes cuando todos sus apartados están revisados. No se infieren revisiones a partir de la existencia de datos.

Se registra quién confirmó y la fecha. Un check se puede retirar. Las revisiones se guardan por expediente en la sección `revision-informe` de la tabla existente `accidente_analisis_informe`; no requieren migración y no aparecen en Word ni en los previews.

Cada revisión incluye una huella SHA-256 del contenido. Si cambian los datos utilizados por un apartado, la revisión deja de ser válida y vuelve a pendiente al actualizar el estado. Los formularios notifican los guardados para refrescar los checks. Las ediciones sin guardar de análisis y datos generales impiden marcar el contenido como revisado. Una confirmación con una huella anterior devuelve 409: debe recargarse el expediente y revisarse el contenido actual. Los cambios de referencias compartidas pueden requerir revisar de nuevo los apartados que las usan.

`informe_revision.php`: GET requiere acceso al expediente en el espacio de trabajo; POST requiere además permiso de edición y CSRF. Las actualizaciones bloquean el expediente dentro de una transacción y conservan las revisiones de otras pestañas. GET no escribe datos. Una falla de carga o guardado no concede un check.

Prueba: `php tests/informe_revision.php`. Utiliza una tabla temporal por conexión para verificar persistencia, reversibilidad, conflictos y revisión de contenido modificado sin alterar datos permanentes. La prueba requiere una base MySQL/MariaDB local con un expediente disponible.
