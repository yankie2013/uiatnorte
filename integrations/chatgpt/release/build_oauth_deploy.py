#!/usr/bin/env python3
"""Build the specifically authorized four-file deployment; building never connects or deploys."""
import argparse,base64,hashlib,importlib.util,json,pathlib,re
ROOT=pathlib.Path(__file__).resolve().parents[1]
BACKUP='/var/backups/uiat-chatgpt-connector/oauth-preparacion-20261211T004210Z-222749'

def smoke_source():
 prefix='''declare(strict_types=1);
$context=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
require $context['root'].'/vendor/autoload.php';
foreach(['OAuthCore','CaseQueries','Consent','SessionBridge','McpKernel','HttpKernel'] as $name)require $context['classes'][$name];
use Uiat\\Connector\\{Users,State,OAuthCore,OAuthPolicy,Audit,Consent,CaseQueries,McpKernel,HttpKernel};
use Nyholm\\Psr7\\ServerRequest;
use Nyholm\\Psr7\\Stream;
use League\\OAuth2\\Server\\Exception\\OAuthServerException;
'''
 parts=[]
 for name in ['security.php','oauth_stability.php']:
  s=(ROOT/'tests'/name).read_text().replace('<?php\n','',1).replace('declare(strict_types=1);\n','',1)
  s=re.sub(r'^(?:require |use |echo ).*?;\n','',s,flags=re.M)
  s=s.replace("file_get_contents(__DIR__.'/integral_fixture.sql')","base64_decode($context['integral_fixture'],true)")
  parts.append(s)
 # Re-establish normal active user after the security harness's temporary changes.
 extra='''
$scopeChecks=0;$q=new CaseQueries($data);
foreach([[10,1],[99,2],[11,0],[12,1]] as [$uid,$total]){
 $actor=$users->active($uid);$counts=$q->contar($actor);$list=$q->listar($actor);$last=$q->ultimo($actor);
 stable($counts['total_registros']===$total,'scope count');stable(count($list['registros'])===$total,'scope list');stable(($last['registro']!==null)===($total>0),'scope latest');$scopeChecks+=3;
}
stable($q->contar(new Uiat\\Connector\\Actor(0,'admin',1))['total_registros']===0,'invalid identity denied');$scopeChecks++;
echo json_encode(['ok'=>true,'security_checks'=>$count,'stability_checks'=>$n-$scopeChecks,'scope_checks'=>$scopeChecks,'access_seconds'=>OAuthPolicy::ACCESS_SECONDS,'absolute_family_seconds'=>OAuthPolicy::FAMILY_SECONDS,'offline_explicit'=>true,'rotation_revocation_audit'=>'OK','production_oauth_state_used'=>false,'production_business_data_used'=>false],JSON_THROW_ON_ERROR);
'''
 return prefix+'\n'.join(parts)+extra

def build():
 manifest=json.loads((ROOT/'release/oauth-stability-manifest.json').read_text())
 for name in manifest['runtime_files']:
  if hashlib.sha256((ROOT/name).read_bytes()).hexdigest()!=manifest['files'][name]:raise RuntimeError('Candidato cambió: '+name)
 spec=importlib.util.spec_from_file_location('prepare',ROOT/'release/build_oauth_prepare.py');module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
 prepare=module.build()
 # Reuse reviewed read checks, but deliberately do not call the backup-creation function.
 helpers=prepare[:prepare.index('function opMain(')]
 start=prepare.index('function opMain(');end=prepare.index('    $folder=opBackup(',start)
 preflight=prepare[start:end].replace('function opMain(array $bundle):void','function odPreflight(array $bundle):array',1)+'    return $privateHashes;\n}\n'
 additional={'backup':BACKUP,'catalog':'84b9bc465a6dc2a15d78e35f8ae1067023df68e5e174f713c101d00cbe2682eb','smoke':base64.b64encode(smoke_source().encode()).decode(),'integral_fixture':base64.b64encode((ROOT/'tests/integral_fixture.sql').read_bytes()).decode()}
 encoded=base64.b64encode(json.dumps(additional).encode()).decode()
 setup="$deployment=json_decode(base64_decode('"+encoded+"'),true,32,JSON_THROW_ON_ERROR);\n"
 return helpers+preflight+setup+(ROOT/'diagnostics/oauth_deploy.body.php').read_text()

if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('--output',type=pathlib.Path,required=True);args=p.parse_args()
 with args.output.open('x') as f:f.write(build())
 args.output.chmod(0o600)
 print('Ejecutor generado localmente, sin ejecución. SHA-256: '+hashlib.sha256(args.output.read_bytes()).hexdigest())
