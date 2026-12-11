#!/usr/bin/env python3
"""Rehearse exact approved source staging and rollback locally; production entry point disabled."""
import base64,hashlib,importlib.util,json,os,pathlib,subprocess,tempfile
ROOT=pathlib.Path(__file__).resolve().parents[1];PHP='/Applications/MAMP/bin/php/php8.3.30/bin/php'
spec=importlib.util.spec_from_file_location('deploy',ROOT/'release/build_oauth_deploy.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
with tempfile.TemporaryDirectory(prefix='uiat-controlled-oauth-') as tmp:
 root=pathlib.Path(tmp)
 # Only fixture copy changes: replace filesystem owner IDs, web callback and waits.
 source=m.build().replace('int $uid=0,int $gid=33',f'int $uid={os.getuid()},int $gid={os.getgid()}').replace('sleep(6);','')
 start=source.index('function odWeb():bool{');end=source.index('function odRevalidate(',start)
 source=source[:start]+'''function odWeb():bool{global $fixtureCalls,$fixtureFailAfter;$fixtureCalls++;return $fixtureCalls!==$fixtureFailAfter;}\n'''+source[end:]
 source=source.replace('/var/lib/uiat-chatgpt-connector/audit.jsonl',str(root/'audit.jsonl'))
 start=source.index('function odStorage():array {');end=source.index('function odQuietGate(',start)
 source=source[:start]+"function odStorage():array {global $fixtureCodes;return ['ok'=>true,'codigos_vigentes_sin_revocar'=>$fixtureCodes];}\n"+source[end:]
 helper=root/'helper.php';helper.write_text(source)
 subprocess.run([PHP,'-l',str(helper)],check=True,capture_output=True)
 baseline='74b1f916f1e53bb7d0a7922066361d7704e1b8d3'
 names=['src/McpKernel.php','src/Consent.php','src/OAuthCore.php','src/HttpKernel.php']
 old={name:subprocess.check_output(['git','show',baseline+':integrations/chatgpt/'+name],cwd=ROOT) for name in names}
 for failure in [1,2,3,4,999]:
  stage=root/str(failure);(stage/'src').mkdir(parents=True)
  for name,raw in old.items():(stage/name).write_bytes(raw);(stage/name).chmod(0o640)
  test=root/'runner.php';test.write_text('''<?php
define('UIAT_OAUTH_DEPLOY_TEST',true);require '''+json.dumps(str(helper))+''';
$odRoot='''+json.dumps(str(stage))+''';$fixtureCalls=0;$fixtureFailAfter='''+str(failure)+''';
foreach($bundle['old'] as $name=>$hash)$odOriginal[$name]=file_get_contents($odRoot.'/'.$name);
try{foreach(['src/McpKernel.php','src/Consent.php','src/OAuthCore.php','src/HttpKernel.php'] as $name)odReplace($name);}catch(Throwable $e){}
odRollback();
foreach($bundle['old'] as $name=>$hash){if(hash_file('sha256',$odRoot.'/'.$name)!==$hash)throw new RuntimeException('Not restored');}
foreach($odStages as $path)if(is_file($path))unlink($path);
echo "FIXTURE_ROLLBACK_OK";
''')
  result=subprocess.run([PHP,str(test)],capture_output=True,text=True)
  if result.returncode or not result.stdout.endswith('FIXTURE_ROLLBACK_OK'):raise RuntimeError('Rollback fixture failed: '+str(failure)+' '+result.stdout+result.stderr)
 print('5 ensayos de reversión correctos: fallo tras cada uno de los cuatro renames y restauración del conjunto completo; sin red ni producción.',flush=True)
 # Quiet-window checks: activity, pending code and audit truncation must stop the gate.
 gate=root/'gate.php';audit=root/'audit.jsonl'
 gate.write_text("<?php define('UIAT_OAUTH_DEPLOY_TEST',true);require "+json.dumps(str(helper))+";$fixtureCodes=0;$odAuditStat=null;file_put_contents("+json.dumps(str(audit))+",'');odQuietGate(time()-130);$fixtureCodes=1;$denied=0;try{odQuietGate(time()-130);}catch(Throwable $e){$denied++;}$fixtureCodes=0;file_put_contents("+json.dumps(str(audit))+",json_encode(['fecha'=>gmdate('c'),'operacion'=>'oauth/authorize']).PHP_EOL);try{odQuietGate(time()-130);}catch(Throwable $e){$denied++;}file_put_contents("+json.dumps(str(audit))+",'');try{odQuietGate(time()-130);}catch(Throwable $e){$denied++;}if($denied!==3)throw new RuntimeException('Gate failed');echo 'GATE_OK';")
 result=subprocess.run([PHP,str(gate)],capture_output=True,text=True)
 if result.returncode or not result.stdout.endswith('GATE_OK'):raise RuntimeError('Gate fixture failed: '+result.stdout+result.stderr)
 print('3 guardas de ventana verificadas: códigos, actividad OAuth y truncado; sin estado real.',flush=True)
 # Exercise the exact php -r/eval + stdin path used by the executor, not a different runner.
 paths={name:str(ROOT/name) for name in names}
 test=root/'smoke-runner.php';test.write_text("<?php define('UIAT_OAUTH_DEPLOY_TEST',true);require "+json.dumps(str(helper))+";$odRoot="+json.dumps(str(ROOT))+";odSmoke(json_decode("+json.dumps(json.dumps(paths))+",true));")
 result=subprocess.run([PHP,str(test)],capture_output=True,text=True)
 if result.returncode:raise RuntimeError('Smoke failed: '+result.stdout+result.stderr)
 data=json.loads(result.stdout)['autotest_aislado'];assert data['ok'] and data['access_seconds']==3600 and data['absolute_family_seconds']==2592000
 assert not data['production_oauth_state_used'] and not data['production_business_data_used']
 print('Autotest aislado de despliegue: '+json.dumps(data),flush=True)
