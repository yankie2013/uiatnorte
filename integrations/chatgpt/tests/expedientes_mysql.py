#!/usr/bin/env python3
"""Own, disposable MySQL daemon. Never connects to an existing socket or reads app config."""
import argparse,json,os,pathlib,secrets,socket,subprocess,tempfile,time
parser=argparse.ArgumentParser()
parser.add_argument('--isolated-local',action='store_true',required=True)
parser.add_argument('--mysqld',default='/Applications/MAMP/Library/bin/mysql80/bin/mysqld')
args=parser.parse_args()
root=pathlib.Path(__file__).resolve().parents[3]
php='/Applications/MAMP/bin/php/php8.3.30/bin/php'
mysqld=pathlib.Path(args.mysqld).resolve();mysql=mysqld.with_name('mysql')
env={k:v for k,v in os.environ.items() if not k.startswith(('UIAT_','FIXTURE_','MYSQL'))}
with tempfile.TemporaryDirectory(prefix='uiat-mcp-mysql-',dir='/private/tmp') as tmp:
    base=pathlib.Path(tmp);data=base/'data';log=base/'daemon.log';sock=base/'mysql.sock'
    with socket.socket() as reservation:
        reservation.bind(('127.0.0.1',0));port=reservation.getsockname()[1]
    subprocess.run([str(mysqld),'--no-defaults','--initialize-insecure',f'--basedir={mysqld.parent.parent}',f'--datadir={data}',f'--log-error={log}'],check=True,env=env,capture_output=True)
    proc=subprocess.Popen([str(mysqld),'--no-defaults',f'--basedir={mysqld.parent.parent}',f'--datadir={data}',f'--socket={sock}',f'--port={port}','--bind-address=127.0.0.1','--mysqlx=0',f'--pid-file={base}/pid',f'--log-error={log}',f'--secure-file-priv={base}'],env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    def sql(text):
        result=subprocess.run([str(mysql),'--no-defaults',f'--socket={sock}','--user=root','--batch'],input=text,text=True,env=env,capture_output=True)
        if result.returncode:raise RuntimeError(result.stderr)
        return result.stdout
    try:
        deadline=time.monotonic()+45
        while True:
            if proc.poll() is not None:raise RuntimeError(log.read_text())
            try:sql('SELECT 1;');break
            except RuntimeError:
                if time.monotonic()>deadline:raise
                time.sleep(.2)
        print(f'MySQL aislado en puerto loopback {port}; datos y socket temporales.',flush=True)
        name='uiat_cases_test_'+secrets.token_hex(6);user=name+'_r';password=secrets.token_hex(24)
        fixtures='\n'.join((root/'integrations/chatgpt/tests'/f).read_text() for f in ['office_fixture.sql','search_fixture.sql','expedientes_fixture.sql'])
        sql(f'CREATE DATABASE `{name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; USE `{name}`;\n'+fixtures+f"\nCREATE USER '{user}'@'127.0.0.1' IDENTIFIED BY '{password}'; GRANT SELECT ON `{name}`.* TO '{user}'@'127.0.0.1';")
        config={'dsn':f'mysql:host=127.0.0.1;port={port};dbname={name};charset=utf8mb4','user':user,'password':password}
        subprocess.run([php,str(root/'integrations/chatgpt/tests/expedientes_queries.php'),'--mysql-ficticio'],input=json.dumps(config),text=True,check=True,env=env,cwd=root)
        api_env=env|{'UIAT_TEST_PORT':str(port),'UIAT_TEST_ADMIN_USER':'root','UIAT_TEST_ADMIN_PASSWORD':''}
        # The historical harness defaults an empty password to "root". Set that only in our temporary daemon.
        sql("ALTER USER 'root'@'localhost' IDENTIFIED BY 'root';")
        api_env['UIAT_TEST_ADMIN_PASSWORD']='root'
        subprocess.run([php,str(root/'tests/read_api_mysql.php'),'--isolated-local'],check=True,env=api_env,cwd=root)
        subprocess.run(['python3',str(root/'tests/read_api_https.py'),'--isolated-local'],check=True,env=api_env,cwd=root)
    finally:
        proc.terminate()
        try:proc.wait(timeout=20)
        except subprocess.TimeoutExpired:proc.kill();proc.wait()
        print('Instancia temporal detenida; datadir, usuarios y bases ficticias se eliminan. No se usó MAMP activo.',flush=True)
