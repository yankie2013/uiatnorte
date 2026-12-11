#!/usr/bin/env python3
"""Administrative diagnostic. Fixed aggregate SELECTs; no bootstrap, secrets or token output."""
import collections, datetime, hashlib, json, pathlib, sqlite3, time


def inspect_state(path):
    path = pathlib.Path(path)
    if not path.is_file():
        return {'disponible': False}
    # Read a stable image into memory. Never let SQLite open the live file or create SHM/journals.
    # Refuse active journals/WAL and files that change across the two reads.
    def journal_present():
        return any(p.exists() and p.stat().st_size for p in (pathlib.Path(str(path)+'-wal'), pathlib.Path(str(path)+'-journal')))
    if journal_present():
        return {'disponible': False, 'motivo': 'WAL/journal presente; reintentar cuando no haya transacción activa'}
    if path.stat().st_size > 64*1024*1024:
        return {'disponible': False, 'motivo': 'Estado mayor de 64 MiB; requiere otro procedimiento de lectura'}
    before = path.stat()
    image = path.read_bytes()
    after = path.stat()
    if journal_present() or (before.st_size,before.st_mtime_ns)!=(after.st_size,after.st_mtime_ns) or image!=path.read_bytes():
        return {'disponible': False, 'motivo': 'Estado modificado durante lectura; reintentar'}
    db = sqlite3.connect(':memory:')
    if not hasattr(db, 'deserialize'):
        db.close()
        return {'disponible': False, 'motivo': 'Python sin deserialize; no se abre la base activa como alternativa'}
    db.deserialize(image)
    try:
        db.set_authorizer(lambda action, *args: sqlite3.SQLITE_OK if action in (sqlite3.SQLITE_SELECT, sqlite3.SQLITE_READ, sqlite3.SQLITE_FUNCTION) else sqlite3.SQLITE_DENY)
        now = int(time.time())
        scalar = lambda sql, args=(): db.execute(sql, args).fetchone()[0]
        return {
            'disponible': True,
            'familias_total': scalar('SELECT COUNT(DISTINCT family_id) FROM access_tokens'),
            'familias_con_refresh_historico': scalar('SELECT COUNT(DISTINCT a.family_id) FROM access_tokens a JOIN refresh_tokens r ON r.access_id=a.id'),
            'familias_con_refresh_vigente_segun_estado': scalar('SELECT COUNT(DISTINCT a.family_id) FROM access_tokens a JOIN refresh_tokens r ON r.access_id=a.id WHERE r.revoked=0 AND r.expires>? AND a.family_expiry>?', (now, now)),
            'familias_sin_refresh_historico': scalar('SELECT COUNT(DISTINCT a.family_id) FROM access_tokens a WHERE NOT EXISTS (SELECT 1 FROM refresh_tokens r JOIN access_tokens x ON x.id=r.access_id WHERE x.family_id=a.family_id)'),
            'familias_limite_absoluto_vencido': scalar('SELECT COUNT(DISTINCT family_id) FROM access_tokens WHERE family_expiry<=?', (now,)),
            'access_no_revocados_no_expirados': scalar('SELECT COUNT(*) FROM access_tokens WHERE revoked=0 AND expires>?', (now,)),
            'refresh_revocados': scalar('SELECT COUNT(*) FROM refresh_tokens WHERE revoked=1'),
            'refresh_expirados_no_revocados': scalar('SELECT COUNT(*) FROM refresh_tokens WHERE revoked=0 AND expires<=?', (now,)),
            'alcances_exactos': 'No almacenados en este esquema. La existencia de refresh demuestra emisión offline según el código revisado; ausencia no demuestra causa.',
            'motivos_historicos': 'No almacenados. revoked=1 también representa rotación normal, no necesariamente un incidente.',
            'vigencia': 'Temporal y revocación del estado OAuth; no se consultan usuarios ni auth_version en la base policial.'
        }
    finally:
        db.close()


def inspect_audit(path):
    if not pathlib.Path(path).is_file():
        return {'disponible': False}
    counts = collections.Counter()
    minimum = datetime.datetime.now(datetime.timezone.utc) - datetime.timedelta(days=7)
    for file in sorted(pathlib.Path(path).parent.glob(pathlib.Path(path).name+'*')):
        # Only plain JSONL files, including uncompressed rotations. Never print line contents.
        if not file.is_file() or file.suffix == '.gz':
            continue
        try:
            with file.open() as stream:
                for raw in stream:
                    try:
                        row = json.loads(raw)
                        when = datetime.datetime.fromisoformat(row.get('fecha','')).astimezone(datetime.timezone.utc)
                        if when < minimum:
                            continue
                        operation = row.get('operacion')
                        if operation not in ('oauth/token','oauth/rechazo','oauth/revoke','tools/call'):
                            continue
                        status = row.get('estado')
                        if type(status) is not int or status not in (200,202,400,401,403,429,500,503):
                            status = 'otro'
                        grant = row.get('grant')
                        if grant not in ('authorization_code','refresh_token','other'):
                            grant = 'no_registrado'
                        outcome = row.get('resultado')
                        if outcome not in ('completed','validated_before_commit','rejected','security_revocation'):
                            outcome = 'no_registrado'
                        error = row.get('error')
                        if error not in ('invalid_grant','invalid_client','invalid_request','invalid_scope','unsupported_grant_type','temporarily_unavailable','server_error','access_denied','other'):
                            error = 'no_registrado'
                        reason = row.get('motivo')
                        if reason not in ('refresh_unknown','refresh_reuse_or_revoked','family_expired','refresh_expired','user_invalidated'):
                            reason = 'no_registrado'
                        offline=row.get('offline_access')
                        offline='concedido' if offline is True else ('no_concedido' if offline is False else 'no_registrado')
                        counts[(operation,str(status),grant,outcome,error,reason,offline)] += 1
                    except (ValueError,TypeError,AttributeError):
                        counts[('linea_no_interpretable','otro','no_registrado','no_registrado','no_registrado','no_registrado','no_registrado')] += 1
        except PermissionError:
            return {'disponible': False}
    return {'disponible': True, 'ventana_dias': 7, 'agregados': [dict(zip(('operacion','http','grant','resultado','error','motivo','offline_access'), key), cantidad=value) for key,value in sorted(counts.items())], 'limite': 'La auditoría histórica no separa grants ni códigos OAuth. Un evento 202 es intento, no éxito. Las rotaciones .gz no se leen.'}


def main():
    result = {'consultado_en': datetime.datetime.now(datetime.timezone.utc).isoformat()}
    for name, fn, path in [('estado',inspect_state,'/var/lib/uiat-chatgpt-connector/oauth.sqlite'),('auditoria',inspect_audit,'/var/lib/uiat-chatgpt-connector/audit.jsonl')]:
        try:
            result[name] = fn(path)
        except (OSError,sqlite3.Error):
            result[name] = {'disponible': False, 'motivo': 'No se pudo leer el esquema o archivo; no se imprimen detalles internos'}
    result['fuentes'] = {}
    for name in ('OAuthCore.php','RuntimeDefinition.php','HttpKernel.php'):
        try:
            result['fuentes'][name] = hashlib.sha256(pathlib.Path('/opt/uiat-chatgpt-connector/src',name).read_bytes()).hexdigest()
        except OSError:
            result['fuentes'][name] = 'no_disponible'
    print(json.dumps(result,ensure_ascii=False,indent=2))


if __name__ == '__main__':
    main()
