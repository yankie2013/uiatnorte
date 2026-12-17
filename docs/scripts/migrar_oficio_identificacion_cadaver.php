<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$options=getopt('',['database:','apply']);require dirname(__DIR__,2).'/bootstrap/app.php';
$p=App\Database\Database::connection();$db=(string)$p->query('SELECT DATABASE()')->fetchColumn();
if(($options['database']??'')!==$db){fwrite(STDERR,"Confirme --database=NOMBRE_REAL.\n");exit(2);}
if(!isset($options['apply'])){echo "PLAN: tabla de datos de identificación y categoría Solicitar/Identificación de cadáver si no existe. No modifica oficios existentes.\n";exit;}
$p->exec('CREATE TABLE IF NOT EXISTS oficio_identificacion_cadaver (oficio_id INT NOT NULL PRIMARY KEY, datos LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$p->exec('SET @rbac_migration=1');$p->beginTransaction();
try{
    $p->exec("INSERT INTO oficio_entidad (tipo,categoria,nombre,siglas,direccion,telefono,correo,pagina_web,creado_en,actualizado_en)
        SELECT 'PUBLICA','SALUD','UNIDAD DE TANATOLOGÍA FORENSE - LIMA','UTANFOR','','','','',NOW(),NOW()
        WHERE NOT EXISTS(SELECT 1 FROM oficio_entidad WHERE UPPER(COALESCE(siglas,'')) LIKE '%UTANFOR%' OR UPPER(nombre) LIKE '%TANATOLOG%')");
    $p->exec("INSERT INTO oficio_asunto(entidad_id,tipo,nombre,detalle,orden,activo,creado_en,actualizado_en)
        SELECT e.id,'SOLICITAR','Identificación de cadáver','Identificación plena de cadáver, por motivo que se indica.',0,1,NOW(),NOW()
        FROM oficio_entidad e WHERE (UPPER(COALESCE(e.siglas,'')) LIKE '%UTANFOR%' OR UPPER(e.nombre) LIKE '%TANATOLOG%')
        AND NOT EXISTS(SELECT 1 FROM oficio_asunto a WHERE a.tipo='SOLICITAR' AND a.nombre LIKE '%Identifica%cad%ver%') LIMIT 1");
    $p->commit();echo "Identificación de cadáver: almacenamiento y categoría disponibles, sin alterar oficios existentes.\n";
}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}finally{$p->exec('SET @rbac_migration=0');}
