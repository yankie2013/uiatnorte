<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['database:','apply']);
require __DIR__.'/../../db.php';
$database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if(($options['database']??'')!==$database){fwrite(STDERR,"Confirme --database=NOMBRE_REAL.\n");exit(2);}
$column=$pdo->query("SHOW FULL COLUMNS FROM documento_occiso LIKE 'dosaje_protocolo'")->fetch();
if(!$column)throw new RuntimeException('No existe el campo de dosaje del protocolo.');
if(in_array(strtolower($column['Type']),['text','mediumtext','longtext'],true)){echo "Dosaje detallado ya disponible.\n";exit;}
if(!isset($options['apply'])){echo "PLAN: ampliar dosaje_protocolo a TEXT; se conservan todos los resultados existentes.\n";exit;}
$pdo->exec('ALTER TABLE documento_occiso MODIFY COLUMN dosaje_protocolo TEXT NULL DEFAULT NULL');
echo "Campo de dosaje ampliado; datos existentes conservados.\n";
