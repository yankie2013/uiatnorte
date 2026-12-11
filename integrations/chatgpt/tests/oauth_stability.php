<?php
declare(strict_types=1);
// Existing regression harness builds only SQLite memory fixtures and ephemeral keys.
require __DIR__.'/security.php';
use Uiat\Connector\{OAuthCore,OAuthPolicy,Audit,Consent,CaseQueries,McpKernel,HttpKernel};
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
$n=0;
function stable(bool $ok,string $label):void {global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function failure(callable $fn,string $label):void {try{$fn();}catch(Throwable $e){stable(true,$label);return;}throw new RuntimeException($label);}
$encryption=base64_encode(random_bytes(32));
$core=new OAuthCore($state,$issuer,$resource,$client,$redirect,$private,$public,$encryption);
$mint=function(string $scope='uiat:read offline_access',?callable $callback=null)use($core,$query,$request,$users,$client,$redirect,$resource,$tokenRequest,$verifier):array {
    $q=array_replace($query,['scope'=>$scope]);
    $r=$core->authorize($request($q),$users->active(10),true);
    parse_str((string)parse_url($r->getHeaderLine('Location'),PHP_URL_QUERY),$v);
    return json_decode((string)$core->exchange($tokenRequest(['grant_type'=>'authorization_code','client_id'=>$client,'redirect_uri'=>$redirect,'resource'=>$resource,'code'=>$v['code'],'code_verifier'=>$verifier]),$callback)->getBody(),true,512,JSON_THROW_ON_ERROR);
};
$renew=function(string $refresh,array $extra=[],?callable $callback=null)use($core,$client,$resource,$tokenRequest):array {
    return json_decode((string)$core->exchange($tokenRequest(array_replace(['grant_type'=>'refresh_token','client_id'=>$client,'resource'=>$resource,'refresh_token'=>$refresh],$extra)),$callback)->getBody(),true,512,JSON_THROW_ON_ERROR);
};
$jwt=fn(string $raw)=>(new Lcobucci\JWT\Token\Parser(new Lcobucci\JWT\Encoding\JoseEncoder()))->parse($raw);
$record=function(array $issued)use($state,$jwt):array {$s=$state->pdo->prepare('SELECT * FROM access_tokens WHERE id=?');$s->execute([$jwt($issued['access_token'])->claims()->get('jti')]);return $s->fetch(PDO::FETCH_ASSOC);};
$decodeRefresh=new class($encryption) {use League\OAuth2\Server\CryptTrait;public function __construct(string $key){$this->setEncryptionKey($key);}public function payload(string $raw):array{return json_decode($this->decrypt($raw),true,512,JSON_THROW_ON_ERROR);}};
$plain=$mint('uiat:read');$offline=$mint();$row=$record($offline);
stable(!isset($plain['refresh_token'])&&$plain['scope']==='uiat:read','no offline escalation');
stable($offline['scope']==='uiat:read offline_access'&&isset($offline['refresh_token']),'explicit granted scope');
stable($offline['expires_in']>=3598&&$offline['expires_in']<=3600,'one hour response');
stable(abs((int)$row['family_expiry']-time()-OAuthPolicy::FAMILY_SECONDS)<=2,'absolute thirty day family');
stable($jwt($offline['access_token'])->claims()->get('exp')->getTimestamp()===(int)$row['expires'],'JWT/state exact');
$payload=$decodeRefresh->payload($offline['refresh_token']);
stable($payload['expire_time']===(int)$row['family_expiry'],'encrypted refresh matches family');
$firstFamily=$row['family_id'];$rotated=$renew($offline['refresh_token']);
stable($record($rotated)['family_expiry']===$row['family_expiry'],'rotation does not extend absolute deadline');
stable($rotated['refresh_token']!==$offline['refresh_token'],'single use rotation');
stable($core->authenticate($bearer($rotated['access_token']))->id===10,'same authenticated user');
// Failure before commit: no consumed grant or orphan replacement.
$before=(int)$state->pdo->query('SELECT COUNT(*) FROM access_tokens')->fetchColumn();
failure(fn()=>$renew($rotated['refresh_token'],[],function(){throw new Uiat\Connector\AuditUnavailable('fixture');}),'precommit failure');
stable((int)$state->pdo->query('SELECT COUNT(*) FROM access_tokens')->fetchColumn()===$before,'rollback removes replacement');
$recovered=$renew($rotated['refresh_token']);stable(isset($recovered['refresh_token']),'old grant still usable after rollback');
// Lost successful response: replay cannot be distinguished from theft; fail closed.
$lost=$renew($recovered['refresh_token']);
failure(fn()=>$renew($recovered['refresh_token']),'lost-response replay rejected');
failure(fn()=>$core->authenticate($bearer($lost['access_token'])),'lost-response replay revokes descendants');
stable($core->renewalRejectionReason()==='refresh_reuse_or_revoked','controlled reason');
stable($core->authenticate($bearer($plain['access_token']))->id===10,'independent family preserved');
// Near deadline: all three expiration representations must agree.
$near=$mint();$nearRow=$record($near);$s=$state->pdo->prepare('UPDATE access_tokens SET family_expiry=? WHERE family_id=?');$s->execute([time()+120,$nearRow['family_id']]);
$near=$renew($near['refresh_token']);$nearRow=$record($near);$payload=$decodeRefresh->payload($near['refresh_token']);
stable($near['expires_in']>0&&$near['expires_in']<=120,'remaining deadline response');
stable($jwt($near['access_token'])->claims()->get('exp')->getTimestamp()===(int)$nearRow['expires'],'near deadline JWT/state');
stable($payload['expire_time']===(int)$nearRow['family_expiry'],'near deadline refresh payload');
$s->execute([time()-1,$nearRow['family_id']]);failure(fn()=>$renew($near['refresh_token']),'absolute expiration rejects');
stable($core->renewalRejectionReason()==='family_expired','family expiration reason');
// Legacy seven-day families retain their deadline, never silently gain 30 days.
$legacy=$mint();$s->execute([time()+604800,$record($legacy)['family_id']]);$legacy=$renew($legacy['refresh_token']);
stable(abs((int)$record($legacy)['family_expiry']-time()-604800)<=2,'legacy deadline retained');
$limited=$renew($legacy['refresh_token'],['scope'=>'uiat:read']);
stable($limited['scope']==='uiat:read'&&!isset($limited['refresh_token']),'scope reduction respected');
$victim=$mint();$data->exec('UPDATE usuarios SET auth_version=auth_version+1 WHERE id=10');
failure(fn()=>$renew($victim['refresh_token']),'auth_version revokes renewal');
failure(fn()=>$core->authenticate($bearer($victim['access_token'])),'auth_version revokes access');
$data->exec('UPDATE usuarios SET auth_version=5 WHERE id=10');
$victim=$mint();$data->exec('UPDATE usuarios SET activo=0 WHERE id=10');failure(fn()=>$renew($victim['refresh_token']),'inactive user rejects');$data->exec('UPDATE usuarios SET activo=1 WHERE id=10');
// Pending browser forms from a previous policy cannot grant the new lifetime.
$newConsent=new Consent($core,$users,$issuer.'/authorize');
$browser=['user'=>['id'=>10,'auth_version'=>5],'api_authenticated_at'=>time()];
$form=$newConsent->begin($request($offlineQuery),$browser);
unset($browser['uiat_oauth_pending'][$form['ticket']]['policy']);
failure(fn()=>$newConsent->complete(['ticket'=>$form['ticket'],'csrf'=>$form['csrf'],'decision'=>'autorizar'],$browser),'old pending form needs renewed consent');
$form=$newConsent->begin($request($offlineQuery),$browser);
stable($browser['uiat_oauth_pending'][$form['ticket']]['policy']===Consent::POLICY_VERSION,'new consent policy bound to ticket');
// Anonymous HTTP audit and rollback on mandatory audit failure.
$dir=sys_get_temp_dir().'/uiat-stability-'.bin2hex(random_bytes(8));mkdir($dir,0700);$file=$dir.'/audit.jsonl';
try {
 $audit=new Audit($file);$queries=new CaseQueries($data);$mcp=new McpKernel($core,$queries,$audit,$resource.'/meta');
 $http=new HttpKernel($core,new Consent($core,$users,$issuer.'/authorize'),$mcp,$issuer,$resource,static function(){throw new RuntimeException('Session must not start on token exchange');},$audit);
 $send=function(array $body)use($http,$issuer){return $http->handle((new ServerRequest('POST',$issuer.'/token'))->withParsedBody($body));};
 $body=fn(string $refresh)=>['grant_type'=>'refresh_token','client_id'=>$client,'resource'=>$resource,'refresh_token'=>$refresh];
 $current=$mint();$reply=$send($body($current['refresh_token']));
 stable($reply->getStatusCode()===200,'HTTP refresh without PHP session');$issued=json_decode((string)$reply->getBody(),true);
 $events=array_map(fn($line)=>json_decode($line,true),file($file,FILE_IGNORE_NEW_LINES));
 stable(count($events)===2&&$events[0]['resultado']==='validated_before_commit'&&$events[1]['resultado']==='completed','precommit/completed distinct');
 stable($events[0]['solicitud']===$events[1]['solicitud'],'same request correlation');
 stable($events[0]['offline_access']===true&&$events[0]['grant']==='refresh_token','minimal granted-offline audit');
 stable(count(array_filter($events,fn($event)=>($event['usuario_id']??null)!==null))===0&&!str_contains(file_get_contents($file),$current['refresh_token'])&&!str_contains(file_get_contents($file),$issued['access_token']),'anonymous audit no tokens or user IDs');
 $bad=$send(array_replace($body($issued['refresh_token']),['client_id'=>'wrong-client']));stable($bad->getStatusCode()===401,'invalid_client HTTP');
 stable(str_contains(file_get_contents($file),'invalid_client'),'controlled OAuth error logged');
 unlink($file);mkdir($file,0700);
 set_error_handler(static function(){return true;});try{$failed=$send($body($issued['refresh_token']));}finally{restore_error_handler();}
 stable($failed->getStatusCode()===503,'audit unavailable HTTP 503');rmdir($file);
 stable($send($body($issued['refresh_token']))->getStatusCode()===200,'audit failure did not consume refresh');
 failure(fn()=>$audit->oauth(bin2hex(random_bytes(16)),'refresh_token','rejected',400,'TOKEN-SECRET'),'audit rejects uncontrolled error');
}finally{if(is_file($file))unlink($file);if(is_dir($file))rmdir($file);rmdir($dir);}
echo "$n comprobaciones adicionales de estabilidad OAuth correctas; solo fixtures.\n";
