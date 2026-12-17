<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/** One automatic task per actual vehicle and case; never infer completion from a request. */
final class PeritajePendienteVehiculo
{
    public function __construct(private PDO $pdo) {}

    public static function transaction(PDO $pdo, callable $work): mixed
    {
        $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            $result = $work();
            if ($own) $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function sync(int $involucradoId): void
    {
        $st = $this->pdo->prepare('SELECT iv.*, v.placa FROM involucrados_vehiculos_activos iv JOIN vehiculos v ON v.id=iv.vehiculo_id WHERE iv.id=?');
        $st->execute([$involucradoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) return;
        $plate = strtoupper(trim((string)$row['placa']));
        $unknown = $plate === '' || str_starts_with($plate, 'SPLACA') || in_array(preg_replace('/[^A-Z0-9]/', '', $plate), ['SINPLACA','NN','DESCONOCIDO'], true);
        if ($row['tipo'] === 'Fugado' && $unknown) return;

        // Serialize against other edits/registrations of this case before checking the link.
        $lock = $this->pdo->prepare('SELECT id FROM accidentes WHERE id=? FOR UPDATE');
        $lock->execute([$row['accidente_id']]);
        $exists = $this->pdo->prepare('SELECT diligencia_id FROM peritajes_pendientes_vehiculos WHERE accidente_id=? AND vehiculo_id=?');
        $exists->execute([$row['accidente_id'], $row['vehiculo_id']]);
        if ($exists->fetchColumn() !== false) {
            (new PeritajeOficioLink($this->pdo))->syncCase((int)$row['accidente_id']);
            return;
        }

        // Existing examination is evidence, rather than a newly pending obligation.
        $done = $this->pdo->prepare("SELECT id FROM documento_vehiculo_activos WHERE involucrado_vehiculo_id=? AND (TRIM(COALESCE(numero_peritaje,''))<>'' OR fecha_peritaje IS NOT NULL) LIMIT 1");
        $done->execute([$involucradoId]);
        if ($done->fetchColumn() !== false) return;

        $name = 'Peritaje de Constatación de daños';
        $type = $this->pdo->prepare('SELECT id FROM tipo_diligencia WHERE nombre COLLATE utf8mb4_general_ci = ? LIMIT 1');
        $type->execute([$name]);
        $typeId = $type->fetchColumn() ?: null;
        $label = $unknown ? 'sin placa' : 'de placa ' . $plate;
        $insert = $this->pdo->prepare("INSERT INTO diligencias_pendientes (accidente_id,tipo_diligencia_id,tipo_diligencia,accion,contenido,estado,creado_en,actualizado_en) VALUES (?,?,?,'Solicitar',?,'Pendiente',NOW(),NOW())");
        $insert->execute([$row['accidente_id'], $typeId, $name, 'Solicitar peritaje de constatación de daños del vehículo ' . $label . ' (' . $row['orden_participacion'] . ').']);
        $taskId = (int)$this->pdo->lastInsertId();
        $link = $this->pdo->prepare('INSERT INTO peritajes_pendientes_vehiculos (accidente_id,vehiculo_id,involucrado_vehiculo_id,diligencia_id) VALUES (?,?,?,?)');
        $link->execute([$row['accidente_id'], $row['vehiculo_id'], $involucradoId, $taskId]);
        (new PeritajeOficioLink($this->pdo))->syncCase((int)$row['accidente_id']);
    }
}
