<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['database:','apply']);require __DIR__.'/../../db.php';
$database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if(($options['database']??'')!==$database){fwrite(STDERR,"Confirme --database=NOMBRE_REAL.\n");exit(2);}
$field='fecha_fallecimiento_epicrisis';
$column=$pdo->query("SHOW COLUMNS FROM documento_occiso LIKE '$field'")->fetch(PDO::FETCH_ASSOC);
$view=$pdo->query('SHOW CREATE VIEW documento_occiso_activos')->fetch(PDO::FETCH_ASSOC)['Create View'];
$viewColumns=$pdo->query('SHOW COLUMNS FROM documento_occiso_activos')->fetchAll(PDO::FETCH_COLUMN);
$alterView=null;
if(!in_array($field,$viewColumns,true)){
    if(!preg_match('/\bfrom\s+\(?(?:`[^`]+`\.)?`documento_occiso`\s+`(\w+)`/i',$view,$match))throw new RuntimeException('No se pudo identificar el origen de la vista; no se modificó el esquema.');
    $alterView=preg_replace('/\s+from\s+/i',', `'.$match[1].'`.`'.$field.'` AS `'.$field.'` from ',$view,1);
    $alterView=preg_replace('/^CREATE\s+/i','ALTER ',$alterView,1);
}
if(!isset($options['apply'])){echo 'PLAN: ',($column?'columna existente':'agregar fecha de fallecimiento DATE NULL'),'; ',($alterView?'actualizar proyección de la vista conservando filtro y seguridad':'vista actualizada'),".\n";exit;}
if(!$column)$pdo->exec('ALTER TABLE documento_occiso ADD COLUMN fecha_fallecimiento_epicrisis DATE NULL DEFAULT NULL AFTER tratamiento_epicrisis');
if($alterView)$pdo->exec($alterView);
$columns=$pdo->query('SHOW COLUMNS FROM documento_occiso_activos')->fetchAll(PDO::FETCH_COLUMN);
if(!in_array($field,$columns,true))throw new RuntimeException('La vista no expone la fecha de fallecimiento.');
echo "Epicrisis: fecha de fallecimiento disponible en tabla y vista; horas anteriores conservadas.\n";
