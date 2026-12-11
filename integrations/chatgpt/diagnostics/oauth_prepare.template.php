<?php
declare(strict_types=1);
// PREPARATION ONLY: read checks and private backup. No activation, OAuth calls or migrations.
ini_set('display_errors','0');
$bundle=__OAUTH_BUNDLE__;
function opCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function opOut(string $key,mixed $value):void{echo json_encode([$key=>$value],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;}
function opCommand(array $args,string $input='',?array $env=null):array{
    $p=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    opCheck(is_resource($p),'No se pudo iniciar comprobación.');
    $offset=0;while($offset<strlen($input)){$n=fwrite($pipes[0],substr($input,$offset));opCheck($n!==false&&$n>0,'Entrada incompleta.');$offset+=$n;}fclose($pipes[0]);
    $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($p);
    return [$status,$out]; // stderr can contain private paths/config; never publish it.
}
function opSave(string $path,string $bytes,int $mode=0600):void{
    $f=fopen($path,'xb');opCheck($f!==false,'No se pudo crear respaldo exclusivo.');
    try{opCheck(chmod($path,$mode),'No se protegió respaldo.');$offset=0;while($offset<strlen($bytes)){$n=fwrite($f,substr($bytes,$offset));opCheck($n!==false&&$n>0,'Respaldo incompleto.');$offset+=$n;}opCheck(fflush($f),'fflush de respaldo falló.');if(function_exists('fsync'))opCheck(fsync($f),'fsync de respaldo falló.');}finally{fclose($f);}
}
function opBackup(string $root,string $parent,array $old,array $protected):string{
    $folder=$parent.'/oauth-preparacion-'.gmdate('Ymd\THis\Z').'-'.bin2hex(random_bytes(3));
    opCheck(mkdir($folder,0700),'No se pudo crear respaldo privado.');
    $meta=['fecha_utc'=>gmdate('c'),'origen'=>$root,'estado'=>'preparacion_sin_activacion','archivos'=>[],'protegidos'=>$protected];$sums='';
    foreach($old as $name=>$hash){
        $source=$root.'/'.$name;$st=stat($source);$bytes=file_get_contents($source);opCheck(hash('sha256',$bytes)===$hash,'Origen cambió antes del respaldo.');
        $dest=$folder.'/'.basename($name);opSave($dest,$bytes,$st['mode']&0777);
        opCheck(chown($dest,$st['uid'])&&chgrp($dest,$st['gid']),'No se conservaron metadatos.');
        opCheck(hash_file('sha256',$dest)===$hash,'Hash de respaldo incorrecto.');
        $meta['archivos'][$name]=['respaldo'=>basename($dest),'sha256'=>$hash,'uid'=>$st['uid'],'gid'=>$st['gid'],'modo'=>sprintf('%04o',$st['mode']&0777)];$sums.=$hash.'  '.basename($dest)."\n";
    }
    foreach($old+$protected as $name=>$hash)opCheck(hash_file('sha256',$root.'/'.$name)===$hash,'Un archivo activo cambió durante preparación.');
    opSave($folder.'/metadata.json',json_encode($meta,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");opSave($folder.'/SHA256SUMS',$sums);
    foreach($meta['archivos'] as $record)opCheck(hash_file('sha256',$folder.'/'.$record['respaldo'])===$record['sha256'],'Relectura de respaldo falló.');
    opSave($folder.'/VERIFICADO',"Cuatro archivos respaldados; no se activó ningún candidato.\n");
    return $folder;
}
function opCatalog():string{
    $c=curl_init('https://uiatnorte.korkaystore.com/mcp-uiat');
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'{"jsonrpc":"2.0","id":1,"method":"tools/list"}',CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json, text/event-stream'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_RESOLVE=>['uiatnorte.korkaystore.com:443:127.0.0.1']]);
    $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);opCheck($status===200&&is_string($raw),'Catálogo HTTPS no disponible.');
    $body=json_decode($raw,true,64,JSON_THROW_ON_ERROR);$tools=$body['result']['tools']??null;opCheck(is_array($tools)&&count($tools)===12,'No se publican las doce herramientas esperadas.');
    $names=array_column($tools,'name');sort($names);
    $expected=['buscar_expedientes','consultar_seccion_expediente','consultar_expediente','consultar_participantes','consultar_diligencias','revisar_datos_faltantes','listar_expedientes','contar_expedientes','consultar_ultimo_expediente','preparar_borrador_camaras','listar_tipos_oficio','preparar_oficio'];sort($expected);opCheck($names===$expected,'Cambió el catálogo esperado.');
    return hash('sha256',json_encode($tools,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
}
function opMain(array $bundle):void{
    opCheck(function_exists('posix_geteuid')&&posix_geteuid()===0,'Ejecutar personalmente como root.');
    opCheck(PHP_VERSION_ID>=80306,'PHP anterior al verificado.');
    foreach(['pdo_mysql','pdo_sqlite','curl','mbstring','openssl'] as $extension)opCheck(extension_loaded($extension),'Falta extensión requerida.');
    $root='/opt/uiat-chatgpt-connector';$parent='/var/backups/uiat-chatgpt-connector';
    foreach([$root,$parent] as $path)opCheck(realpath($path)===$path&&!is_link($path),'Ruta inesperada.');
    $st=stat($parent);opCheck($st['uid']===0&&($st['mode']&0077)===0,'Backup no privado de root.');
    foreach($bundle['old']+$bundle['protected']+$bundle['libraries'] as $name=>$hash){$path=$root.'/'.$name;opCheck(is_file($path)&&!is_link($path)&&hash_file('sha256',$path)===$hash,'Hash distinto: '.$name);}
    foreach($bundle['old'] as $name=>$hash){$st=stat($root.'/'.$name);opCheck($st['uid']===0&&$st['gid']===33&&($st['mode']&0777)===0640,'Metadatos activos inesperados.');}
    foreach($bundle['candidates'] as $name=>$record){
        $bytes=base64_decode($record['base64'],true);opCheck(is_string($bytes)&&hash('sha256',$bytes)===$record['sha256'],'Candidato corrupto.');
        [$status]=opCommand([PHP_BINARY,'-d','opcache.enable_cli=0','-l'],$bytes);opCheck($status===0,'Lint de candidato falló: '.$name);
        opOut('candidato',['archivo'=>$name,'sha256'=>$record['sha256'],'lint'=>'OK']);
    }
    $settings=json_decode(file_get_contents('/etc/uiat-chatgpt-connector/settings.json'),true,32,JSON_THROW_ON_ERROR);
    opCheck(($settings['private_dir']??null)==='/var/lib/uiat-chatgpt-connector','Directorio privado no previsto.');
    $privateHashes=[];foreach(['settings.json','factory.php'] as $name)$privateHashes[$name]=hash_file('sha256','/etc/uiat-chatgpt-connector/'.$name);
    $db=new PDO($settings['dsn'],$settings['db_user'],$settings['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);unset($settings);
    opCheck($db->query('SELECT CURRENT_USER()')->fetchColumn()==='uiat_chatgpt_reader@localhost','Cuenta inesperada.');
    foreach($db->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant){
        opCheck((bool)preg_match('/^GRANT\s+(.+?)\s+ON\s+.+?\s+TO\s+/i',$grant,$m),'Grant requiere revisión.');
        $rest=preg_replace('/\bSELECT\b\s*(?:\([^)]*\))?/i','',$m[1]);$rest=preg_replace('/\bUSAGE\b/i','',$rest);opCheck(trim($rest," ,\t\r\n")===''&&!preg_match('/\bWITH\s+GRANT\s+OPTION\b/i',$grant),'Cuenta con privilegios adicionales.');
    }
    $role=$db->query('SELECT CURRENT_ROLE()')->fetchColumn();opCheck($role===null||$role===false||in_array(strtoupper((string)$role),['','NONE','NULL'],true),'Rol SQL adicional.');
    $required=$bundle['columns'];$count=0;
    foreach($required as $table=>$columns)foreach($columns as $col){$db->query("SELECT `$col` FROM `$table` WHERE 1=0");$count++;}
    opOut('compatibilidad',['php'=>PHP_VERSION,'mariadb'=>$db->query('SELECT VERSION()')->fetchColumn(),'select_existentes'=>$count,'solo_select_usage'=>true,'migraciones'=>false,'permisos_adicionales'=>false]);unset($db);
    [$status,$raw]=opCommand(['python3','-B','-'],base64_decode($bundle['storage_check'],true));opCheck($status===0,'Comprobación de almacenamiento no disponible.');
    $storage=json_decode($raw,true,16,JSON_THROW_ON_ERROR);opCheck(($storage['ok']??false)===true,'Esquema/JSONL no compatible o estado ocupado; reintentar.');opOut('almacenamiento',$storage);
    $runtime=stat('/var/lib/uiat-chatgpt-connector');$audit=stat('/var/lib/uiat-chatgpt-connector/audit.jsonl');
    opCheck($runtime['uid']===33&&($runtime['mode']&0777)===0700&&$audit['uid']===33&&($audit['mode']&0777)===0600,'Metadatos privados de auditoría inesperados. No se modificaron.');
    [$status]=opCommand(['/usr/sbin/runuser','-u','www-data','--','test','-w','/var/lib/uiat-chatgpt-connector/audit.jsonl']);opCheck($status===0,'Auditoría no escribible por www-data. No se modificaron permisos.');
    $keys=['opcache.enable','opcache.validate_timestamps','opcache.revalidate_freq','opcache.file_update_protection','opcache.restrict_api'];
    $code='$r=[];foreach('.var_export($keys,true).' as $k)$r[$k]=ini_get($k);echo json_encode($r);';
    $env=getenv();$env['PHP_INI_SCAN_DIR']='/etc/php/8.3/apache2/conf.d';
    [$status,$raw]=opCommand([PHP_BINARY,'-c','/etc/php/8.3/apache2/php.ini','-r',$code],'',$env);opCheck($status===0,'No se pudo leer configuración Apache PHP.');$cache=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    opCheck(($cache['opcache.enable']??null)==='1'&&($cache['opcache.validate_timestamps']??null)==='1'&&(int)$cache['opcache.revalidate_freq']<=2&&(int)$cache['opcache.file_update_protection']<=2,'OPcache exige revisar el procedimiento.');
    foreach(array_merge(glob('/etc/apache2/sites-enabled/*'),glob('/etc/apache2/conf-enabled/*')) as $conf){if(is_file($conf))opCheck(!preg_match('/^\s*php_(?:admin_)?(?:value|flag)\s+opcache\./mi',file_get_contents($conf)),'Override OPcache: revisión manual necesaria.');}
    opOut('opcache',['configuracion'=>$cache,'metodo_propuesto'=>'timestamps + espera 6 segundos + carga HTTPS por etapa; sin reinicio','memoria_apache_inspeccionada'=>false]);
    $catalog=opCatalog();opOut('mcp',['herramientas'=>12,'catalogo_sha256'=>$catalog,'generadores_intactos'=>true]);
    foreach($privateHashes as $name=>$hash)opCheck(hash_file('sha256','/etc/uiat-chatgpt-connector/'.$name)===$hash,'Configuración privada cambió.');
    $folder=opBackup($root,$parent,$bundle['old'],$bundle['protected']);
    opSave($folder.'/candidatos-sha256.json',json_encode(array_map(fn($row)=>$row['sha256'],$bundle['candidates']),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");opSave($folder.'/catalogo-sha256.txt',$catalog."\n");
    opOut('respaldo',['ruta'=>$folder,'archivos'=>4,'sha256_verificados'=>true,'activos_sin_cambios'=>true]);
    opOut('fin','PREPARACIÓN COMPLETADA. Solo respaldo y consultas; sin activación, GRANT, migración, reinicio, canje ni revocación OAuth. tools/list puede generar admisión/logs HTTP normales.');
}
if(!defined('UIAT_OAUTH_PREPARE_TEST')){
    try{opMain($bundle);}catch(Throwable $e){opOut('DETENIDO',['motivo'=>$e instanceof PDOException?'Fallo PDO; detalles privados omitidos.':($e instanceof JsonException?'JSON no válido; contenido omitido.':$e->getMessage()),'activacion'=>false]);exit(1);}
}
