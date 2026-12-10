#!/usr/bin/env python3
"""Verify stage-1 changes plus unchanged v6 provenance; no bootstrap or database access."""
import hashlib,json,pathlib
root=pathlib.Path(__file__).resolve().parents[1]
manifest=json.loads((root/'release/etapa1-manifest.json').read_text())
base_path=root/'release/v6-manifest.json'
if hashlib.sha256(base_path.read_bytes()).hexdigest()!=manifest['base_manifest_sha256']:
    raise SystemExit('Manifiesto histórico v6 alterado')
base=json.loads(base_path.read_text());expected=dict(base['files']);expected.update(base.get('test_only_overrides',{}))
for name,record in manifest.get('preexisting_deviations',{}).items():
    if expected.get(name)!=record['historical_sha256']:raise SystemExit('Referencia histórica inconsistente: '+name)
    expected[name]=record['baseline_sha256']
expected.update(manifest['files'])
expected['release/corregir-necropsia-fiel-uiat-v6.py']=base['installer_sha256']
failed=[]
for name,digest in expected.items():
    p=root/name
    if not p.is_file() or hashlib.sha256(p.read_bytes()).hexdigest()!=digest:failed.append(name)
if failed:raise SystemExit('Integridad incorrecta: '+', '.join(failed))
print(f'OK: {len(expected)} archivos verificados; etapa 1, cambios declarados y desviaciones previas identificadas. Verificación local; no ejecuta despliegues.')
