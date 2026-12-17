<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/** Connect only automatic peritaje obligations, using case + vehicle + request category. */
final class PeritajeOficioLink
{
    public function __construct(private PDO $pdo) {}

    public static function isRequest(array $office): bool
    {
        $text = mb_strtolower((string)($office['asunto_nombre'] ?? '') . ' ' . (string)($office['asunto_detalle'] ?? ''), 'UTF-8');
        $text = strtr($text, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u']);
        return strtoupper(trim((string)($office['asunto_tipo'] ?? ''))) === 'SOLICITAR'
            && strtoupper(trim((string)($office['estado'] ?? ''))) !== 'ANULADO'
            && str_contains($text, 'peritaje')
            && (str_contains($text, 'constat') || str_contains($text, 'dano'));
    }

    /** Also reconciles the former task when an office changes vehicle/category/case or disappears. */
    public function syncOficio(int $id): void
    {
        if ($id <= 0) return;
        PeritajePendienteVehiculo::transaction($this->pdo, function () use ($id): void {
            $old = $this->pdo->prepare('SELECT DISTINCT m.accidente_id FROM peritajes_pendientes_vehiculos m JOIN diligencias_pendientes_activos dp ON dp.id=m.diligencia_id AND dp.accidente_id=m.accidente_id WHERE dp.oficio_id=?');
            $old->execute([$id]);
            $cases = $old->fetchAll(PDO::FETCH_COLUMN);
            $st = $this->pdo->prepare('SELECT o.*, s.nombre AS asunto_nombre, s.detalle AS asunto_detalle, s.tipo AS asunto_tipo FROM oficios_activos o JOIN oficio_asunto s ON s.id=o.asunto_id WHERE o.id=?');
            $st->execute([$id]);
            $office = $st->fetch(PDO::FETCH_ASSOC);
            if ($office && self::isRequest($office) && (int)$office['accidente_id'] > 0 && (int)$office['involucrado_vehiculo_id'] > 0) {
                $iv = $this->pdo->prepare('SELECT id FROM involucrados_vehiculos_activos WHERE id=? AND accidente_id=?');
                $iv->execute([$office['involucrado_vehiculo_id'], $office['accidente_id']]);
                if ($iv->fetchColumn() !== false) {
                    $cases[] = (int)$office['accidente_id'];
                    // Also covers a vehicle registered before automatic pending tasks were introduced.
                    (new PeritajePendienteVehiculo($this->pdo))->sync((int)$office['involucrado_vehiculo_id']);
                }
            }
            $cases = array_unique(array_map('intval', $cases));
            sort($cases, SORT_NUMERIC);
            foreach ($cases as $caseId) $this->syncCase($caseId);
        });
    }

    /** Caller owns the transaction. The case lock serializes link selection. */
    public function syncCase(int $caseId): void
    {
        $lock = $this->pdo->prepare('SELECT id FROM accidentes WHERE id=? FOR UPDATE');
        $lock->execute([$caseId]);
        $tasks = $this->pdo->prepare("SELECT m.vehiculo_id, dp.id, dp.oficio_id FROM peritajes_pendientes_vehiculos m JOIN diligencias_pendientes_activos dp ON dp.id=m.diligencia_id AND dp.accidente_id=m.accidente_id WHERE m.accidente_id=? AND dp.estado<>'Cancelado' ORDER BY dp.id");
        $tasks->execute([$caseId]);
        foreach ($tasks->fetchAll(PDO::FETCH_ASSOC) as $task) {
            // A reply belongs to the precise request, never just to another office in the case.
            $candidates = $this->pdo->prepare("SELECT o.id, o.estado, s.nombre AS asunto_nombre, s.detalle AS asunto_detalle, s.tipo AS asunto_tipo,
                EXISTS(SELECT 1 FROM documentos_recibidos_activos re WHERE re.referencia_oficio_id=o.id AND re.accidente_id=o.accidente_id) AS tiene_respuesta
                FROM oficios_activos o JOIN oficio_asunto s ON s.id=o.asunto_id
                JOIN involucrados_vehiculos_activos iv ON iv.id=o.involucrado_vehiculo_id AND iv.accidente_id=o.accidente_id
                WHERE o.accidente_id=? AND iv.vehiculo_id=? ORDER BY tiene_respuesta DESC, o.id DESC");
            $candidates->execute([$caseId, $task['vehiculo_id']]);
            $selected = null;
            foreach ($candidates->fetchAll(PDO::FETCH_ASSOC) as $candidate) {
                if (self::isRequest($candidate)) { $selected = (int)$candidate['id']; break; }
            }
            if ((int)$task['oficio_id'] !== (int)$selected) {
                $update = $this->pdo->prepare('UPDATE diligencias_pendientes SET oficio_id=?, actualizado_en=NOW() WHERE id=? AND accidente_id=?');
                $update->execute([$selected, $task['id'], $caseId]);
            }
        }
    }
}
