<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
$p=App\Database\Database::connection();
// All mutations are connection-local shadow tables: never create a real case/task.
$schemas=[
 'accidentes'=>'id INT PRIMARY KEY',
 'vehiculos'=>'id INT PRIMARY KEY, placa VARCHAR(12)',
 'involucrados_vehiculos_activos'=>'id INT PRIMARY KEY, accidente_id INT, vehiculo_id INT, orden_participacion VARCHAR(10), tipo VARCHAR(50)',
 'documento_vehiculo_activos'=>'id INT PRIMARY KEY, involucrado_vehiculo_id INT, numero_peritaje VARCHAR(100), fecha_peritaje DATE',
 'diligencias_pendientes'=>'id INT AUTO_INCREMENT PRIMARY KEY, accidente_id INT, tipo_diligencia_id INT, tipo_diligencia VARCHAR(120), accion VARCHAR(20), contenido TEXT, estado VARCHAR(20), oficio_id INT, creado_en DATETIME, actualizado_en DATETIME',
 'oficios_activos'=>'id INT PRIMARY KEY, accidente_id INT, involucrado_vehiculo_id INT, asunto_id INT, estado VARCHAR(20)',
 'oficio_asunto'=>'id INT PRIMARY KEY, nombre VARCHAR(160), detalle TEXT, tipo VARCHAR(20)',
 'documentos_recibidos_activos'=>'id INT PRIMARY KEY, accidente_id INT, referencia_oficio_id INT',
 'peritajes_pendientes_vehiculos'=>'accidente_id INT, vehiculo_id INT, involucrado_vehiculo_id INT, diligencia_id INT UNIQUE, PRIMARY KEY(accidente_id,vehiculo_id)',
];
$schemas['diligencias_pendientes_activos']=$schemas['diligencias_pendientes'];
foreach($schemas as $table=>$columns) $p->exec("CREATE TEMPORARY TABLE `$table` ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$p->exec("INSERT INTO accidentes(id) VALUES(1)");
$p->exec("INSERT INTO vehiculos(id,placa) VALUES(1,'QA-TEST')");
$p->exec("INSERT INTO involucrados_vehiculos_activos(id,accidente_id,vehiculo_id,orden_participacion,tipo) VALUES(1,1,1,'UT-1','Unidad')");
$sync=new App\Services\PeritajePendienteVehiculo($p);
App\Services\PeritajePendienteVehiculo::transaction($p,function()use($sync){$sync->sync(1);$sync->sync(1);});
$task=$p->query('SELECT * FROM diligencias_pendientes')->fetchAll();
if(count($task)!==1||$task[0]['estado']!=='Pendiente'||$task[0]['accion']!=='Solicitar'||!$task[0]['tipo_diligencia_id'])throw new RuntimeException('Fallo de generación MySQL.');
$p->exec('INSERT INTO diligencias_pendientes_activos SELECT * FROM diligencias_pendientes');
$p->exec("INSERT INTO oficio_asunto VALUES(1,'Peritaje de constatación de daños','','SOLICITAR'); INSERT INTO oficios_activos VALUES(1,1,1,1,'BORRADOR')");
$link=new App\Services\PeritajeOficioLink($p);$link->syncOficio(1);
if((int)$p->query('SELECT oficio_id FROM diligencias_pendientes')->fetchColumn()!==1)throw new RuntimeException('Falta vínculo de oficio MySQL.');
echo "PASS: MySQL real, categoría existente, tarea pendiente única y transacción; sin cambios permanentes.\n";
