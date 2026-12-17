<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
$p=App\Database\Database::connection();
$source=file_get_contents(dirname(__DIR__).'/accidente_vista_tabs.php');
if(!preg_match('~\$oficios = safe_query_all\(\s*\$pdo,\s*"(.*?)",\s*\[\$accidente_id\]~s',$source,$m))throw new RuntimeException('No se pudo leer la consulta real de la lista.');
$office=$p->query('SELECT * FROM oficios WHERE accidente_id IS NOT NULL ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$template=$p->query("SELECT id FROM oficio_asunto WHERE tipo='SOLICITAR' AND nombre LIKE '%Identifica%cad%ver%' LIMIT 1")->fetchColumn();
if(!$office||!$template)throw new RuntimeException('Faltan datos locales para verificar.');
$p->exec('CREATE TEMPORARY TABLE oficios_activos AS SELECT * FROM oficios WHERE 1=0');
try{
 $office['asunto_id']=$template;
 $columns=implode(',',array_map(fn($key)=>'`'.$key.'`',array_keys($office)));
 $p->prepare('INSERT INTO oficios_activos ('.$columns.') VALUES ('.implode(',',array_fill(0,count($office),'?')).')')->execute(array_values($office));
 $query=$p->prepare($m[1]);$query->execute([(int)$office['accidente_id']]);$row=$query->fetch(PDO::FETCH_ASSOC);
 if(!$row||$row['asunto_tipo']!=='SOLICITAR'||!App\Support\IdentificacionCadaver::matches($row['asunto_nombre'].' '.$row['asunto_detalle'].' '.$row['motivo']))throw new RuntimeException('La lista no reconoce la descarga de identificación.');
 if(!str_contains($source,'if ($oficioEsIdentificacionCadaver): ?><a class="btn-shell btn-docx" href="word_oficio_identificacion_cadaver.php?oficio_id='))throw new RuntimeException('Falta el enlace de descarga en la lista.');
 echo "PASS: la consulta real entrega Solicitar, reconoce identificación y habilita el botón Word. Sin cambios permanentes.\n";
}finally{$p->exec('DROP TEMPORARY TABLE oficios_activos');}
