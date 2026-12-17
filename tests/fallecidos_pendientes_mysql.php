<?php
declare(strict_types=1);
require __DIR__.'/peritajes_pendientes_mysql.php';
// This connection already shadows vehicle/office/task tables; shadow all new person data as well.
$schemas=[
 'personas'=>'id INT PRIMARY KEY,nombres VARCHAR(100),apellido_paterno VARCHAR(50),apellido_materno VARCHAR(50),es_nn INT,nn_identificada_en DATETIME',
 'involucrados_personas_activos'=>'id INT PRIMARY KEY,accidente_id INT,persona_id INT,lesion VARCHAR(20)',
 'documento_occiso_activos'=>'id INT PRIMARY KEY,accidente_id INT,persona_id INT,numero_protocolo VARCHAR(100),fecha_protocolo DATE',
 'fallecidos_pendientes_personas'=>'accidente_id INT,involucrado_persona_id INT,tipo VARCHAR(20),diligencia_id INT UNIQUE,PRIMARY KEY(accidente_id,involucrado_persona_id,tipo)',
 'diligencias_actas'=>'diligencia_id INT,tipo VARCHAR(50),acta_id INT',
];
foreach($schemas as $table=>$cols)$p->exec("CREATE TEMPORARY TABLE `$table` ($cols) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$p->exec("INSERT INTO personas VALUES(1,'NN 01','','',1,NULL); INSERT INTO involucrados_personas_activos VALUES(1,1,1,'Fallecido'); ALTER TABLE oficios_activos ADD COLUMN involucrado_persona_id INT;");
$p->exec("INSERT INTO oficio_asunto VALUES(2,'Protocolo de Necropsia','','SOLICITAR'),(3,'Identificación de cadáver','','SOLICITAR')");
$sync=new App\Services\FallecidoPendientePersona($p);
App\Services\PeritajePendienteVehiculo::transaction($p,fn()=>$sync->sync(1));
if((int)$p->query('SELECT COUNT(*) FROM fallecidos_pendientes_personas')->fetchColumn()!==2)throw new RuntimeException('NN requiere dos diligencias.');
$refresh=function()use($p){$p->exec('DELETE FROM diligencias_pendientes_activos');$p->exec('INSERT INTO diligencias_pendientes_activos SELECT * FROM diligencias_pendientes');};$refresh();
$p->exec("INSERT INTO oficios_activos(id,accidente_id,asunto_id,estado,involucrado_persona_id) VALUES(200,1,2,'BORRADOR',1),(201,1,3,'BORRADOR',1)");
$sync->syncOficio(200);$refresh();$sync->syncOficio(201);$refresh();
$expression=(new App\Support\DiligenciaEstado($p))->expression();
// MySQL cannot reference one TEMPORARY table twice in a statement. Give each
// reference its own identical snapshot while keeping the production expression intact.
$copy=0;
$states=function()use($p,$expression,&$copy){
    $sql="SELECT fp.tipo, $expression AS estado FROM diligencias_pendientes_activos dp JOIN fallecidos_pendientes_personas fp ON fp.diligencia_id=dp.id ORDER BY fp.tipo";
    $tables='oficios_activos|documentos_recibidos_activos|fallecidos_pendientes_personas|involucrados_personas_activos|personas|documento_occiso_activos|diligencias_pendientes_activos|diligencias_actas';
    $sql=preg_replace_callback('/\b(FROM|JOIN) ('.$tables.')\b/',function($match)use($p,&$copy){
        $name='qa_fallecido_snapshot_'.(++$copy);$p->exec("CREATE TEMPORARY TABLE $name AS SELECT * FROM ".$match[2]);return $match[1].' '.$name;
    },$sql);
    return $p->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
};
if($states()!==['identificacion'=>'En proceso','necropsia'=>'En proceso'])throw new RuntimeException('Falta vinculación MySQL por persona.');
$p->exec("INSERT INTO documento_occiso_activos VALUES(1,1,1,'QA-NECRO',CURRENT_DATE); UPDATE personas SET es_nn=0,nn_identificada_en=NOW() WHERE id=1");
if($states()!==['identificacion'=>'Realizado','necropsia'=>'Realizado'])throw new RuntimeException('Resultados de persona no completan en MySQL.');
echo "PASS: MySQL, dos obligaciones NN, oficios propios, protocolo e identificación; sin cambios permanentes.\n";
