<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class MunicipalidadCamarasPendiente
{
    public function __construct(private PDO $pdo) {}
    private static function normalize(string $text): string
    {
        $text=strtr(mb_strtolower(trim($text),'UTF-8'),['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u']);
        return trim((string)preg_replace('/[^a-z0-9]+/',' ',$text));
    }
    public static function matchesDistrict(string $entity, string $district): bool
    {
        $name=self::normalize($entity);$district=self::normalize($district);
        if ($district==='' || !str_starts_with($name,'municipalidad ')) return false;
        $name=(string)preg_replace('/^municipalidad(?: distrital| provincial| metropolitana)?(?: de| del)? /','',$name);
        return $name===$district;
    }
    public static function isRequest(array $office): bool
    {
        $text=self::normalize(($office['asunto_nombre']??'').' '.($office['asunto_detalle']??''));
        return strtoupper(trim((string)($office['asunto_tipo']??'')))==='SOLICITAR'
            && strtoupper(trim((string)($office['estado']??'')))!=='ANULADO'
            && str_contains($text,'camara') && (str_contains($text,'video') || str_contains($text,'vigilancia'));
    }
    private function district(int $id): ?string
    {
        $s=$this->pdo->prepare('SELECT d.nombre FROM accidentes_activos a JOIN ubigeo_distrito d ON d.cod_dep=a.cod_dep AND d.cod_prov=a.cod_prov AND d.cod_dist=a.cod_dist WHERE a.id=?');$s->execute([$id]);$name=$s->fetchColumn();
        return $name===false ? null : (string)$name;
    }
    private static function content(string $district): string
    {return 'Solicitar copia de grabaciones de cámaras de videovigilancia a la Municipalidad de '.$district.'.';}

    /** Guardia drafts acquire their operational tasks when accepted by the investigator. */
    public function sync(int $id): void
    {
        if (($_SESSION['user']['rol']??'')==='guardia') return;
        $lock=$this->pdo->prepare('SELECT id FROM accidentes WHERE id=? FOR UPDATE');$lock->execute([$id]);
        $district=$this->district($id);if ($district===null) return;
        $s=$this->pdo->prepare('SELECT m.*, dp.contenido FROM municipalidad_camaras_pendientes m JOIN diligencias_pendientes_activos dp ON dp.id=m.diligencia_id AND dp.accidente_id=m.accidente_id WHERE m.accidente_id=?');$s->execute([$id]);$old=$s->fetch(PDO::FETCH_ASSOC);
        if (!$old) {
            // A deliberately deleted task is not silently recreated.
            $s=$this->pdo->prepare('SELECT diligencia_id FROM municipalidad_camaras_pendientes WHERE accidente_id=?');$s->execute([$id]);if ($s->fetchColumn()!==false) return;
            $s=$this->pdo->prepare('SELECT id FROM tipo_diligencia WHERE nombre COLLATE utf8mb4_general_ci=? LIMIT 1');$s->execute(['Camaras de video']);$type=$s->fetchColumn()?:null;
            $s=$this->pdo->prepare("INSERT INTO diligencias_pendientes(accidente_id,tipo_diligencia_id,tipo_diligencia,accion,contenido,estado,creado_en,actualizado_en) VALUES (?,?,'Camaras de video','Solicitar',?,'Pendiente',NOW(),NOW())");$s->execute([$id,$type,self::content($district)]);$task=(int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO municipalidad_camaras_pendientes(accidente_id,diligencia_id,distrito_nombre) VALUES (?,?,?)')->execute([$id,$task,$district]);
        } elseif ($old['distrito_nombre']!==$district) {
            if ($old['contenido']===self::content($old['distrito_nombre'])) $this->pdo->prepare('UPDATE diligencias_pendientes SET contenido=?,actualizado_en=NOW() WHERE id=? AND accidente_id=?')->execute([self::content($district),$old['diligencia_id'],$id]);
            $this->pdo->prepare('UPDATE municipalidad_camaras_pendientes SET distrito_nombre=? WHERE accidente_id=?')->execute([$district,$id]);
        }
        $this->syncCase($id);
    }
    public function syncOficio(int $id): void
    {
        if ($id<=0) return;
        $s=$this->pdo->prepare('SELECT m.accidente_id FROM municipalidad_camaras_pendientes m JOIN diligencias_pendientes_activos dp ON dp.id=m.diligencia_id AND dp.accidente_id=m.accidente_id WHERE dp.oficio_id=?');$s->execute([$id]);$cases=$s->fetchAll(PDO::FETCH_COLUMN);
        $s=$this->pdo->prepare('SELECT o.accidente_id,o.estado,s.nombre AS asunto_nombre,s.detalle AS asunto_detalle,s.tipo AS asunto_tipo,e.nombre AS entidad_nombre FROM oficios_activos o JOIN oficio_asunto s ON s.id=o.asunto_id JOIN oficio_entidad e ON e.id=o.entidad_id_destino WHERE o.id=?');$s->execute([$id]);$office=$s->fetch(PDO::FETCH_ASSOC);
        if ($office && self::isRequest($office) && str_starts_with(self::normalize($office['entidad_nombre']),'municipalidad ') && (int)$office['accidente_id']>0) {$cases[]=(int)$office['accidente_id'];$this->sync((int)$office['accidente_id']);}
        $cases=array_unique(array_map('intval',$cases));sort($cases,SORT_NUMERIC);foreach($cases as $caseId)$this->syncCase($caseId);
    }
    public function syncCase(int $id): void
    {
        $s=$this->pdo->prepare("SELECT dp.id,dp.oficio_id FROM municipalidad_camaras_pendientes m JOIN diligencias_pendientes_activos dp ON dp.id=m.diligencia_id AND dp.accidente_id=m.accidente_id WHERE m.accidente_id=? AND dp.estado<>'Cancelado'");$s->execute([$id]);$task=$s->fetch(PDO::FETCH_ASSOC);if (!$task) return;
        $district=$this->district($id);if ($district===null) return;
        $lock=$this->pdo->prepare('SELECT id FROM accidentes WHERE id=? FOR UPDATE');$lock->execute([$id]);
        $s=$this->pdo->prepare('SELECT o.id,o.estado,s.nombre AS asunto_nombre,s.detalle AS asunto_detalle,s.tipo AS asunto_tipo,e.nombre AS entidad_nombre,EXISTS(SELECT 1 FROM documentos_recibidos_activos re WHERE re.referencia_oficio_id=o.id AND re.accidente_id=o.accidente_id) AS tiene_respuesta FROM oficios_activos o JOIN oficio_asunto s ON s.id=o.asunto_id JOIN oficio_entidad e ON e.id=o.entidad_id_destino WHERE o.accidente_id=? ORDER BY tiene_respuesta DESC,o.id DESC');$s->execute([$id]);$selected=null;
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $office)if(self::isRequest($office)&&self::matchesDistrict($office['entidad_nombre'],$district)){$selected=(int)$office['id'];break;}
        if((int)$selected!==(int)$task['oficio_id'])$this->pdo->prepare('UPDATE diligencias_pendientes SET oficio_id=?,actualizado_en=NOW() WHERE id=? AND accidente_id=?')->execute([$selected,$task['id'],$id]);
    }
}
