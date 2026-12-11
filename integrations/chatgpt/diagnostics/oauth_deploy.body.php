// Appended to the generated PHP helper. Exactly four active destinations; no production token issuance.
$odRoot='/opt/uiat-chatgpt-connector';$odChanged=[];$odStages=[];$odOriginal=[];$odFinished=false;$odRestoring=false;$odPhase='preflight';$odPrivate=[];$odAuditStat=null;
function odRpc(string $path,string $body):array {
    $curl=curl_init('https://uiatnorte.korkaystore.com'.$path);
    curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: '.($path==='/mcp-uiat'?'application/json':'application/x-www-form-urlencoded'),'Accept: application/json, text/event-stream'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_RESOLVE=>['uiatnorte.korkaystore.com:443:127.0.0.1']]);
    $raw=curl_exec($curl);$status=curl_getinfo($curl,CURLINFO_HTTP_CODE);curl_close($curl);opCheck(is_string($raw),'No se recibió respuesta HTTPS.');
    $data=json_decode($raw,true,64,JSON_THROW_ON_ERROR);return [$status,$data];
}
function odWeb():bool{
    global $deployment;
    [$status,$data]=odRpc('/mcp-uiat','{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"uiat-controlled-deploy","version":"1"}}}');
    return $status===200&&isset($data['result']['serverInfo'])&&opCatalog()===$deployment['catalog'];
}
function odRevalidate(string $name):void {sleep(6);opCheck(odWeb(),'Falló revalidación web/catálogo: '.$name);opOut('revalidacion',['archivo'=>$name,'espera_segundos'=>6,'initialize'=>'OK','doce_descriptores_intactos'=>true,'metodo'=>'timestamps y carga HTTPS; sin reinicio']);}
function odStage(string $name,string $bytes,int $uid=0,int $gid=33):string {
    global $odRoot,$odStages,$bundle;
    opCheck(isset($bundle['old'][$name])&&dirname($name)==='src','Destino fuera de autorización.');
    $path=$odRoot.'/src/.uiat-oauth-'.bin2hex(random_bytes(10)).'.php';$odStages[]=$path;
    opSave($path,$bytes);[$status]=opCommand([PHP_BINARY,'-d','opcache.enable_cli=0','-l',$path]);opCheck($status===0,'Lint de archivo temporal falló.');
    opCheck(chown($path,$uid)&&chgrp($path,$gid)&&chmod($path,0640),'No se conservaron metadatos.');
    $stamp=time();if(filemtime($odRoot.'/'.$name)===$stamp)$stamp++;opCheck(touch($path,$stamp),'No se fijó timestamp distinto.');
    return $path;
}
function odReplace(string $name):void {
    global $bundle,$odRoot,$odChanged,$odStages;
    opCheck(hash_file('sha256',$odRoot.'/'.$name)===$bundle['old'][$name],'Activo cambió antes del rename: '.$name);
    $record=$bundle['candidates'][$name];$bytes=base64_decode($record['base64'],true);$stage=odStage($name,$bytes);
    opCheck(hash_file('sha256',$stage)===$record['sha256'],'Hash temporal incorrecto.');
    // Mark first, so a signal immediately after rename still triggers restoration.
    $odChanged[$name]=true;opCheck(rename($stage,$odRoot.'/'.$name),'No se pudo activar: '.$name);
    opCheck(hash_file('sha256',$odRoot.'/'.$name)===$record['sha256'],'Hash activo nuevo incorrecto.');odRevalidate($name);
}
function odRollback():void {
    global $odRestoring,$odChanged,$odOriginal,$bundle,$odRoot;
    if($odRestoring)return;$odRestoring=true;$fail=[];
    foreach(['src/HttpKernel.php','src/OAuthCore.php','src/Consent.php','src/McpKernel.php'] as $name){
        if(!isset($odChanged[$name]))continue;
        try{
            $current=hash_file('sha256',$odRoot.'/'.$name);opCheck(in_array($current,[$bundle['old'][$name],$bundle['candidates'][$name]['sha256']],true),'Cambio ajeno; no se sobrescribe.');
            if($current!==$bundle['old'][$name]){$temp=odStage($name,$odOriginal[$name]);opCheck(rename($temp,$odRoot.'/'.$name),'Rename de restauración falló.');}
            opCheck(hash_file('sha256',$odRoot.'/'.$name)===$bundle['old'][$name],'Hash restaurado incorrecto.');
            sleep(6);$healthy=false;try{$healthy=odWeb();}catch(Throwable $e){}opOut('restaurado',['archivo'=>$name,'sha256'=>$bundle['old'][$name],'web'=>$healthy?'OK':'revisar']);
        }catch(Throwable $e){$fail[]=$name;}
    }
    foreach(array_keys($odChanged) as $name)if(hash_file('sha256',$odRoot.'/'.$name)!==$bundle['old'][$name])$fail[]=$name;
    opOut('reversion',['archivos_restaurados'=>count($odChanged),'fallos'=>array_values(array_unique($fail)),'estado_oauth_y_auditoria_conservados'=>true]);
    opCheck(!$fail,'Reversión incompleta: revisión administrativa con respaldo verificado.');
}
function odStorage():array {
    global $bundle;
    [$status,$raw]=opCommand(['python3','-B','-'],base64_decode($bundle['storage_check'],true));opCheck($status===0,'No se pudo leer estado para corte.');$data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);opCheck(($data['ok']??false)===true,'Estado ocupado o incompatible durante corte.');return $data;
}
function odQuietGate(int $start):void {
    global $odAuditStat;
    clearstatcache(true,'/var/lib/uiat-chatgpt-connector/audit.jsonl');$stat=stat('/var/lib/uiat-chatgpt-connector/audit.jsonl');
    if($odAuditStat!==null)opCheck($stat['dev']===$odAuditStat['dev']&&$stat['ino']===$odAuditStat['ino']&&$stat['size']>=$odAuditStat['size'],'Auditoría rotada/truncada durante ventana; posponer.');$odAuditStat=$stat;
    // Read only metadata. Never print IDs, query strings, bodies or existing tokens.
    $f=fopen('/var/lib/uiat-chatgpt-connector/audit.jsonl','rb');opCheck($f!==false,'No se pudo comprobar ventana de consentimiento.');$count=0;
    try{while(($line=fgets($f))!==false){$row=json_decode($line,true);opCheck(is_array($row),'Auditoría no interpretable durante corte.');$when=strtotime((string)($row['fecha']??''));opCheck($when!==false,'Fecha de auditoría inválida.');if($when<$start)continue;
        if(in_array($row['operacion']??null,['oauth/authorize','oauth/reauth','oauth/reauth_form','oauth/consent_form','oauth/consent'],true))$count++;
    }}finally{fclose($f);}
    $state=odStorage();opCheck($count===0&&(int)$state['codigos_vigentes_sin_revocar']===0,'Actividad de autorización/códigos en la ventana; se revierte y pospone.');
    opOut('ventana_consentimiento',['segundos_observados'=>time()-$start,'actividad_autorizacion_observada'=>0,'codigos_vigentes'=>0,'autorizaciones_previas_no_eliminadas'=>true]);
}
function odSmoke(array $paths):void{
    global $bundle,$deployment,$odRoot;
    $classes=[];foreach(['OAuthCore','Consent','HttpKernel','McpKernel'] as $name)$classes[$name]=$paths['src/'.$name.'.php'];foreach(['CaseQueries','SessionBridge'] as $name)$classes[$name]=$odRoot.'/src/'.$name.'.php';
    $context=['root'=>$odRoot,'classes'=>$classes,'integral_fixture'=>$deployment['integral_fixture']];
    $code="eval(base64_decode('".$deployment['smoke']."'));";
    [$status,$raw]=opCommand([PHP_BINARY,'-d','opcache.enable_cli=0','-r',$code],json_encode($context,JSON_THROW_ON_ERROR));
    opCheck($status===0,'Falló autotest de runtime con fixtures aislados.');$data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    opCheck(($data['ok']??false)===true&&$data['access_seconds']===3600&&$data['absolute_family_seconds']===2592000,'Duraciones/controles del runtime no coinciden.');opOut('autotest_aislado',$data);
}
function odProtected():void{
    global $bundle,$odRoot,$odPrivate;
    foreach($bundle['protected']+$bundle['libraries'] as $name=>$hash)opCheck(hash_file('sha256',$odRoot.'/'.$name)===$hash,'Archivo protegido cambió: '.$name);
    foreach($odPrivate as $name=>$hash)opCheck(hash_file('sha256','/etc/uiat-chatgpt-connector/'.$name)===$hash,'Configuración privada cambió.');
}
if(!defined('UIAT_OAUTH_DEPLOY_TEST')){
    register_shutdown_function(function(){global $odFinished,$odChanged,$odRestoring,$odStages;
        if(!$odFinished&&$odChanged&&!$odRestoring){try{odRollback();}catch(Throwable $e){opOut('ALERTA','Reversión incompleta: usar respaldo administrativo verificado.');}}
        foreach($odStages as $path)if(is_file($path))@unlink($path);
    });
    try {
        opCheck(function_exists('pcntl_async_signals'),'Se requiere manejo de interrupciones.');pcntl_async_signals(true);foreach([SIGINT,SIGTERM,SIGHUP] as $signal)pcntl_signal($signal,static function(){throw new RuntimeException('Interrupción: aplicar reversión.');});
        $odPrivate=odPreflight($bundle);$odPhase='backup';$backup=$deployment['backup'];opCheck(realpath($backup)===$backup&&!is_link($backup),'Ruta de respaldo no prevista.');$st=stat($backup);opCheck($st['uid']===0&&($st['mode']&0077)===0&&is_file($backup.'/VERIFICADO'),'Respaldo no privado/verificado.');
        $lock=fopen($backup.'/DEPLOYMENT.lock','c');opCheck($lock!==false&&flock($lock,LOCK_EX|LOCK_NB),'Otro despliegue usa este respaldo.');chmod($backup.'/DEPLOYMENT.lock',0600);
        $meta=json_decode(file_get_contents($backup.'/metadata.json'),true,32,JSON_THROW_ON_ERROR);$sums='';$candidateHashes=json_decode(file_get_contents($backup.'/candidatos-sha256.json'),true,32,JSON_THROW_ON_ERROR);
        foreach($bundle['old'] as $name=>$hash){$file=$backup.'/'.basename($name);opCheck(!is_link($file)&&hash_file('sha256',$file)===$hash&&($meta['archivos'][$name]['sha256']??null)===$hash,'Respaldo/hash anterior no coincide.');opCheck(($candidateHashes[$name]??null)===$bundle['candidates'][$name]['sha256'],'Candidato difiere del preparado.');$odOriginal[$name]=file_get_contents($file);$sums.=$hash.'  '.basename($file)."\n";}
        opCheck(file_get_contents($backup.'/SHA256SUMS')===$sums&&trim(file_get_contents($backup.'/catalogo-sha256.txt'))===$deployment['catalog'],'Control SHA/catálogo del respaldo no coincide.');opCheck(opCatalog()===$deployment['catalog'],'Catálogo activo difiere del preparado.');opCheck(disk_free_space($odRoot)>10*1024*1024,'Espacio insuficiente para candidatos y reversión.');opOut('previo',['activos_candidatos_respaldo'=>'OK','catalogo'=>'OK','autorizaciones_reales_no_emitidas'=>true]);
        $paths=[];foreach($bundle['candidates'] as $name=>$row)$paths[$name]=odStage($name,base64_decode($row['base64'],true));$odPhase='smoke-before';odSmoke($paths);
        $odPhase='audit';odReplace('src/McpKernel.php');$odPhase='consent';odReplace('src/Consent.php');
        $odPhase='consent-window';$start=time();$odAuditStat=stat('/var/lib/uiat-chatgpt-connector/audit.jsonl');opOut('espera_consentimiento',['segundos'=>130,'instruccion'=>'No iniciar Conectar ni autorizaciones durante esta ventana.']);
        foreach([60,60,10] as $seconds){sleep($seconds);odQuietGate($start);}opCheck(time()-$start>=130,'Ventana incompleta.');odProtected();
        $odPhase='core';odReplace('src/OAuthCore.php');$odPhase='http';odReplace('src/HttpKernel.php');odQuietGate($start);
        $odPhase='smoke-after';$active=[];foreach($bundle['old'] as $name=>$hash)$active[$name]=$odRoot.'/'.$name;odSmoke($active);
        $odPhase='web-security';
        [$status,$data]=odRpc('/oauth-uiat/token','grant_type=refresh_token');opCheck($status===400&&($data['error']??null)==='invalid_request','Canario HTTP nuevo no revalidado.');
        $settings=json_decode(file_get_contents('/etc/uiat-chatgpt-connector/settings.json'),true,32,JSON_THROW_ON_ERROR);
        $canary=http_build_query(['grant_type'=>'refresh_token','client_id'=>$settings['client_id'],'resource'=>$settings['resource'],'refresh_token'=>'UIAT-FICTITIOUS-INVALID-CANARY-NOT-A-TOKEN']);unset($settings);
        [$status,$data]=odRpc('/oauth-uiat/token',$canary);opCheck($status===400&&($data['error']??null)==='invalid_grant','Refresh ficticio no rechazado correctamente.');unset($canary);
        [$status]=odRpc('/mcp-uiat','{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"contar_expedientes","arguments":{}}}');opCheck($status===401,'MCP sin Bearer no rechazado.');opOut('seguridad_web',['canario_sin_parametros'=>400,'refresh_ficticio_rechazado'=>400,'mcp_sin_bearer'=>401,'tokens_o_familias_reales_modificados'=>false]);
        $odPhase='final';odProtected();opCheck(opCatalog()===$deployment['catalog'],'Descriptores MCP cambiaron.');
        foreach($bundle['candidates'] as $name=>$row){$st=stat($odRoot.'/'.$name);opCheck(hash_file('sha256',$odRoot.'/'.$name)===$row['sha256']&&$st['uid']===0&&$st['gid']===33&&($st['mode']&0777)===0640,'Hash/metadatos finales incorrectos.');opOut('desplegado',['archivo'=>$name,'sha256'=>$row['sha256'],'modo'=>'0640','propietario'=>'root:www-data']);}
        $odFinished=true;opOut('RESULTADO','DESPLIEGUE COMPLETADO. Cuatro archivos; sin reinicio, GRANT, migración, revocación masiva, commit ni push. Pendiente renovación automática real desde ChatGPT.');
    } catch(Throwable $e){
        opOut('FALLO',['fase'=>$odPhase,'motivo'=>$e instanceof PDOException?'Fallo PDO; detalles privados omitidos.':($e instanceof JsonException?'Respuesta JSON no válida; contenido omitido.':$e->getMessage())]);
        try{if($odChanged&&!$odRestoring)odRollback();}catch(Throwable $restore){opOut('ALERTA','Reversión incompleta; revisar hashes y respaldo administrativamente.');}exit(1);
    }
}
