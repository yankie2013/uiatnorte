<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

/** Explicit review of a saved content snapshot; independent from content completeness. */
final class InformeRevisionService
{
    public const SECTION='revision-informe';
    public const DESCRIPTION_PARTS=['inspeccion','vias','medidas','evidencias','conflicto','posiciones'];
    public array $conflictConsiderations=[];
    public function __construct(private PDO $pdo){}

    public static function hashes(array $general,array $units,array $analysis):array
    {
        $items=[
            'generales:presentacion'=>\App\Support\DatosGeneralesInforme\presentation($general['markers']),
            'generales:ocurrencia'=>$general['markers']['itp_ocurrencia_policial']??'',
            'generales:situacion'=>$general['generalPairs'],
        ];
        foreach(['antecedentes','diligencias','documentos'] as $key)$items['generales:'.$key]=$general['intervention']['wordData'][$key]??'';
        foreach($units['units'] as $unit)$items['unidad:'.$unit['key']]=UnidadesInformeOutline::build($unit);
        foreach($analysis as $key=>[$data,$context]){
            $references=match($key){
                'descripcion'=>[array_intersect_key($context['accidente'],array_flip(['lugar','cod_dep','cod_prov','cod_dist','distrito'])),$context['conflictConsiderations']??[]],
                'velocidad'=>$context['vehicles'],
                'causalidad','infracciones'=>$context['people'],
                default=>[],
            };
            $items['analisis:'.$key]=[$data,$references];
            if($key==='descripcion'){
                $content=DescripcionAnaliticaService::withDefaults($data['contenido']??[]);
                $roads=array_map(static function(array $road):array{unset($road['medidas']);return $road;},$content['vias']??[]);
                $legacy=[];foreach($content['vias']??[] as $road)if(trim((string)($road['medidas']??''))!=='')$legacy[]=['nombre'=>$road['nombre']??'','medidas'=>$road['medidas']];
                $parts=['inspeccion'=>$content['inspeccion']??[],'vias'=>$roads,'medidas'=>[$content['medidas']??[],$legacy],'evidencias'=>$content['evidencias']??[],'conflicto'=>[ZonaConflictoConsideraciones::compose($context['conflictConsiderations']??[],$content['consideraciones']??[]),$content['aproximaciones']??[]],'posiciones'=>$content['posiciones']??[]];
                foreach($parts as $part=>$value)$items['descripcion:'.$part]=$value;
            }
        }
        return array_map(self::fingerprint(...),$items);
    }
    private static function fingerprint(mixed $value):string
    {
        $normalize=static function(mixed $v)use(&$normalize):mixed{if(!is_array($v))return $v;if(!array_is_list($v))ksort($v);return array_map($normalize,$v);};
        return hash('sha256',json_encode($normalize($value),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
    private function current(int $case):array
    {
        require_once dirname(__DIR__).'/Support/DatosGeneralesInforme.php';
        $general=\App\Support\DatosGeneralesInforme\load($this->pdo,$case);
        $units=(new UnidadesInformeService($this->pdo))->load($case);
        $analysis=[];foreach(InformeCompletoWordService::ANALYSIS_ORDER as $section)$analysis[$section]=AnalisisWordService::load($this->pdo,$case,$section);
        $this->conflictConsiderations=$analysis['descripcion'][1]['conflictConsiderations'];
        return self::hashes($general,$units,$analysis);
    }
    public static function states(array $hashes,array $saved):array
    {
        $states=[];
        foreach($hashes as $key=>$hash){$review=$saved[$key]??[];$states[$key]=['hash'=>$hash,'reviewed'=>!empty($review['reviewed'])&&hash_equals((string)($review['hash']??''),$hash),'by'=>(string)($review['by']??''),'at'=>(string)($review['at']??'')];}
        if(isset($states['analisis:descripcion']))foreach(self::DESCRIPTION_PARTS as $part)if(empty($states['descripcion:'.$part]['reviewed']))$states['analisis:descripcion']['reviewed']=false;
        return $states;
    }
    private function saved(int $case):array
    {
        $s=$this->pdo->prepare('SELECT contenido FROM accidente_analisis_informe WHERE accidente_id=? AND seccion=?');$s->execute([$case,self::SECTION]);
        return json_decode((string)($s->fetchColumn()?:'{}'),true,32,JSON_THROW_ON_ERROR);
    }
    public function get(int $case):array
    {
        $owner=!$this->pdo->inTransaction();if($owner)$this->pdo->beginTransaction();
        try{$states=self::states($this->current($case),$this->saved($case));if($owner)$this->pdo->commit();return $states;}
        catch(\Throwable $e){if($owner&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function set(int $case,string $key,bool $reviewed,string $expected,array $actor):array
    {
        $this->pdo->beginTransaction();
        try{
            // Serialize review updates, including first creation, without overwriting other tabs.
            $lock=$this->pdo->prepare('SELECT id FROM accidentes_activos WHERE id=? FOR UPDATE');$lock->execute([$case]);if(!$lock->fetchColumn())throw new RuntimeException('Expediente no disponible.');
            $hashes=$this->current($case);
            if(!isset($hashes[$key]))throw new RuntimeException('Apartado no válido.');
            if($reviewed&&!hash_equals($hashes[$key],$expected))throw new RuntimeException('El contenido cambió desde que abriste la revisión. Recarga el expediente, revisa el apartado y vuelve a marcarlo.',409);
            $saved=$this->saved($case);
            if($reviewed&&$key==='analisis:descripcion'){
                $states=self::states($hashes,$saved);
                foreach(self::DESCRIPTION_PARTS as $part)if(empty($states['descripcion:'.$part]['reviewed']))throw new RuntimeException('Primero confirma los seis apartados dentro del editor de Descripción analítica.');
            }
            if(str_starts_with($key,'descripcion:')&&isset($saved['analisis:descripcion']))$saved['analisis:descripcion']['reviewed']=false;
            $saved[$key]=['hash'=>$hashes[$key],'reviewed'=>$reviewed,'user_id'=>(int)$actor['id'],'by'=>(string)$actor['nombre'],'at'=>(new \DateTimeImmutable('now',new \DateTimeZone('America/Lima')))->format(DATE_ATOM)];
            $s=$this->pdo->prepare('INSERT INTO accidente_analisis_informe (accidente_id,seccion,contenido) VALUES (?,?,?) ON DUPLICATE KEY UPDATE contenido=VALUES(contenido),version=version+1');$s->execute([$case,self::SECTION,json_encode($saved,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return self::states($hashes,$saved);
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
