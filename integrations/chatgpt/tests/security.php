<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
require dirname(__DIR__).'/src/OAuthCore.php';
require dirname(__DIR__).'/src/CaseQueries.php';
require dirname(__DIR__).'/src/Consent.php';
require dirname(__DIR__).'/src/SessionBridge.php';
require dirname(__DIR__).'/src/McpKernel.php';
require dirname(__DIR__).'/src/HttpKernel.php';
use Uiat\Connector\{Users,State,OAuthCore,CaseQueries};
use Nyholm\Psr7\ServerRequest;
use League\OAuth2\Server\Exception\OAuthServerException;

$count=0;
function check(bool $v,string $label):void {global $count;if(!$v)throw new RuntimeException($label);$count++;}
function denied(callable $fn,string $label):void {try{$fn();}catch(Exception $e){check(true,$label);return;}throw new RuntimeException('Expected denial: '.$label);}
$data=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$data->exec("CREATE TABLE usuarios(id INT,rol TEXT,activo INT,must_change_password INT,auth_version INT);
INSERT INTO usuarios VALUES(10,'jefe_emi',1,0,4),(11,'adjunto',1,0,4),(12,'secretaria',1,0,4),(13,'guardia',1,0,4),(99,'admin',1,0,4);
CREATE TABLE accidentes(id INT,sidpol TEXT,registro_sidpol TEXT,fecha_accidente TEXT,estado TEXT,lugar TEXT,responsable_id INT,eliminado_en TEXT);
INSERT INTO accidentes VALUES(1,'FIC-001','TEST-001','2000-01-01','Pendiente',NULL,10,NULL),(2,'FIC-002','TEST-002','2000-01-01','Resuelto','Ficticio',20,NULL),(3,'FIC-003','TEST-003','2000-01-01','Pendiente','Ficticio',10,'2000-01-01');
CREATE VIEW accidentes_activos AS SELECT * FROM accidentes WHERE eliminado_en IS NULL;
CREATE TABLE expediente_colaboradores(accidente_id INT,usuario_id INT,revocado_en TEXT);
INSERT INTO expediente_colaboradores VALUES(1,11,NULL);
CREATE TABLE expediente_transferencias(accidente_id INT,destino_id INT,tipo TEXT,estado TEXT);
INSERT INTO expediente_transferencias VALUES(2,12,'archivo','aceptada'),(1,12,'archivo','pendiente');
CREATE TABLE personas(id INT,nombres TEXT,apellido_paterno TEXT,apellido_materno TEXT,num_doc TEXT,telefono TEXT);
INSERT INTO personas VALUES(1,'Persona ficticia','Alfa','Uno','SECRETO-FICTICIO','SECRETO-FICTICIO'),(2,'Persona ficticia','Beta','Dos','SECRETO-FICTICIO','SECRETO-FICTICIO');
CREATE TABLE participacion_persona(Id INT,Nombre TEXT);
INSERT INTO participacion_persona VALUES(1,'Conductor'),(2,'Peatón');
CREATE TABLE involucrados_personas(id INT,accidente_id INT,persona_id INT,rol_id INT);
INSERT INTO involucrados_personas VALUES(1,1,1,1),(2,2,2,2),(3,3,1,1);
CREATE VIEW involucrados_personas_activos AS SELECT ip.* FROM involucrados_personas ip JOIN accidentes_activos a ON a.id=ip.accidente_id;
CREATE TABLE tipo_diligencia(id INT,nombre TEXT);
INSERT INTO tipo_diligencia VALUES(1,'Tipo ficticio');
CREATE TABLE diligencias_pendientes(id INT,accidente_id INT,tipo_diligencia_id INT,estado TEXT,contenido TEXT);
INSERT INTO diligencias_pendientes VALUES(1,1,1,'Pendiente','SECRETO-FICTICIO'),(2,2,1,'Realizado','SECRETO-FICTICIO');
CREATE VIEW diligencias_pendientes_activos AS SELECT d.* FROM diligencias_pendientes d LEFT JOIN accidentes a ON a.id=d.accidente_id WHERE d.accidente_id IS NULL OR a.eliminado_en IS NULL;
ALTER TABLE accidentes ADD COLUMN creado_en TEXT;
UPDATE accidentes SET creado_en='2026-12-01 08:00:00';");
$users=new Users($data);$state=new State(new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]),$users);$state->createSchema();
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($key,$private);
$public=openssl_pkey_get_details($key)['key'];
$issuer='https://auth.example.invalid';
$resource='https://uiat.example.invalid/mcp';
$client='chatgpt-fixture';
$redirect='https://client.example.invalid/callback';
$core=new OAuthCore($state,$issuer,$resource,$client,$redirect,$private,$public,base64_encode(random_bytes(32)));
$actor=$users->fromSession(['user'=>['id'=>10,'auth_version'=>4],'api_authenticated_at'=>time()]);
denied(fn()=>$users->fromSession(['user'=>['id'=>10,'auth_version'=>3]]),'stale session');
denied(fn()=>$users->fromSession(['user'=>['id'=>13,'auth_version'=>4]]),'denied role');
$verifier=bin2hex(random_bytes(32));
$challenge=rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'=');
$query=['response_type'=>'code','client_id'=>$client,'redirect_uri'=>$redirect,'scope'=>'uiat:read','state'=>bin2hex(random_bytes(16)),'resource'=>$resource,'code_challenge'=>$challenge,'code_challenge_method'=>'S256'];
$request=fn(array $q)=>(new ServerRequest('GET',$issuer.'/authorize'))->withQueryParams($q);
$authorize=function(array $q)use($core,&$actor,$request):string{
    $response=$core->authorize($request($q),$actor,true);
    check($response->getStatusCode()===302,'code redirect');
    parse_str((string)parse_url($response->getHeaderLine('Location'),PHP_URL_QUERY),$params);
    check($params['state']===$q['state'],'state echoed');
    return $params['code'];
};
$tokenRequest=fn(array $body)=>(new ServerRequest('POST',$issuer.'/token'))->withParsedBody($body);
$exchange=function(string $code,string $proof)use($core,$client,$redirect,$resource,$tokenRequest):array{
    $r=$core->exchange($tokenRequest(['grant_type'=>'authorization_code','client_id'=>$client,'redirect_uri'=>$redirect,'resource'=>$resource,'code'=>$code,'code_verifier'=>$proof]));
    return json_decode((string)$r->getBody(),true,512,JSON_THROW_ON_ERROR);
};
foreach ([
    ['resource'=>'https://wrong.example.invalid/mcp'],
    ['redirect_uri'=>'https://evil.example.invalid/callback'],
    ['code_challenge_method'=>'plain'],
    ['state'=>'short'],
    ['scope'=>'uiat:write'],
    ['client_id'=>'other-client'],
] as $bad) denied(fn()=>$authorize(array_replace($query,$bad)),'invalid auth parameters');
denied(fn()=>$core->authorize($request($query),$actor,false),'consent denied');
$code=$authorize($query);
denied(fn()=>$exchange($code,str_repeat('x',64)),'wrong PKCE');
$result=$exchange($code,$verifier);
check(isset($result['access_token']) && $result['token_type']==='Bearer','token issued');
check(!isset($result['refresh_token']),'no persistent refresh in prototype');
denied(fn()=>$exchange($code,$verifier),'code replay');
$bearer=fn(string $token)=>(new ServerRequest('POST',$resource))->withHeader('Authorization','Bearer '.$token);
$authenticated=$core->authenticate($bearer($result['access_token']));
check($authenticated->id===10 && $authenticated->role==='jefe_emi','identity from verified token');
denied(fn()=>$core->authenticate($bearer($result['access_token'].'x')),'tampered signature');
denied(fn()=>$core->authenticate(new ServerRequest('POST',$resource)),'missing token');
$other=new OAuthCore($state,$issuer,'https://other.example.invalid/mcp',$client,$redirect,$private,$public,base64_encode(random_bytes(32)));
denied(fn()=>$other->authenticate($bearer($result['access_token'])),'wrong resource audience');
$reader=new CaseQueries($data);
check(count($reader->buscar($authenticated,'FIC')['registros'])===1,'search scoped');
check($reader->ficha($authenticated,1)['id']===1,'own case');
denied(fn()=>$reader->ficha($authenticated,2),'foreign case');
denied(fn()=>$reader->ficha($authenticated,3),'deleted case');
$people=$reader->participantes($authenticated,1);
check(count($people['registros'])===1,'scoped participants');
check(!str_contains(json_encode($people),'SECRETO-FICTICIO'),'participant field minimization');
check(!str_contains(json_encode($reader->diligencias($authenticated,1)),'SECRETO-FICTICIO'),'no narrative');
denied(fn()=>$reader->participantes($authenticated,2),'foreign participants');
denied(fn()=>$reader->diligencias($authenticated,2),'foreign tasks');
denied(fn()=>$reader->buscar($authenticated,"FIC' OR 1=1"),'injection');
check($reader->faltantes($authenticated,1)['campos_sin_registrar'][0]['campo']==='lugar','missing field');
check($reader->faltantes($authenticated,1)['documentos_evaluados']===false,'no invented document policy');
$adjunct=$users->active(11);check(count($reader->participantes($adjunct,1)['registros'])===1,'active collaborator');
$data->exec("UPDATE expediente_colaboradores SET revocado_en='2000-01-01'");
denied(fn()=>$reader->participantes($users->active(11),1),'revoked collaborator');
$archive=$users->active(12);check($reader->ficha($archive,2)['id']===2,'accepted archive');
denied(fn()=>$reader->ficha($archive,1),'pending archive');
$data->exec("UPDATE usuarios SET rol='adjunto' WHERE id=10");
check($core->authenticate($bearer($result['access_token']))->role==='adjunto','live role change');
denied(fn()=>$reader->ficha($core->authenticate($bearer($result['access_token'])),1),'role change restricts access');
$data->exec("UPDATE usuarios SET activo=0 WHERE id=10");
denied(fn()=>$core->authenticate($bearer($result['access_token'])),'disabled identity');
$data->exec("UPDATE usuarios SET activo=1,rol='jefe_emi',auth_version=5 WHERE id=10");
denied(fn()=>$core->authenticate($bearer($result['access_token'])),'auth version changed');
$actor=$users->active(10);
$newCode=$authorize($query);$new=$exchange($newCode,$verifier);
$state->revokeUser(10);
denied(fn()=>$core->authenticate($bearer($new['access_token'])),'explicit revoke');
$actor=$users->active(10);
$freshCode=$authorize($query);$fresh=$exchange($freshCode,$verifier);
denied(fn()=>$core->authenticate((new ServerRequest('POST',$resource))->withHeader('Authorization',$fresh['access_token'])),'Bearer scheme required');
denied(fn()=>$core->exchange((new ServerRequest('GET',$issuer.'/token'))->withParsedBody([])),'POST token endpoint');
$otherIssuer=new OAuthCore($state,'https://wrong-issuer.example.invalid',$resource,$client,$redirect,$private,$public,base64_encode(random_bytes(32)));
denied(fn()=>$otherIssuer->authenticate($bearer($fresh['access_token'])),'wrong issuer');
$otherClient=new OAuthCore($state,$issuer,$resource,'other-client',$redirect,$private,$public,base64_encode(random_bytes(32)));
denied(fn()=>$otherClient->authenticate($bearer($fresh['access_token'])),'client registration changed');
$claims=(new \Lcobucci\JWT\Token\Parser(new \Lcobucci\JWT\Encoding\JoseEncoder()))->parse($fresh['access_token'])->claims();
check($claims->get('aud')===[$resource] && $claims->get('client_id')===$client,'resource audience and client separated');
$state->pdo->exec('UPDATE access_tokens SET expires=0');
denied(fn()=>$core->authenticate($bearer($fresh['access_token'])),'expired token rejected');
$fresh=$exchange($authorize($query),$verifier);
denied(fn()=>$users->fromSession(['user'=>['id'=>10,'auth_version'=>5],'api_authenticated_at'=>time()-901]),'old browser login cannot grant consent');
$consent=new Uiat\Connector\Consent($core,$users,$issuer.'/authorize');
$session=['user'=>['id'=>10,'auth_version'=>5],'api_authenticated_at'=>time()];
$form=$consent->begin($request($query),$session);
denied(fn()=>$consent->complete(['ticket'=>$form['ticket'],'csrf'=>'wrong','decision'=>'autorizar'],$session),'consent CSRF');
$otherSession=$session;$otherSession['user']=['id'=>11,'auth_version'=>4];
denied(fn()=>$consent->complete(['ticket'=>$form['ticket'],'csrf'=>$form['csrf'],'decision'=>'autorizar'],$otherSession),'consent identity swap');
$consentResponse=$consent->complete(['ticket'=>$form['ticket'],'csrf'=>$form['csrf'],'decision'=>'autorizar'],$session);
check($consentResponse->getStatusCode()===302,'explicit browser consent');
parse_str((string)parse_url($consentResponse->getHeaderLine('Location'),PHP_URL_QUERY),$returned);
check($returned['iss']===$issuer,'authorization response issuer');
denied(fn()=>$consent->complete(['ticket'=>$form['ticket'],'csrf'=>$form['csrf'],'decision'=>'autorizar'],$session),'consent replay');
$expiredForm=$consent->begin($request($query),$session);
$session['uiat_oauth_pending'][$expiredForm['ticket']]['expires']=time()-1;
denied(fn()=>$consent->complete(['ticket'=>$expiredForm['ticket'],'csrf'=>$expiredForm['csrf'],'decision'=>'autorizar'],$session),'expired consent');
$dir=sys_get_temp_dir().'/uiat-oauth-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try {
    $auditPath=$dir.'/audit.jsonl';
    $kernel=new Uiat\Connector\McpKernel($core,$reader,new Uiat\Connector\Audit($auditPath),'https://uiat.example.invalid/.well-known/oauth-protected-resource/mcp');
    $rpc=function(string $method,array $params=[],?string $token=null)use($kernel,$resource):array {
        $request=(new ServerRequest('POST',$resource))->withBody(\Nyholm\Psr7\Stream::create(json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params])));
        if($token)$request=$request->withHeader('Authorization','Bearer '.$token);
        $response=$kernel->handle($request);
        return [$response,json_decode((string)$response->getBody(),true,512,JSON_THROW_ON_ERROR)];
    };
    [$response,$message]=$rpc('initialize');
    check($response->getStatusCode()===200 && $message['result']['protocolVersion']==='2025-11-25','MCP initialize');
    [$response,$message]=$rpc('tools/list');
    check(count($message['result']['tools'])===9,'MCP nine read tools');
    foreach($message['result']['tools'] as $tool)check($tool['annotations']['readOnlyHint'] && !$tool['annotations']['destructiveHint'],'MCP read-only annotations');
    foreach(['listar_expedientes','contar_expedientes','consultar_ultimo_expediente'] as $toolName){
        [$response,$message]=$rpc('tools/call',['name'=>$toolName,'arguments'=>[]]);
        check($response->getStatusCode()===401,'Collection tool requires OAuth '.$toolName);
        [$response,$message]=$rpc('tools/call',['name'=>$toolName,'arguments'=>[]],$fresh['access_token']);
        check($response->getStatusCode()===200&&!$message['result']['isError'],'Collection tool dispatch '.$toolName);
        $envelope=$message['result']['structuredContent'];
        check(array_keys($envelope)===['origen','consultado_en','datos']&&$envelope['origen']==='UIAT_NORTE','Collection response contract');
        check(json_decode($message['result']['content'][0]['text'],true)===$envelope,'Text/structured consistency');
        check(!str_contains(json_encode($envelope),'SECRETO-FICTICIO')&&!str_contains(json_encode($envelope),'FIC-002'),'Collection scope and privacy');
        foreach([['usuario_id'=>99],['sql'=>'SELECT 1'],['estado'=>'Archivado'],['estados'=>['Pendiente',true]],['fecha_desde'=>'2026-02-30']] as $arguments){
            [$response,$message]=$rpc('tools/call',['name'=>$toolName,'arguments'=>$arguments],$fresh['access_token']);
            check($message['result']['isError']&&!isset($message['result']['structuredContent']),'Invalid collection arguments fail without data');
        }
    }
    [$response,$message]=$rpc('tools/call',['name'=>'contar_expedientes','arguments'=>['estados'=>['Pendiente','Con diligencias']]],$fresh['access_token']);
    check(!$message['result']['isError']&&$message['result']['structuredContent']['datos']['total_registros']===1,'MCP accepts multiple exact states');
    [$response,$message]=$rpc('tools/call',['name'=>'consultar_participantes','arguments'=>['expediente_id'=>1]]);
    check($response->getStatusCode()===401 && str_contains($response->getHeaderLine('WWW-Authenticate'),'resource_metadata='),'MCP OAuth challenge');
    [$response,$message]=$rpc('tools/call',['name'=>'consultar_participantes','arguments'=>['expediente_id'=>1]],$fresh['access_token']);
    check($response->getStatusCode()===200 && !$message['result']['isError'],'MCP authorized participants');
    check(!str_contains(json_encode($message),'SECRETO-FICTICIO'),'MCP no private fields');
    [$response,$message]=$rpc('tools/call',['name'=>'consultar_participantes','arguments'=>['expediente_id'=>2]],$fresh['access_token']);
    check($message['result']['isError'] && !isset($message['result']['structuredContent']),'MCP foreign case no records');
    [$response,$message]=$rpc('tools/call',['name'=>'consultar_participantes','arguments'=>['expediente_id'=>1,'usuario_id'=>99]],$fresh['access_token']);
    check($message['result']['isError'],'MCP rejects identity injection');
    [$response,$message]=$rpc('tools/call',['name'=>'consultar_participantes','arguments'=>['expediente_id'=>true]],$fresh['access_token']);
    check($message['result']['isError'],'MCP rejects boolean IDs');
    // Integral authenticated transport uses a separate synthetic business database.
    $integralDb=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $integralDb->exec(file_get_contents(__DIR__.'/integral_fixture.sql'));
    $integralKernel=new Uiat\Connector\McpKernel($core,new CaseQueries($integralDb),new Uiat\Connector\Audit($auditPath),'https://uiat.example.invalid/meta');
    $integralCall=function(array $args,?string $token=null)use($integralKernel,$resource){
        $req=(new ServerRequest('POST',$resource))->withBody(\Nyholm\Psr7\Stream::create(json_encode(['jsonrpc'=>'2.0','id'=>2,'method'=>'tools/call','params'=>['name'=>'consultar_seccion_expediente','arguments'=>$args]])));
        if($token)$req=$req->withHeader('Authorization','Bearer '.$token);
        $res=$integralKernel->handle($req);return [$res,json_decode((string)$res->getBody(),true)];
    };
    [$res,$msg]=$integralCall(['expediente_id'=>1,'seccion'=>'ficha']);check($res->getStatusCode()===401,'Integral OAuth required');
    foreach(['ficha','participantes','documentos_vehiculo','reconocimientos_medicos','anexos_recibidos'] as $section){
        [$res,$msg]=$integralCall(['expediente_id'=>1,'seccion'=>$section],$fresh['access_token']);
        check($res->getStatusCode()===200&&!$msg['result']['isError']&&count($msg['result']['structuredContent']['datos']['registros'])===1,'Integral authenticated transport '.$section);
    }
    [$res,$msg]=$integralCall(['expediente_id'=>2,'seccion'=>'participantes'],$fresh['access_token']);check($msg['result']['isError']&&!isset($msg['result']['structuredContent']),'Integral foreign case transport');
    [$res,$msg]=$integralCall(['expediente_id'=>1,'seccion'=>'personas; DROP TABLE personas'],$fresh['access_token']);check($msg['result']['isError'],'Integral identifiers not accepted');
    [$res,$msg]=$integralCall(['expediente_id'=>1,'seccion'=>'ficha','usuario_id'=>99],$fresh['access_token']);check($msg['result']['isError'],'Integral actor injection rejected');
    check(!str_contains(file_get_contents($auditPath),'PERSONA FICTICIA')&&!str_contains(file_get_contents($auditPath),'Lugar ficticio'),'Integral audit without content');
    $records=array_map(fn($line)=>json_decode($line,true),file($auditPath,FILE_IGNORE_NEW_LINES));
    check(count($records)>=7 && !str_contains(file_get_contents($auditPath),'SECRETO-FICTICIO'),'audit metadata only');
    check(!str_contains(file_get_contents($auditPath),$fresh['access_token']),'audit no token');
    $http=new Uiat\Connector\HttpKernel($core,$consent,$kernel,$issuer,$resource,function():void {},new Uiat\Connector\Audit($auditPath));
    $_SESSION=['user'=>['id'=>10,'auth_version'=>5],'api_authenticated_at'=>time()];
    $metadata=$http->handle(new ServerRequest('GET','https://auth.example.invalid/.well-known/oauth-authorization-server'));
    check($metadata->getStatusCode()===200 && json_decode((string)$metadata->getBody(),true)['code_challenge_methods_supported']===['S256'],'OAuth discovery');
    $metadata=$http->handle(new ServerRequest('GET','https://uiat.example.invalid/.well-known/oauth-protected-resource/mcp'));
    check(json_decode((string)$metadata->getBody(),true)['resource']===$resource,'protected resource discovery');
    $page=$http->handle($request($query));
    check($page->getStatusCode()===200 && str_contains((string)$page->getBody(),'Autorizar consulta'),'browser consent page');
    check($page->getHeaderLine('Cache-Control')==='no-store' && str_contains($page->getHeaderLine('Content-Security-Policy'),"frame-ancestors 'none'"),'consent privacy headers');
    $pending=$_SESSION['uiat_oauth_pending'];$ticket=array_key_last($pending);$record=$pending[$ticket];
    $post=(new ServerRequest('POST',$issuer.'/authorize'))->withParsedBody(['ticket'=>$ticket,'csrf'=>$record['csrf'],'decision'=>'autorizar']);
    $redirected=$http->handle($post);
    check($redirected->getStatusCode()===302 && str_starts_with($redirected->getHeaderLine('Location'),$redirect.'?'),'consent redirect');
    parse_str((string)parse_url($redirected->getHeaderLine('Location'),PHP_URL_QUERY),$callback);
    $tokenResponse=$http->handle($tokenRequest(['grant_type'=>'authorization_code','client_id'=>$client,'redirect_uri'=>$redirect,'resource'=>$resource,'code'=>$callback['code'],'code_verifier'=>$verifier]));
    check($tokenResponse->getStatusCode()===200 && isset(json_decode((string)$tokenResponse->getBody(),true)['access_token']),'HTTP adapter code exchange');
    $badTls=$http->handle(new ServerRequest('GET','http://uiat.example.invalid/.well-known/oauth-protected-resource/mcp'));
    check($badTls->getStatusCode()===403,'HTTP adapter requires HTTPS');
    $method=$http->handle(new ServerRequest('GET',$issuer.'/token'));
    check($method->getStatusCode()===405,'HTTP adapter token POST only');
    $revoke=$http->handle((new ServerRequest('POST',$issuer.'/revoke'))->withParsedBody(['client_id'=>$client,'token'=>$fresh['access_token']]));
    check($revoke->getStatusCode()===200,'HTTP token revocation');
    denied(fn()=>$core->authenticate($bearer($fresh['access_token'])),'revoked token denied');
    $repeat=$http->handle((new ServerRequest('POST',$issuer.'/revoke'))->withParsedBody(['client_id'=>$client,'token'=>$fresh['access_token']]));
    check($repeat->getStatusCode()===200,'revocation does not disclose prior state');
    $fresh=$exchange($authorize($query),$verifier);
    unlink($auditPath);mkdir($auditPath,0700);
    [$response,$message]=$rpc('tools/call',['name'=>'consultar_participantes','arguments'=>['expediente_id'=>1]],$fresh['access_token']);
    check($response->getStatusCode()===503 && !isset($message['result']),'audit failure discards data');
    rmdir($auditPath);
} finally {
    if(is_file($dir.'/audit.jsonl'))unlink($dir.'/audit.jsonl');
    rmdir($dir);
}
$offlineQuery=array_replace($query,['scope'=>'uiat:read offline_access']);
$offline=$exchange($authorize($offlineQuery),$verifier);
check(isset($offline['refresh_token']),'refresh requires explicit offline scope');
$renew=function(string $refresh,array $extra=[])use($core,$tokenRequest,$client,$resource):array {
    $r=$core->exchange($tokenRequest(array_replace(['grant_type'=>'refresh_token','client_id'=>$client,'resource'=>$resource,'refresh_token'=>$refresh],$extra)));
    return json_decode((string)$r->getBody(),true,512,JSON_THROW_ON_ERROR);
};
$rotated=$renew($offline['refresh_token']);
check($rotated['refresh_token']!==$offline['refresh_token'],'refresh rotates');
check($core->authenticate($bearer($rotated['access_token']))->id===10,'renewed access identity');
denied(fn()=>$core->authenticate($bearer($offline['access_token'])),'previous access revoked during refresh');
$independent=$exchange($authorize($offlineQuery),$verifier);
denied(fn()=>$renew($offline['refresh_token']),'refresh replay rejected');
denied(fn()=>$core->authenticate($bearer($rotated['access_token'])),'replay revokes descendant access');
denied(fn()=>$renew($rotated['refresh_token']),'replay revokes descendant refresh');
check($core->authenticate($bearer($independent['access_token']))->id===10,'independent connection preserved');
denied(fn()=>$renew($independent['refresh_token'],['resource'=>'https://wrong.example.invalid/mcp']),'refresh wrong resource');
denied(fn()=>$renew($independent['refresh_token'],['scope'=>'uiat:read offline_access uiat:write']),'refresh scope escalation');
$next=$renew($independent['refresh_token']);
check($core->authenticate($bearer($next['access_token']))->id===10,'invalid refresh does not consume legitimate token');
$claims=(new \Lcobucci\JWT\Token\Parser(new \Lcobucci\JWT\Encoding\JoseEncoder()))->parse($next['access_token'])->claims();
$s=$state->pdo->prepare('SELECT family_expiry FROM access_tokens WHERE id=?');$s->execute([$claims->get('jti')]);
check((int)$s->fetchColumn()<=time()+604800,'absolute seven-day connection deadline');
$core->revoke((new ServerRequest('POST',$issuer.'/revoke'))->withParsedBody(['client_id'=>$client,'token'=>$next['refresh_token']]));
denied(fn()=>$core->authenticate($bearer($next['access_token'])),'revoke by refresh possession closes access');
denied(fn()=>$renew($next['refresh_token']),'revoke by refresh closes renewal');
$again=$exchange($authorize($offlineQuery),$verifier);
$state->revokeUser(10);
denied(fn()=>$renew($again['refresh_token']),'revoke user closes all refresh grants');
$offlineFormSession=['user'=>['id'=>10,'auth_version'=>5],'api_authenticated_at'=>time()];
$offlineForm=$consent->begin($request($offlineQuery),$offlineFormSession);
check(str_contains($offlineForm['descripcion'],'siete días'),'offline consent disclosed');

$stale=['user'=>['id'=>10,'auth_version'=>5],'api_authenticated_at'=>time()-1000];
$bridge=new Uiat\Connector\SessionBridge($users,$issuer,static function():void {},
    function(string $password)use(&$stale):void {
        if($password!=='PASSWORD-FICTICIO')throw new RuntimeException('Contraseña incorrecta.');
        $stale['api_authenticated_at']=time();
    },fn(int $id)=>$state->passwordAttempt($id));
$html=$bridge->offer($request($query),$stale);
check($html && !str_contains((string)$html->getBody(),'PASSWORD-FICTICIO'),'reauth password never prefilled');
$pending=$stale['uiat_oauth_reauth'];$ticket=array_key_last($pending);$csrf=$pending[$ticket]['csrf'];
denied(fn()=>$bridge->complete(['ticket'=>$ticket,'csrf'=>'wrong','password'=>'PASSWORD-FICTICIO'],$stale),'reauth CSRF');
denied(fn()=>$bridge->complete(['ticket'=>$ticket,'csrf'=>$csrf,'password'=>'INVALIDO'],$stale),'incorrect password');
denied(fn()=>$bridge->complete(['ticket'=>$ticket,'csrf'=>$csrf,'password'=>'PASSWORD-FICTICIO'],$stale),'one attempt per reauth nonce');
$bridge->offer($request($query),$stale);
$pending=$stale['uiat_oauth_reauth'];$ticket=array_key_last($pending);$csrf=$pending[$ticket]['csrf'];
$redirected=$bridge->complete(['ticket'=>$ticket,'csrf'=>$csrf,'password'=>'PASSWORD-FICTICIO'],$stale);
check($redirected->getStatusCode()===303 && str_starts_with($redirected->getHeaderLine('Location'),$issuer.'/authorize?'),'reauth returns to validated authorization');
check($bridge->offer($request($query),$stale)===null,'recent login does not reprompt');
for($i=0;$i<10;$i++)$state->passwordAttempt(99,1800);
denied(fn()=>$state->passwordAttempt(99,1801),'password budget across sessions');
$state->passwordAttempt(99,2700);check(true,'password budget renews');
echo "$count comprobaciones OAuth y consultas correctas. SQLite en memoria, usuarios ficticios, claves efímeras; sin bootstrap ni datos de producción.\n";
