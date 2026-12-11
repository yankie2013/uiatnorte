#!/usr/bin/env python3
"""Existing storage compatibility; deserialize stable bytes in memory, never open live SQLite."""
import json,pathlib,sqlite3,time


def inspect_storage(root='/var/lib/uiat-chatgpt-connector'):
    root=pathlib.Path(root);path=root/'oauth.sqlite';audit=root/'audit.jsonl'
    if not path.is_file() or not audit.is_file() or path.is_symlink() or audit.is_symlink():
        return {'ok':False}
    journals=[pathlib.Path(str(path)+suffix) for suffix in ('-wal','-journal')]
    busy=lambda:any(p.exists() and p.stat().st_size for p in journals)
    before=path.stat()
    if busy() or before.st_size>64*1024*1024:
        return {'ok':False}
    image=path.read_bytes();after=path.stat()
    if busy() or (before.st_size,before.st_mtime_ns)!=(after.st_size,after.st_mtime_ns) or image!=path.read_bytes():
        return {'ok':False}
    db=sqlite3.connect(':memory:')
    try:
        if not hasattr(db,'deserialize'):
            return {'ok':False}
        db.deserialize(image)
        db.set_authorizer(lambda action,*args:sqlite3.SQLITE_OK if action in (sqlite3.SQLITE_SELECT,sqlite3.SQLITE_READ,sqlite3.SQLITE_FUNCTION) else sqlite3.SQLITE_DENY)
        columns={'auth_codes':['id','user_id','version','expires','revoked'],'access_tokens':['id','user_id','version','client','resource','expires','family_expiry','family_id','token_hash','revoked'],'refresh_tokens':['id','access_id','expires','token_hash','revoked'],'budgets':['bucket','window','count']}
        for table,names in columns.items():
            db.execute('SELECT '+','.join(names)+' FROM '+table+' WHERE 1=0')
        pending=db.execute('SELECT COUNT(*) FROM auth_codes WHERE revoked=0 AND expires>?',(int(time.time()),)).fetchone()[0]
    finally:
        db.close()
    sample=0
    with audit.open('rb') as stream:
        size=audit.stat().st_size
        offset=max(0,size-65536);stream.seek(offset)
        if offset:stream.readline()
        for raw in stream:
            if not raw.endswith(b'\n'):
                return {'ok':False}
            row=json.loads(raw)
            if not isinstance(row,dict) or not all(key in row for key in ('fecha','solicitud','operacion','estado')):
                return {'ok':False}
            sample+=1
    return {'ok':True,'tablas_oauth':4,'sin_migracion_sqlite':True,'auditoria_jsonl_muestra_valida':True,'auditoria_registros_muestra':sample,'limite_muestra_bytes':65536,'codigos_vigentes_sin_revocar':pending,'escrituras_en_estado_o_auditoria':False}


if __name__=='__main__':
    try:
        result=inspect_storage()
    except (OSError,sqlite3.Error,ValueError,TypeError):
        result={'ok':False}
    print(json.dumps(result,ensure_ascii=False))
