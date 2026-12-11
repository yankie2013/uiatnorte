#!/usr/bin/env python3
"""Diagnostic privacy and read-only tests, using only a disposable synthetic database."""
import datetime,hashlib,importlib.util,json,pathlib,sqlite3,tempfile,time
path=pathlib.Path(__file__).resolve().parents[1]/'diagnostics/oauth_readonly.py'
spec=importlib.util.spec_from_file_location('diagnostic',path);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
with tempfile.TemporaryDirectory() as tmp:
 root=pathlib.Path(tmp);db=root/'fixture.sqlite';log=root/'audit.jsonl';now=int(time.time())
 with sqlite3.connect(db) as c:
  c.executescript('CREATE TABLE access_tokens(id TEXT,family_id TEXT,expires INT,family_expiry INT,revoked INT);CREATE TABLE refresh_tokens(access_id TEXT,expires INT,revoked INT);')
  c.executemany('INSERT INTO access_tokens VALUES(?,?,?,?,?)',[('SECRET-A','SECRET-FAMILY',now+60,now+3600,0),('SECRET-B','SECRET-OTHER',now-60,now-60,0),('SECRET-C','SECRET-NOREFRESH',now+60,now+3600,0)])
  c.executemany('INSERT INTO refresh_tokens VALUES(?,?,?)',[('SECRET-A',now+3600,0),('SECRET-B',now-60,1)])
 log.write_text(json.dumps({'fecha':datetime.datetime.now(datetime.timezone.utc).isoformat(),'operacion':'oauth/token','estado':200,'usuario_id':'SECRET-USER','grant':'SECRET-UNKNOWN','error':'SECRET-TOKEN'})+'\n')
 before={p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in root.iterdir()}
 state=m.inspect_state(db);audit=m.inspect_audit(log)
 assert state['familias_total']==3 and state['familias_con_refresh_vigente_segun_estado']==1
 assert state['familias_sin_refresh_historico']==1 and state['refresh_revocados']==1
 assert 'SECRET-' not in json.dumps([state,audit])
 assert before=={p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in root.iterdir()}
 wal=root/'fixture.sqlite-wal';wal.write_bytes(b'fixture')
 assert not m.inspect_state(db)['disponible']
 assert m.inspect_state(root/'absent.sqlite')=={'disponible':False}
 print('8 comprobaciones de diagnóstico: agregación, anonimización, integridad, WAL y ausencia; solo fixtures.')
