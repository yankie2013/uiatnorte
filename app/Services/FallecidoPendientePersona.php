<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\CondicionPersona;
use App\Support\IdentificacionCadaver;
use PDO;

/** Stable participation IDs keep each NN independent, including after identification/merge. */
final class FallecidoPendientePersona
{
    public function __construct(private PDO $pdo) {}

    public static function requestKind(array $office): ?string
    {
        if (strtoupper(trim((string)($office['asunto_tipo'] ?? ''))) !== 'SOLICITAR'
            || strtoupper(trim((string)($office['estado'] ?? ''))) === 'ANULADO') return null;
        $text = mb_strtolower(($office['asunto_nombre'] ?? '').' '.($office['asunto_detalle'] ?? ''), 'UTF-8');
        if (IdentificacionCadaver::matches($text)) return 'identificacion';
        return str_contains($text, 'necropsia') || str_contains($text, 'autopsia') ? 'necropsia' : null;
    }

    public function sync(int $participationId): void
    {
        $st = $this->pdo->prepare('SELECT ip.id, ip.accidente_id, ip.persona_id, ip.lesion, p.es_nn, p.nn_identificada_en, p.nombres, p.apellido_paterno, p.apellido_materno FROM involucrados_personas_activos ip JOIN personas p ON p.id=ip.persona_id WHERE ip.id=?');
        $st->execute([$participationId]);$person = $st->fetch(PDO::FETCH_ASSOC);
        if (!$person || !CondicionPersona::esFallecido($person['lesion'])) return;
        $caseId = (int)$person['accidente_id'];
        $lock = $this->pdo->prepare('SELECT id FROM accidentes WHERE id=? FOR UPDATE');$lock->execute([$caseId]);
        $kinds = ['necropsia'=>'Protocolo de Necropsia'];
        if (!empty($person['es_nn']) && empty($person['nn_identificada_en'])) $kinds['identificacion'] = 'Identificacion de cadaver';
        foreach ($kinds as $kind=>$label) {
            $exists = $this->pdo->prepare('SELECT diligencia_id FROM fallecidos_pendientes_personas WHERE accidente_id=? AND involucrado_persona_id=? AND tipo=?');
            $exists->execute([$caseId,$participationId,$kind]);if ($exists->fetchColumn() !== false) continue;
            if ($kind === 'necropsia') {
                $done = $this->pdo->prepare("SELECT id FROM documento_occiso_activos WHERE accidente_id=? AND persona_id=? AND (TRIM(COALESCE(numero_protocolo,''))<>'' OR fecha_protocolo IS NOT NULL) LIMIT 1");
                $done->execute([$caseId,$person['persona_id']]);if ($done->fetchColumn() !== false) continue;
            }
            $type = $this->pdo->prepare('SELECT id FROM tipo_diligencia WHERE nombre COLLATE utf8mb4_general_ci=? LIMIT 1');$type->execute([$label]);
            $name = trim($person['nombres'].' '.$person['apellido_paterno'].' '.$person['apellido_materno']);
            $text = ($kind === 'necropsia' ? 'Solicitar protocolo de necropsia de ' : 'Solicitar identificación de cadáver de ').$name.'.';
            $insert = $this->pdo->prepare("INSERT INTO diligencias_pendientes(accidente_id,tipo_diligencia_id,tipo_diligencia,accion,contenido,estado,creado_en,actualizado_en) VALUES (?,?,?,'Solicitar',?,'Pendiente',NOW(),NOW())");
            $insert->execute([$caseId,$type->fetchColumn() ?: null,$label,$text]);$task = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO fallecidos_pendientes_personas(accidente_id,involucrado_persona_id,tipo,diligencia_id) VALUES (?,?,?,?)')->execute([$caseId,$participationId,$kind,$task]);
        }
        $this->syncCase($caseId);
    }

    public function syncOficio(int $id): void
    {
        if ($id <= 0) return;
        PeritajePendienteVehiculo::transaction($this->pdo, function () use ($id): void {
            $st = $this->pdo->prepare('SELECT DISTINCT m.accidente_id FROM fallecidos_pendientes_personas m JOIN diligencias_pendientes_activos dp ON dp.id=m.diligencia_id AND dp.accidente_id=m.accidente_id WHERE dp.oficio_id=?');$st->execute([$id]);$cases = $st->fetchAll(PDO::FETCH_COLUMN);
            $st = $this->pdo->prepare('SELECT o.*, s.nombre AS asunto_nombre, s.detalle AS asunto_detalle, s.tipo AS asunto_tipo FROM oficios_activos o JOIN oficio_asunto s ON s.id=o.asunto_id WHERE o.id=?');$st->execute([$id]);$office = $st->fetch(PDO::FETCH_ASSOC);
            if ($office && self::requestKind($office) !== null && (int)$office['accidente_id'] > 0 && (int)($office['involucrado_persona_id'] ?? 0) > 0) {
                $valid = $this->pdo->prepare('SELECT id FROM involucrados_personas_activos WHERE id=? AND accidente_id=?');$valid->execute([$office['involucrado_persona_id'],$office['accidente_id']]);
                if ($valid->fetchColumn() !== false) { $cases[] = (int)$office['accidente_id'];$this->sync((int)$office['involucrado_persona_id']); }
            }
            $cases = array_unique(array_map('intval',$cases));sort($cases,SORT_NUMERIC);
            foreach ($cases as $caseId) $this->syncCase($caseId);
        });
    }

    public function syncCase(int $caseId): void
    {
        $lock = $this->pdo->prepare('SELECT id FROM accidentes WHERE id=? FOR UPDATE');$lock->execute([$caseId]);
        $st = $this->pdo->prepare("SELECT m.involucrado_persona_id, m.tipo, dp.id, dp.oficio_id FROM fallecidos_pendientes_personas m JOIN diligencias_pendientes_activos dp ON dp.id=m.diligencia_id AND dp.accidente_id=m.accidente_id WHERE m.accidente_id=? AND dp.estado<>'Cancelado' ORDER BY dp.id");$st->execute([$caseId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $task) {
            $offices = $this->pdo->prepare('SELECT o.id, o.estado, s.nombre AS asunto_nombre, s.detalle AS asunto_detalle, s.tipo AS asunto_tipo, EXISTS(SELECT 1 FROM documentos_recibidos_activos re WHERE re.referencia_oficio_id=o.id AND re.accidente_id=o.accidente_id) AS tiene_respuesta FROM oficios_activos o JOIN oficio_asunto s ON s.id=o.asunto_id JOIN involucrados_personas_activos ip ON ip.id=o.involucrado_persona_id AND ip.accidente_id=o.accidente_id WHERE o.accidente_id=? AND ip.id=? ORDER BY tiene_respuesta DESC,o.id DESC');
            $offices->execute([$caseId,$task['involucrado_persona_id']]);$selected = null;
            foreach ($offices->fetchAll(PDO::FETCH_ASSOC) as $office) if (self::requestKind($office) === $task['tipo']) { $selected = (int)$office['id'];break; }
            if ((int)$selected !== (int)$task['oficio_id']) $this->pdo->prepare('UPDATE diligencias_pendientes SET oficio_id=?,actualizado_en=NOW() WHERE id=? AND accidente_id=?')->execute([$selected,$task['id'],$caseId]);
        }
    }
}
