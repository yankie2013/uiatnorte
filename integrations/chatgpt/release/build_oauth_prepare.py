#!/usr/bin/env python3
"""Build root preparation helper locally; never connects to the VPS or activates files."""
import argparse,base64,hashlib,json,pathlib,subprocess
ROOT=pathlib.Path(__file__).resolve().parents[1]
BASE='74b1f916f1e53bb7d0a7922066361d7704e1b8d3'
RUNTIME=['src/OAuthCore.php','src/Consent.php','src/HttpKernel.php','src/McpKernel.php']

def build():
 old={name:hashlib.sha256(subprocess.check_output(['git','show',BASE+':integrations/chatgpt/'+name],cwd=ROOT)).hexdigest() for name in RUNTIME}
 protected={name:hashlib.sha256((ROOT/name).read_bytes()).hexdigest() for name in ['src/CaseQueries.php','src/RuntimeDefinition.php','src/FileBudget.php','src/SessionBridge.php','src/OfficeQueries.php','src/IntegralQueries.php','public.php','deploy/factory.php','composer.lock','assets/office-catalog.json']}
 protected.update({'src/CameraDrafts.php':'f5982252c07fe282fa781c57020a0a58052676c8711f14b6e641b794e685adee','src/OfficeDrafts.php':'c1fabd252cb81928a6ecfa3f36d4ac23102cdaa2a0bc59455e13dbab24ab70c1'})
 libraries={}
 for name in ['AuthorizationServer.php','Grant/AuthCodeGrant.php','Grant/RefreshTokenGrant.php','Grant/AbstractGrant.php','ResponseTypes/BearerTokenResponse.php','CryptTrait.php']:
  name='vendor/league/oauth2-server/src/'+name;libraries[name]=hashlib.sha256((ROOT/name).read_bytes()).hexdigest()
 columns={'accidentes_activos':['id','sidpol','registro_sidpol','fecha_accidente','creado_en','estado','responsable_id','cod_dep','cod_prov','cod_dist','comisaria_id'],'expediente_colaboradores':['accidente_id','usuario_id','revocado_en'],'expediente_transferencias':['accidente_id','destino_id','tipo','estado'],'ubigeo_distrito':['cod_dep','cod_prov','cod_dist','nombre'],'comisarias':['id','nombre'],'accidente_modalidad_activos':['accidente_id','modalidad_id'],'modalidad_accidente':['id','nombre'],'accidente_consecuencia_activos':['accidente_id','consecuencia_id'],'consecuencia_accidente':['id','nombre'],'usuarios':['id','rol','activo','must_change_password','auth_version']}
 storage=(ROOT/'diagnostics/oauth_storage_readonly.py').read_bytes()
 bundle={'old':old,'protected':protected,'libraries':libraries,'columns':columns,'storage_check':base64.b64encode(storage).decode(),'candidates':{name:{'sha256':hashlib.sha256((ROOT/name).read_bytes()).hexdigest(),'base64':base64.b64encode((ROOT/name).read_bytes()).decode()} for name in RUNTIME}}
 # JSON is carried as inert base64, never interpolated into shell source.
 encoded=base64.b64encode(json.dumps(bundle).encode()).decode()
 expression="json_decode(base64_decode('"+encoded+"'),true,64,JSON_THROW_ON_ERROR)"
 return (ROOT/'diagnostics/oauth_prepare.template.php').read_text().replace('__OAUTH_BUNDLE__',expression)

if __name__=='__main__':
 parser=argparse.ArgumentParser();parser.add_argument('--output',required=True,type=pathlib.Path);args=parser.parse_args()
 with args.output.open('x') as out:out.write(build())
 args.output.chmod(0o600)
 print('Preparador local creado; no se ejecutó ni se conectó al VPS. SHA-256: '+hashlib.sha256(args.output.read_bytes()).hexdigest())
