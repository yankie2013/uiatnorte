<?php
(static function (PDO $pdo,int $case): void {
    try {
        $report=(new \App\Services\UnidadesInformeService($pdo))->load($case);
        $editable=\App\Support\Access::canEdit($case);
        $csrf=\App\Support\Access::csrf();
        require __DIR__.'/unidades_informe_vista.php';
    } catch (Throwable $e) {
        error_log('Unidades del informe / '.$case.': '.$e->getMessage());
        echo '<div class="tab-panel" role="alert">No se pudieron cargar las unidades participantes. Recarga la página para volver a intentarlo.</div>';
    }
})($pdo,(int)$accidente_id);
