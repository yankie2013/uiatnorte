<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['database:','apply']);
require __DIR__.'/../../db.php';
use App\Support\ExpedienteDeletionPolicy;
$database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if(($options['database']??'')!==$database){fwrite(STDERR,"Indica --database=NOMBRE_REAL para confirmar el destino.\n");exit(2);}
$row=$pdo->query('SHOW CREATE TRIGGER rbac_accidentes_update')->fetch(PDO::FETCH_ASSOC);
$original=(string)$row['SQL Original Statement'];
if(str_contains($original,ExpedienteDeletionPolicy::rule())){echo "Permiso ya instalado en $database.\n";exit;}
$updated=str_replace(ExpedienteDeletionPolicy::OLD_RULE,ExpedienteDeletionPolicy::rule(),$original,$count);
if($count!==1)throw new RuntimeException('Disparador no reconocido. No se modificaron permisos.');
if(!isset($options['apply'])){echo "Destino $database: permitir eliminación recuperable al JEFE EMI responsable con motivo; restauración solo por administrador. Sin cambios.\n";exit;}
$pdo->exec('DROP TRIGGER rbac_accidentes_update');
try{$pdo->exec($updated);}catch(Throwable $e){$pdo->exec($original);throw $e;}
echo "Permiso de eliminación del expediente instalado en $database. Datos y auditoría conservados.\n";
