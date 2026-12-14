<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
use App\Support\Access;
use App\Services\ExpedienteAccessService;
$p=App\Database\Database::connection();
if(!preg_match('/_(dev|test)$/',(string)$p->query('SELECT DATABASE()')->fetchColumn()))throw new RuntimeException('Ejecutar solo en desarrollo o pruebas.');
App\Support\Auth::startSession();$sessionBefore=$_SESSION;
$case=$p->query("SELECT a.* FROM accidentes_activos a JOIN usuarios u ON u.id=a.responsable_id WHERE u.activo=1 AND u.rol='jefe_emi' LIMIT 1")->fetch();
if(!$case)throw new RuntimeException('Se requiere un expediente de desarrollo con JEFE EMI responsable.');
$owner=(int)$case['responsable_id'];$id=(int)$case['id'];
function checkDeletion(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
try{
 $_SESSION['user']=['id'=>$owner,'rol'=>'jefe_emi'];
 checkDeletion(Access::canDeleteExpediente($id),'El responsable puede eliminar.');
 checkDeletion(!Access::canDeleteExpediente(0),'ID inexistente bloqueado.');
 foreach(['adjunto','guardia','secretaria','administracion'] as $role){$_SESSION['user']['rol']=$role;checkDeletion(!Access::canDeleteExpediente($id),'Perfil bloqueado: '.$role);}
 $_SESSION['user']=['id'=>0,'rol'=>'jefe_emi'];checkDeletion(!Access::canDeleteExpediente($id),'Otro usuario bloqueado.');
 $admin=(int)$p->query("SELECT id FROM usuarios WHERE activo=1 AND rol='admin' LIMIT 1")->fetchColumn();
 $_SESSION['user']=['id'=>$admin,'rol'=>'admin'];checkDeletion(Access::canDeleteExpediente($id),'Administrador autorizado.');
 // SQL tests always roll back; no expediente is actually deleted.
 $p->exec('SET @actor_id='.$owner);$p->beginTransaction();
 try{
  $blocked=false;try{$p->prepare('UPDATE accidentes SET eliminado_en=NOW(),eliminado_por=? WHERE id=?')->execute([$owner,$id]);}catch(PDOException $e){if($e->getCode()!=='45000')throw $e;$blocked=true;}checkDeletion($blocked,'SQL requiere motivo.');
  $p->prepare("UPDATE accidentes SET eliminado_en=NOW(),eliminado_por=?,motivo_eliminacion='Prueba reversible' WHERE id=?")->execute([$owner,$id]);
  checkDeletion(!(bool)$p->query('SELECT id FROM accidentes_activos WHERE id='.$id)->fetchColumn(),'Eliminación recuperable excluye de activos.');
  checkDeletion((bool)$p->query('SELECT id FROM accidentes WHERE id='.$id)->fetchColumn(),'Los datos se conservan.');
  $blocked=false;try{$p->prepare('UPDATE accidentes SET eliminado_en=NULL,eliminado_por=NULL,motivo_eliminacion=NULL WHERE id=?')->execute([$id]);}catch(PDOException $e){if($e->getCode()!=='45000')throw $e;$blocked=true;}checkDeletion($blocked,'El responsable no puede restaurar.');
  $p->exec('SET @actor_id='.$admin);$p->prepare('UPDATE accidentes SET eliminado_en=NULL,eliminado_por=NULL,motivo_eliminacion=NULL WHERE id=?')->execute([$id]);
  $blocked=false;try{$p->exec('DELETE FROM accidentes WHERE id='.$id);}catch(PDOException $e){if($e->getCode()!=='45000')throw $e;$blocked=true;}checkDeletion($blocked,'Ni el administrador puede destruir físicamente el expediente.');
 }finally{$p->rollBack();}
 foreach([0] as $actor){$p->exec('SET @actor_id='.$actor);$p->beginTransaction();try{$blocked=false;try{$p->prepare("UPDATE accidentes SET eliminado_en=NOW(),eliminado_por=?,motivo_eliminacion='Sin permiso' WHERE id=?")->execute([$actor,$id]);}catch(PDOException $e){if($e->getCode()!=='45000')throw $e;$blocked=true;}checkDeletion($blocked,'Otro actor no puede eliminar por SQL.');}finally{$p->rollBack();}}
 // Exercise the actual service against disposable in-memory data.
 $fixture=new class('sqlite::memory:') extends PDO{
  public function prepare(string $query,array $options=[]):PDOStatement|false{return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);}
  public function exec(string $statement):int|false{return str_starts_with($statement,'SET @')?0:parent::exec($statement);}
 };
 $fixture->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$fixture->sqliteCreateFunction('NOW',fn()=>date('Y-m-d H:i:s'));
 $fixture->exec('CREATE TABLE accidentes(id INTEGER PRIMARY KEY,responsable_id INTEGER,eliminado_en TEXT,eliminado_por INTEGER,motivo_eliminacion TEXT)');
 $fixture->exec('CREATE TABLE auditoria(usuario_id INTEGER,tabla TEXT,registro_id INTEGER,accidente_id INTEGER,accion TEXT,motivo TEXT)');
 $fixture->prepare('INSERT INTO accidentes(id,responsable_id) VALUES(?,?)')->execute([$id,$owner]);
 $service=new ExpedienteAccessService($fixture);$_SESSION['user']=['id'=>$owner,'rol'=>'jefe_emi'];
 $blocked=false;try{$service->change($id,'eliminar',0,'');}catch(RuntimeException){$blocked=true;}checkDeletion($blocked,'El servicio exige motivo.');
 $service->change($id,'eliminar',0,'Registro duplicado de prueba');
 checkDeletion((int)$fixture->query('SELECT eliminado_por FROM accidentes')->fetchColumn()===$owner,'El servicio registra quién elimina.');
 checkDeletion((int)$fixture->query("SELECT COUNT(*) FROM auditoria WHERE accion='eliminar'")->fetchColumn()===1,'El servicio registra auditoría.');
 $blocked=false;try{$service->change($id,'restaurar',0,'Restaurar');}catch(RuntimeException){$blocked=true;}checkDeletion($blocked,'Restauración reservada al administrador.');
 $_SESSION['user']=['id'=>$admin,'rol'=>'admin'];$service->change($id,'restaurar',0,'Restauración de prueba');
 checkDeletion($fixture->query('SELECT eliminado_en FROM accidentes')->fetchColumn()===null,'Administrador restaura.');
 echo "PASS: responsable y administrador autorizados; otros perfiles bloqueados; motivo, auditoría, eliminación recuperable y restauración protegida. Pruebas revertidas.\n";
}finally{if($p->inTransaction())$p->rollBack();$p->exec('SET @actor_id=0');$_SESSION=$sessionBefore;}
