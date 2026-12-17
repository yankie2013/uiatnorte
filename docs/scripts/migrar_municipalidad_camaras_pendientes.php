<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/bootstrap/app.php';$o=getopt('',['database:','apply']);$p=App\Database\Database::connection();
if(($o['database']??'')!==$p->query('SELECT DATABASE()')->fetchColumn()){fwrite(STDERR,"Confirme --database=NOMBRE_REAL.\n");exit(2);}
if(!isset($o['apply'])){echo "PLAN: vínculo de solicitud municipal de cámaras por expediente. Sin carga retroactiva.\n";exit;}
$p->exec('CREATE TABLE IF NOT EXISTS municipalidad_camaras_pendientes(accidente_id INT NOT NULL PRIMARY KEY,diligencia_id INT NOT NULL UNIQUE,distrito_nombre VARCHAR(120) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
echo "Vínculo municipal preparado, sin modificar expedientes anteriores.\n";
