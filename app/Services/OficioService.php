<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\OficioRepository;
use App\Support\Auth;
use InvalidArgumentException;

final class OficioService
{
    private const ESTADOS = ['BORRADOR', 'FIRMADO', 'ENVIADO', 'ANULADO', 'ARCHIVADO'];
    private const TIPOS = ['SOLICITAR', 'REMITIR'];
    private const CATEGORIAS_INICIALES = ['Cámara', 'Peritaje', 'Dosaje', 'Toxicológico', 'Actuados', 'Informe médico', 'Protocolo de necropsia', 'Boletín informativo', 'Reporte SOAT'];

    public function __construct(private OficioRepository $repository)
    {
    }

    public function gestionContext(): array { return $this->repository->gestionContext(); }

    public function gestionAnnualData(?array $existing = null): array
    {
        $latest = $this->repository->oficialAnos()[0] ?? null;
        return [
            'anio_oficio' => $existing['anio'] ?? (int)date('Y'),
            'oficial_ano_id' => $existing['oficial_ano_id'] ?? ($latest['id'] ?? ''),
        ];
    }

    public function canEdit(array $row): bool
    {
        $actor = Auth::user();
        return (int)($actor['id'] ?? 0) > 0 && ((int)($row['creado_por'] ?? 0) === (int)$actor['id'] || (int)($row['editor_encargado_id'] ?? $row['encargado_id'] ?? 0) === (int)$actor['id']);
    }

    public function formContext(?int $preselectedAccidenteId = null): array
    {
        $oficialAnos = $this->repository->oficialAnos();
        $defaultOficial = '';
        foreach ($oficialAnos as $item) {
            if ((int) ($item['vigente'] ?? 0) === 1) {
                $defaultOficial = (string) $item['id'];
                break;
            }
        }
        if ($defaultOficial === '' && $oficialAnos !== []) {
            $defaultOficial = (string) $oficialAnos[0]['id'];
        }

        return [
            'entidades' => $this->repository->entidades(),
            'entidad_categorias' => $this->repository->entidadCategorias(),
            'oficial_anos' => $oficialAnos,
            'oficial_ano_default' => $defaultOficial,
            'grado_cargo' => $this->repository->gradoCargo(),
            'tipos_diligencia' => $this->repository->tiposDiligencia(),
            'accidentes' => $this->repository->accidentes(),
            'tipos' => self::TIPOS,
            'estados' => self::ESTADOS,
            'categorias_documento' => $this->categoriasCompartidas(),
            'preselected_accidente_id' => $preselectedAccidenteId,
        ];
    }

    public function listado(array $filters): array
    {
        return [
            'rows' => $this->repository->search($filters),
            'anios' => $this->repository->availableYears(),
            'entidades' => $this->repository->entidades(),
            'estados' => self::ESTADOS,
            'tipos' => self::TIPOS,
            'categorias' => $this->categoriasCompartidas(),
        ];
    }

    public function detalle(int $id): ?array
    {
        return $this->repository->detail($id);
    }

    public function oficio(int $id): ?array
    {
        return $this->repository->find($id);
    }

    public function create(array $input): array
    {
        $payload = $this->payload($input, null);
        $payload['creado_por'] = (int) (Auth::user()['id'] ?? 0) ?: null;
        $id = $this->repository->saveWithTemplate($payload, (string) ($payload['plantilla_nueva'] ?? ''));
        return ['id' => $id, 'numero' => $payload['numero'], 'anio' => $payload['anio']];
    }

    public function update(int $id, array $input): void
    {
        if ($this->repository->find($id) === null) {
            throw new InvalidArgumentException('Oficio no encontrado.');
        }
        $existing = $this->repository->find($id);
        if (!$this->canEdit($existing)) throw new InvalidArgumentException('Solo quien registró el oficio o su encargado asignado puede editarlo.');
        $input['gestion'] = $existing['gestion'] ?? 0;
        $input['comisaria_id'] ??= $existing['comisaria_id'] ?? '';
        $input['encargado_id'] ??= $existing['encargado_id'] ?? '';
        $payload = $this->payload($input, $id);
        $this->repository->saveWithTemplate($payload, (string) ($payload['plantilla_nueva'] ?? ''), $id);
    }

    public function delete(int $id): void
    {
        if ($this->repository->find($id) === null) {
            throw new InvalidArgumentException('Oficio no encontrado.');
        }
        \App\Support\Access::requireDeleteCaseRecord((int) ($this->repository->find($id)['accidente_id'] ?? 0));
        $this->repository->delete($id);
    }

    public function changeEstado(int $id, string $estado): void
    {
        $estado = strtoupper(trim($estado));
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new InvalidArgumentException('Estado inválido.');
        }
        if ($this->repository->find($id) === null) {
            throw new InvalidArgumentException('Oficio no encontrado.');
        }
        if (!$this->canEdit($this->repository->find($id))) throw new InvalidArgumentException('No tienes permiso para modificar este oficio.');
        $this->repository->updateEstado($id, $estado);
    }

    public function defaultData(?array $row = null, ?int $preAccidenteId = null): array
    {
        $manual = [];
        $motivo = (string)($row['motivo'] ?? '');
        foreach (['vehiculo_manual' => 'Placa indicada', 'persona_manual' => 'Persona indicada', 'camara_fecha' => 'Día solicitado'] as $field => $label) {
            preg_match('/^' . preg_quote($label, '/') . ': (.*)$/mu', $motivo, $matches);
            if ($field === 'vehiculo_manual' && empty($matches)) {
                preg_match('/^Vehículo indicado: (.*)$/mu', $motivo, $matches);
                $motivo = preg_replace('/^Vehículo indicado: .*\R?/mu', '', $motivo) ?? $motivo;
            }
            $manual[$field] = $matches[1] ?? '';
            $motivo = preg_replace('/^' . preg_quote($label, '/') . ': .*\R?/mu', '', $motivo) ?? $motivo;
        }
        return $manual + [
            'firma_oficio' => $row ? $this->repository->firmaOficioDatos((int)$row['id']) : [],
            'identificacion_cadaver' => $row ? $this->repository->identificacionCadaverDatos((int)$row['id']) : [],
            'reniec' => $row ? $this->repository->reniecDatos((int)$row['id']) : [],
            'gestion' => $row['gestion'] ?? 0,
            'comisaria_id' => $row['comisaria_id'] ?? '',
            'encargado_id' => $row === null ? (Auth::user()['id'] ?? '') : ($row['encargado_id'] ?? ''),
            'accidente_id' => $row['accidente_id'] ?? ($preAccidenteId ?: ''),
            'anio_oficio' => $row['anio'] ?? date('Y'),
            'numero_oficio' => $row['numero'] ?? $this->repository->nextNumero((int)($row['anio'] ?? date('Y'))),
            'fecha_emision' => $row['fecha_emision'] ?? date('Y-m-d'),
            'oficial_ano_id' => $row['oficial_ano_id'] ?? '',
            'entidad_id' => $row['entidad_id_destino'] ?? '',
            'entidad_nombre' => '',
            'grado_cargo_nombre' => '',
            'subentidad_id' => $row['subentidad_destino_id'] ?? '',
            'grado_cargo_id' => $row['grado_cargo_id'] ?? '',
            'persona_id' => $row['persona_destino_id'] ?? '',
            'persona_destino_manual' => $row['persona_destino_manual'] ?? '',
            'tipo' => $this->asuntoTipo($row['asunto_id'] ?? null) ?: 'SOLICITAR',
            'asunto_id' => $row['asunto_id'] ?? '',
            'categoria' => $row['categoria'] ?? '',
            'motivo' => trim($motivo),
            'diligencias_solicitadas' => $row['diligencias_solicitadas'] ?? '',
            'referencia_texto' => $row['referencia_texto'] ?? '',
            'involucrado_vehiculo_id' => $row['involucrado_vehiculo_id'] ?? '',
            'involucrado_persona_id' => $row['involucrado_persona_id'] ?? '',
            'estado' => $row['estado'] ?? 'BORRADOR',
        ];
    }

    public function nextNumero(int $anio): int
    {
        return $this->repository->nextNumero($anio);
    }

    public function quickRegistrationContext(int $accidenteId): array
    {
        if (!$this->repository->accidenteExists($accidenteId)) {
            throw new InvalidArgumentException('El accidente indicado no existe.');
        }

        $context = $this->formContext($accidenteId);
        $anio = (int) date('Y');

        return [
            'accidente_id' => $accidenteId,
            'accidente_label' => $this->accidenteLabel($context['accidentes'], $accidenteId),
            'fecha_emision' => date('Y-m-d'),
            'numero_oficio' => $this->repository->nextNumero($anio),
            'oficial_ano_id' => (int) $context['oficial_ano_default'],
            'entidades' => $context['entidades'],
            'entidad_categorias' => $context['entidad_categorias'],
        ];
    }

    public function createQuick(array $input): array
    {
        $accidenteId = (int) ($input['accidente_id'] ?? 0);
        $fecha = trim((string) ($input['fecha_emision'] ?? ''));
        $numero = (int) ($input['numero_oficio'] ?? 0);
        $motivo = trim((string) ($input['motivo'] ?? ''));
        $entidadId = (int) ($input['entidad_id'] ?? 0);
        $oficialAnoId = (int) ($input['oficial_ano_id'] ?? 0);

        if (!$this->repository->accidenteExists($accidenteId)) {
            throw new InvalidArgumentException('El accidente indicado no existe.');
        }
        if ($fecha === '' || strtotime($fecha) === false) {
            throw new InvalidArgumentException('La fecha de emision es obligatoria.');
        }
        if ($numero <= 0) {
            throw new InvalidArgumentException('El numero de oficio es obligatorio.');
        }
        if ($motivo === '') {
            throw new InvalidArgumentException('El asunto es obligatorio.');
        }
        if (!$this->repository->entidadExists($entidadId)) {
            throw new InvalidArgumentException('Selecciona una entidad de destino valida.');
        }
        if ($oficialAnoId <= 0) {
            throw new InvalidArgumentException('No hay un nombre oficial del ano configurado.');
        }

        $anio = (int) date('Y', strtotime($fecha));
        if ($this->repository->numeroExists($anio, $numero)) {
            throw new InvalidArgumentException("El numero {$numero} para el ano {$anio} ya existe.");
        }

        $id = $this->repository->create([
            'accidente_id' => $accidenteId,
            'involucrado_vehiculo_id' => null,
            'numero' => $numero,
            'anio' => $anio,
            'fecha_emision' => $fecha,
            'entidad_id_destino' => $entidadId,
            'subentidad_destino_id' => null,
            'persona_destino_id' => null,
            'persona_destino_manual' => null,
            'grado_cargo_id' => null,
            'asunto_id' => null,
            'motivo' => $motivo,
            'referencia_texto' => null,
            'oficial_ano_id' => $oficialAnoId,
            'estado' => 'BORRADOR',
            'involucrado_persona_id' => null,
            'creado_por' => (int) (Auth::user()['id'] ?? 0) ?: null,
        ]);

        return ['id' => $id, 'numero' => $numero, 'anio' => $anio];
    }

    public function subentidades(int $entidadId): array
    {
        return $this->repository->subentidadesByEntidad($entidadId);
    }

    public function personas(int $entidadId): array
    {
        return $this->repository->personasByEntidad($entidadId);
    }

    public function asuntos(int $entidadId, string $tipo): array
    {
        $tipo = strtoupper(trim($tipo));
        if (!in_array($tipo, self::TIPOS, true)) {
            $tipo = 'SOLICITAR';
        }
        return $this->repository->asuntosByEntidadTipo($entidadId, $tipo);
    }

    public function asuntosCatalogo(?int $preferredId = null): array
    {
        return $this->repository->allAsuntos($preferredId);
    }

    public function asuntoInfo(int $id): ?array
    {
        return $this->repository->asuntoInfo($id);
    }

    public function asuntoVariantes(int $id): array
    {
        return $this->repository->asuntoVariantes($id);
    }

    public function plantillaInfo(int $asuntoId): array
    {
        $asunto = $this->repository->asuntoInfo($asuntoId);
        if ($asunto === null) {
            throw new InvalidArgumentException('La plantilla/asunto seleccionado no existe.');
        }

        $latest = $this->repository->latestPresetForAsunto($asuntoId);
        $source = $latest ?: [
            'entidad_id_destino' => (int) ($asunto['entidad_id'] ?? 0),
            'subentidad_destino_id' => null,
            'persona_destino_id' => null,
            'persona_destino_manual' => '',
            'grado_cargo_id' => null,
            'asunto_id' => (int) ($asunto['id'] ?? 0),
            'motivo' => (string) ($asunto['detalle'] ?? ''),
            'referencia_texto' => '',
            'diligencias_solicitadas' => '',
            'asunto_nombre' => (string) ($asunto['nombre'] ?? ''),
            'asunto_tipo' => (string) ($asunto['tipo'] ?? 'SOLICITAR'),
            'asunto_detalle' => (string) ($asunto['detalle'] ?? ''),
        ];

        $entidadId = (int) ($source['entidad_id_destino'] ?? $asunto['entidad_id'] ?? 0);
        if (\App\Support\DefuncionReniec::matches($asunto['nombre'] . ' ' . $asunto['detalle'])) {
            $entidadId = (int) $asunto['entidad_id'];
        }
        $asuntoInfo = $this->repository->asuntoInfo((int) ($source['asunto_id'] ?? $asuntoId)) ?: $asunto;
        $rules = $this->asuntoRules((string) ($asuntoInfo['nombre'] ?? ''), (string) ($asuntoInfo['detalle'] ?? ''));

        return [
            'source' => $latest ? 'latest' : 'catalog',
            'entidad_id' => $entidadId,
            'subentidad_id' => ($source['subentidad_destino_id'] ?? null) !== null ? (int) $source['subentidad_destino_id'] : '',
            'persona_id' => ($source['persona_destino_id'] ?? null) !== null ? (int) $source['persona_destino_id'] : '',
            'persona_destino_manual' => (string) ($source['persona_destino_manual'] ?? ''),
            'grado_cargo_id' => ($source['grado_cargo_id'] ?? null) !== null ? (int) $source['grado_cargo_id'] : '',
            'grado_cargo_nombre' => $this->gradoCargoLabel($this->repository->gradoCargo(), !empty($source['grado_cargo_id']) ? (int)$source['grado_cargo_id'] : null),
            'asunto_id' => (int) ($asuntoInfo['id'] ?? $asuntoId),
            'tipo' => (string) ($asuntoInfo['tipo'] ?? 'SOLICITAR'),
            'motivo' => trim((string) ($source['motivo'] ?? '')) !== '' ? trim((string) $source['motivo']) : trim((string) ($asuntoInfo['detalle'] ?? '')),
            'referencia_texto' => (string) ($source['referencia_texto'] ?? ''),
            'diligencias_solicitadas' => (string) ($source['diligencias_solicitadas'] ?? ''),
            'download' => $this->downloadMetaForAsunto((string) ($asuntoInfo['nombre'] ?? ''), (string) ($asuntoInfo['detalle'] ?? ''), (string) ($asuntoInfo['tipo'] ?? '')),
            'rules' => $rules,
        ];
    }

    public function downloadUrlForOficio(int $oficioId, ?array $row = null): string
    {
        $row ??= $this->repository->detail($oficioId);
        if ($row === null || empty($row['accidente_id'])) {
            return '';
        }
        $meta = $this->downloadMetaForAsunto(
            (string) ($row['asunto_nombre'] ?? ''),
            (string) ($row['motivo'] ?? ''),
            (string) ($row['asunto_tipo'] ?? '')
        );
        if (($meta['url'] ?? '') === '') {
            return '';
        }

        $url = str_replace('{id}', (string) $oficioId, (string) $meta['url']);
        if (($meta['key'] ?? '') === 'necropsia' && !empty($row['involucrado_persona_id'] ?? $row['inv_per_id'] ?? null)) {
            $url .= '&inv_id=' . urlencode((string) ($row['involucrado_persona_id'] ?? $row['inv_per_id']));
        }
        if (($meta['key'] ?? '') === 'remitir' && !empty($row['accidente_id'])) {
            $url .= '&accidente_id=' . urlencode((string) $row['accidente_id']);
        }
        return $url;
    }

    public function gradoCargo(): array
    {
        return $this->repository->gradoCargo();
    }

    public function vehiculosAccidente(int $accidenteId): array
    {
        return $this->repository->vehiculosByAccidente($accidenteId);
    }

    public function identificacionCadaverReferencia(int $case,int $person):array
    {
        \App\Support\Access::requireWorkspaceCase($case);
        return $this->repository->identificacionCadaverReferencia($case,$person);
    }
    public function fallecidosAccidente(int $accidenteId): array
    {
        return $this->repository->fallecidosByAccidente($accidenteId);
    }

    public function personasInformeMedicoAccidente(int $accidenteId): array
    {
        return $this->repository->personasInformeMedicoByAccidente($accidenteId);
    }

    public function accidenteIdBySidpol(string $sidpol): ?int
    {
        return $this->repository->accidenteIdBySidpol(trim($sidpol));
    }

    public function peritajeQuickContext(int $accidenteId): array
    {
        if ($accidenteId <= 0) {
            throw new InvalidArgumentException('Debes indicar el accidente para generar el peritaje.');
        }

        $context = $this->formContext($accidenteId);
        $preset = $this->resolvePeritajePreset();
        $personas = $preset['entidad_id'] > 0 ? $this->repository->personasByEntidad($preset['entidad_id']) : [];
        $gradoCargo = $this->repository->gradoCargo();
        $asunto = $this->repository->asuntoInfo($preset['asunto_id']);

        return [
            'accidente_id' => $accidenteId,
            'accidente_label' => $this->accidenteLabel($context['accidentes'], $accidenteId),
            'vehiculos' => $this->repository->vehiculosByAccidente($accidenteId),
            'anio_oficio' => (int) date('Y'),
            'fecha_emision' => date('Y-m-d'),
            'oficial_ano_id' => $context['oficial_ano_default'],
            'oficial_ano_label' => $this->oficialAnoLabel($context['oficial_anos'], (string) $context['oficial_ano_default']),
            'next_numero' => $this->repository->nextNumero((int) date('Y')),
            'preset' => [
                'entidad_id' => $preset['entidad_id'],
                'entidad_label' => $this->entidadLabel($context['entidades'], $preset['entidad_id']),
                'subentidad_id' => $preset['subentidad_id'],
                'persona_id' => $preset['persona_id'],
                'persona_label' => $this->personaLabel($personas, $preset['persona_id']),
                'grado_cargo_id' => $preset['grado_cargo_id'],
                'grado_cargo_label' => $this->gradoCargoLabel($gradoCargo, $preset['grado_cargo_id']),
                'asunto_id' => $preset['asunto_id'],
                'asunto_label' => (string) ($asunto['nombre'] ?? 'Peritaje de Constatación de daños'),
                'motivo' => $this->peritajeMotivo($preset, $asunto),
            ],
        ];
    }

    public function necropsiaQuickContext(int $accidenteId): array
    {
        if ($accidenteId <= 0) {
            throw new InvalidArgumentException('Debes indicar el accidente para generar el protocolo de necropsia.');
        }

        $context = $this->formContext($accidenteId);
        $preset = $this->resolveNecropsiaPreset();
        $personas = $preset['entidad_id'] > 0 ? $this->repository->personasByEntidad($preset['entidad_id']) : [];
        $gradoCargo = $this->repository->gradoCargo();
        $asunto = $this->repository->asuntoInfo($preset['asunto_id']);

        return [
            'accidente_id' => $accidenteId,
            'accidente_label' => $this->accidenteLabel($context['accidentes'], $accidenteId),
            'fallecidos' => $this->repository->fallecidosByAccidente($accidenteId),
            'anio_oficio' => (int) date('Y'),
            'fecha_emision' => date('Y-m-d'),
            'oficial_ano_id' => $context['oficial_ano_default'],
            'oficial_ano_label' => $this->oficialAnoLabel($context['oficial_anos'], (string) $context['oficial_ano_default']),
            'next_numero' => $this->repository->nextNumero((int) date('Y')),
            'preset' => [
                'entidad_id' => $preset['entidad_id'],
                'entidad_label' => $this->entidadLabel($context['entidades'], $preset['entidad_id']),
                'subentidad_id' => $preset['subentidad_id'],
                'persona_id' => $preset['persona_id'],
                'persona_label' => $this->personaLabel($personas, $preset['persona_id']),
                'grado_cargo_id' => $preset['grado_cargo_id'],
                'grado_cargo_label' => $this->gradoCargoLabel($gradoCargo, $preset['grado_cargo_id']),
                'asunto_id' => $preset['asunto_id'],
                'asunto_label' => (string) ($asunto['nombre'] ?? 'Protocolo de Necropsia'),
                'motivo' => $this->necropsiaMotivo($preset, $asunto),
            ],
        ];
    }

    private function asuntoTipo(mixed $asuntoId): ?string
    {
        $id = (int) $asuntoId;
        if ($id <= 0) {
            return null;
        }
        $info = $this->repository->asuntoInfo($id);
        return $info['tipo'] ?? null;
    }

    private function resolvePeritajePreset(): array
    {
        $latest = $this->repository->latestPeritajePreset();
        if ($latest !== null && (int) ($latest['entidad_id_destino'] ?? 0) > 0 && (int) ($latest['asunto_id'] ?? 0) > 0) {
            return [
                'entidad_id' => (int) $latest['entidad_id_destino'],
                'subentidad_id' => ($latest['subentidad_destino_id'] ?? null) !== null ? (int) $latest['subentidad_destino_id'] : null,
                'persona_id' => ($latest['persona_destino_id'] ?? null) !== null ? (int) $latest['persona_destino_id'] : null,
                'grado_cargo_id' => ($latest['grado_cargo_id'] ?? null) !== null ? (int) $latest['grado_cargo_id'] : null,
                'asunto_id' => (int) $latest['asunto_id'],
                'motivo' => trim((string) ($latest['motivo'] ?? '')),
            ];
        }

        $entidad = $this->repository->findEntidadByNameLike('Unidad de Peritajes');
        if ($entidad === null) {
            throw new InvalidArgumentException('No se encontró la entidad de destino para peritajes.');
        }

        $asunto = $this->repository->findAsuntoByEntidadAndNameLike((int) $entidad['id'], 'SOLICITAR', 'Peritaje');
        if ($asunto === null) {
            throw new InvalidArgumentException('No se encontró el asunto de peritaje configurado.');
        }

        $personas = $this->repository->personasByEntidad((int) $entidad['id']);

        return [
            'entidad_id' => (int) $entidad['id'],
            'subentidad_id' => null,
            'persona_id' => isset($personas[0]['id']) ? (int) $personas[0]['id'] : null,
            'grado_cargo_id' => null,
            'asunto_id' => (int) $asunto['id'],
            'motivo' => trim((string) ($asunto['detalle'] ?? '')),
        ];
    }

    private function resolveNecropsiaPreset(): array
    {
        $latest = $this->repository->latestNecropsiaPreset();
        if ($latest !== null && (int) ($latest['entidad_id_destino'] ?? 0) > 0 && (int) ($latest['asunto_id'] ?? 0) > 0) {
            return [
                'entidad_id' => (int) $latest['entidad_id_destino'],
                'subentidad_id' => ($latest['subentidad_destino_id'] ?? null) !== null ? (int) $latest['subentidad_destino_id'] : null,
                'persona_id' => ($latest['persona_destino_id'] ?? null) !== null ? (int) $latest['persona_destino_id'] : null,
                'grado_cargo_id' => ($latest['grado_cargo_id'] ?? null) !== null ? (int) $latest['grado_cargo_id'] : null,
                'asunto_id' => (int) $latest['asunto_id'],
                'motivo' => trim((string) ($latest['motivo'] ?? '')),
            ];
        }

        $asunto = $this->repository->findAsuntoByNameLike('SOLICITAR', 'Necropsia');
        if ($asunto === null) {
            throw new InvalidArgumentException('No se encontro el asunto de necropsia configurado.');
        }

        $entidadId = (int) ($asunto['entidad_id'] ?? 0);
        if ($entidadId <= 0) {
            throw new InvalidArgumentException('No se encontro la entidad de destino para necropsia.');
        }

        $personas = $this->repository->personasByEntidad($entidadId);

        return [
            'entidad_id' => $entidadId,
            'subentidad_id' => null,
            'persona_id' => isset($personas[0]['id']) ? (int) $personas[0]['id'] : null,
            'grado_cargo_id' => null,
            'asunto_id' => (int) $asunto['id'],
            'motivo' => trim((string) ($asunto['detalle'] ?? '')),
        ];
    }

    private function accidenteLabel(array $accidentes, int $accidenteId): string
    {
        foreach ($accidentes as $accidente) {
            if ((int) ($accidente['id'] ?? 0) === $accidenteId) {
                return (string) ($accidente['label'] ?? ('ACCID-' . $accidenteId));
            }
        }

        return 'ACCID-' . $accidenteId;
    }

    private function entidadLabel(array $entidades, int $entidadId): string
    {
        foreach ($entidades as $entidad) {
            if ((int) ($entidad['id'] ?? 0) !== $entidadId) {
                continue;
            }

            $nombre = trim((string) ($entidad['nombre'] ?? ''));
            $siglas = trim((string) ($entidad['siglas'] ?? ''));
            return $siglas !== '' ? ($nombre . ' (' . $siglas . ')') : $nombre;
        }

        return '';
    }

    private function personaLabel(array $personas, ?int $personaId): string
    {
        if (!$personaId) {
            return '';
        }

        foreach ($personas as $persona) {
            if ((int) ($persona['id'] ?? 0) === $personaId) {
                return trim((string) ($persona['nombre'] ?? ''));
            }
        }

        return '';
    }

    private function gradoCargoLabel(array $grados, ?int $gradoCargoId): string
    {
        if (!$gradoCargoId) {
            return '';
        }

        foreach ($grados as $grado) {
            if ((int) ($grado['id'] ?? 0) !== $gradoCargoId) {
                continue;
            }

            $nombre = trim((string) ($grado['nombre'] ?? ''));
            $abrev = trim((string)($grado['abrev'] ?? ''));
            return $nombre . ($abrev !== '' ? ' - ' . $abrev : '');
        }

        return '';
    }

    private function oficialAnoLabel(array $oficialAnos, string $oficialAnoId): string
    {
        foreach ($oficialAnos as $oficialAno) {
            if ((string) ($oficialAno['id'] ?? '') !== $oficialAnoId) {
                continue;
            }

            return trim((string) (($oficialAno['anio'] ?? '') . ' - ' . ($oficialAno['nombre'] ?? '')));
        }

        return '';
    }

    private function peritajeMotivo(array $preset, ?array $asunto): string
    {
        $motivo = trim((string) ($asunto['detalle'] ?? ''));
        if ($motivo !== '') {
            return $motivo;
        }

        $motivo = trim((string) ($preset['motivo'] ?? ''));
        if ($motivo !== '') {
            return $motivo;
        }

        return 'Solicita se realice peritaje de constatación de daños en vehículo, por motivo que se indica.';
    }

    private function necropsiaMotivo(array $preset, ?array $asunto): string
    {
        $motivo = trim((string) ($asunto['detalle'] ?? ''));
        if ($motivo !== '') {
            return $motivo;
        }

        $motivo = trim((string) ($preset['motivo'] ?? ''));
        if ($motivo !== '') {
            return $motivo;
        }

        return 'Solicita protocolo de necropsia integral y fluidos; por motivo que se indica.';
    }

    private function payload(array $input, ?int $excludeId): array
    {
        $fecha = trim((string) ($input['fecha_emision'] ?? ''));
        $anio = (int) ($input['anio_oficio'] ?? 0);
        $numeroIn = trim((string) ($input['numero_oficio'] ?? ''));
        $accidenteId = (int) ($input['accidente_id'] ?? 0);
        $entidadId = (int) ($input['entidad_id'] ?? 0);
        $entidadNombre = trim((string)($input['entidad_nombre'] ?? ''));
        $cargoNombre = trim((string)($input['grado_cargo_nombre'] ?? ''));
        if ($entidadNombre !== '') {
            $entidadId = 0;
            foreach ($this->repository->entidades() as $item) {
                $label = $item['nombre'] . ($item['siglas'] !== '' ? ' (' . $item['siglas'] . ')' : '');
                if (in_array($this->normalizeMatchText($entidadNombre), array_map([$this,'normalizeMatchText'], [$item['nombre'], $item['siglas'], $label]), true)) {
                    $entidadId = (int)$item['id'];
                    break;
                }
            }
        }

        $subentidadId = ($input['subentidad_id'] ?? '') !== '' ? (int) $input['subentidad_id'] : null;
        $personaId = ($input['persona_id'] ?? '') !== '' ? (int) $input['persona_id'] : null;
        $gradoCargoId = ($input['grado_cargo_id'] ?? '') !== '' ? (int) $input['grado_cargo_id'] : null;
        if (array_key_exists('grado_cargo_nombre', $input)) {
            $gradoCargoId = null;
            foreach ($this->repository->gradoCargo() as $item) {
                $label = $item['nombre'] . ($item['abrev'] !== '' ? ' - ' . $item['abrev'] : '');
                if ($cargoNombre !== '' && in_array($this->normalizeMatchText($cargoNombre), array_map([$this,'normalizeMatchText'], [$item['nombre'], $item['abrev'], $label, $label . ' [' . $item['tipo'] . ']']), true)) {
                    $gradoCargoId = (int)$item['id'];
                    break;
                }
            }
        }
        if (($entidadId <= 0 && mb_strlen($entidadNombre) > 200) || ($gradoCargoId === null && mb_strlen($cargoNombre) > 120)) {
            throw new InvalidArgumentException('La entidad admite 200 caracteres y el grado/cargo 120.');
        }
        $tipo = strtoupper(trim((string) ($input['tipo'] ?? 'SOLICITAR')));
        $asuntoId = (int) ($input['asunto_id'] ?? 0);
        $plantillaNombre = trim((string) ($input['plantilla_nombre'] ?? ''));
        $motivo = trim((string) ($input['asunto_texto'] ?? $input['motivo'] ?? ''));
        $diligenciasSolicitadas = trim((string) ($input['diligencias_solicitadas'] ?? ''));
        $referencia = trim((string) ($input['referencia_texto'] ?? ''));
        $personaDestinoManual = trim((string) ($input['persona_destino_manual'] ?? ''));
        $oficialAnoId = (int) ($input['oficial_ano_id'] ?? 0);
        $vehiculoId = ($input['involucrado_vehiculo_id'] ?? '') !== '' ? (int) $input['involucrado_vehiculo_id'] : null;
        $personaInvId = ($input['involucrado_persona_id'] ?? '') !== '' ? (int) $input['involucrado_persona_id'] : null;
        $estado = strtoupper(trim((string) ($input['estado'] ?? 'BORRADOR')));
        $categoria = trim((string) ($input['categoria'] ?? ''));

        if ($fecha === '') {
            throw new InvalidArgumentException('La fecha de emisión es obligatoria.');
        }
        $gestion = !empty($input['gestion']);
        if ($gestion) {
            $automatic = $this->gestionAnnualData($excludeId !== null ? $this->repository->find($excludeId) : null);
            $anio = (int)$automatic['anio_oficio'];
            $oficialAnoId = (int)$automatic['oficial_ano_id'];
        }
        $comisariaId = (int)($input['comisaria_id'] ?? 0);
        $encargadoId = !empty($input['encargado_id']) ? (int)$input['encargado_id'] : null;
        if ($gestion && ($input['case_mode'] ?? '') === 'standalone') {
            $comisariaId = 0;
            $accidenteId = 0;
        }
        if ($gestion && ($input['case_mode'] ?? '') === 'related' && ($comisariaId <= 0 || !$encargadoId || $accidenteId <= 0)) {
            throw new InvalidArgumentException('Selecciona comisaría, encargado y expediente para relacionar el oficio con un caso.');
        }
        $standalone = $gestion && $accidenteId <= 0;
        if ($standalone) { $vehiculoId = null; $personaInvId = null; }
        if ($gestion) $this->repository->validateGestion($comisariaId, $encargadoId, $accidenteId);
        elseif (!$this->repository->accidenteExists($accidenteId)) {
            throw new InvalidArgumentException('Debes seleccionar el accidente asociado.');
        }
        if ($entidadId <= 0 && $entidadNombre === '') {
            throw new InvalidArgumentException('Escribe o selecciona la entidad destino.');
        }
        if (!in_array($tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException('Tipo de asunto inválido.');
        }
        if ($plantillaNombre === '' && $asuntoId <= 0) {
            throw new InvalidArgumentException('Escribe o selecciona una plantilla/asunto.');
        }
        if (mb_strlen($plantillaNombre) > 160) {
            throw new InvalidArgumentException('La plantilla admite hasta 160 caracteres.');
        }
        $asuntoInfo = $asuntoId > 0 ? $this->repository->asuntoInfo($asuntoId) : null;
        if ($asuntoId > 0 && $asuntoInfo === null) {
            throw new InvalidArgumentException('El asunto seleccionado no existe.');
        }
        if ($plantillaNombre !== '' && $asuntoInfo !== null && !$this->repository->sameAsuntoCatalogName((string) $asuntoInfo['nombre'], $plantillaNombre)) {
            $asuntoId = 0;
            $asuntoInfo = null;
        }
        if ($asuntoInfo === null && $plantillaNombre !== '') {
            $asuntoInfo = $this->repository->findAsuntoByExactName($tipo, $plantillaNombre);
            if ($asuntoInfo !== null) {
                $asuntoId = (int) $asuntoInfo['id'];
            }
        }
        $plantillaNueva = $asuntoInfo === null ? $plantillaNombre : '';
        $asuntoInfo ??= ['nombre' => $plantillaNombre, 'detalle' => '', 'tipo' => $tipo];
        if (strtoupper((string) ($asuntoInfo['tipo'] ?? '')) !== $tipo) {
            throw new InvalidArgumentException('El asunto no corresponde al tipo seleccionado.');
        }
        if ($plantillaNombre !== '') {
            $categoria = mb_substr($plantillaNombre, 0, 100, 'UTF-8');
        } elseif ($categoria === '') {
            $categoria = mb_substr((string) ($asuntoInfo['nombre'] ?? ''), 0, 100, 'UTF-8');
        }
        if ($this->asuntoRequiereVehiculo((string) ($asuntoInfo['nombre'] ?? ''), (string) ($asuntoInfo['detalle'] ?? '')) && $vehiculoId === null && !$standalone) {
            throw new InvalidArgumentException('Selecciona el vehículo involucrado para este asunto.');
        }
        $asuntoRules = $this->asuntoRules((string) ($asuntoInfo['nombre'] ?? ''), (string) ($asuntoInfo['detalle'] ?? ''));
        $reniec = \App\Support\DefuncionReniec::matches($asuntoInfo['nombre'] . ' ' . $asuntoInfo['detalle']);
        $identificacion=$tipo==='SOLICITAR'&&\App\Support\IdentificacionCadaver::matches($asuntoInfo['nombre'].' '.$asuntoInfo['detalle']);
        $identificacionDatos=$identificacion?\App\Support\IdentificacionCadaver::validate($input['identificacion_cadaver']??[]):[];
        if($identificacion&&($standalone||$personaInvId===null))throw new InvalidArgumentException('Selecciona el expediente y su persona fallecida para solicitar la identificación.');
        $reniecDatos = $reniec ? \App\Support\DefuncionReniec::validate($input['reniec'] ?? []) : [];
        if ($reniec && ($standalone || $personaInvId === null)) throw new InvalidArgumentException('Selecciona un caso y su persona fallecida para la inscripción RENIEC.');
        if (array_key_exists('asunto_texto', $input)) {
            $motivo = preg_replace('/\s*\R\s*/u', ' ', $motivo) ?? $motivo;
            if ($asuntoRules['requires_camara_range']) {
                $desde = trim((string) ($input['camara_rango_desde'] ?? ''));
                $hasta = trim((string) ($input['camara_rango_hasta'] ?? ''));
                if (($desde !== '' || $hasta !== '') && (!preg_match('/^\d{2}:\d{2}$/D', $desde) || !preg_match('/^\d{2}:\d{2}$/D', $hasta))) {
                    throw new InvalidArgumentException('Completa ambas horas del rango de cámaras.');
                }
                if ($desde !== '' && $hasta !== '') {
                    $motivo .= "\nRango solicitado: entre las {$desde} hasta las {$hasta}.";
                }
            }
        }
        if ($asuntoRules['requires_fallecido'] && $personaInvId === null && !$standalone) {
            throw new InvalidArgumentException('Selecciona la persona fallecida para este asunto.');
        }
        if ($standalone) {
            $manualFields = [
                'vehiculo_manual' => ['Placa indicada', $this->asuntoRequiereVehiculo((string)$asuntoInfo['nombre'], (string)$asuntoInfo['detalle'])],
                'persona_manual' => ['Persona indicada', $asuntoRules['requires_fallecido'] || $asuntoRules['requires_persona_medica']],
                'camara_fecha' => ['Día solicitado', $asuntoRules['requires_camara_range']],
            ];
            foreach ($manualFields as $field => [$label, $active]) {
                if (!$active) continue;
                $value = trim((string)($input[$field] ?? ''));
                if ($value === '' && $field !== 'camara_fecha') throw new InvalidArgumentException('Completa: ' . $label . '.');
                if (mb_strlen($value) > 300 || preg_match('/[\r\n]/', $value)) throw new InvalidArgumentException('Dato manual inválido: ' . $label . '.');
                if ($field === 'camara_fecha' && $value !== '') {
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                    if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Indica un día válido para las cámaras.');
                }
                if ($value !== '') $motivo .= "\n{$label}: {$value}";
            }
        }
        if (mb_strlen($categoria) > 100) {
            throw new InvalidArgumentException('La categoría admite hasta 100 caracteres.');
        }
        if ($asuntoRules['requires_persona_medica'] && $personaInvId === null && !$standalone) {
            throw new InvalidArgumentException('Selecciona la persona herida, lesionada o fallecida para el informe medico.');
        }
        if ($this->asuntoEsInformacionDiligencias((string) ($asuntoInfo['nombre'] ?? ''), (string) ($asuntoInfo['detalle'] ?? '')) && $diligenciasSolicitadas === '') {
            throw new InvalidArgumentException('Indica una o varias diligencias cuya informacion se solicita.');
        }
        if ($oficialAnoId <= 0) {
            throw new InvalidArgumentException('Selecciona el nombre oficial del año.');
        }
        if ($motivo === '') {
            throw new InvalidArgumentException('El asunto es obligatorio.');
        }
        if ($vehiculoId !== null && !$this->repository->vehiculoBelongsAccidente($accidenteId, $vehiculoId)) {
            throw new InvalidArgumentException('El vehículo involucrado no pertenece al accidente seleccionado.');
        }
        if ($personaInvId !== null && $asuntoRules['requires_persona_medica'] && !$this->repository->personaInformeMedicoBelongsAccidente($accidenteId, $personaInvId)) {
            throw new InvalidArgumentException('La persona seleccionada no figura como herida, lesionada o fallecida en el accidente.');
        }
        if ($personaInvId !== null && !$asuntoRules['requires_persona_medica'] && !$this->repository->fallecidoBelongsAccidente($accidenteId, $personaInvId)) {
            throw new InvalidArgumentException('La persona fallecida no pertenece al accidente seleccionado.');
        }
        if ($anio <= 0) {
            $anio = (int) date('Y', strtotime($fecha));
        }
        $numero = $numeroIn !== '' ? (int) $numeroIn : $this->repository->nextNumero($anio);
        if ($numero <= 0) {
            throw new InvalidArgumentException('Número de oficio inválido.');
        }
        if ($this->repository->numeroExists($anio, $numero, $excludeId)) {
            throw new InvalidArgumentException("El número {$numero} para el año {$anio} ya existe.");
        }
        if (!in_array($estado, self::ESTADOS, true)) {
            $estado = 'BORRADOR';
        }

        return [
            'gestion' => $gestion ? 1 : 0,
            'comisaria_id' => $gestion && $comisariaId > 0 ? $comisariaId : null,
            'encargado_id' => $gestion ? $encargadoId : null,
            'accidente_id' => $accidenteId > 0 ? $accidenteId : null,
            'involucrado_vehiculo_id' => $vehiculoId,
            'numero' => $numero,
            'anio' => $anio,
            'fecha_emision' => $fecha,
            'entidad_id_destino' => $entidadId,
            'subentidad_destino_id' => $subentidadId,
            'persona_destino_id' => $personaId,
            'persona_destino_manual' => ($personaId === null && $personaDestinoManual !== '') ? $personaDestinoManual : null,
            'grado_cargo_id' => $gradoCargoId,
            'asunto_id' => $asuntoId,
            'entidad_nombre_nueva' => $entidadId > 0 ? '' : $entidadNombre,
            'grado_cargo_nombre_nuevo' => $gradoCargoId !== null ? '' : $cargoNombre,
            'reniec' => $reniecDatos,
            'identificacion_cadaver' => $identificacionDatos,
            'firma_oficio' => (new OficioFirmanteService(\App\Database\Database::connection()))->forInput($input,$excludeId?$this->repository->firmaOficioDatos($excludeId):null),
            'plantilla_nueva' => $plantillaNueva,
            'tipo' => $tipo,
            'categoria' => $categoria !== '' ? $categoria : null,
            'motivo' => $motivo,
            'diligencias_solicitadas' => $diligenciasSolicitadas !== '' ? $diligenciasSolicitadas : null,
            'referencia_texto' => $referencia !== '' ? $referencia : null,
            'oficial_ano_id' => $oficialAnoId,
            'estado' => $estado,
            'involucrado_persona_id' => $personaInvId,
        ];
    }

    private function categoriasCompartidas(): array
    {
        $unicas = [];
        foreach ([...self::CATEGORIAS_INICIALES, ...$this->repository->categoriasCompartidas()] as $categoria) {
            $categoria = trim((string) $categoria);
            if ($categoria !== '') {
                $unicas[mb_strtolower($categoria, 'UTF-8')] = $categoria;
            }
        }
        natcasesort($unicas);
        return array_values($unicas);
    }

    private function inferirCategoria(string $nombre, string $detalle): string
    {
        $texto = mb_strtolower($nombre . ' ' . $detalle, 'UTF-8');
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
        if (str_contains($texto, 'necropsia') || str_contains($texto, 'autopsia')) return 'Protocolo de necropsia';
        if (str_contains($texto, 'peritaje') || str_contains($texto, 'pericial')) return 'Peritaje';
        if (str_contains($texto, 'dosaje')) return 'Dosaje';
        if (str_contains($texto, 'toxicolog')) return 'Toxicológico';
        if (str_contains($texto, 'informe medico')) return 'Informe médico';
        if (str_contains($texto, 'soat')) return 'Reporte SOAT';
        if (str_contains($texto, 'boletin')) return 'Boletín informativo';
        if (str_contains($texto, 'camara') || str_contains($texto, 'videovigilancia')) return 'Cámara';
        if (str_contains($texto, 'actuado') || str_contains($texto, 'diligencia')) return 'Actuados';
        return '';
    }

    private function asuntoRequiereVehiculo(string $nombre, string $detalle): bool
    {
        return $this->asuntoRules($nombre, $detalle)['requires_vehicle'];
    }

    private function asuntoEsInformacionDiligencias(string $nombre, string $detalle): bool
    {
        return $this->asuntoRules($nombre, $detalle)['requires_diligencias'];
    }

    private function asuntoRequiereFallecido(string $nombre, string $detalle): bool
    {
        return $this->asuntoRules($nombre, $detalle)['requires_fallecido'];
    }

    private function asuntoRules(string $nombre, string $detalle): array
    {
        $text = $this->normalizeMatchText($nombre . ' ' . $detalle);
        $isPeritaje = str_contains($text, 'peritaje') && (str_contains($text, 'constat') || str_contains($text, 'dano'));
        $isSunarpHistorial = str_contains($text, 'sunarp') || (str_contains($text, 'historial') && str_contains($text, 'transferenc'));
        $isInformacionCertificado = str_contains($text, 'informacion') && str_contains($text, 'certificado');
        $isNecropsia = str_contains($text, 'necropsia') || str_contains($text, 'autopsia');
        $isCamara = str_contains($text, 'camara') && (str_contains($text, 'video') || str_contains($text, 'vigilancia'));
        $isInformacionDiligencias = str_contains($text, 'informacion') && str_contains($text, 'diligenc');
        $isIdentificacionCadaver = str_contains($text, 'identificacion') && str_contains($text, 'cadaver');
        $isIdentificacionVehiculo = str_contains($text, 'identificacion') && str_contains($text, 'vehiculo');
        $isInformeMedico = str_contains($text, 'informe') && str_contains($text, 'medico');

        return [
            'requires_vehicle' => $isPeritaje || $isSunarpHistorial || $isInformacionCertificado || $isIdentificacionVehiculo,
            'requires_fallecido' => $isNecropsia || $isIdentificacionCadaver || \App\Support\DefuncionReniec::matches($text),
            'requires_persona_medica' => $isInformeMedico,
            'requires_diligencias' => $isInformacionDiligencias,
            'requires_camara_range' => $isCamara,
        ];
    }

    private function downloadMetaForAsunto(string $nombre, string $detalle, string $tipo = ''): array
    {
        $text = $this->normalizeMatchText($nombre . ' ' . $detalle);
        $tipo = strtoupper(trim($tipo));
        if (\App\Support\DefuncionReniec::matches($text)) return ['key'=>'defuncion_reniec', 'label'=>'Inscripción defunción RENIEC', 'url'=>'word_oficio_defuncion_reniec.php?oficio_id={id}'];

        if (str_contains($text, 'camara') && (str_contains($text, 'video') || str_contains($text, 'vigilancia'))) {
            return ['key' => 'camara', 'label' => 'Cámara', 'url' => 'word_oficio_camaras.php?oficio_id={id}'];
        }
        if ($tipo === 'REMITIR' || (str_contains($text, 'remitir') && str_contains($text, 'diligenc'))) {
            return ['key' => 'remitir', 'label' => 'Remitir', 'url' => 'oficio_remitir_diligencia.php?oficio_id={id}'];
        }
        if (str_contains($text, 'dosaje') && (str_contains($text, 'resultado') || str_contains($text, 'etil'))) {
            return ['key' => 'dosaje', 'label' => 'Dosaje', 'url' => 'oficio_resultado_dosaje.php?oficio_id={id}'];
        }
        if (str_contains($text, 'peritaje') && (str_contains($text, 'constat') || str_contains($text, 'dano'))) {
            return ['key' => 'peritaje', 'label' => 'Peritaje', 'url' => 'oficio_peritaje.php?oficio_id={id}'];
        }
        if (str_contains($text, 'identificacion') && str_contains($text, 'cadaver')) {
            if (is_file(dirname(__DIR__, 2) . '/plantillas/identificacion_cadaver_UTANFOR.docx')) {
                return ['key' => 'identificacion_cadaver', 'label' => 'Identificacion de cadaver', 'url' => 'word_oficio_identificacion_cadaver.php?oficio_id={id}'];
            }
            return ['key' => 'identificacion_cadaver', 'label' => '', 'url' => ''];
        }
        if (str_contains($text, 'necropsia') || str_contains($text, 'autopsia')) {
            return ['key' => 'necropsia', 'label' => 'Necropsia', 'url' => 'oficio_protocolo.php?oficio_id={id}'];
        }
        if (str_contains($text, 'identificacion') && str_contains($text, 'vehiculo')) {
            if (is_file(dirname(__DIR__, 2) . '/plantillas/oficio_identificacion_vehiculo-DEPPIRV.docx')) {
                return ['key' => 'identificacion_vehiculo', 'label' => 'Identificacion de vehiculo', 'url' => 'word_oficio_identificacion_vehiculo.php?oficio_id={id}'];
            }
            return ['key' => 'identificacion_vehiculo', 'label' => '', 'url' => ''];
        }
        if (str_contains($text, 'sunarp') || (str_contains($text, 'historial') && str_contains($text, 'transferenc'))) {
            return ['key' => 'sunarp', 'label' => 'SUNARP', 'url' => 'word_oficio_sunarp_historial_transferencias.php?oficio_id={id}'];
        }
        if (str_contains($text, 'informacion') && str_contains($text, 'certificado')) {
            return ['key' => 'uper', 'label' => 'UPER', 'url' => 'word_oficio_informacion_certificado_uper.php?oficio_id={id}'];
        }
        if (str_contains($text, 'informacion') && str_contains($text, 'diligenc')) {
            return ['key' => 'diligencias', 'label' => 'Diligencias', 'url' => 'word_oficio_informacion_diligencias_comisaria.php?oficio_id={id}'];
        }
        if (str_contains($text, 'informe') && str_contains($text, 'medico')) {
            return ['key' => 'informe_medico', 'label' => 'Informe medico', 'url' => 'word_oficio_informe_medico.php?oficio_id={id}'];
        }

        return ['key' => '', 'label' => '', 'url' => ''];
    }

    private function normalizeMatchText(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n',
        ]);
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text) ?? $text;
        return trim($text);
    }
}
