<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {http_response_code(404);exit;}
require dirname(__DIR__,2).'/bootstrap/app.php';
$options=getopt('',['database:','apply']);$p=App\Database\Database::connection();
if (($options['database'] ?? '') !== $p->query('SELECT DATABASE()')->fetchColumn()) {fwrite(STDERR,"Confirme --database=NOMBRE_REAL.\n");exit(2);}
if (!isset($options['apply'])) {echo "PLAN: vínculos de necropsia e identificación por persona y expediente. Sin carga retroactiva.\n";exit;}
$p->exec("CREATE TABLE IF NOT EXISTS fallecidos_pendientes_personas(accidente_id INT NOT NULL,involucrado_persona_id INT NOT NULL,tipo VARCHAR(20) NOT NULL,diligencia_id INT NOT NULL,PRIMARY KEY(accidente_id,involucrado_persona_id,tipo),UNIQUE KEY diligencia(diligencia_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Vínculos para fallecidos preparados. No se modificaron registros anteriores.\n";
