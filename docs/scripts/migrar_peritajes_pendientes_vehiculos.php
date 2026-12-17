<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/bootstrap/app.php';
$options = getopt('', ['database:', 'apply']);
$p = App\Database\Database::connection();
if (($options['database'] ?? '') !== $p->query('SELECT DATABASE()')->fetchColumn()) {
    fwrite(STDERR, "Confirme --database=NOMBRE_REAL.\n"); exit(2);
}
if (!isset($options['apply'])) {
    echo "PLAN: tabla de vínculos para generar un pendiente de peritaje por vehículo y expediente. Sin carga retroactiva.\n"; exit;
}
$p->exec('CREATE TABLE IF NOT EXISTS peritajes_pendientes_vehiculos (
    accidente_id INT NOT NULL, vehiculo_id INT NOT NULL,
    involucrado_vehiculo_id INT NOT NULL, diligencia_id INT NOT NULL,
    PRIMARY KEY(accidente_id,vehiculo_id), UNIQUE KEY diligencia(diligencia_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
echo "Vínculos de peritajes preparados. Los registros existentes se conservan.\n";
