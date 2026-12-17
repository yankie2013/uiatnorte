<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['database:','apply']);require dirname(__DIR__,2).'/bootstrap/app.php';$p=App\Database\Database::connection();
if(($options['database']??'')!==$p->query('SELECT DATABASE()')->fetchColumn()){fwrite(STDERR,"Confirme --database=NOMBRE_REAL.\n");exit(2);}
if(!isset($options['apply'])){echo "PLAN: catálogo compartido de jefes/firmas por vigencia y firma conservada por oficio. No modifica oficios.\n";exit;}
$p->exec('CREATE TABLE IF NOT EXISTS oficio_firmantes(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(160) NOT NULL,grado VARCHAR(100) NOT NULL,cip VARCHAR(40) NOT NULL,cargo VARCHAR(240) NOT NULL,unidad VARCHAR(160) NOT NULL,vigente_desde DATE NOT NULL,vigente_hasta DATE NULL,firma_archivo VARCHAR(255) NOT NULL,sello_archivo VARCHAR(255) NOT NULL,creado_por INT NULL,creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY vigencia(vigente_desde,vigente_hasta)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$p->exec('CREATE TABLE IF NOT EXISTS oficio_firmas(oficio_id INT NOT NULL PRIMARY KEY,firmante_id INT NOT NULL,datos LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
if(!(int)$p->query('SELECT COUNT(*) FROM oficio_firmantes')->fetchColumn()){
 $s=$p->prepare('INSERT INTO oficio_firmantes(nombre,grado,cip,cargo,unidad,vigente_desde,vigente_hasta,firma_archivo,sello_archivo) VALUES (?,?,?,?,?,?,?,?,?)');
 $s->execute(['José Antonio SUASNABAR VIDARTE','COMANDANTE PNP','OA-337651','JEFE DE LA UNIDAD DE INVESTIGACIÓN DE ACCIDENTES DE TRÁNSITO LIMA NORTE','UIAT - NORTE','2026-01-01','2026-12-31','plantillas/firmas/jefe_2026.png','plantillas/firmas/sello_unidad.png']);
}
$service=new App\Services\OficioFirmanteService($p);
$insert=$p->prepare('INSERT IGNORE INTO oficio_firmas(oficio_id,firmante_id,datos) VALUES (?,?,?)');$added=0;
foreach($p->query('SELECT id,fecha_emision FROM oficios WHERE id NOT IN (SELECT oficio_id FROM oficio_firmas)')->fetchAll(PDO::FETCH_ASSOC) as $office){
 $chief=$service->current((string)$office['fecha_emision']);if(!$chief)continue;
 $insert->execute([(int)$office['id'],(int)$chief['id'],json_encode($service::snapshot($chief),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);$added+=$insert->rowCount();
}
echo 'Copias iniciales de firmante conservadas: ',$added,".\n";
echo "Firmante compartido y conservación por oficio disponibles. Se conserva la firma ya incluida en la plantilla de peritaje 2026.\n";
