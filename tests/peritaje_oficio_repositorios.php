<?php
declare(strict_types=1);
require __DIR__.'/peritaje_oficio_flujo.php';
use App\Repositories\OficioRepository;
use App\Repositories\DocumentoRecibidoRepository;
// Native SQLite views now reflect writes made by the actual persistence repositories.
$p->exec('ALTER TABLE oficios_activos RENAME TO oficios; CREATE VIEW oficios_activos AS SELECT * FROM oficios');
$officeFields=['numero','anio','fecha_emision','subentidad_destino_id','persona_destino_id','grado_cargo_id','motivo','referencia_texto','oficial_ano_id','gestion','comisaria_id','encargado_id'];
foreach($officeFields as $field) $p->exec("ALTER TABLE oficios ADD COLUMN $field TEXT");
$r=new OficioRepository($p);
$cols=array_column($p->query('PRAGMA table_info(oficios)')->fetchAll(PDO::FETCH_ASSOC),'name');
(new ReflectionProperty($r,'columnCache'))->setValue($r,['oficios'=>$cols]);
$payload=array_fill_keys(array_merge($officeFields,['involucrado_vehiculo_id','accidente_id','asunto_id','estado']),null);
$payload=array_replace($payload,['accidente_id'=>1,'involucrado_vehiculo_id'=>$iv,'asunto_id'=>1,'entidad_id_destino'=>null,'estado'=>'BORRADOR','anio'=>2026,'numero'=>50]);
$officeId=$r->saveWithTemplate($payload);
checkPeritaje($state()==='En proceso'&&$link()===$officeId,'Guardar oficio real vincula dentro de la transacción.');
$payload['asunto_id']=3;$r->saveWithTemplate($payload,'',$officeId);
checkPeritaje($state()==='Pendiente'&&$link()===0,'Editar oficio real desvincula categoría anterior.');
$payload['asunto_id']=1;$r->saveWithTemplate($payload,'',$officeId);
$r->updateEstado($officeId,'ANULADO');
checkPeritaje($state()==='Pendiente','Anulación por repositorio reabre.');
$r->updateEstado($officeId,'BORRADOR');
checkPeritaje($state()==='En proceso','Restauración por repositorio vuelve a vincular.');
$p->exec('ALTER TABLE documentos_recibidos_activos RENAME TO documentos_recibidos; CREATE VIEW documentos_recibidos_activos AS SELECT * FROM documentos_recibidos');
$replyFields=['asunto','entidad_persona','tipo_documento','numero_documento','siglas_documento','categoria','fecha_recepcion','fecha_documento','fecha','contenido','estado'];
foreach($replyFields as $field) $p->exec("ALTER TABLE documentos_recibidos ADD COLUMN $field TEXT");
$p->exec('CREATE TABLE documentos_recibidos_anexos(id INTEGER PRIMARY KEY, documento_recibido_id INT,descripcion TEXT,orden INT)');
$replies=new DocumentoRecibidoRepository($p);
$metadata=[];foreach($replyFields as $field)$metadata['documentos_recibidos.'.$field]=true;
(new ReflectionProperty($replies,'columnExistsCache'))->setValue($replies,$metadata);
$reply=['accidente_id'=>1,'referencia_oficio_id'=>$officeId,'numero_documento'=>'QA-PERITAJE','categoria'=>'Peritaje de constatación de daños'];
$replyId=$replies->create($reply);
checkPeritaje($state()==='Realizado','Guardar respuesta por repositorio completa.');
$reply['referencia_oficio_id']=10;$replies->update($replyId,$reply);
checkPeritaje($state()==='En proceso','Cambiar referencia real no deja realizada la solicitud anterior.');
$reply['referencia_oficio_id']=$officeId;$replies->update($replyId,$reply);
checkPeritaje($state()==='Realizado','Editar respuesta por repositorio completa su solicitud.');
$replies->delete($replyId);
checkPeritaje($state()==='En proceso','Eliminar respuesta por repositorio reabre.');
// Verify a linkage failure cannot leave an office saved without its associated task.
$p->exec("CREATE TRIGGER fail_office_link BEFORE UPDATE ON diligencias_pendientes BEGIN SELECT RAISE(ABORT,'link failure'); END");
$before=(int)$p->query('SELECT COUNT(*) FROM oficios')->fetchColumn();$failed=false;
try{$r->saveWithTemplate($payload);}catch(PDOException){$failed=true;}
checkPeritaje($failed&&(int)$p->query('SELECT COUNT(*) FROM oficios')->fetchColumn()===$before,'Fallo de vínculo revierte creación del oficio.');
echo "PASS: persistencia real de oficio/respuesta, edición, anulación, borrado y rollback atómico.\n";
