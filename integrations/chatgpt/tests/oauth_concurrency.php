<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';require dirname(__DIR__).'/src/OAuthCore.php';
use Uiat\Connector\{State,Users,OAuthCore,Actor};use Nyholm\Psr7\ServerRequest;
if(!function_exists('pcntl_fork'))throw new RuntimeException('La prueba necesita pcntl; no se omite silenciosamente.');
$dir=sys_get_temp_dir().'/uiat-oauth-concurrency-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try {
 $usersDb=new PDO('sqlite::memory:');$usersDb->exec("CREATE TABLE usuarios(id INT,rol TEXT,activo INT,must_change_password INT,auth_version INT);INSERT INTO usuarios VALUES(10,'jefe_emi',1,0,1)");$users=new Users($usersDb);
 $key=openssl_pkey_new(['private_key_bits'=>2048]);openssl_pkey_export($key,$private);$public=openssl_pkey_get_details($key)['key'];$encryption=base64_encode(random_bytes(32));
 $connect=fn()=>new PDO('sqlite:'.$dir.'/state.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
 $state=new State($connect(),$users);$state->createSchema();
 $make=fn()=>new OAuthCore(new State($connect(),$users),'https://auth.example.invalid','https://mcp.example.invalid','fixture','https://callback.example.invalid',$private,$public,$encryption);
 $core=$make();$proof=bin2hex(random_bytes(32));
 $authorize=(new ServerRequest('GET','https://auth.example.invalid/authorize'))->withQueryParams(['response_type'=>'code','client_id'=>'fixture','redirect_uri'=>'https://callback.example.invalid','resource'=>'https://mcp.example.invalid','scope'=>'uiat:read offline_access','state'=>bin2hex(random_bytes(16)),'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$proof,true)),'+/','-_'),'='),'code_challenge_method'=>'S256']);
 $redirect=$core->authorize($authorize,new Actor(10,'jefe_emi',1),true);parse_str((string)parse_url($redirect->getHeaderLine('Location'),PHP_URL_QUERY),$q);
 $issued=json_decode((string)$core->exchange((new ServerRequest('POST','https://auth.example.invalid/token'))->withParsedBody(['grant_type'=>'authorization_code','client_id'=>'fixture','redirect_uri'=>'https://callback.example.invalid','resource'=>'https://mcp.example.invalid','code'=>$q['code'],'code_verifier'=>$proof]))->getBody(),true);
 $children=[];
 for($i=0;$i<2;$i++){
  $pid=pcntl_fork();if($pid===-1)throw new RuntimeException('fork failed');
  if($pid===0){
   file_put_contents($dir.'/ready-'.$i,'1');$deadline=microtime(true)+10;while(!is_file($dir.'/go')){if(microtime(true)>$deadline)exit(2);usleep(1000);}
   try{$make()->exchange((new ServerRequest('POST','https://auth.example.invalid/token'))->withParsedBody(['grant_type'=>'refresh_token','client_id'=>'fixture','resource'=>'https://mcp.example.invalid','refresh_token'=>$issued['refresh_token']]));$result='success';}
   catch(League\OAuth2\Server\Exception\OAuthServerException $e){$result=$e->getErrorType();}
   catch(Throwable $e){$result='unexpected';}
   file_put_contents($dir.'/result-'.$i,$result);exit(0);
  }
  $children[]=$pid;
 }
 $deadline=microtime(true)+10;while(!is_file($dir.'/ready-0')||!is_file($dir.'/ready-1')){if(microtime(true)>$deadline)throw new RuntimeException('barrier timeout');usleep(1000);}file_put_contents($dir.'/go','1');
 foreach($children as $pid){pcntl_waitpid($pid,$status);if(!pcntl_wifexited($status)||pcntl_wexitstatus($status)!==0)throw new RuntimeException('child failed');}
 $results=[file_get_contents($dir.'/result-0'),file_get_contents($dir.'/result-1')];sort($results);
 if($results!==['invalid_grant','success'])throw new RuntimeException('Expected exactly one success and one invalid_grant');
 if((int)$state->pdo->query('SELECT COUNT(*) FROM refresh_tokens WHERE revoked=0')->fetchColumn()!==0)throw new RuntimeException('Reuse must revoke all descendants');
 if((int)$state->pdo->query('SELECT COUNT(*) FROM access_tokens WHERE revoked=0')->fetchColumn()!==0)throw new RuntimeException('Descendant access must be revoked');
 echo "3 comprobaciones concurrentes: una renovación, rechazo duplicado y revocación de familia; SQLite ficticio multiproceso.\n";
}finally{foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);}
