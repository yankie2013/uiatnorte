<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/bootstrap/app.php';$o=getopt('',['database:','apply']);$p=App\Database\Database::connection();
if(($o['database']??'')!==$p->query('SELECT DATABASE()')->fetchColumn()){fwrite(STDERR,"Confirme --database=NOMBRE_REAL.\n");exit(2);}
if(!isset($o['apply'])){echo "PLAN: estado activo, motivo e historial administrativo de firmantes. Conserva firmas históricas.\n";exit;}
$columns=$p->query('SHOW COLUMNS FROM oficio_firmantes')->fetchAll(PDO::FETCH_COLUMN);
foreach(['activo'=>'TINYINT(1) NOT NULL DEFAULT 1','motivo_inactivo'=>'VARCHAR(500) NULL','estado_actualizado_en'=>'DATETIME NULL','estado_actualizado_por'=>'INT NULL','eliminado_en'=>'DATETIME NULL','eliminado_por'=>'INT NULL'] as $name=>$definition)if(!in_array($name,$columns,true))$p->exec("ALTER TABLE oficio_firmantes ADD COLUMN $name $definition");
$p->exec('CREATE TABLE IF NOT EXISTS oficio_firmante_eventos(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,firmante_id INT NOT NULL,usuario_id INT NOT NULL,accion VARCHAR(30) NOT NULL,motivo VARCHAR(500) NULL,creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY firmante(firmante_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
echo "Estados de firmantes disponibles. Firmas e imágenes anteriores conservadas.\n";
