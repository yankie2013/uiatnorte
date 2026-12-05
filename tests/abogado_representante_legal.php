<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Repositories/AbogadoRepository.php';
require dirname(__DIR__).'/app/Services/AbogadoService.php';
// Execute the repository queries against isolated fixtures, adapting MySQL-only syntax.
class AbogadoRepresentativeFixture extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (str_contains($query,'information_schema.tables')) $query='SELECT COUNT(*) FROM sqlite_master WHERE name=?';
        $query=str_replace("GROUP_CONCAT(DISTINCT rol ORDER BY rol SEPARATOR ', ')", 'GROUP_CONCAT(DISTINCT rol)', $query);
        $query=preg_replace('/ LIMIT 1$/', '', $query);
        return parent::prepare($query,$options);
    }
}
$pdo=new AbogadoRepresentativeFixture('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('CONCAT',static fn(...$args)=>implode('',$args));
$pdo->exec('CREATE TABLE personas(id INTEGER PRIMARY KEY,nombres TEXT,apellido_paterno TEXT,apellido_materno TEXT)');
$pdo->exec("INSERT INTO personas VALUES (1,'Representante','Prueba',''),(2,'Conductor','Prueba',''),(3,'Propietario','Natural',''),(4,'Otro','Expediente',''),(5,'Familiar','Prueba','')");
$pdo->exec('CREATE TABLE involucrados_personas_activos(accidente_id INTEGER,persona_id INTEGER,rol_id INTEGER)');
$pdo->exec('CREATE TABLE participacion_persona(Id INTEGER,Nombre TEXT)');
$pdo->exec("INSERT INTO participacion_persona VALUES(1,'Conductor')");
$pdo->exec('INSERT INTO involucrados_personas_activos VALUES(50,2,1)');
$pdo->exec('CREATE TABLE propietario_vehiculo_activos(accidente_id INTEGER,tipo_propietario TEXT,propietario_persona_id INTEGER,representante_persona_id INTEGER,razon_social TEXT)');
$pdo->exec("INSERT INTO propietario_vehiculo_activos VALUES (50,'JURIDICA',NULL,1,'Empresa Prueba SAC'),(50,'JURIDICA',NULL,1,'Empresa Prueba SAC'),(50,'NATURAL',3,NULL,NULL),(51,'JURIDICA',NULL,4,'Otra empresa')");
$pdo->exec('CREATE TABLE familiar_fallecido_activos(accidente_id INTEGER,familiar_persona_id INTEGER)');
$pdo->exec('INSERT INTO familiar_fallecido_activos VALUES(50,5)');
$pdo->exec('CREATE TABLE abogados(id INTEGER PRIMARY KEY AUTOINCREMENT,persona_id INTEGER,accidente_id INTEGER,nombres TEXT,apellido_paterno TEXT,apellido_materno TEXT,colegiatura TEXT,registro TEXT,casilla_electronica TEXT,domicilio_procesal TEXT,celular TEXT,email TEXT,creado_en TEXT,actualizado_en TEXT)');
$pdo->exec('CREATE VIEW abogados_activos AS SELECT * FROM abogados');
$repository=new App\Repositories\AbogadoRepository($pdo);$service=new App\Services\AbogadoService($repository);
$options=$repository->personaOptionsByAccidente(50);$byId=array_column($options,null,'id');
if(count($options)!==4||!isset($byId[1],$byId[2],$byId[3],$byId[5])||isset($byId[4]))throw new RuntimeException('Missing, duplicated or wrong-case options.');
if(!str_contains($byId[1]['roles'],'Representante legal de Empresa Prueba SAC'))throw new RuntimeException('Missing representative/company label.');
$payload=['accidente_id'=>50,'persona_id'=>1,'nombres'=>'Abogado','apellido_paterno'=>'Prueba','colegiatura'=>'CAL'];
$id=$service->create($payload);$detail=$service->detalle($id);
if((int)$detail['persona_id']!==1||!str_contains($detail['condicion_representado'],'Representante legal de Empresa Prueba SAC'))throw new RuntimeException('Representative attorney cannot be saved or displayed.');
if(!str_contains($service->listado(50)[0]['condicion_representado'],'Empresa Prueba SAC'))throw new RuntimeException('List lost represented company.');
$payload['persona_id']=4;
try{$service->create($payload);throw new RuntimeException('Wrong-case representative accepted.');}catch(InvalidArgumentException $expected){}
echo "PASS: legal representative and company in selector, deduplication, other roles, attorney save/detail/list and wrong-case rejection.\n";
