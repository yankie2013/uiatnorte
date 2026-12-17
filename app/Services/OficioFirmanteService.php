<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use App\Database\Database;
use App\Support\Access;
use InvalidArgumentException;

final class OficioFirmanteService
{
    public function __construct(private PDO $pdo){}
    public static function canManage():bool{return in_array(Access::role(),['admin','jefe_emi','secretaria','administracion'],true);}
    public function available():bool{return (bool)$this->pdo->query("SHOW TABLES LIKE 'oficio_firmantes'")->fetchColumn();}
    public function all():array{return $this->available()?self::distinctOfficials($this->pdo->query('SELECT * FROM oficio_firmantes WHERE eliminado_en IS NULL ORDER BY vigente_desde DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC)):[];}
    private static function key(array $row):string{return preg_replace('/[^A-Z0-9]/','',strtoupper((string)$row['cip'])) ?: 'id:'.($row['id']??'nuevo');}
    private static function distinctOfficials(array $rows):array{$result=[];$seen=[];foreach($rows as $row){$key=self::key($row);if(isset($seen[$key]))continue;$seen[$key]=true;$result[]=$row;}return $result;}
    private function versions(array $row):array{return array_values(array_filter($this->pdo->query('SELECT * FROM oficio_firmantes WHERE eliminado_en IS NULL FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC),fn($candidate)=>self::key($candidate)===self::key($row)));}
    public function find(int $id):array{$s=$this->pdo->prepare('SELECT * FROM oficio_firmantes WHERE id=?');$s->execute([$id]);return $s->fetch(PDO::FETCH_ASSOC)?:[];}
    public function activeForDate(string $date):array
    {
        if(!$this->available())return [];
        $s=$this->pdo->prepare('SELECT * FROM oficio_firmantes WHERE activo=1 AND eliminado_en IS NULL AND vigente_desde<=? AND (vigente_hasta IS NULL OR vigente_hasta>=?) ORDER BY vigente_desde DESC,id DESC');
        $s->execute([$date,$date]);return self::distinctOfficials($s->fetchAll(PDO::FETCH_ASSOC));
    }
    public function current(string $date):array {return $this->activeForDate($date)[0]??[];}
    public function changeStatus(int $id,bool $active,string $reason=''):void
    {
        if(!Access::admin())throw new \RuntimeException('Solo el administrador puede activar o inactivar oficiales.');
        $reason=trim($reason);
        if((!$active&&$reason==='')||mb_strlen($reason)>500)throw new InvalidArgumentException('Indica el motivo de inactivación (máximo 500 caracteres).');
        PeritajePendienteVehiculo::transaction($this->pdo,function()use($id,$active,$reason):void{
            $row=$this->find($id);if(!$row||!empty($row['eliminado_en']))throw new InvalidArgumentException('Oficial no disponible.');
            foreach($this->versions($row) as $version)$this->pdo->prepare('UPDATE oficio_firmantes SET activo=?,motivo_inactivo=?,estado_actualizado_en=NOW(),estado_actualizado_por=? WHERE id=?')->execute([$active?1:0,$active?null:$reason,Access::id(),$version['id']]);
            $this->event($id,$active?'activar':'inactivar',$reason);
        });
    }
    public function delete(int $id):void
    {
        if(!Access::admin())throw new \RuntimeException('Solo el administrador puede eliminar oficiales.');
        PeritajePendienteVehiculo::transaction($this->pdo,function()use($id):void{
            $row=$this->find($id);if(!$row||!empty($row['eliminado_en']))throw new InvalidArgumentException('Oficial no disponible.');
            foreach($this->versions($row) as $version)$this->pdo->prepare('UPDATE oficio_firmantes SET activo=0,eliminado_en=NOW(),eliminado_por=? WHERE id=?')->execute([Access::id(),$version['id']]);
            $this->event($id,'eliminar','Retirado del catálogo; se conservan firmas de oficios anteriores.');
        });
    }
    private function event(int $id,string $action,string $reason):void
    {
        $this->pdo->prepare('INSERT INTO oficio_firmante_eventos(firmante_id,usuario_id,accion,motivo) VALUES (?,?,?,?)')->execute([$id,Access::id(),$action,$reason?:null]);
    }
    public static function snapshot(array $row):array
    {
        return array_intersect_key($row,array_flip(['id','nombre','grado','cip','cargo','unidad','vigente_desde','vigente_hasta','firma_archivo','sello_archivo']));
    }
    public function forInput(array $input,?array $existing=null):array
    {
        if(!$this->available())return [];
        $date=substr((string)($input['fecha_emision']??''),0,10);$id=(int)($input['oficio_firmante_id']??0);
        if($existing&&(!$id||$id===(int)($existing['id']??0))&&$existing['vigente_desde']<=$date&&(empty($existing['vigente_hasta'])||$existing['vigente_hasta']>=$date))return $existing;
        $row=$id?$this->find($id):$this->current($date);
        if(!$row)throw new InvalidArgumentException('Selecciona o registra un oficial activo para esta fecha.');
        if(empty($row['activo'])||!empty($row['eliminado_en']))throw new InvalidArgumentException('El oficial seleccionado está inactivo o fue eliminado. Selecciona otro firmante.');
        if($row['vigente_desde']>$date||(!empty($row['vigente_hasta'])&&$row['vigente_hasta']<$date))throw new InvalidArgumentException('La vigencia del jefe no corresponde a la fecha del oficio. Actualiza el firmante.');
        return self::snapshot($row);
    }
    public static function path(string $relative):string
    {
        if(!preg_match('~^(?:plantillas/firmas|storage/oficio-firmas)/[a-zA-Z0-9_.-]+\.(?:png|jpe?g)$~D',$relative))throw new InvalidArgumentException('Archivo de firma no válido.');
        $path=dirname(__DIR__,2).'/'.$relative;if(!is_file($path))throw new InvalidArgumentException('El archivo de firma ya no está disponible.');return $path;
    }
    public static function storeImage(string $bytes):string
    {
        if(strlen($bytes)>5*1024*1024)throw new InvalidArgumentException('La imagen admite hasta 5 MB.');
        $size=@getimagesizefromstring($bytes);if(!$size||!in_array($size[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true)||$size[0]>6000||$size[1]>6000)throw new InvalidArgumentException('Utiliza una imagen PNG o JPG de hasta 6000 píxeles.');
        $dir=dirname(__DIR__,2).'/storage/oficio-firmas';if(!is_dir($dir)&&!mkdir($dir,0750,true))throw new \RuntimeException('No se pudo preparar la carpeta de firmas.');
        file_put_contents($dir.'/.htaccess',"Require all denied\n");
        $name=hash('sha256',$bytes).($size[2]===IMAGETYPE_PNG?'.png':'.jpg');$path=$dir.'/'.$name;
        if(!file_exists($path)&&file_put_contents($path,$bytes,LOCK_EX)===false)throw new \RuntimeException('No se pudo guardar la imagen.');chmod($path,0640);return 'storage/oficio-firmas/'.$name;
    }
    public function save(array $input,?array $upload=null):int
    {
        if(!self::canManage())throw new \RuntimeException('Solo los responsables de la unidad y Secretaría pueden configurar la firma compartida.');
        $data=[];foreach(['nombre'=>160,'grado'=>100,'cip'=>40,'cargo'=>240,'unidad'=>160] as $key=>$max){$v=trim((string)($input[$key]??''));if($v===''||mb_strlen($v)>$max)throw new InvalidArgumentException('Completa '.$key.' (máximo '.$max.' caracteres).');$data[$key]=$v;}
        foreach(['vigente_desde','vigente_hasta'] as $key){$v=trim((string)($input[$key]??''));$date=$v!==''?\DateTimeImmutable::createFromFormat('!Y-m-d',$v):false;if(($key==='vigente_desde'||$v!=='')&&(!$date||$date->format('Y-m-d')!==$v))throw new InvalidArgumentException('La fecha de vigencia no es válida.');$data[$key]=$v!==''?$v:null;}
        if($data['vigente_hasta']&&$data['vigente_hasta']<$data['vigente_desde'])throw new InvalidArgumentException('La fecha final debe ser posterior al inicio.');
        $previous=!empty($input['anterior_id'])?$this->find((int)$input['anterior_id']):[];
        foreach(['firma_archivo','sello_archivo'] as $field)$data[$field]=$previous[$field]??($field==='sello_archivo'?'plantillas/firmas/sello_unidad.png':'');
        if($upload&&($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){if($upload['error']!==UPLOAD_ERR_OK||!is_uploaded_file($upload['tmp_name']))throw new InvalidArgumentException('No se pudo recibir la imagen.');$data['firma_archivo']=self::storeImage(file_get_contents($upload['tmp_name']));}
        if(!empty($input['imagen_extraida'])){self::path((string)$input['imagen_extraida']);$allowed=$_SESSION['oficio_firma_extraidas']??[];if(!in_array($input['imagen_extraida'],$allowed,true))throw new InvalidArgumentException('Extrae primero la imagen del Word.');$data['firma_archivo']=$input['imagen_extraida'];}
        if($previous&&($previous['nombre']!==$data['nombre']||$previous['cip']!==$data['cip'])&&$data['firma_archivo']===$previous['firma_archivo'])throw new InvalidArgumentException('Carga la firma del nuevo jefe; no se reutiliza la firma de otra persona.');
        if($data['firma_archivo']==='')throw new InvalidArgumentException('Carga la firma escaneada o selecciona una imagen del Word.');
        self::path($data['firma_archivo']);self::path($data['sello_archivo']);
        return PeritajePendienteVehiculo::transaction($this->pdo,function()use($data):int{
            $active=1;$reason=null;
            foreach($this->pdo->query('SELECT * FROM oficio_firmantes ORDER BY id DESC FOR UPDATE')->fetchAll(PDO::FETCH_ASSOC) as $registered){
                if(self::key($registered)!==self::key($data))continue;
                if(!empty($registered['eliminado_en'])&&!Access::admin())throw new InvalidArgumentException('Este oficial fue retirado del catálogo. Un administrador debe registrarlo nuevamente.');
                if(empty($registered['eliminado_en'])){$active=(int)$registered['activo'];$reason=$registered['motivo_inactivo'];}break;
            }
            $s=$this->pdo->prepare('INSERT INTO oficio_firmantes(nombre,grado,cip,cargo,unidad,vigente_desde,vigente_hasta,firma_archivo,sello_archivo,creado_por,activo,motivo_inactivo) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');$s->execute([...array_values($data),Access::id(),$active,$reason]);$id=(int)$this->pdo->lastInsertId();$this->event($id,'registrar','Registro de oficial o nueva vigencia.');return $id;
        });
    }
    public static function extractWord(array $upload):array
    {
        if(!self::canManage())throw new \RuntimeException('No tienes permisos para configurar la firma.');
        if(($upload['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($upload['tmp_name'])||$upload['size']>15*1024*1024)throw new InvalidArgumentException('Selecciona un Word DOCX de hasta 15 MB.');
        $z=new \ZipArchive();if($z->open($upload['tmp_name'])!==true||$z->locateName('word/document.xml')===false)throw new InvalidArgumentException('El archivo no es un DOCX válido.');
        $files=[];if($z->numFiles>2000){$z->close();throw new InvalidArgumentException('El Word contiene demasiados archivos.');}try{for($i=0;$i<$z->numFiles;$i++){$stat=$z->statIndex($i);if(!preg_match('~^word/media/[^/]+\.(?:png|jpe?g)$~i',$stat['name'])||$stat['size']>5*1024*1024)continue;if(count($files)>=30)break;$files[]=self::storeImage($z->getFromIndex($i));}}finally{$z->close();}
        $files=array_values(array_unique($files));$_SESSION['oficio_firma_extraidas']=$files;return $files;
    }
    public static function document(array $row):array
    {
        $p=Database::connection();$s=$p->prepare('SELECT datos FROM oficio_firmas WHERE oficio_id=?');$s->execute([(int)($row['id']??0)]);$data=json_decode((string)($s->fetchColumn()?:'{}'),true);
        return $data?:self::snapshot((new self($p))->current((string)($row['fecha_emision']??date('Y-m-d'))));
    }
}
