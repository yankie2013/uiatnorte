<?php
declare(strict_types=1);
namespace App\Services;

use App\Repositories\PersonaRepository;
use App\Repositories\InvolucradoPersonaRepository;
use App\Support\Access;
use PDO;
use InvalidArgumentException;

/** Update the latest profile and this case's copies atomically. */
final class PersonaCaseService
{
    public const SNAPSHOT_FIELDS = ['estado_civil','grado_instruccion','numero_hijos','domicilio','domicilio_departamento','domicilio_provincia','domicilio_distrito','celular','email','ocupacion'];
    private const REFERENCES = [
        ['involucrados_personas','persona_id',''],
        ['policial_interviniente','persona_id',''],
        ['familiar_fallecido','familiar_persona_id',''],
        ['propietario_vehiculo','propietario_persona_id','nat'],
        ['propietario_vehiculo','representante_persona_id','rep'],
    ];
    public function __construct(private PDO $pdo) {}

    public function update(int $personaId, int $caseId, array $input): void
    {
        Access::requireEdit($caseId);
        (new InvolucradoPersonaRepository($this->pdo))->transaction(function() use($personaId,$caseId,$input):void {
            $lock=$this->pdo->prepare('SELECT id FROM personas WHERE id=? FOR UPDATE');$lock->execute([$personaId]);
            if(!$lock->fetchColumn())throw new InvalidArgumentException('Persona no encontrada.');
            $linked=false;
            foreach(self::REFERENCES as [$table,$column,$suffix]){
                $s=$this->pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column`=? AND accidente_id=?");$s->execute([$personaId,$caseId]);$linked=$linked || (bool)$s->fetchColumn();
                $s=$this->pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column`=? AND COALESCE(snapshot_guardado,0)=0");$s->execute([$personaId]);
                if($s->fetchColumn())throw new InvalidArgumentException('Esta persona tiene registros antiguos sin copia histórica. Se deben inicializar antes de actualizar su ficha para conservar los expedientes anteriores.');
            }
            if(!$linked)throw new InvalidArgumentException('La persona no está vinculada a este expediente.');
            if($input===[])return;
            $service=new PersonaService(new PersonaRepository($this->pdo));
            $service->update($personaId,$input);
            $current=$service->find($personaId);
            foreach(self::REFERENCES as [$table,$column,$suffix]){
                $fields=$table==='involucrados_personas'?self::SNAPSHOT_FIELDS:['domicilio','celular','email'];
                $sets=[];$params=[];
                foreach($fields as $field){
                    if(!array_key_exists($field,$input))continue;
                    $target=$field.($suffix!==''?'_'.$suffix:'').'_snapshot';
                    $sets[]="`$target`=?";$params[]=$current[$field]??null;
                }
                if(!$sets)continue;
                $params[]=$personaId;$params[]=$caseId;
                $s=$this->pdo->prepare("UPDATE `$table` SET ".implode(',',$sets)." WHERE `$column`=? AND accidente_id=?");$s->execute($params);
            }
        });
    }
}
