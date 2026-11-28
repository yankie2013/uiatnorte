<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use InvalidArgumentException;
use RuntimeException;

/** One case-level source for evidence findings, reference and final positions. */
final class CaseSceneService
{
    public function __construct(private PDO $pdo) {}

    public static function evidence(array $rows): array
    {
        if (!array_is_list($rows) || count($rows) > 200) throw new InvalidArgumentException('Máximo 200 evidencias.');
        $result = []; $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) throw new InvalidArgumentException('Evidencia no válida.');
            $item = [];
            foreach (['tipo','detalle','ubicacion'] as $key) {
                $value = $row[$key] ?? '';
                if (!is_scalar($value) || mb_strlen((string)$value) > 20000) throw new InvalidArgumentException('Evidencia no válida (máximo 20 000 caracteres).');
                $item[$key] = trim((string)$value);
            }
            if (!in_array($item['tipo'], ['Biológica','Material','Física'], true) || $item['detalle'] === '') throw new InvalidArgumentException('Selecciona el tipo e indica qué evidencia se encontró.');
            // Old findings did not have a separate location: retain them without inventing one.
            $id = $row['id'] ?? self::legacyId($item);
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $id) || isset($ids[$id])) throw new InvalidArgumentException('Identificador de evidencia no válido o repetido.');
            $ids[$id] = true; $result[] = ['id'=>$id] + $item;
        }
        return $result;
    }

    public static function legacyId(array $item): string
    {
        return 'ev_' . substr(hash('sha256', json_encode(array_map(static fn($key)=>trim((string)($item[$key]??'')), ['tipo','detalle','ubicacion']), JSON_UNESCAPED_UNICODE)), 0, 24);
    }

    public function get(int $case): array
    {
        $stmt = $this->pdo->prepare('SELECT seccion, contenido, version FROM accidente_analisis_informe WHERE accidente_id=?'); $stmt->execute([$case]);
        $sections = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data = json_decode($row['contenido'], true, 32, JSON_THROW_ON_ERROR);
            if ($row['seccion'] === 'escena') return ['version'=>(int)$row['version'], 'data'=>$data];
            $sections[$row['seccion']] = $data;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM itp_activos WHERE accidente_id=? ORDER BY id DESC LIMIT 1'); $stmt->execute([$case]); $itp = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $description = $sections['descripcion']['contenido'] ?? [];
        $data = ['referencia'=>trim((string)($description['inspeccion']['referencia']??'')) !== '' ? $description['inspeccion']['referencia'] : ($itp['punto_referencia']??''), 'posiciones'=>($description['posiciones'] ?? []) ?: self::positionsFromText((string)($itp['localizacion_unidades']??'')), 'evidencias'=>[]];
        foreach (array_merge($description['evidencias'] ?? [], $sections['evidencias']['evidencias'] ?? []) as $row) {
            $item = self::evidence([$row])[0]; $data['evidencias'][$item['id']] = $item;
        }
        foreach (['biologica'=>'Biológica','material'=>'Material','fisica'=>'Física'] as $key=>$type) {
            $detail = trim((string)($itp['evidencia_'.$key]??''));
            if ($detail !== '' && !array_filter($data['evidencias'], static fn($e)=>$e['tipo']===$type && $e['detalle']===$detail)) {
                $item = self::evidence([['tipo'=>$type,'detalle'=>$detail,'ubicacion'=>'']])[0]; $data['evidencias'][$item['id']]=$item;
            }
        }
        $data['evidencias'] = array_values($data['evidencias']);
        return ['version'=>0, 'data'=>$data];
    }

    public static function positionsFromText(string $text): array
    {
        $rows=[];
        foreach (preg_split('/\r?\n|,(?=\s*[-–•])/', $text) as $line) {
            $line=preg_replace('/^\s*[-–•]\s*/u','',trim($line)); if ($line==='') continue;
            $parts=explode(':',$line,2); $rows[]=['unidad'=>count($parts)===2?trim($parts[0]):'Unidad involucrada','ubicacion'=>trim($parts[count($parts)-1])];
        }
        return $rows;
    }

    public static function overlayDescription(array $description, array $scene): array
    {
        $description['inspeccion']['referencia']=$scene['referencia'];
        $description['posiciones']=$scene['posiciones']; $description['evidencias']=$scene['evidencias'];
        return $description;
    }

    public static function overlayAnalysis(array $rows, array $scene): array
    {
        $findings=array_column($scene['evidencias'],null,'id'); $result=[];
        foreach ($rows as $row) {
            $id=$row['id'] ?? self::legacyId($row);
            if (isset($findings[$id])) $result[]=array_replace($row,$findings[$id]);
        }
        return $result;
    }

    public static function overlayItp(array $row, array $snapshot): array
    {
        $scene=$snapshot['data']; $row['escena']=$snapshot;
        $row['punto_referencia']=$scene['referencia'];
        $row['localizacion_unidades']=implode("\n",array_map(static fn($p)=>'- '.$p['unidad'].' : '.$p['ubicacion'],$scene['posiciones']));
        foreach (['biologica'=>'Biológica','material'=>'Material','fisica'=>'Física'] as $key=>$type) {
            $row['evidencia_'.$key]=implode("\n",array_map(static fn($e)=>$e['detalle'].($e['ubicacion']!==''?' — Ubicación: '.$e['ubicacion']:''),array_filter($scene['evidencias'],static fn($e)=>$e['tipo']===$type)));
        }
        return $row;
    }

    public function saveAnalysis(int $case, string $section, array $clean, int $version): array
    {
        $snapshot=$this->get($case);
        if ($version !== $snapshot['version']) throw new RuntimeException('La escena cambió. Copia tus cambios y recarga la página.',409);
        $shared=$snapshot['data'];
        if ($section === 'descripcion') {
            $shared=['referencia'=>$clean['contenido']['inspeccion']['referencia'], 'posiciones'=>$clean['contenido']['posiciones'], 'evidencias'=>$clean['contenido']['evidencias']];
        } elseif ($section === 'evidencias') {
            $items=array_column($shared['evidencias'],null,'id');
            foreach ($clean['evidencias'] as $row) $items[$row['id']]=array_intersect_key($row,array_flip(['id','tipo','detalle','ubicacion']));
            $shared['evidencias']=array_values($items);
        } else throw new InvalidArgumentException('Apartado sin datos de escena.');
        return $this->save($case,$shared,$version);
    }

    /** Caller owns the transaction so the shared snapshot and form commit together. */
    public function save(int $case, array $data, int $version): array
    {
        $data['evidencias']=self::evidence($data['evidencias']??[]);
        $positions=DescripcionAnaliticaService::validate(['posiciones'=>$data['posiciones']??[]])['posiciones'];
        foreach ($positions as $p) if ($p['unidad']==='' || $p['ubicacion']==='') throw new InvalidArgumentException('Completa la unidad y su posición final.');
        if (!is_string($data['referencia']??null) || mb_strlen($data['referencia'])>20000) throw new InvalidArgumentException('Punto de referencia no válido.');
        $data=['referencia'=>trim($data['referencia']), 'posiciones'=>$positions,'evidencias'=>$data['evidencias']];
        $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $conflict='Los datos de la escena cambiaron desde que abriste el formulario. Copia tus cambios y recarga la página para actualizarlos.';
        if ($version===0) {
            try {$stmt=$this->pdo->prepare("INSERT INTO accidente_analisis_informe (accidente_id,seccion,contenido) VALUES (?,'escena',?)");$stmt->execute([$case,$json]);}
            catch (\PDOException $e) {if ($e->getCode()==='23000') throw new RuntimeException($conflict,409); throw $e;}
        } else {
            $stmt=$this->pdo->prepare("UPDATE accidente_analisis_informe SET contenido=?,version=version+1 WHERE accidente_id=? AND seccion='escena' AND version=?");$stmt->execute([$json,$case,$version]);
            if (!$stmt->rowCount()) throw new RuntimeException($conflict,409);
        }
        return ['version'=>$version+1,'data'=>$data];
    }
}
