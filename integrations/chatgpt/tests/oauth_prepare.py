#!/usr/bin/env python3
"""Preparation helper rehearsal: private fake backups and in-memory storage, no VPS."""
import hashlib,importlib.util,json,pathlib,sqlite3,subprocess,tempfile
ROOT=pathlib.Path(__file__).resolve().parents[1]
PHP='/Applications/MAMP/bin/php/php8.3.30/bin/php'
def load(name,path):
 spec=importlib.util.spec_from_file_location(name,path);module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module);return module
builder=load('builder',ROOT/'release/build_oauth_prepare.py');storage=load('storage',ROOT/'diagnostics/oauth_storage_readonly.py')
with tempfile.TemporaryDirectory(prefix='uiat-oauth-preparation-') as temp:
 root=pathlib.Path(temp);source=root/'source';(source/'src').mkdir(parents=True);backups=root/'backups';backups.mkdir(mode=0o700)
 old={}
 for name in builder.RUNTIME:
  path=source/name;path.write_text('<?php // fictional '+name+'\n');path.chmod(0o640);old[name]=hashlib.sha256(path.read_bytes()).hexdigest()
 helper=root/'prepare.php';helper.write_text(builder.build())
 subprocess.run([PHP,'-l',str(helper)],check=True,capture_output=True)
 test=root/'test.php';test.write_text("<?php define('UIAT_OAUTH_PREPARE_TEST',true);require "+json.dumps(str(helper))+";$folder=opBackup("+json.dumps(str(source))+','+json.dumps(str(backups))+',json_decode('+json.dumps(json.dumps(old))+",true),[]);echo $folder;")
 result=subprocess.run([PHP,str(test)],check=True,capture_output=True,text=True);folder=pathlib.Path(result.stdout)
 assert folder.is_dir() and folder.stat().st_mode&0o777==0o700
 meta=json.loads((folder/'metadata.json').read_text());assert len(meta['archivos'])==4
 for name,digest in old.items():
  assert hashlib.sha256((source/name).read_bytes()).hexdigest()==digest
  assert hashlib.sha256((folder/pathlib.Path(name).name).read_bytes()).hexdigest()==digest
  assert (folder/pathlib.Path(name).name).stat().st_mode&0o777==0o640
 assert (folder/'VERIFICADO').is_file()
 image=root/'state';image.mkdir(mode=0o700);db=image/'oauth.sqlite';audit=image/'audit.jsonl'
 columns={'auth_codes':'id,user_id,version,expires,revoked','access_tokens':'id,user_id,version,client,resource,expires,family_expiry,family_id,token_hash,revoked','refresh_tokens':'id,access_id,expires,token_hash,revoked','budgets':'bucket,window,count'}
 with sqlite3.connect(db) as c:
  for name,names in columns.items():c.execute('CREATE TABLE '+name+'('+','.join(n+' TEXT' for n in names.split(','))+')')
 audit.write_text(json.dumps({'fecha':'2026-12-10','solicitud':'fixture','usuario_id':None,'operacion':'oauth/token','estado':200})+'\n')
 before={p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in image.iterdir()}
 assert storage.inspect_storage(image)['ok']
 assert before=={p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in image.iterdir()}
 (image/'oauth.sqlite-wal').write_bytes(b'fixture');assert not storage.inspect_storage(image)['ok']
 text=helper.read_text();assert 'rename(' not in text and 'GRANT SELECT' not in text and 'respondToAccessTokenRequest' not in text
 print('Preparación ensayada: respaldo de cuatro fixtures, hashes, metadatos, activos intactos, esquema/JSONL, ausencia de escrituras en estado y rechazo WAL. Lint del preparador correcto.')
