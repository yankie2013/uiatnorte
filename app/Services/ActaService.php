<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\ActaRepository;
use InvalidArgumentException;

final class ActaService
{
    public const TIPO_ENTREGA_VEHICULO = 'Acta de entrega de vehiculo';
    public const ESTADOS = ['Pendiente', 'Realizada', 'Anulada'];

    public function __construct(private ActaRepository $repository)
    {
    }

    public function context(int $accidenteId): array
    {
        $vehicles = $this->repository->actaVehicleOptions($accidenteId);
        foreach ($vehicles as &$vehicle) $vehicle['receptores'] = $this->recipientOptions($accidenteId, (int) $vehicle['id']);
        return ['vehicles' => $vehicles];
    }

    public function defaults(?array $row = null, ?int $accidenteId = null): array
    {
        $start = date('H:i');
        return [
            'accidente_id' => $row['accidente_id'] ?? $accidenteId ?? '',
            'tipo' => $row['tipo'] ?? self::TIPO_ENTREGA_VEHICULO,
            'involucrado_vehiculo_id' => $row['involucrado_vehiculo_id'] ?? '',
            'conductor_involucrado_persona_id' => $row['conductor_involucrado_persona_id'] ?? '',
            'propietario_vehiculo_id' => $row['propietario_vehiculo_id'] ?? '',
            'fecha_entrega' => $row['fecha_entrega'] ?? date('Y-m-d'),
            'hora_inicio' => substr((string) ($row['hora_inicio'] ?? $start), 0, 5),
            'hora_culminacion' => substr((string) ($row['hora_culminacion'] ?? date('H:i', strtotime($start . ' +20 minutes'))), 0, 5),
            'estado' => $row['estado'] ?? 'Pendiente',
            'observaciones' => $row['observaciones'] ?? '',
            'receptor_tipo' => $row['receptor_tipo'] ?? $row['receptor']['tipo'] ?? ($row && empty($row['propietario_vehiculo_id']) ? 'conductor' : 'propietario'),
            'receptor_nombre' => $row['receptor_nombre'] ?? $row['receptor']['nombre'] ?? '',
            'receptor_dni' => $row['receptor_dni'] ?? $row['receptor']['numero_documento'] ?? '',
            'receptor_calidad' => $row['receptor_calidad'] ?? $row['receptor']['calidad'] ?? '',
            'receptor_domicilio' => $row['receptor_domicilio'] ?? $row['receptor']['domicilio'] ?? '',
        ];
    }

    public function create(array $input): int
    {
        return $this->repository->create($this->payload($input, null));
    }

    public function update(int $id, array $input): void
    {
        $current = $this->repository->find($id);
        if ($current === null) {
            throw new InvalidArgumentException('Acta no encontrada.');
        }
        $this->repository->update($id, $this->payload($input, $current));
    }

    public function delete(int $id): void
    {
        if ($this->repository->find($id) === null) {
            throw new InvalidArgumentException('Acta no encontrada.');
        }
        $this->repository->delete($id);
    }

    public function recipientOptions(int $caseId, int $vehicleId): array
    {
        $name = static fn(array $row, string $prefix = ''): string => trim(implode(' ', array_filter([$row[$prefix.'nombres'] ?? '',$row[$prefix.'apellido_paterno'] ?? '',$row[$prefix.'apellido_materno'] ?? ''])));
        $result = [];
        $driverId = $this->repository->automaticConductor($caseId, $vehicleId);
        foreach ($this->repository->conductors($caseId) as $driver) {
            if ((int)$driver['id'] !== $driverId) continue;
            $result['conductor'] = ['tipo'=>'conductor','nombre'=>$name($driver),'tipo_documento'=>$driver['tipo_doc'] ?? 'DNI','numero_documento'=>$driver['num_doc'] ?? '', 'calidad'=>'Conductor','domicilio'=>$driver['domicilio'] ?? '', 'fallecido'=>mb_strtolower(trim((string)($driver['lesion'] ?? ''))) === 'fallecido'];
        }
        $ownerId = $this->repository->automaticOwner($caseId, $vehicleId);
        foreach ($this->repository->owners($caseId) as $owner) {
            if ((int)$owner['id'] !== $ownerId) continue;
            $legal = $owner['tipo_propietario'] === 'JURIDICA';
            if ($legal && empty($owner['representante_persona_id'])) continue;
            $prefix = $legal ? 'representante_' : '';
            $personId = (int)($owner[$legal ? 'representante_persona_id' : 'propietario_persona_id'] ?? 0);
            $result['propietario'] = ['tipo'=>'propietario','nombre'=>$name($owner,$prefix),'tipo_documento'=>$owner[$prefix.'tipo_doc'] ?? 'DNI','numero_documento'=>$owner[$prefix.'num_doc'] ?? '', 'calidad'=>$legal ? (trim((string)($owner['rol_legal'] ?? '')) ?: 'Representante legal').' de '.($owner['razon_social'] ?? '') : 'Propietario', 'domicilio'=>$owner[$prefix.'domicilio'] ?? '', 'fallecido'=>$personId > 0 && $this->repository->personIsDeceased($caseId,$personId)];
        }
        return $result;
    }

    private function payload(array $input, ?array $current): array
    {
        $accidenteId = (int) ($input['accidente_id'] ?? 0);
        $vehicleId = (int) ($input['involucrado_vehiculo_id'] ?? 0);
        $conductorId = $this->repository->automaticConductor($accidenteId, $vehicleId) ?? 0;
        $ownerId = $this->repository->automaticOwner($accidenteId, $vehicleId) ?? 0;
        $recipientMode = (string) ($input['receptor_tipo'] ?? ($ownerId > 0 ? 'propietario' : 'conductor'));
        $date = (string) ($current['fecha_entrega'] ?? date('Y-m-d'));
        $start = trim((string) ($input['hora_inicio'] ?? ''));
        $end = $start !== '' ? date('H:i', strtotime($start . ' +20 minutes')) : '';
        $state = (string) ($current['estado'] ?? 'Pendiente');

        if ($accidenteId <= 0 || $vehicleId <= 0 || $conductorId <= 0) {
            throw new InvalidArgumentException('El vehiculo seleccionado no tiene un conductor registrado.');
        }
        if (!$this->repository->vehicleBelongs($accidenteId, $vehicleId)) {
            throw new InvalidArgumentException('El vehiculo no pertenece al caso.');
        }
        if (!$this->repository->conductorBelongs($accidenteId, $conductorId, $vehicleId)) {
            throw new InvalidArgumentException('El conductor seleccionado no corresponde al vehiculo.');
        }
        if ($ownerId > 0) {
            if (!$this->repository->ownerBelongs($accidenteId, $ownerId, $vehicleId)) {
                throw new InvalidArgumentException('El propietario seleccionado no corresponde al vehiculo.');
            }
            if ($recipientMode === 'propietario' && !$this->repository->juridicalOwnerHasRepresentative($ownerId)) {
                throw new InvalidArgumentException('La persona juridica debe tener un representante legal registrado.');
            }
        }
        if (!in_array($recipientMode, ['propietario','conductor','otra'], true)) throw new InvalidArgumentException('Selecciona quién recibe el vehículo.');
        if ($recipientMode === 'otra') {
            $recipient = [
                'tipo'=>'otra', 'nombre'=>trim((string)($input['receptor_nombre'] ?? '')),
                'tipo_documento'=>'DNI', 'numero_documento'=>trim((string)($input['receptor_dni'] ?? '')),
                'calidad'=>trim((string)($input['receptor_calidad'] ?? '')), 'domicilio'=>trim((string)($input['receptor_domicilio'] ?? '')),
            ];
            if ($recipient['nombre'] === '' || mb_strlen($recipient['nombre']) > 255) throw new InvalidArgumentException('Ingresa el nombre completo de quien recibe (máximo 255 caracteres).');
            if (!preg_match('/^[0-9]{8}$/D', $recipient['numero_documento'])) throw new InvalidArgumentException('El DNI de quien recibe debe tener 8 dígitos.');
            if ($recipient['calidad'] === '' || mb_strlen($recipient['calidad']) > 255) throw new InvalidArgumentException('Indica el parentesco o calidad en que recibe (máximo 255 caracteres).');
            if (mb_strlen($recipient['domicilio']) > 500) throw new InvalidArgumentException('El domicilio admite hasta 500 caracteres.');
        } else {
            $options = $this->recipientOptions($accidenteId, $vehicleId);
            $recipient = $options[$recipientMode] ?? null;
            if (!$recipient) throw new InvalidArgumentException('No hay '.$recipientMode.' registrado para recibir el vehículo. Elige otra persona.');
            if (!empty($recipient['fallecido'])) throw new InvalidArgumentException('La persona seleccionada figura como fallecida. Elige otra persona e indica su calidad o parentesco.');
            unset($recipient['fallecido']);
            if ($current && (int)$current['involucrado_vehiculo_id'] === $vehicleId && ($current['receptor']['tipo'] ?? '') === $recipientMode) $recipient = $current['receptor'];
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) {
            throw new InvalidArgumentException('Completa una fecha y horas validas.');
        }
        if (strtotime($date . ' ' . $end) <= strtotime($date . ' ' . $start)) {
            throw new InvalidArgumentException('La hora de culminacion debe ser posterior a la hora de inicio.');
        }
        if (!in_array($state, self::ESTADOS, true)) {
            throw new InvalidArgumentException('Estado invalido.');
        }

        return [
            'accidente_id' => $accidenteId,
            'tipo' => self::TIPO_ENTREGA_VEHICULO,
            'involucrado_vehiculo_id' => $vehicleId,
            'conductor_involucrado_persona_id' => $conductorId,
            'propietario_vehiculo_id' => $ownerId > 0 ? $ownerId : null,
            'fecha_entrega' => $date,
            'hora_inicio' => $start,
            'hora_culminacion' => $end,
            'estado' => $state,
            'observaciones' => array_key_exists('observaciones', $input) ? trim((string) $input['observaciones']) : ($current['observaciones'] ?? null),
            'receptor' => $recipient,
        ];
    }
}
