<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Repositories\InvolucradoVehiculoRepository;
use App\Services\PeritajePendienteVehiculo;
class PeritajeFixturePDO extends PDO {
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        $query=str_replace(['involucrados_vehiculos_activos','documento_vehiculo_activos',' FOR UPDATE'],['involucrados_vehiculos','documento_vehiculo',''],$query);
        if (preg_match('/^(UPDATE|DELETE) /i', $query)) $query=str_replace(' LIMIT 1','',$query);
        return parent::prepare($query,$options);
    }
}
function checkPeritaje(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); }
$p=new PeritajeFixturePDO('sqlite::memory:');
$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$p->sqliteCreateFunction('NOW',fn()=>date('Y-m-d H:i:s'));
$p->sqliteCreateCollation('utf8mb4_general_ci',fn($a,$b)=>strcasecmp($a,$b));
$p->exec("CREATE TABLE accidentes(id INTEGER PRIMARY KEY); INSERT INTO accidentes VALUES(1),(2);
CREATE TABLE vehiculos(id INTEGER PRIMARY KEY,placa TEXT);
INSERT INTO vehiculos VALUES(1,'TEST-1'),(2,'TEST-2'),(3,'SPLACA003'),(4,'TEST-4'),(5,'TEST-5');
CREATE TABLE involucrados_vehiculos(id INTEGER PRIMARY KEY AUTOINCREMENT,accidente_id INT,vehiculo_id INT,orden_participacion TEXT,tipo TEXT,observaciones TEXT);
CREATE TABLE documento_vehiculo(id INTEGER PRIMARY KEY,involucrado_vehiculo_id INT,numero_peritaje TEXT,fecha_peritaje TEXT);
CREATE TABLE tipo_diligencia(id INTEGER PRIMARY KEY,nombre TEXT); INSERT INTO tipo_diligencia VALUES(1,'Peritaje de Constatación de daños');
CREATE TABLE diligencias_pendientes(id INTEGER PRIMARY KEY AUTOINCREMENT,accidente_id INT,tipo_diligencia_id INT,tipo_diligencia TEXT,accion TEXT,contenido TEXT,estado TEXT,oficio_id INT,creado_en TEXT,actualizado_en TEXT);
CREATE VIEW diligencias_pendientes_activos AS SELECT * FROM diligencias_pendientes;
CREATE VIEW involucrados_vehiculos_activos AS SELECT * FROM involucrados_vehiculos;
CREATE VIEW documento_vehiculo_activos AS SELECT * FROM documento_vehiculo;
CREATE TABLE oficios_activos(id INTEGER PRIMARY KEY,accidente_id INT,involucrado_vehiculo_id INT,asunto_id INT,estado TEXT,entidad_id_destino INT);
CREATE TABLE oficio_asunto(id INTEGER PRIMARY KEY,nombre TEXT,detalle TEXT,tipo TEXT);
CREATE TABLE documentos_recibidos_activos(id INTEGER PRIMARY KEY,accidente_id INT,referencia_oficio_id INT);
CREATE TABLE municipalidad_camaras_pendientes(accidente_id INT PRIMARY KEY,diligencia_id INT UNIQUE,distrito_nombre TEXT);
CREATE TABLE oficio_entidad(id INTEGER PRIMARY KEY,nombre TEXT);
CREATE TABLE fallecidos_pendientes_personas(accidente_id INT,involucrado_persona_id INT,tipo TEXT,diligencia_id INT UNIQUE,PRIMARY KEY(accidente_id,involucrado_persona_id,tipo));
CREATE TABLE peritajes_pendientes_vehiculos(accidente_id INT,vehiculo_id INT,involucrado_vehiculo_id INT,diligencia_id INT UNIQUE,PRIMARY KEY(accidente_id,vehiculo_id));");
$r=new InvolucradoVehiculoRepository($p);
$count=fn()=>(int)$p->query('SELECT COUNT(*) FROM diligencias_pendientes')->fetchColumn();
$id=$r->createInvolucradoVehiculo(1,1,'UT-1','Unidad',null);
checkPeritaje($count()===1,'Unidad identificada genera pendiente.');
$r->updateInvolucradoVehiculo($id,1,'Unidad','Cambio');
checkPeritaje($count()===1,'Editar no duplica.');
$r->createInvolucradoVehiculo(2,1,'UT-1','Unidad',null);
checkPeritaje($count()===2,'Mismo vehículo en otro expediente genera otra tarea.');
$fugado=$r->createInvolucradoVehiculo(1,3,'UT-2','Fugado',null);
checkPeritaje($count()===2,'Fugado desconocido no genera peritaje.');
$r->updateInvolucradoVehiculo($fugado,2,'Fugado',null);
checkPeritaje($count()===3,'Fugado con placa identificada genera tarea.');
$ids=$r->createInvolucradosVehiculo([
 ['accidente_id'=>1,'vehiculo_id'=>4,'orden_participacion'=>'UT-3','tipo'=>'Combinado vehicular 1','observaciones'=>null],
 ['accidente_id'=>1,'vehiculo_id'=>5,'orden_participacion'=>'UT-3','tipo'=>'Combinado vehicular 2','observaciones'=>null],
]);
checkPeritaje(count($ids)===2&&$count()===5,'Cada componente genera su tarea.');
$p->exec("INSERT INTO vehiculos VALUES(6,'SPLACA006');");
$late=$r->createInvolucradoVehiculo(1,6,'UT-4','Fugado',null);
$p->exec("UPDATE vehiculos SET placa='TEST-6' WHERE id=6");
PeritajePendienteVehiculo::transaction($p,fn()=>(new PeritajePendienteVehiculo($p))->sync($late));
checkPeritaje($count()===6,'Identificación posterior en ficha genera tarea.');
$p->exec("INSERT INTO vehiculos VALUES(7,'SPLACA007');");
$done=$r->createInvolucradoVehiculo(1,7,'UT-5','Fugado',null);
$p->exec("INSERT INTO documento_vehiculo VALUES(1,$done,'CERT-1','2026-12-17')");
$r->updateInvolucradoVehiculo($done,7,'Unidad',null);
checkPeritaje($count()===6,'No pendiente nuevo si ya existe peritaje registrado.');
$p->exec("INSERT INTO vehiculos VALUES(8,'TEST-8'); CREATE TRIGGER fail_link BEFORE INSERT ON peritajes_pendientes_vehiculos BEGIN SELECT RAISE(ABORT,'simulated failure'); END;");
$failed=false;
try{$r->createInvolucradoVehiculo(1,8,'UT-6','Unidad',null);}catch(PDOException){$failed=true;}
checkPeritaje($failed&&$count()===6&&(int)$p->query('SELECT COUNT(*) FROM involucrados_vehiculos WHERE vehiculo_id=8')->fetchColumn()===0,'Error revierte vínculo y tarea juntos.');
checkPeritaje((int)$p->query("SELECT COUNT(*) FROM diligencias_pendientes WHERE estado='Pendiente' AND accion='Solicitar' AND tipo_diligencia_id=1")->fetchColumn()===6,'Estado y categoría correctos.');
echo "PASS: identificados, fugados, identificación posterior, combinados, expedientes separados, sin duplicados, evidencia previa y rollback.\n";
