<?php
require_once __DIR__ . '/../app/Support/DatosGeneralesInforme.php';

// Isolate report variables from the other case tabs.
(static function (PDO $pdo, int $case): void {
    try {
        $report = \App\Support\DatosGeneralesInforme\load($pdo, $case);
        $editable = \App\Support\Access::canEdit($case);
    } catch (Throwable $e) {
        error_log('Datos generales del informe / ' . $case . ': ' . $e->getMessage());
        echo '<div class="tab-panel" role="alert">No se pudieron cargar los datos generales del informe. Recarga la página para volver a intentarlo.</div>';
        return;
    }
    require __DIR__ . '/datos_generales_informe_vista.php';
})($pdo, (int) $accidente_id);
