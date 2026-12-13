<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use InvalidArgumentException;

/** Identifies an NN without replacing participation IDs or historical snapshots. */
final class PersonaNNService
{
    public function __construct(private PDO $pdo) {}

    public function identificar(int $id, array $input): int
    {
        $owner = !$this->pdo->inTransaction();
        $savepoint = 'nn_'.bin2hex(random_bytes(6));
        if ($owner) $this->pdo->beginTransaction();
        else $this->pdo->exec('SAVEPOINT '.$savepoint);
        try {
            $query = $this->pdo->prepare('SELECT * FROM personas WHERE id=? FOR UPDATE');
            $query->execute([$id]);
            $nn = $query->fetch(PDO::FETCH_ASSOC);
            if (!$nn || !(int)$nn['es_nn'] || !empty($nn['nn_identificada_en'])) throw new InvalidArgumentException('Esta persona ya fue identificada o no es un NN.');
            $permission = $this->pdo->prepare('SELECT rbac_person(?)');
            $permission->execute([$id]);
            if (!$permission->fetchColumn()) throw new InvalidArgumentException('No tienes permiso para identificar esta persona.');
            $type = strtoupper(trim((string)($input['tipo_doc'] ?? 'DNI')));
            $doc = strtoupper(trim((string)($input['num_doc'] ?? '')));
            if (!in_array($type, ['DNI','CE','PAS','OTRO'], true)) throw new InvalidArgumentException('Tipo de documento inválido.');
            if ($doc !== '' && (($type === 'DNI' && !preg_match('/^\d{8}$/', $doc)) || strlen($doc)>15)) throw new InvalidArgumentException('Documento inválido. El DNI debe tener 8 dígitos.');
            $target = null;
            if ($doc !== '') {
                $query = $this->pdo->prepare('SELECT * FROM personas WHERE tipo_doc=? AND num_doc=? FOR UPDATE');
                $query->execute([$type, $doc]);
                $target = $query->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            $targetId = $id;
            if ($target) {
                if ((int)$target['es_nn'] || !empty($target['nn_vinculada_id'])) throw new InvalidArgumentException('El documento no corresponde a una persona identificada disponible.');
                if ((string)($input['vincular_existente'] ?? '') !== '1') throw new InvalidArgumentException('El documento ya está registrado. Revisa la persona y marca «Vincular con la persona ya registrada» para conservar todos los documentos del NN.');
                $targetId = (int)$target['id'];
                // These columns refer to personas. Columns such as involucrado_persona_id
                // refer to the participation itself and must retain their IDs.
                $references = [
                    'involucrados_personas'=>['persona_id'], 'documento_rml'=>['persona_id'],
                    'documento_dosaje'=>['persona_id'], 'documento_lc'=>['persona_id'],
                    'documento_occiso'=>['persona_id'], 'Manifestacion'=>['persona_id'],
                    'abogados'=>['persona_id'], 'policial_interviniente'=>['persona_id'],
                    'familiar_fallecido'=>['familiar_persona_id'],
                    'propietario_vehiculo'=>['propietario_persona_id','representante_persona_id'],
                ];
                foreach ($references as $table=>$columns) foreach ($columns as $column) {
                    $query = $this->pdo->prepare("UPDATE `$table` SET `$column`=? WHERE `$column`=?");
                    $query->execute([$targetId, $id]);
                }
                $query = $this->pdo->prepare('UPDATE personas SET nn_identificada_en=NOW(),nn_vinculada_id=? WHERE id=?');
                $query->execute([$targetId, $id]);
            } else {
                $names = trim((string)($input['nombres'] ?? ''));
                $paternal = trim((string)($input['apellido_paterno'] ?? ''));
                $maternal = trim((string)($input['apellido_materno'] ?? ''));
                if ($names === '' || preg_match('/^NN\s*\d*$/i',$names) || $paternal === '') throw new InvalidArgumentException('Completa los nombres y el apellido paterno de la persona identificada.');
                if (mb_strlen($names)>100 || mb_strlen($paternal)>50 || mb_strlen($maternal)>50) throw new InvalidArgumentException('Los nombres o apellidos exceden el tamaño permitido.');
                $query = $this->pdo->prepare('UPDATE personas SET tipo_doc=?,num_doc=?,nombres=?,apellido_paterno=?,apellido_materno=?,es_nn=0,nn_identificada_en=NOW() WHERE id=?');
                $query->execute([$type, $doc ?: null, $names, $paternal, $maternal, $id]);
            }
            $query = $this->pdo->prepare("INSERT INTO auditoria(usuario_id,tabla,registro_id,accidente_id,accion,antes,despues) VALUES (@actor_id,'personas',?,?,'UPDATE',?,?)");
            $query->execute([$id, $nn['nn_accidente_id'], json_encode(['estado'=>'NN','etiqueta'=>$nn['nombres'],'numero'=>$nn['nn_numero']]), json_encode(['estado'=>'Identificada','persona_id'=>$targetId,'vinculada'=>$targetId!==$id])]);
            if ($owner) $this->pdo->commit();
            else $this->pdo->exec('RELEASE SAVEPOINT '.$savepoint);
            return $targetId;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                if ($owner) $this->pdo->rollBack();
                else { $this->pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint); $this->pdo->exec('RELEASE SAVEPOINT '.$savepoint); }
            }
            throw $e;
        }
    }
}
