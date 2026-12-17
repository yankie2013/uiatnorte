<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OficioFirmanteService as Firmas;
function firmaCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$p=App\Database\Database::connection();
$p->exec('CREATE TEMPORARY TABLE municipalidad_camaras_pendientes(accidente_id INT,diligencia_id INT,distrito_nombre VARCHAR(120))');
$p->exec('CREATE TEMPORARY TABLE fallecidos_pendientes_personas(accidente_id INT,involucrado_persona_id INT,tipo VARCHAR(20),diligencia_id INT)');
$p->exec('CREATE TEMPORARY TABLE peritajes_pendientes_vehiculos(accidente_id INT,vehiculo_id INT,involucrado_vehiculo_id INT,diligencia_id INT)');
$p->exec('CREATE TEMPORARY TABLE oficios_activos AS SELECT * FROM oficios WHERE 0');$r=new App\Repositories\OficioRepository($p);$svc=new App\Services\OficioService($r);$signatures=new Firmas($p);
$seed=$signatures->current('2026-12-17');firmaCheck((bool)$seed,'Jefe vigente configurado');
$original=$p->query('SELECT * FROM oficios ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);firmaCheck((bool)$original,'Oficio de referencia');
$columns=$p->query('SHOW COLUMNS FROM oficios')->fetchAll(PDO::FETCH_ASSOC);$schema=[];foreach($columns as $col)$schema[]='`'.$col['Field'].'` '.$col['Type'].' NULL';
$p->exec('CREATE TEMPORARY TABLE oficios ('.implode(',',$schema).') ENGINE=InnoDB');
$p->exec('CREATE TEMPORARY TABLE oficio_firmas(oficio_id INT PRIMARY KEY,firmante_id INT NOT NULL,datos LONGTEXT NOT NULL) ENGINE=InnoDB');
$p->exec('CREATE TEMPORARY TABLE oficio_firmantes(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(160),grado VARCHAR(100),cip VARCHAR(40),cargo VARCHAR(240),unidad VARCHAR(160),vigente_desde DATE,vigente_hasta DATE NULL,firma_archivo VARCHAR(255),sello_archivo VARCHAR(255),creado_por INT NULL,creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,activo TINYINT NOT NULL DEFAULT 1,motivo_inactivo VARCHAR(500),estado_actualizado_en DATETIME,estado_actualizado_por INT,eliminado_en DATETIME,eliminado_por INT) ENGINE=InnoDB');
$p->exec('CREATE TEMPORARY TABLE oficio_firmante_eventos(id INT AUTO_INCREMENT PRIMARY KEY,firmante_id INT,usuario_id INT,accion VARCHAR(30),motivo VARCHAR(500),creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
App\Support\Auth::startSession();$before=$_SESSION;
try{
 $keys=array_keys($seed);$p->prepare('INSERT INTO oficio_firmantes (`'.implode('`,`',$keys).'`) VALUES ('.implode(',',array_fill(0,count($seed),'?')).')')->execute(array_values($seed));
 $cols=implode(',',array_map(fn($key)=>'`'.$key.'`',array_keys($original)));$p->prepare('INSERT INTO oficios ('.$cols.') VALUES ('.implode(',',array_fill(0,count($original),'?')).')')->execute(array_values($original));
 $snapshot=$signatures->forInput(['fecha_emision'=>'2026-12-17']);firmaCheck($snapshot['nombre']===$seed['nombre'],'Todos los usuarios usan catálogo compartido');
 $payload=$original+['persona_destino_manual'=>null,'involucrado_persona_id'=>null];$payload['firma_oficio']=$snapshot;$r->saveWithTemplate($payload,'',(int)$original['id']);
 firmaCheck($svc->defaultData($original)['firma_oficio']===$snapshot,'El oficio conserva sus datos del jefe');
 $admin=$p->query("SELECT id,nombre,rol,unidad FROM usuarios WHERE rol='admin' AND activo=1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);firmaCheck((bool)$admin,'Administrador de prueba');$_SESSION['user']=$admin;
 $input=$seed;$input['anterior_id']=$seed['id'];$input['vigente_desde']='2027-01-01';$input['vigente_hasta']='2027-12-31';
 $new=$signatures->save($input);firmaCheck($new!==(int)$seed['id'],'Nueva vigencia crea otra versión');
 firmaCheck((int)$signatures->current('2026-12-17')['id']===(int)$seed['id'],'La nueva vigencia no cambia el año anterior');
 firmaCheck((int)$signatures->current('2027-01-01')['id']===$new,'Selecciona por fecha de emisión');
 $p->prepare('UPDATE oficio_firmantes SET nombre=? WHERE id=?')->execute(['OTRO JEFE DE PRUEBA',$new]);
 firmaCheck($r->firmaOficioDatos((int)$original['id'])===$snapshot,'Cambiar jefe no cambia la copia histórica');
 try{$signatures->forInput(['fecha_emision'=>'2028-01-01']);throw new RuntimeException('Aceptó jefe fuera de vigencia');}catch(InvalidArgumentException){}
 $input['nombre']='Otro jefe';try{$signatures->save($input);throw new RuntimeException('Reutilizó imagen de otra persona');}catch(InvalidArgumentException){}
 $second=$seed;$second['anterior_id']=$seed['id'];$secondId=$signatures->save($second);
 firmaCheck(count($signatures->activeForDate('2026-12-17'))===1,'Un oficial con varias versiones aparece una sola vez');
 $p->prepare('UPDATE oficio_firmantes SET nombre=?,cip=? WHERE id=?')->execute(['Oficial QA','OA-QA2',$secondId]);
 firmaCheck(count($signatures->activeForDate('2026-12-17'))===2,'Se pueden escoger varios oficiales/versiones activos para la misma fecha');
 $blocked=false;try{$signatures->changeStatus((int)$seed['id'],false,'');}catch(InvalidArgumentException){$blocked=true;}firmaCheck($blocked,'Inactivar exige motivo');
 $signatures->changeStatus((int)$seed['id'],false,'Cambios generales 2027');
 firmaCheck(!in_array((int)$seed['id'],array_map('intval',array_column($signatures->activeForDate('2026-12-17'),'id')),true),'Inactivo excluido del selector');
 $blocked=false;try{$signatures->forInput(['fecha_emision'=>'2026-12-17','oficio_firmante_id'=>$seed['id']]);}catch(InvalidArgumentException){$blocked=true;}firmaCheck($blocked,'Nuevo oficio rechaza firmante inactivo');
 firmaCheck($signatures->forInput(['fecha_emision'=>'2026-12-17','oficio_firmante_id'=>$seed['id']],$snapshot)===$snapshot,'Oficio anterior conserva la copia de un inactivo');
 $disabled=$seed;$disabled['anterior_id']=$seed['id'];$inactiveVersion=$signatures->save($disabled);firmaCheck((int)$signatures->find($inactiveVersion)['activo']===0,'Nueva versión no reactiva un oficial inactivo');
 firmaCheck((int)$signatures->find($new)['activo']===0,'Inactivación cubre sus otras vigencias');
 $_SESSION['user']['rol']='jefe_emi';$blocked=false;try{$signatures->delete($secondId);}catch(RuntimeException){$blocked=true;}firmaCheck($blocked,'Solo admin elimina');
 $blocked=false;try{$signatures->changeStatus($secondId,false,'No autorizado');}catch(RuntimeException){$blocked=true;}firmaCheck($blocked,'Solo admin cambia estado');$_SESSION['user']=$admin;
 $signatures->changeStatus((int)$seed['id'],true);firmaCheck((int)$signatures->find((int)$seed['id'])['activo']===1,'Se puede reactivar');
 $signatures->delete((int)$seed['id']);firmaCheck(!in_array((int)$seed['id'],array_map('intval',array_column($signatures->all(),'id')),true),'Eliminado retirado del catálogo');
 firmaCheck($r->firmaOficioDatos((int)$original['id'])===$snapshot && is_file(Firmas::path($snapshot['firma_archivo'])),'Eliminar conserva la firma y los datos históricos');
 $events=$p->prepare("SELECT COUNT(*) FROM oficio_firmante_eventos WHERE firmante_id=? AND accion='inactivar' AND motivo='Cambios generales 2027'");$events->execute([$seed['id']]);firmaCheck((int)$events->fetchColumn()===1,'Motivo guardado en historial incluso al reactivar/eliminar');
 try{Firmas::path('../.env');throw new RuntimeException('Aceptó ruta externa');}catch(InvalidArgumentException){}
 try{Firmas::storeImage('<?php echo 1;');throw new RuntimeException('Aceptó archivo que no es imagen');}catch(InvalidArgumentException){}
}finally{$_SESSION=$before;foreach(['oficio_firmante_eventos','oficio_firmantes','oficio_firmas','oficios'] as $table)$p->exec('DROP TEMPORARY TABLE '.$table);}
echo "PASS: catálogo compartido, vigencias, versiones, copia histórica por oficio, recuperación y archivos seguros; sin cambios permanentes.\n";
