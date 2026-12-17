<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/db.php';

use App\Repositories\PersonaRepository;
use App\Repositories\AbogadoRepository;
use App\Repositories\AccidenteRepository;
use App\Repositories\DiligenciaPendienteRepository;
use App\Repositories\DocumentoManifestacionRepository;
use App\Repositories\ItpRepository;
use App\Repositories\OficioRepository;
use App\Repositories\InvolucradoPersonaRepository;
use App\Repositories\PolicialIntervinienteRepository;
use App\Repositories\PropietarioVehiculoRepository;
use App\Repositories\VehiculoRepository;
use App\Services\AbogadoService;
use App\Services\AccidenteService;
use App\Services\DiligenciaPendienteService;
use App\Services\DocumentoManifestacionService;
use App\Services\ItpService;
use App\Services\OficioService;
use App\Services\InvolucradoPersonaService;
use App\Services\PersonaService;
use App\Services\PolicialIntervinienteService;
use App\Services\PropietarioVehiculoService;
use App\Services\VehiculoService;
use App\Support\GeoSearch;

header('Content-Type: text/html; charset=utf-8');

if (!isset($pdo) && isset($db) && $db instanceof PDO) {
    $pdo = $db;
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("SET NAMES utf8mb4");

$accidenteRepo = new AccidenteRepository($pdo);
$accidenteService = new AccidenteService($accidenteRepo);
$oficioService = new OficioService(new OficioRepository($pdo));
$oficioContext = $oficioService->formContext();
$oficioEstados = $oficioContext['estados'] ?? ['BORRADOR', 'FIRMADO', 'ENVIADO', 'ANULADO', 'ARCHIVADO'];
$categoriasDocumentales = $oficioContext['categorias_documento'] ?? [];
$googleMapsApiKey = trim((string) app_config('services.google_maps.js_api_key', ''));

function h($value): string
{
    return htmlspecialchars(normalize_mojibake((string) $value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function normalize_mojibake(string $value): string
{
    if ($value === '' || !preg_match('/[ÃÂâ]/u', $value)) {
        return $value;
    }

    $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    if (is_string($converted) && $converted !== '' && mb_check_encoding($converted, 'UTF-8')) {
        return $converted;
    }

    return $value;
}

function fmt($value): string
{
    $value = trim((string) ($value ?? ''));
    return $value !== '' ? h($value) : '—';
}

function is_empty_display_value($value): bool
{
    $text = trim((string) ($value ?? ''));
    return $text === '' || $text === '-' || $text === '—';
}

function parse_gps_string(?string $raw): ?array
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return null;
    }

    if (!preg_match('/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/', $raw, $match)) {
        return null;
    }

    $lat = (float) $match[1];
    $lng = (float) $match[2];

    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        return null;
    }

    return ['lat' => $lat, 'lng' => $lng];
}

function build_google_maps_url(float $lat, float $lng): string
{
    return 'https://www.google.com/maps?q=' . rawurlencode(number_format($lat, 6, '.', '') . ',' . number_format($lng, 6, '.', ''));
}

function full_name(array $row): string
{
    $name = trim(
        (string) ($row['nombres'] ?? '') . ' '
        . (string) ($row['apellido_paterno'] ?? '') . ' '
        . (string) ($row['apellido_materno'] ?? '')
    );
    return preg_replace('/\s+/u', ' ', $name) ?: '';
}

function person_label(array $row): string
{
    $name = full_name($row);
    return $name !== '' ? $name : ('Persona #' . (int) ($row['persona_id'] ?? 0));
}

function person_doc_label(?string $tipoDoc): string
{
    $tipoDoc = mb_strtoupper(trim((string) ($tipoDoc ?? '')), 'UTF-8');

    return match ($tipoDoc) {
        'DNI' => 'DNI',
        'CE' => 'Carnet de extranjería',
        'PAS' => 'Pasaporte',
        'OTRO' => 'Documento',
        default => $tipoDoc !== '' ? $tipoDoc : 'Documento',
    };
}

function person_heading_suffix(array $row): string
{
    $parts = [];

    $numDoc = trim((string) ($row['num_doc'] ?? ''));
    if ($numDoc !== '') {
        $parts[] = person_doc_label((string) ($row['tipo_doc'] ?? '')) . ' ' . $numDoc;
    }

    $edad = trim((string) ($row['edad'] ?? ''));
    if ($edad !== '') {
        $parts[] = $edad . ' años';
    }

    if ($parts === []) {
        return '';
    }

    return ' (' . implode(' · ', $parts) . ')';
}

function person_heading_meta(array $row): string
{
    return trim(person_heading_suffix($row), ' ()');
}

function fecha_hora_corta_esp(?string $value): string
{
    if (!$value || !strtotime($value)) {
        return '—';
    }

    $months = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
    $time = strtotime($value);

    return date('d', $time) . $months[(int) date('n', $time) - 1] . date('Y H:i', $time);
}

function fecha_simple(?string $value): string
{
    if (!$value || !strtotime($value)) {
        return '—';
    }
    return date('d/m/Y', strtotime($value));
}

function fecha_generales_ley(?string $value): string
{
    if (!$value || !strtotime($value)) {
        return '';
    }

    $months = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
    $time = strtotime($value);

    return date('d', $time) . $months[(int) date('n', $time) - 1] . date('Y', $time);
}

function fecha_hora_simple(?string $value): string
{
    if (!$value || !strtotime($value)) {
        return '—';
    }
    return date('d/m/Y H:i', strtotime($value));
}

function format_list_item_case(string $item, bool $capitalize = false): string
{
    $item = preg_replace('/\s+/u', ' ', trim($item)) ?? trim($item);
    if ($item === '') {
        return '';
    }

    $item = mb_strtolower($item, 'UTF-8');
    if (!$capitalize) {
        return $item;
    }

    return mb_strtoupper(mb_substr($item, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($item, 1, null, 'UTF-8');
}

function join_con_y(array $items): string
{
    $items = array_values(array_filter(array_map(static fn($item) => preg_replace('/\s+/u', ' ', trim((string) $item)) ?? trim((string) $item), $items)));
    $count = count($items);

    if ($count === 0) {
        return '—';
    }
    if ($count === 1) {
        return h(format_list_item_case($items[0], true));
    }
    if ($count === 2) {
        return h(format_list_item_case($items[0], true)) . ' y ' . h(format_list_item_case($items[1]));
    }

    $escaped = [];
    foreach ($items as $index => $item) {
        $escaped[] = h(format_list_item_case($item, $index === 0));
    }
    return implode(', ', array_slice($escaped, 0, -1)) . ' y ' . end($escaped);
}

function compact_text(?string $value): string
{
    return preg_replace('/\s+/u', ' ', trim((string) ($value ?? ''))) ?: '';
}

function lower_text(string $value): string
{
    return mb_strtolower(compact_text($value), 'UTF-8');
}

function title_text(string $value): string
{
    $text = compact_text($value);
    if ($text === '') {
        return '';
    }

    return mb_convert_case(mb_strtolower($text, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

function upper_text(string $value): string
{
    $text = compact_text($value);
    return $text !== '' ? mb_strtoupper($text, 'UTF-8') : '';
}

function person_name_generales_ley(array $row): string
{
    $parts = array_filter([
        title_text((string) ($row['nombres'] ?? '')),
        upper_text((string) ($row['apellido_paterno'] ?? '')),
        upper_text((string) ($row['apellido_materno'] ?? '')),
    ], static fn(string $item): bool => $item !== '');

    return $parts !== [] ? implode(' ', $parts) : '';
}

function unique_text_values(array $values): array
{
    $unique = [];
    $seen = [];

    foreach ($values as $value) {
        $text = compact_text((string) $value);
        if ($text === '') {
            continue;
        }

        $hash = mb_strtolower($text, 'UTF-8');
        if (isset($seen[$hash])) {
            continue;
        }

        $seen[$hash] = true;
        $unique[] = $text;
    }

    return $unique;
}

function join_location_parts(array $values): string
{
    $parts = unique_text_values($values);
    return $parts !== [] ? implode(', ', $parts) : '';
}

function persona_generales_ley_text(array $row): string
{
    $name = person_name_generales_ley($row);
    if ($name === '') {
        $name = 'Persona sin identificar';
    }

    $clauses = [];

    $edad = compact_text((string) ($row['edad'] ?? ''));
    $nameWithAge = $name;
    if ($edad !== '') {
        $nameWithAge .= ' (' . $edad . ')';
    }

    $fechaNacimiento = fecha_generales_ley((string) ($row['fecha_nacimiento'] ?? ''));
    if ($fechaNacimiento !== '') {
        $clauses[] = 'fecha de nacimiento ' . $fechaNacimiento;
    }

    $naturalDe = title_text((string) ($row['departamento_nac'] ?? ''));
    if ($naturalDe !== '') {
        $clauses[] = 'natural de ' . $naturalDe;
    }

    $estadoCivil = lower_text((string) ($row['estado_civil'] ?? ''));
    if ($estadoCivil !== '') {
        $clauses[] = 'estado civil ' . $estadoCivil;
    }

    $gradoInstruccion = lower_text((string) ($row['grado_instruccion'] ?? ''));
    if ($gradoInstruccion !== '') {
        $clauses[] = 'grado de instrucción ' . $gradoInstruccion;
    }

    $tipoDoc = compact_text((string) ($row['tipo_doc'] ?? ''));
    $numDoc = compact_text((string) ($row['num_doc'] ?? ''));
    if ($numDoc !== '') {
        $docLabel = $tipoDoc !== '' ? mb_strtoupper($tipoDoc, 'UTF-8') : 'DOCUMENTO';
        $clauses[] = 'con ' . $docLabel . ' N° ' . $numDoc;
    }

    $padre = title_text((string) ($row['nombre_padre'] ?? ''));
    $madre = title_text((string) ($row['nombre_madre'] ?? ''));
    $sexo = mb_strtoupper(compact_text((string) ($row['sexo'] ?? '')), 'UTF-8');
    $filiacion = $sexo === 'F' ? 'hija' : 'hijo';
    if ($padre !== '' && $madre !== '') {
        $clauses[] = $filiacion . ' de don ' . $padre . ' y doña ' . $madre;
    } elseif ($padre !== '') {
        $clauses[] = $filiacion . ' de don ' . $padre;
    } elseif ($madre !== '') {
        $clauses[] = $filiacion . ' de doña ' . $madre;
    }

    $domicilioBase = title_text((string) ($row['domicilio'] ?? ''));
    $domicilioUbicacion = join_location_parts([
        title_text((string) ($row['domicilio_distrito'] ?? '')),
        title_text((string) ($row['domicilio_provincia'] ?? '')),
        title_text((string) ($row['domicilio_departamento'] ?? '')),
    ]);
    $domicilio = join_location_parts([$domicilioBase, $domicilioUbicacion]);
    if ($domicilio !== '') {
        $clauses[] = ($sexo === 'F' ? 'domiciliada en ' : 'domiciliado en ') . $domicilio;
    }

    $texto = '<span class="persona-story-name">' . h($nameWithAge) . '</span>';
    if ($clauses !== []) {
        $texto .= ' ' . h(implode(', ', $clauses)) . '.';
    }

    return $texto;
}

function persona_generales_ley_copy_text(array $row): string
{
    $html = persona_generales_ley_text($row);
    $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return $text !== '' ? (preg_replace('/\s+/u', ' ', $text) ?: $text) : '—';
}

function render_persona_story_block(array $row, string $title = 'Generales de ley'): string
{
    $html = '<div class="persona-story-block">';
    $html .= '<div class="persona-story-head">';
    $html .= '<h3 class="persona-story-title">' . h($title) . '</h3>';
    $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h(persona_generales_ley_copy_text($row)) . '" aria-label="Copiar generales de ley" title="Copiar generales de ley">⧉</button>';
    $html .= '</div>';
    $html .= '<p class="persona-story-text">' . persona_generales_ley_text($row) . '</p>';
    $html .= '</div>';

    return $html;
}

function join_con_y_text(array $items): string
{
    $items = array_values(array_filter(array_map(static fn($item) => preg_replace('/\s+/u', ' ', trim((string) $item)) ?? trim((string) $item), $items)));
    $count = count($items);

    if ($count === 0) {
        return '';
    }
    if ($count === 1) {
        return format_list_item_case($items[0], true);
    }
    if ($count === 2) {
        return format_list_item_case($items[0], true) . ' y ' . format_list_item_case($items[1]);
    }

    $formatted = [];
    foreach ($items as $index => $item) {
        $formatted[] = format_list_item_case($item, $index === 0);
    }

    return implode(', ', array_slice($formatted, 0, -1)) . ' y ' . end($formatted);
}

function fecha_hora_aprox_text(?string $value): string
{
    if (!$value || !strtotime($value)) {
        return '—';
    }

    $time = strtotime($value);
    return fecha_generales_ley($value) . '; ' . date('H:i', $time) . ' horas, aprox.';
}

function participant_intervention_text(array $row): string
{
    $name = person_name_generales_ley($row);
    if ($name === '') {
        $name = 'Persona sin identificar';
    }

    $text = $name;
    $edad = compact_text((string) ($row['edad'] ?? ''));
    if ($edad !== '') {
        $text .= ' (' . $edad . ')';
    }

    $nacionalidad = title_text((string) ($row['nacionalidad'] ?? ''));
    if ($nacionalidad !== '') {
        $text .= ', de nacionalidad ' . $nacionalidad;
    }

    return $text . '.';
}

function summary_unit_heading(array $summaryUnit): string
{
    $ut = compact_text((string) ($summaryUnit['ut'] ?? 'UT'));
    $vehicles = $summaryUnit['vehiculos'] ?? [];

    if ($vehicles === []) {
        return $ut . ':';
    }

    if (count($vehicles) > 1) {
        $plates = array_values(array_filter(array_map(static fn(array $vehicle): string => compact_text((string) ($vehicle['veh_placa'] ?? '')), $vehicles)));
        return $ut . ' Combinado vehicular de placa ' . implode('/', $plates) . ':';
    }

    $vehicle = $vehicles[0];
    $typeLabel = (string) ($vehicle['veh_tipo'] ?? 'Vehículo');
    // The catalog label is "code - name"; headings display only the name.
    $typeParts = explode(' - ', $typeLabel, 2);
    $type = title_text(trim($typeParts[1] ?? $typeParts[0]));
    $plate = compact_text((string) ($vehicle['veh_placa'] ?? ''));
    return trim($ut . ' ' . $type . ($plate !== '' ? ' con placa ' . $plate : '')) . ':';
}

function summary_person_compact_status(array $person): string
{
    $name = compact_text(person_label($person));
    $lesion = title_text((string) ($person['lesion'] ?? ''));

    if ($name === '') {
        $name = 'Persona sin identificar';
    }

    return $lesion !== '' ? $name . ' (' . $lesion . ')' : $name;
}

function summary_unit_card_subtitle(array $summaryUnit, array $unitDrivers, array $unitCompanions = []): string
{
    $parts = [];

    if ($unitDrivers !== []) {
        $driverNames = array_values(array_filter(array_map(
            static fn(array $driver): string => compact_text(person_label($driver)),
            $unitDrivers
        )));
        if ($driverNames !== []) {
            $parts[] = (count($driverNames) > 1 ? 'Conductores: ' : 'Conductor: ') . implode(' / ', $driverNames);
        }

        $driverInjuries = array_values(array_unique(array_filter(array_map(
            static fn(array $driver): string => title_text((string) ($driver['lesion'] ?? '')),
            $unitDrivers
        ))));
        if ($driverInjuries !== []) {
            $parts[] = implode(' / ', $driverInjuries);
        }
    } else {
        $parts[] = 'Sin conductor registrado';
    }

    if ($unitCompanions !== []) {
        $companionLabels = array_values(array_filter(array_map(
            static fn(array $person): string => summary_person_compact_status($person),
            $unitCompanions
        )));
        if ($companionLabels !== []) {
            $parts[] = (count($companionLabels) > 1 ? 'Ocupantes/Pasajeros: ' : 'Ocupante/Pasajero: ') . implode(' / ', $companionLabels);
        }
    }

    $plates = array_values(array_unique(array_filter(array_map(
        static fn(array $vehicle): string => compact_text((string) ($vehicle['veh_placa'] ?? '')),
        $summaryUnit['vehiculos'] ?? []
    ))));
    if ($plates !== []) {
        $parts[] = 'Placa ' . implode(' / ', $plates);
    }

    return implode(' · ', $parts);
}

function summary_role_heading(array $row): string
{
    $role = title_text((string) ($row['rol_nombre'] ?? 'Participante'));
    $lesion = mb_strtolower(compact_text((string) ($row['lesion'] ?? '')), 'UTF-8');
    if (str_contains($lesion, 'fall') && str_contains(mb_strtolower($role, 'UTF-8'), 'peat')) {
        return 'Peatón: OCCISO';
    }
    if (str_contains($lesion, 'fall') && !str_contains(mb_strtolower($role, 'UTF-8'), 'occiso')) {
        return $role . ': OCCISO';
    }

    return rtrim($role, ':') . ':';
}

function summary_units_intervention_html(array $summaryUnits, array $summaryPeatones, array $summaryOtrosSinUnidad): string
{
    $parts = [];

    foreach ($summaryUnits as $summaryUnit) {
        $chunk = '<div class="intervention-unit-block">';
        $chunk .= '<div class="intervention-unit-title"><strong>' . h(summary_unit_heading($summaryUnit)) . '</strong></div>';
        foreach (($summaryUnit['personas'] ?? []) as $person) {
            $chunk .= '<div class="intervention-unit-role"><strong>' . h(summary_role_heading($person)) . '</strong></div>';
            $chunk .= '<div class="intervention-unit-person">' . h(participant_intervention_text($person)) . '</div>';
        }
        $chunk .= '</div>';
        $parts[] = $chunk;
    }

    foreach ($summaryPeatones as $person) {
        $chunk = '<div class="intervention-unit-block">';
        $chunk .= '<div class="intervention-unit-role"><strong>' . h(summary_role_heading($person)) . '</strong></div>';
        $chunk .= '<div class="intervention-unit-person">' . h(participant_intervention_text($person)) . '</div>';
        $chunk .= '</div>';
        $parts[] = $chunk;
    }

    foreach ($summaryOtrosSinUnidad as $person) {
        $chunk = '<div class="intervention-unit-block">';
        $chunk .= '<div class="intervention-unit-role"><strong>' . h(summary_role_heading($person)) . '</strong></div>';
        $chunk .= '<div class="intervention-unit-person">' . h(participant_intervention_text($person)) . '</div>';
        $chunk .= '</div>';
        $parts[] = $chunk;
    }

    return $parts !== [] ? implode('', $parts) : '—';
}

function summary_units_intervention_text(array $summaryUnits, array $summaryPeatones, array $summaryOtrosSinUnidad): string
{
    $parts = [];

    foreach ($summaryUnits as $summaryUnit) {
        $chunk = [summary_unit_heading($summaryUnit)];
        foreach (($summaryUnit['personas'] ?? []) as $person) {
            $chunk[] = summary_role_heading($person);
            $chunk[] = participant_intervention_text($person);
        }
        $parts[] = implode("\n", $chunk);
    }

    foreach ($summaryPeatones as $person) {
        $parts[] = summary_role_heading($person) . "\n" . participant_intervention_text($person);
    }

    foreach ($summaryOtrosSinUnidad as $person) {
        $parts[] = summary_role_heading($person) . "\n" . participant_intervention_text($person);
    }

    return $parts !== [] ? implode("\n", $parts) : '—';
}

function resolve_active_views(PDO $pdo, string $sql): string
{
    static $cache = [];
    return preg_replace_callback('/(?<![a-zA-Z0-9_])([a-zA-Z_][a-zA-Z0-9_]*)_activos(?![a-zA-Z0-9_])/u', static function (array $match) use ($pdo, &$cache): string {
        $view = $match[1] . '_activos';
        if (!array_key_exists($view, $cache)) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
            $st->execute([$view]);
            $cache[$view] = (int) $st->fetchColumn() > 0;
        }
        return $cache[$view] ? $view : $match[1];
    }, $sql) ?? $sql;
}

function safe_query_all(PDO $pdo, string $sql, array $params = []): array
{
    try {
        $st = $pdo->prepare(resolve_active_views($pdo, $sql));
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function safe_query_one(PDO $pdo, string $sql, array $params = []): ?array
{
    try {
        $st = $pdo->prepare(resolve_active_views($pdo, $sql));
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function safe_column_exists(PDO $pdo, string $table, string $column): bool
{
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$table, $column]);
        return (int) $st->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function role_chip_class(string $role): string
{
    $roleKey = mb_strtolower(trim($role), 'UTF-8');
    if ($roleKey === '') {
        return 'chip-role';
    }
    if (str_contains($roleKey, 'conduct')) {
        return 'chip-role chip-conductor';
    }
    if (str_contains($roleKey, 'peat')) {
        return 'chip-role chip-peaton';
    }
    if (str_contains($roleKey, 'pasaj')) {
        return 'chip-role chip-pasajero';
    }
    if (str_contains($roleKey, 'ocup')) {
        return 'chip-role chip-ocupante';
    }
    if (str_contains($roleKey, 'testig')) {
        return 'chip-role chip-testigo';
    }
    return 'chip-role';
}

function lesion_chip_class(string $lesion): string
{
    $lesion = mb_strtolower(trim($lesion), 'UTF-8');
    if ($lesion === '') {
        return 'chip-status';
    }
    if (str_contains($lesion, 'iles')) {
        return 'chip-status chip-status-ok';
    }
    if (str_contains($lesion, 'heri')) {
        return 'chip-status chip-status-warn';
    }
    if (str_contains($lesion, 'fall')) {
        return 'chip-status chip-status-danger';
    }
    return 'chip-status';
}

function tab_person_label(array $row): string
{
    $class = !empty($row['vehiculo_id']) ? 'Con vehículo' : 'Sin vehículo';
    $role = trim((string) ($row['rol_nombre'] ?? 'Sin rol'));
    return $class . ' · ' . $role;
}

function tab_person_short_name(array $row): string
{
    $name = trim((string) ($row['nombres'] ?? ''));
    if ($name !== '') {
        return $name;
    }
    $name = trim((string) ($row['apellido_paterno'] ?? ''));
    return $name !== '' ? $name : ('P' . (int) ($row['persona_id'] ?? 0));
}

function is_conductor(array $row): bool
{
    $role = mb_strtolower(trim((string) ($row['rol_nombre'] ?? '')), 'UTF-8');
    if ($role === '') {
        return false;
    }
    return str_contains($role, 'conductor') || str_contains($role, 'chofer');
}

function is_pasajero_ocupante(array $row): bool
{
    $role = role_key($row);
    return str_contains($role, 'pasaj') || str_contains($role, 'ocup');
}

function role_key(array $row): string
{
    return mb_strtolower(trim((string) ($row['rol_nombre'] ?? '')), 'UTF-8');
}

function needs_lc(array $row): bool
{
    return is_conductor($row);
}

function needs_rml(array $row): bool
{
    $role = role_key($row);
    $lesion = mb_strtolower(trim((string) ($row['lesion'] ?? '')), 'UTF-8');
    return str_contains($role, 'conductor') || str_contains($lesion, 'herido');
}

function needs_dos(array $row): bool
{
    $role = role_key($row);
    return str_contains($role, 'conductor')
        || str_contains($role, 'peat')
        || str_contains($role, 'pasaj')
        || str_contains($role, 'ocup');
}

function needs_man(array $row): bool
{
    return (int) ($row['rol_id'] ?? 0) > 0;
}

function needs_occ(array $row): bool
{
    $lesion = mb_strtolower(trim((string) ($row['lesion'] ?? '')), 'UTF-8');
    return $lesion === 'fallecido';
}

function needs_herido(array $row): bool
{
    $lesion = mb_strtolower(trim((string) ($row['lesion'] ?? '')), 'UTF-8');
    return str_contains($lesion, 'heri');
}

function whatsapp_accident_context(array $modalidades, ?string $fechaAccidente, ?string $lugarAccidente, ?string $sidpol = null): string
{
    $parts = [];
    $modalidad = trim(join_con_y($modalidades));
    if ($modalidad !== '') {
        $parts[] = 'accidente de tránsito ' . $modalidad;
    } else {
        $parts[] = 'accidente de tránsito en investigación';
    }

    $fecha = fecha_hora_aprox_text($fechaAccidente);
    if ($fecha !== '' && $fecha !== '—') {
        $parts[] = 'suscitado el ' . $fecha;
    }

    $lugar = trim((string) $lugarAccidente);
    if ($lugar !== '') {
        $parts[] = 'en ' . $lugar;
    }

    $sidpol = trim((string) $sidpol);
    if ($sidpol !== '') {
        $parts[] = 'registro SIDPOL ' . $sidpol;
    }

    return implode(', ', $parts);
}

function whatsapp_base_greeting(): string
{
    return \App\Support\Access::greeting((int)($GLOBALS['accidenteId'] ?? $GLOBALS['accidente_id'] ?? $_GET['accidente_id'] ?? 0));
}

function whatsapp_message_pack(array $modalidades, ?string $fechaAccidente, ?string $lugarAccidente, ?string $sidpol = null): array
{
    $greeting = whatsapp_base_greeting();
    $context = whatsapp_accident_context($modalidades, $fechaAccidente, $lugarAccidente, $sidpol);

    return [
        'saludo' => $greeting . ', a cargo de la investigación por el ' . $context . '.',
        'citacion' => \App\Support\CitacionWhatsApp::message($greeting, ['fecha_accidente' => $fechaAccidente, 'lugar' => $lugarAccidente, 'registro_sidpol' => $sidpol], implode(', ', $modalidades)),
        'meet' => $greeting . '. Se le comunica que la manifestación se realizará de manera virtual mediante Google Meet, respecto al ' . $context . '. Motivo: recepción de manifestación como parte de las diligencias de investigación. Enlace Google Meet: {meet_link}. Sírvase ingresar puntualmente y tener a la mano su documento de identidad.',
    ];
}

function whatsapp_contact_message(array $modalidades, ?string $fechaAccidente, ?string $lugarAccidente): string
{
    return whatsapp_message_pack($modalidades, $fechaAccidente, $lugarAccidente)['saludo'];
}

function whatsapp_link(string $phone, string $message): string
{
    $phone = preg_replace('/\D+/', '', $phone);
    if ($phone === '') {
        return 'https://wa.me/?text=' . rawurlencode($message);
    }

    return 'https://wa.me/' . rawurlencode($phone) . '?text=' . rawurlencode($message);
}

function render_whatsapp_message_actions(string $phone, array $messages): string
{
    $phone = preg_replace('/\D+/', '', $phone);
    $saludo = (string) ($messages['saludo'] ?? '');
    $citacion = (string) ($messages['citacion'] ?? $saludo);
    $meet = (string) ($messages['meet'] ?? $citacion);

    static $contactIndex = 0;
    $menuId = 'person-contact-' . ++$contactIndex;
    return '<button type="button" class="quick-pill-btn whatsapp person-contact-trigger" popovertarget="' . $menuId . '" aria-label="Opciones de WhatsApp" title="Opciones de WhatsApp"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M20.52 3.48A11.88 11.88 0 0 0 12.06 0C5.47 0 .11 5.36.11 11.95c0 2.1.55 4.15 1.6 5.96L0 24l6.26-1.64a11.93 11.93 0 0 0 5.8 1.48h.01C18.65 23.84 24 18.48 24 11.9c0-3.19-1.24-6.19-3.48-8.42ZM12.07 21.82a9.9 9.9 0 0 1-5.05-1.38l-.36-.21-3.71.97.99-3.61-.24-.37a9.86 9.86 0 0 1-1.52-5.27c0-5.47 4.45-9.92 9.92-9.92a9.86 9.86 0 0 1 7.02 2.91 9.86 9.86 0 0 1 2.9 7.02c0 5.47-4.45 9.92-9.95 9.92Zm5.44-7.43c-.3-.15-1.77-.87-2.04-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.95 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.47-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.18-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.49s1.07 2.89 1.22 3.09c.15.2 2.1 3.2 5.09 4.49.71.31 1.27.49 1.7.63.71.23 1.36.2 1.87.12.57-.09 1.77-.72 2.02-1.42.25-.7.25-1.3.17-1.42-.07-.13-.27-.2-.57-.35Z"/></svg></button><div id="' . $menuId . '" class="person-contact-options" popover>'
        . '<a class="quick-pill-btn whatsapp" href="' . h(whatsapp_link($phone, $saludo)) . '" target="_blank" rel="noopener" aria-label="WhatsApp saludo" title="WhatsApp saludo">WA</a>'
        . '<a class="quick-pill-btn whatsapp whatsapp-citacion" href="' . h(whatsapp_link($phone, $citacion)) . '" target="_blank" rel="noopener" aria-label="WhatsApp citación policial" title="WhatsApp citación policial">CIT</a>'
        . '<button type="button" class="quick-pill-btn whatsapp whatsapp-meet js-whatsapp-meet" data-wa-phone="' . h($phone) . '" data-wa-template="' . h($meet) . '" aria-label="WhatsApp manifestación virtual con Google Meet" title="WhatsApp manifestación virtual con Google Meet">MEET</button></div>';
}

function person_tab_tone_class(array $row): string
{
    if (needs_occ($row)) {
        return 'tab-occiso';
    }
    if (is_conductor($row)) {
        return 'tab-driver';
    }
    if (needs_herido($row)) {
        return 'tab-herido';
    }
    return '';
}

function person_panel_tone_class(array $row): string
{
    if (needs_occ($row)) {
        return 'occiso-panel';
    }
    if (is_conductor($row)) {
        return 'driver-panel';
    }
    if (needs_herido($row)) {
        return 'herido-panel';
    }
    return '';
}

function es_participacion_combinada(?string $tipo): bool
{
    return in_array((string) ($tipo ?? ''), ['Combinado vehicular 1', 'Combinado vehicular 2'], true);
}

function vehiculo_placa_visible(?string $placa): string
{
    $placa = trim((string) ($placa ?? ''));
    if ($placa === '') {
        return '';
    }

    return str_starts_with($placa, 'SPLACA') ? 'SIN PLACA' : $placa;
}

function ut_sort_index(?string $value): int
{
    $value = trim((string) ($value ?? ''));
    if (preg_match('/^UT-(\d+)$/i', $value, $matches)) {
        return (int) $matches[1];
    }

    return 999;
}

function summary_letter(int $index): string
{
    $index = max(0, $index);
    $label = '';

    do {
        $label = chr(65 + ($index % 26)) . $label;
        $index = intdiv($index, 26) - 1;
    } while ($index >= 0);

    return $label;
}

function person_summary_priority(array $row): int
{
    if (needs_occ($row)) {
        return 0;
    }
    if (is_conductor($row)) {
        return 1;
    }

    $role = role_key($row);
    if (str_contains($role, 'pasaj')) {
        return 2;
    }
    if (str_contains($role, 'ocup')) {
        return 3;
    }
    if (str_contains($role, 'peat')) {
        return 4;
    }

    return 5;
}

function vehicle_summary_record(array $row): array
{
    return [
        'inv_vehiculo_id' => $row['inv_vehiculo_id'] ?? null,
        'accidente_id' => $row['accidente_id'] ?? null,
        'veh_numero' => $row['veh_numero'] ?? '',
        'veh_participacion' => $row['veh_participacion'] ?? '',
        'orden_participacion' => $row['orden_participacion'] ?? '',
        'veh_id' => $row['veh_id'] ?? null,
        'veh_categoria_id' => $row['veh_categoria_id'] ?? null,
        'veh_tipo_id' => $row['veh_tipo_id'] ?? null,
        'veh_carroceria_id' => $row['veh_carroceria_id'] ?? null,
        'veh_marca_id' => $row['veh_marca_id'] ?? null,
        'veh_modelo_id' => $row['veh_modelo_id'] ?? null,
        'veh_placa' => vehiculo_placa_visible((string) ($row['veh_placa'] ?? '')),
        'veh_serie_vin' => $row['veh_serie_vin'] ?? null,
        'veh_nro_motor' => $row['veh_nro_motor'] ?? null,
        'veh_categoria' => $row['veh_categoria'] ?? null,
        'veh_tipo' => $row['veh_tipo'] ?? null,
        'veh_carroceria' => $row['veh_carroceria'] ?? null,
        'veh_marca' => $row['veh_marca'] ?? null,
        'veh_modelo' => $row['veh_modelo'] ?? null,
        'veh_anio' => $row['veh_anio'] ?? null,
        'veh_color' => $row['veh_color'] ?? null,
        'veh_largo_mm' => $row['veh_largo_mm'] ?? null,
        'veh_ancho_mm' => $row['veh_ancho_mm'] ?? null,
        'veh_alto_mm' => $row['veh_alto_mm'] ?? null,
        'veh_notas' => $row['veh_notas'] ?? null,
        'veh_creado_en' => $row['veh_creado_en'] ?? null,
        'veh_actualizado_en' => $row['veh_actualizado_en'] ?? null,
    ];
}

function human_label(string $key): string
{
    static $map = [
        'tipo_doc' => 'Tipo de documento',
        'num_doc' => 'Número de documento',
        'rol_nombre' => 'Rol',
        'lesion' => 'Lesión',
        'orden_participacion' => 'UT',
        'veh_participacion' => 'Tipo de unidad',
        'involucrado_observaciones' => 'Observaciones de participación',
        'apellido_paterno' => 'Apellido paterno',
        'apellido_materno' => 'Apellido materno',
        'nombres' => 'Nombres',
        'sexo' => 'Sexo',
        'fecha_nacimiento' => 'Fecha de nacimiento',
        'edad' => 'Edad',
        'estado_civil' => 'Estado civil',
        'nacionalidad' => 'Nacionalidad',
        'departamento_nac' => 'Departamento de nacimiento',
        'provincia_nac' => 'Provincia de nacimiento',
        'distrito_nac' => 'Distrito de nacimiento',
        'domicilio' => 'Domicilio',
        'ocupacion' => 'Ocupación',
        'grado_instruccion' => 'Grado de instrucción',
        'nombre_padre' => 'Nombre del padre',
        'nombre_madre' => 'Nombre de la madre',
        'celular' => 'Celular',
        'email' => 'Email',
        'notas' => 'Notas',
        'creado_en' => 'Creado en',
        'foto_path' => 'Foto',
        'api_fuente' => 'Fuente API',
        'api_ref' => 'Referencia API',
        'persona_creado_en' => 'Persona creada en',
        'domicilio_departamento' => 'Departamento de domicilio',
        'domicilio_provincia' => 'Provincia de domicilio',
        'domicilio_distrito' => 'Distrito de domicilio',
        'rol_nombre' => 'Rol',
        'orden_persona' => 'Orden persona',
        'lesion' => 'Lesión',
        'involucrado_observaciones' => 'Observaciones del involucrado',
        'involucrado_creado_en' => 'Involucrado creado en',
        'involucrado_actualizado_en' => 'Involucrado actualizado en',
        'orden_participacion' => 'Unidad de tránsito',
        'veh_participacion' => 'Participación del vehículo',
        'veh_combo_placas' => 'Placas de la unidad combinada',
        'inv_vehiculo_observaciones' => 'Obs. vehículo involucrado',
        'numero_propiedad' => 'Número',
        'titulo_propiedad' => 'Título',
        'partida_propiedad' => 'Partida',
        'sede_propiedad' => 'Sede',
        'numero_soat' => 'Número',
        'aseguradora_soat' => 'Aseguradora',
        'vigente_soat' => 'Vigente desde',
        'vencimiento_soat' => 'Vence',
        'numero_revision' => 'Número',
        'certificadora_revision' => 'Certificadora',
        'vigente_revision' => 'Vigente desde',
        'vencimiento_revision' => 'Vence',
        'expedido_por' => 'Expedido por',
        'vigente_hasta' => 'Vigente hasta',
        'resultado_cualitativo' => 'Resultado cualitativo',
        'resultado_cuantitativo' => 'Resultado cuantitativo',
        'fecha_extraccion' => 'Fecha de extracción',
        'numero_registro' => 'Número de registro',
        'horario_inicio' => 'Hora de inicio',
        'hora_termino' => 'Hora de término',
        'parentesco' => 'Parentesco',
        'tipo_propietario' => 'Tipo de propietario',
        'rol_legal' => 'Rol legal',
        'ruc' => 'RUC',
        'razon_social' => 'Razón social',
        'domicilio_fiscal' => 'Domicilio fiscal',
        'colegiatura' => 'Colegiatura',
        'registro' => 'Registro',
        'casilla_electronica' => 'Casilla electrónica',
        'domicilio_procesal' => 'Domicilio procesal',
        'persona_rep_nom' => 'Representado',
        'condicion_representado' => 'Condición representado',
        'entidad' => 'Entidad',
        'asunto_nombre' => 'Asunto',
        'asunto_detalle' => 'Detalle del asunto',
        'referencia_texto' => 'Referencia',
        'motivo' => 'Motivo',
        'fecha_emision' => 'Fecha de emisión',
        'veh_ut' => 'UT vinculada',
        'persona_nombre' => 'Persona vinculada',
        'numero_peritaje' => 'Número',
        'fecha_peritaje' => 'Fecha',
        'perito_peritaje' => 'Perito',
        'sistema_electrico_peritaje' => 'Sistema electrico',
        'sistema_frenos_peritaje' => 'Sistema de frenos',
        'sistema_direccion_peritaje' => 'Sistema de direccion',
        'sistema_transmision_peritaje' => 'Sistema de transmision',
        'sistema_suspension_peritaje' => 'Sistema de suspension',
        'planta_motriz_peritaje' => 'Planta motriz',
        'otros_peritaje' => 'Otros',
        'danos_peritaje' => 'Daños constatados',
        'imagen_peritaje_path' => 'Imagen del peritaje',
        'fecha_levantamiento' => 'Fecha',
        'hora_levantamiento' => 'Hora',
        'lugar_levantamiento' => 'Lugar',
        'posicion_cuerpo_levantamiento' => 'Posición del cuerpo',
        'lesiones_levantamiento' => 'Lesiones',
        'presuntivo_levantamiento' => 'Diagnóstico presuntivo',
        'legista_levantamiento' => 'Médico legista',
        'cmp_legista' => 'CMP legista',
        'observaciones_levantamiento' => 'Observaciones',
        'numero_pericial' => 'Número pericial',
        'fecha_pericial' => 'Fecha pericial',
        'hora_pericial' => 'Hora pericial',
        'observaciones_pericial' => 'Observaciones periciales',
        'numero_protocolo' => 'Número de protocolo',
        'fecha_protocolo' => 'Fecha de protocolo',
        'hora_protocolo' => 'Hora de protocolo',
        'lesiones_protocolo' => 'Lesiones del protocolo',
        'presuntivo_protocolo' => 'Presuntivo del protocolo',
        'dosaje_protocolo' => 'Dosaje de alcohol etílico',
        'toxicologico_protocolo' => 'Toxicológico',
        'nosocomio_epicrisis' => 'Nosocomio',
        'numero_historia_epicrisis' => 'Nro. historia clínica',
        'tratamiento_epicrisis' => 'Tratamiento',
        'fecha_fallecimiento_epicrisis' => 'Fecha de fallecimiento',
        'hora_alta_epicrisis' => 'Hora de alta o fallecimiento',
        'veh_placa' => 'Placa',
        'veh_serie_vin' => 'Serie VIN',
        'veh_nro_motor' => 'Nro. motor',
        'veh_categoria' => 'Categoría',
        'veh_tipo' => 'Tipo',
        'veh_carroceria' => 'Carrocería',
        'veh_marca' => 'Marca',
        'veh_modelo' => 'Modelo',
        'veh_anio' => 'Año',
        'veh_color' => 'Color',
        'veh_largo_mm' => 'Largo (mm)',
        'veh_ancho_mm' => 'Ancho (mm)',
        'veh_alto_mm' => 'Alto (mm)',
        'veh_notas' => 'Notas del vehículo',
        'veh_creado_en' => 'Vehículo creado en',
        'veh_actualizado_en' => 'Vehículo actualizado en',
        'fecha_itp' => 'Fecha ITP',
        'hora_itp' => 'Hora ITP',
        'forma_via' => 'Forma de la vía',
        'punto_referencia' => 'Punto de referencia',
        'ubicacion_gps' => 'Ubicación GPS',
        'localizacion_unidades' => 'Localización de unidades',
        'ocurrencia_policial' => 'Ocurrencia policial',
        'llegada_lugar' => 'Llegada al lugar',
        'descripcion_via1' => 'Descripción',
        'configuracion_via1' => 'Configuración',
        'material_via1' => 'Material',
        'senializacion_via1' => 'Señalización',
        'ordenamiento_via1' => 'Ordenamiento',
        'iluminacion_via1' => 'Iluminación',
        'visibilidad_via1' => 'Visibilidad',
        'intensidad_via1' => 'Intensidad',
        'fluidez_via1' => 'Fluidez',
        'medidas_via1' => 'Medidas',
        'observaciones_via1' => 'Observaciones',
        'descripcion_via2' => 'Descripción',
        'configuracion_via2' => 'Configuración',
        'material_via2' => 'Material',
        'senializacion_via2' => 'Señalización',
        'ordenamiento_via2' => 'Ordenamiento',
        'iluminacion_via2' => 'Iluminación',
        'visibilidad_via2' => 'Visibilidad',
        'intensidad_via2' => 'Intensidad',
        'fluidez_via2' => 'Fluidez',
        'medidas_via2' => 'Medidas',
        'observaciones_via2' => 'Observaciones',
        'evidencia_biologica' => 'Evidencia biológica',
        'evidencia_fisica' => 'Evidencia física',
        'evidencia_material' => 'Evidencia material',
    ];

    if (isset($map[$key])) {
        return $map[$key];
    }

    return ucwords(str_replace('_', ' ', $key));
}

function field_html(string $key, mixed $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }

    if($key==='dosaje_protocolo')return \App\Support\DosajeNecropsia::html((string)$value);
    if($key==='lesiones_protocolo')return \App\Support\LesionText::html((string)$value);
    if (in_array($key, ['danos_peritaje', 'lesiones_levantamiento', 'lesiones_protocolo'], true)) {
        return render_hyphen_list_html((string) $value);
    }

    if (str_ends_with($key, '_en') || str_starts_with($key, 'fecha_')) {
        $text = (string) $value;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            return h(fecha_simple($text));
        }
        if (strtotime($text)) {
            return h(fecha_hora_simple($text));
        }
    }

    if ($key === 'foto_path') {
        return '<a href="' . h((string) $value) . '" target="_blank" rel="noopener">' . h((string) $value) . '</a>';
    }

    if ($key === 'imagen_peritaje_path') {
        $path = trim((string) $value);
        if ($path === '') {
            return '—';
        }
        return '<a href="' . h($path) . '" target="_blank" rel="noopener"><img src="' . h($path) . '" alt="Imagen del peritaje" style="display:block;width:100%;max-height:260px;object-fit:contain;border-radius:10px;border:1px solid #d7e1ef;background:#fff;"></a>';
    }

    $text = trim((string) $value);
    if (in_array($key, ['veh_placa', 'veh_combo_placas'], true)) {
        $text = vehiculo_placa_visible($text);
    }

    return nl2br(h($text !== '' ? $text : '—'));
}

function render_hyphen_list_html(?string $value): string
{
    $items = narrative_lines($value);
    if ($items === []) {
        return '—';
    }

    $html = '<div class="hyphen-list">';
    foreach ($items as $item) {
        $html .= '<div>- ' . h($item) . '</div>';
    }
    $html .= '</div>';

    return $html;
}

function render_field_cards(array $record, array $fields): string
{
    $html = '';
    foreach ($fields as $field) {
        $key = is_array($field) ? (string) ($field['key'] ?? '') : (string) $field;
        if ($key === '') {
            continue;
        }
        $class = is_array($field) ? (string) ($field['class'] ?? '') : '';
        $emptyClass = '';
        $html .= '<div class="field-card ' . h(trim($class . $emptyClass)) . '">';
        $html .= '<div class="field-label">' . h(human_label($key)) . '</div>';
        $html .= '<div class="field-value">' . field_html($key, $record[$key] ?? null) . '</div>';
        $html .= '</div>';
    }
    return $html;
}

function render_record_copy_button(string $label, string $copyText): string
{
    return '<button type="button" class="record-detail-copy js-copy-name" data-copy-text="' . h($copyText) . '" aria-label="Copiar ' . h($label) . '" title="Copiar">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5.5h8.5A1.5 1.5 0 0 1 19 7v11.5a1.5 1.5 0 0 1-1.5 1.5H9a1.5 1.5 0 0 1-1.5-1.5V7A1.5 1.5 0 0 1 9 5.5Z"/><path d="M15.5 5.5V5A1.5 1.5 0 0 0 14 3.5H5.5A1.5 1.5 0 0 0 4 5v11.5A1.5 1.5 0 0 0 5.5 18h2"/></svg>'
        . '</button>';
}

function render_record_field_lines(array $record, array $fields): string
{
    $html = '';
    foreach ($fields as $field) {
        $key = is_array($field) ? (string) ($field['key'] ?? '') : (string) $field;
        if ($key === '') {
            continue;
        }
        $html .= '<div class="dosage-detail">';
        $html .= '<dt>' . h(human_label($key)) . '</dt>';
        $html .= '<span class="dosage-detail-separator" aria-hidden="true">:</span>';
        $fieldValueHtml = field_html($key, $record[$key] ?? null);
        $copyText = trim(html_entity_decode(strip_tags($fieldValueHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $html .= '<dd><span class="record-detail-value-wrap"><span>' . $fieldValueHtml . '</span>' . render_record_copy_button(human_label($key), $copyText !== '' ? $copyText : '—') . '</span></dd>';
        $html .= '</div>';
    }

    return $html;
}

function render_csv_list_html(?string $value): string
{
    $items = array_values(array_filter(array_map('trim', explode(',', (string) $value)), static fn($item): bool => $item !== ''));
    if ($items === []) {
        return '—';
    }

    $html = '<ul class="itp-list">';
    foreach ($items as $item) {
        $html .= '<li>' . h($item) . '</li>';
    }
    $html .= '</ul>';

    return $html;
}

function record_has_any_content(array $record, array $fields): bool
{
    foreach ($fields as $field) {
        $key = is_array($field) ? (string) ($field['key'] ?? '') : (string) $field;
        if ($key === '') {
            continue;
        }

        $value = $record[$key] ?? null;
        if ($value === null) {
            continue;
        }

        if (trim((string) $value) !== '') {
            return true;
        }
    }

    return false;
}

function project_prefixed_record(array $row, string $prefix): array
{
    $projected = [];
    foreach ($row as $key => $value) {
        if (str_starts_with((string) $key, $prefix)) {
            $projected[substr((string) $key, strlen($prefix))] = $value;
        }
    }
    return $projected;
}

function render_summary_field_sections(array $record, array $sections): string
{
    $html = '';
    foreach ($sections as $title => $fields) {
        if (!record_has_any_content($record, $fields)) {
            continue;
        }

        $html .= '<div class="section-block">';
        $html .= '<h3>' . h((string) $title) . '</h3>';
        $html .= '<div class="field-grid">' . render_field_cards($record, $fields) . '</div>';
        $html .= '</div>';
    }

    return $html;
}

function vehicle_measure_text(mixed $value): string
{
    $raw = compact_text((string) $value);
    if ($raw === '' || !is_numeric($raw)) {
        return '—';
    }

    $number = (float) $raw;
    $meters = $number > 20 ? ($number / 1000) : $number;

    return number_format($meters, 2, '.', '') . ' m.';
}

function vehicle_doc_date_text(?string $value): string
{
    return fecha_generales_ley($value);
}

function vehicle_revision_status(?string $expiresAt): string
{
    if (!$expiresAt || !strtotime($expiresAt)) {
        return '';
    }

    return strtotime(date('Y-m-d')) <= strtotime(date('Y-m-d', strtotime($expiresAt))) ? 'VIGENTE' : 'VENCIDO';
}

function vehicle_document_sentences(array $document): array
{
    $sentences = [];

    $numeroPropiedad = compact_text((string) ($document['numero_propiedad'] ?? ''));
    $sedePropiedad = title_text((string) ($document['sede_propiedad'] ?? ''));
    $partidaPropiedad = compact_text((string) ($document['partida_propiedad'] ?? ''));
    $tituloPropiedad = compact_text((string) ($document['titulo_propiedad'] ?? ''));
    if ($numeroPropiedad !== '' || $sedePropiedad !== '' || $partidaPropiedad !== '' || $tituloPropiedad !== '') {
        $parts = [];
        if ($numeroPropiedad !== '') {
            $parts[] = 'Tarjeta de propiedad N° ' . $numeroPropiedad;
        } else {
            $parts[] = 'Tarjeta de propiedad';
        }
        if ($sedePropiedad !== '') {
            $parts[] = 'oficina registral ' . $sedePropiedad;
        }
        if ($partidaPropiedad !== '') {
            $parts[] = 'partida registral N° ' . $partidaPropiedad;
        }
        if ($tituloPropiedad !== '') {
            $parts[] = 'titulo N° ' . $tituloPropiedad;
        }
        $sentences[] = implode(', ', $parts) . '.';
    }

    $numeroSoat = compact_text((string) ($document['numero_soat'] ?? ''));
    $aseguradoraSoat = title_text((string) ($document['aseguradora_soat'] ?? ''));
    $vigenteSoat = vehicle_doc_date_text((string) ($document['vigente_soat'] ?? ''));
    $venceSoat = vehicle_doc_date_text((string) ($document['vencimiento_soat'] ?? ''));
    if ($numeroSoat !== '' || $aseguradoraSoat !== '' || $vigenteSoat !== '' || $venceSoat !== '') {
        $parts = [];
        if ($numeroSoat !== '') {
            $parts[] = 'Certificado SOAT N° ' . $numeroSoat;
        } else {
            $parts[] = 'Certificado SOAT';
        }
        if ($aseguradoraSoat !== '') {
            $parts[] = 'de la empresa aseguradora "' . $aseguradoraSoat . '"';
        }
        if ($vigenteSoat !== '' || $venceSoat !== '') {
            $vigencia = 'con fecha de vigencia';
            if ($vigenteSoat !== '') {
                $vigencia .= ' desde ' . $vigenteSoat;
            }
            if ($venceSoat !== '') {
                $vigencia .= ' hasta el ' . $venceSoat;
            }
            $parts[] = $vigencia;
        }
        $sentences[] = implode(', ', $parts) . '.';
    }

    $numeroRevision = compact_text((string) ($document['numero_revision'] ?? ''));
    $certificadoraRevision = title_text((string) ($document['certificadora_revision'] ?? ''));
    $vigenteRevision = vehicle_doc_date_text((string) ($document['vigente_revision'] ?? ''));
    $venceRevision = vehicle_doc_date_text((string) ($document['vencimiento_revision'] ?? ''));
    $estadoRevision = vehicle_revision_status((string) ($document['vencimiento_revision'] ?? ''));
    if ($numeroRevision !== '' || $certificadoraRevision !== '' || $vigenteRevision !== '' || $venceRevision !== '' || $estadoRevision !== '') {
        $parts = [];
        if ($numeroRevision !== '') {
            $parts[] = 'Certificado de inspección técnica vehicular N° ' . $numeroRevision;
        } else {
            $parts[] = 'Certificado de inspección técnica vehicular';
        }
        if ($certificadoraRevision !== '') {
            $parts[] = 'de la empresa certificadora ' . $certificadoraRevision;
        }
        if ($vigenteRevision !== '' || $venceRevision !== '') {
            $fechas = [];
            if ($vigenteRevision !== '') {
                $fechas[] = 'fecha de expedición ' . $vigenteRevision;
            }
            if ($venceRevision !== '') {
                $fechas[] = 'vencimiento ' . $venceRevision;
            }
            $parts[] = implode(' y ', $fechas);
        }
        if ($estadoRevision !== '') {
            $parts[] = 'estado actual ' . $estadoRevision;
        }
        $sentences[] = implode(', ', $parts) . '.';
    }

    return $sentences;
}

function render_vehicle_peritaje_components_story(array $documents): string
{
    $labels = [
        'sistema_electrico_peritaje' => 'Sistema electrico',
        'sistema_frenos_peritaje' => 'Sistema de frenos',
        'sistema_direccion_peritaje' => 'Sistema de direccion',
        'sistema_transmision_peritaje' => 'Sistema de transmision',
        'sistema_suspension_peritaje' => 'Sistema de suspension',
        'planta_motriz_peritaje' => 'Planta motriz',
        'otros_peritaje' => 'Otros',
    ];

    $blocks = [];
    foreach ($documents as $document) {
        $rows = [];
        foreach ($labels as $field => $label) {
            $value = compact_text((string) ($document[$field] ?? ''));
            if ($value === '') {
                continue;
            }
            $rows[] = ['label' => $label, 'value' => $value];
        }

        $damages = narrative_lines((string) ($document['danos_peritaje'] ?? ''));
        if ($rows === [] && $damages === []) {
            continue;
        }

        $blocks[] = ['rows' => $rows, 'damages' => $damages];
    }

    if ($blocks === []) {
        return '';
    }

    $html = '';
    foreach ($blocks as $index => $block) {
        $html .= '<div class="vehicle-peritaje-story-block">';
        $html .= '<h3 class="vehicle-docs-story-title">' . h(($index + 6) . '. Peritaje') . '</h3>';
        if ($block['rows'] !== []) {
            $html .= '<div class="vehicle-story-list">';
            foreach ($block['rows'] as $row) {
                $html .= '<div class="vehicle-story-row">';
                $html .= '<span class="vehicle-story-key">- ' . h($row['label']) . '</span>';
                $html .= '<span class="vehicle-story-sep">:</span>';
                $html .= '<span class="vehicle-story-value-wrap">';
                $html .= '<span class="vehicle-story-value">' . h($row['value']) . '</span>';
                $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($row['value']) . '" aria-label="Copiar peritaje" title="Copiar peritaje">⧉</button>';
                $html .= '</span>';
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        if ($block['damages'] !== []) {
            $html .= '<div class="vehicle-docs-story-list" style="margin-top:8px">';
            $html .= '<div class="vehicle-docs-story-item">';
            $html .= '<div class="vehicle-docs-story-text"><strong>Daños constatados:</strong>' . render_hyphen_list_html(implode("\n", $block['damages'])) . '</div>';
            $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h('- ' . implode("\n- ", $block['damages'])) . '" aria-label="Copiar daños constatados" title="Copiar daños constatados">⧉</button>';
            $html .= '</div></div>';
        }
        $html .= '</div>';
    }

    return $html;
}

function render_analysis_peritaje_story(array $record): string
{
    $labels = [
        'sistema_electrico_peritaje' => 'Sistema electrico',
        'sistema_frenos_peritaje' => 'Sistema de frenos',
        'sistema_direccion_peritaje' => 'Sistema de direccion',
        'sistema_transmision_peritaje' => 'Sistema de transmision',
        'sistema_suspension_peritaje' => 'Sistema de suspension',
        'planta_motriz_peritaje' => 'Planta motriz',
    ];

    $rows = [];
    foreach ($labels as $field => $label) {
        $value = compact_text((string) ($record[$field] ?? ''));
        if ($value === '') {
            continue;
        }
        $rows[] = ['label' => $label, 'value' => $value];
    }

    $damages = narrative_lines((string) ($record['danos_peritaje'] ?? ''));
    if ($rows === [] && $damages === []) {
        return '<div class="summary-empty">No hay peritaje registrado para este conductor.</div>';
    }

    $html = '<div class="vehicle-docs-story-block">';
    $html .= '<h3 class="vehicle-docs-story-title">6. Peritaje</h3>';
    if ($rows !== []) {
        $html .= '<div class="vehicle-story-list">';
        foreach ($rows as $row) {
            $html .= '<div class="vehicle-story-row">';
            $html .= '<span class="vehicle-story-key">- ' . h($row['label']) . '</span>';
            $html .= '<span class="vehicle-story-sep">:</span>';
            $html .= '<span class="vehicle-story-value-wrap">';
            $html .= '<span class="vehicle-story-value">' . h($row['value']) . '</span>';
            $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($row['value']) . '" aria-label="Copiar peritaje" title="Copiar peritaje">⧉</button>';
            $html .= '</span>';
            $html .= '</div>';
        }
        $html .= '</div>';
    }
    if ($damages !== []) {
        $html .= '<div class="vehicle-docs-story-list" style="margin-top:8px">';
        $html .= '<div class="vehicle-docs-story-item">';
        $html .= '<div class="vehicle-docs-story-text"><strong>Daños constatados:</strong>' . render_hyphen_list_html(implode("\n", $damages)) . '</div>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h('- ' . implode("\n- ", $damages)) . '" aria-label="Copiar daños constatados" title="Copiar daños constatados">⧉</button>';
        $html .= '</div></div>';
    }
    $html .= '</div>';

    return $html;
}

function render_vehicle_documents_story(array $documents): string
{
    $sentences = [];
    foreach ($documents as $document) {
        $sentences = array_merge($sentences, vehicle_document_sentences($document));
    }

    if ($sentences === []) {
        return '<div class="summary-empty">No hay documentos registrados para este vehículo.</div>';
    }

    $html = '<div class="vehicle-docs-story-block">';
    $html .= '<h3 class="vehicle-docs-story-title">5. Documentos</h3>';
    $html .= '<div class="vehicle-docs-story-list">';
    foreach ($sentences as $sentence) {
        $html .= '<div class="vehicle-docs-story-item">';
        $html .= '<span class="vehicle-docs-story-text">- ' . h($sentence) . '</span>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($sentence) . '" aria-label="Copiar documento" title="Copiar documento">⧉</button>';
        $html .= '</div>';
    }
    $html .= render_vehicle_peritaje_components_story($documents);
    $html .= '</div>';
    $html .= '</div>';

    return $html;
}

function render_vehicle_story_block(array $vehicle): string
{
    $vehicleType = title_text((string) ($vehicle['veh_tipo'] ?? ''));
    if ($vehicleType === '') {
        $vehicleType = 'Vehículo';
    }

    $plate = compact_text((string) ($vehicle['veh_placa'] ?? ''));
    $title = $vehicleType . ($plate !== '' ? ' de placa de rodaje ' . $plate : ' sin placa registrada');

    $sections = [
        'Características' => [
            'Categoría' => title_text((string) ($vehicle['veh_categoria'] ?? '')),
            'Color' => title_text((string) ($vehicle['veh_color'] ?? '')),
            'Modelo' => compact_text((string) ($vehicle['veh_modelo'] ?? '')),
            'Año fab.' => compact_text((string) ($vehicle['veh_anio'] ?? '')),
            'Carrocería' => title_text((string) ($vehicle['veh_carroceria'] ?? '')),
        ],
        'Medidas' => [
            'Longitud' => vehicle_measure_text($vehicle['veh_largo_mm'] ?? ''),
            'Ancho' => vehicle_measure_text($vehicle['veh_ancho_mm'] ?? ''),
            'Altura' => vehicle_measure_text($vehicle['veh_alto_mm'] ?? ''),
        ],
    ];

    $html = '<div class="vehicle-story-block">';
    $html .= '<h3 class="vehicle-story-title">' . h($title) . '</h3>';

    $sectionIndex = 1;
    foreach ($sections as $label => $rows) {
        $availableRows = array_filter($rows, static fn(string $value): bool => $value !== '' && $value !== '—');
        if ($availableRows === []) {
            continue;
        }

        $html .= '<div class="vehicle-story-section">';
        $html .= '<h4 class="vehicle-story-subtitle">' . $sectionIndex . '. ' . h($label) . '</h4>';
        $html .= '<div class="vehicle-story-list">';
        foreach ($availableRows as $rowLabel => $rowValue) {
            $html .= '<div class="vehicle-story-row">';
            $html .= '<span class="vehicle-story-key">- ' . h($rowLabel) . '</span>';
            $html .= '<span class="vehicle-story-sep">:</span>';
            $html .= '<span class="vehicle-story-value-wrap">';
            $html .= '<span class="vehicle-story-value">' . h($rowValue) . '</span>';
            $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($rowValue) . '" aria-label="Copiar valor" title="Copiar valor">⧉</button>';
            $html .= '</span>';
            $html .= '</div>';
        }
        $html .= '</div>';
        $html .= '</div>';
        $sectionIndex++;
    }

    $html .= '</div>';

    return $html;
}

function license_narrative_text(array $person, array $license): string
{
    $name = person_name_generales_ley($person);
    if ($name === '') {
        $name = person_label($person);
    }

    $number = upper_text((string) ($license['numero'] ?? ''));
    $class = upper_text((string) ($license['clase'] ?? ''));
    $category = upper_text((string) ($license['categoria'] ?? ''));
    $issuedBy = compact_text((string) ($license['expedido_por'] ?? ''));
    if ($issuedBy === '') {
        $issuedBy = 'Ministerio de Transporte y Comunicaciones';
    }

    $details = [];
    if ($number !== '') {
        $details[] = 'N° ' . $number;
    }
    if ($class !== '' || $category !== '') {
        $classCategory = [];
        if ($class !== '') {
            $classCategory[] = 'clase ' . $class;
        }
        if ($category !== '') {
            $classCategory[] = 'categoría ' . $category;
        }
        $details[] = 'en la ' . implode(' ', $classCategory);
    }

    $startsAt = fecha_generales_ley((string) ($license['vigente_desde'] ?? ''));
    $endsAt = fecha_generales_ley((string) ($license['vigente_hasta'] ?? ''));
    if ($startsAt !== '' || $endsAt !== '') {
        $validity = 'vigente';
        if ($startsAt !== '') {
            $validity .= ' desde ' . $startsAt;
        }
        if ($endsAt !== '') {
            $validity .= ' hasta el ' . $endsAt;
        }
        $details[] = $validity;
    }

    $text = 'Revisado en el sistema de licencia de conducir del MTC https://licencias-tramite.mtc.gob.pe/rmLB_Consulta.aspx, se obtuvo como información que a la consulta a la persona de ' . $name . ', “Sí” registra licencia de conducir expedida por el ' . $issuedBy;
    if ($details !== []) {
        $text .= ', ' . implode(', ', $details);
    }

    return $text . '.';
}

function render_license_narrative_block(array $person, array $licenses): string
{
    if ($licenses === []) {
        return '';
    }

    $html = '<div class="license-story-block">';
    foreach ($licenses as $index => $license) {
        $text = license_narrative_text($person, $license);
        $html .= '<div class="license-story-item">';
        $html .= '<h4 class="license-story-title">' . h(($index + 1) . ') Licencia de conducir') . '</h4>';
        $html .= '<div class="license-story-line">';
        $html .= '<p class="license-story-text">' . h($text) . '</p>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($text) . '" aria-label="Copiar licencia" title="Copiar licencia">⧉</button>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

function rml_narrative_value(?string $value): string
{
    $text = lower_text((string) ($value ?? ''));
    return $text !== '' ? $text : 'no requiere';
}

function rml_narrative_clause(?string $value, string $label): string
{
    $text = rml_narrative_value($value);
    $numeric = str_replace(',', '.', $text);
    if (is_numeric($numeric)) {
        $days = (float) $numeric;
        $dayText = abs($days - 1.0) < 0.001 ? 'día' : 'días';
        return $text . ' ' . $dayText . ' de ' . $label;
    }

    return $text . ' ' . $label;
}

function rml_narrative_text(array $rml): string
{
    $number = upper_text((string) ($rml['numero'] ?? ''));
    $atencion = rml_narrative_clause((string) ($rml['atencion_facultativo'] ?? ''), 'atención facultativa');
    $incapacidad = rml_narrative_clause((string) ($rml['incapacidad_medico'] ?? ''), 'incapacidad médico legal');
    $observaciones = compact_text((string) ($rml['observaciones'] ?? ''));

    $text = 'N° ';
    $text .= $number !== '' ? $number : '—';
    $text .= ', donde se certifica ' . $atencion . ', ' . $incapacidad;

    if ($observaciones !== '' && !in_array($observaciones, ['—', '-'], true)) {
        $text .= ', con la observación: ' . $observaciones;
    }

    return $text . '.';
}

function render_rml_narrative_block(array $rmls, int $startIndex = 3): string
{
    if ($rmls === []) {
        return '';
    }

    $html = '<div class="rml-story-block">';
    foreach ($rmls as $index => $rml) {
        $text = rml_narrative_text($rml);
        $html .= '<div class="rml-story-item">';
        $html .= '<h4 class="rml-story-title">' . h(($startIndex + $index) . ') Certificado Médico Legal') . '</h4>';
        $html .= '<div class="rml-story-line">';
        $html .= '<p class="rml-story-text">' . h($text) . '</p>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($text) . '" aria-label="Copiar certificado médico legal" title="Copiar certificado médico legal">⧉</button>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

function number_0_99_spanish(int $number): string
{
    $number = max(0, min(99, $number));
    $units = ['cero', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve'];
    $special = [
        10 => 'diez',
        11 => 'once',
        12 => 'doce',
        13 => 'trece',
        14 => 'catorce',
        15 => 'quince',
        16 => 'dieciséis',
        17 => 'diecisiete',
        18 => 'dieciocho',
        19 => 'diecinueve',
        20 => 'veinte',
        21 => 'veintiuno',
        22 => 'veintidós',
        23 => 'veintitrés',
        24 => 'veinticuatro',
        25 => 'veinticinco',
        26 => 'veintiséis',
        27 => 'veintisiete',
        28 => 'veintiocho',
        29 => 'veintinueve',
        30 => 'treinta',
        40 => 'cuarenta',
        50 => 'cincuenta',
        60 => 'sesenta',
        70 => 'setenta',
        80 => 'ochenta',
        90 => 'noventa',
    ];

    if ($number < 10) {
        return $units[$number];
    }
    if ($number < 30) {
        return $special[$number];
    }

    $tens = (int) floor($number / 10) * 10;
    $rest = $number % 10;

    return $special[$tens] . ($rest > 0 ? ' y ' . $units[$rest] : '');
}

function dosaje_cuantitativo_text(?string $value): string
{
    $raw = str_replace(',', '.', compact_text((string) ($value ?? '')));
    if ($raw === '' || !is_numeric($raw)) {
        return '';
    }

    $quantity = round((float) $raw, 2);
    $grams = (int) floor($quantity);
    $centigrams = (int) round(($quantity - $grams) * 100);
    if ($centigrams === 100) {
        $grams++;
        $centigrams = 0;
    }

    $gramsText = number_0_99_spanish($grams) . ' ' . ($grams === 1 ? 'gramo' : 'gramos');
    $centigramsText = number_0_99_spanish($centigrams) . ' ' . ($centigrams === 1 ? 'centigramo' : 'centigramos');

    return $gramsText . ' ' . $centigramsText . ' de alcohol por litro de sangre (' . number_format($quantity, 2, '.', '') . ' g/L)';
}

function dosaje_narrative_text(array $dosaje): string
{
    $date = fecha_generales_ley((string) ($dosaje['fecha_extraccion'] ?? ''));
    $number = upper_text((string) ($dosaje['numero'] ?? ''));
    $registry = upper_text((string) ($dosaje['numero_registro'] ?? ''));
    $quantitative = dosaje_cuantitativo_text((string) ($dosaje['resultado_cuantitativo'] ?? ''));
    $qualitative = compact_text((string) ($dosaje['resultado_cualitativo'] ?? ''));

    $text = 'Fue sometido a la pericia de Dosaje Etílico, por personal médico de la unidad desconcentrada de dosaje etílico';
    if ($date !== '') {
        $text .= ', el ' . $date;
    }

    if ($number !== '') {
        $text .= ', donde expidieron el Certificado N° ' . $number;
    } else {
        $text .= ', donde expidieron el Certificado de Dosaje Etílico';
    }
    if ($registry !== '') {
        $text .= ' (registro N° ' . $registry . ')';
    }

    if ($quantitative !== '') {
        $text .= ', con el resultado ' . $quantitative;
    } elseif ($qualitative !== '') {
        $text .= ', con resultado ' . $qualitative;
    }

    return $text . '.';
}

function render_dosaje_narrative_block(array $dosajes): string
{
    if ($dosajes === []) {
        return '';
    }

    $html = '<div class="dosage-story-block">';
    foreach ($dosajes as $index => $dosaje) {
        $text = dosaje_narrative_text($dosaje);
        $html .= '<div class="dosage-story-item">';
        $html .= '<h4 class="dosage-story-title">' . h(($index + 2) . ') Dosaje etílico') . '</h4>';
        $html .= '<div class="dosage-story-line">';
        $html .= '<p class="dosage-story-text">' . h($text) . '</p>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($text) . '" aria-label="Copiar dosaje" title="Copiar dosaje">⧉</button>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

function simple_time_text(?string $value): string
{
    $value = compact_text((string) ($value ?? ''));
    if ($value === '') {
        return '';
    }

    return substr($value, 0, 5);
}

function render_record_detail_line(string $label, ?string $value, bool $multiline = false): string
{
    $value = trim((string) ($value ?? ''));
    $displayValue = $value !== '' ? $value : '—';
    $renderedValue = h($displayValue);
    if ($multiline) {
        $renderedValue = nl2br($renderedValue);
    }

    return '<div class="dosage-detail"><dt>' . h($label) . '</dt><span class="dosage-detail-separator" aria-hidden="true">:</span><dd><span class="record-detail-value-wrap"><span>' . $renderedValue . '</span>' . render_record_copy_button($label, $displayValue) . '</span></dd></div>';
}

function abogado_nombre_text(array $abogado): string
{
    return trim((string) preg_replace('/\s+/u', ' ', implode(' ', array_filter([
        title_text((string) ($abogado['nombres'] ?? '')),
        upper_text((string) ($abogado['apellido_paterno'] ?? '')),
        upper_text((string) ($abogado['apellido_materno'] ?? '')),
    ], static fn(string $item): bool => $item !== ''))));
}

function manifestacion_abogado_clause(array $abogados): string
{
    if ($abogados === []) {
        return '';
    }

    $clauses = [];
    foreach ($abogados as $abogado) {
        $name = abogado_nombre_text($abogado);
        if ($name === '') {
            continue;
        }

        $parts = [$name];
        $colegiatura = upper_text((string) ($abogado['colegiatura'] ?? ''));
        $registro = upper_text((string) ($abogado['registro'] ?? ''));
        $domicilio = compact_text((string) ($abogado['domicilio_procesal'] ?? ''));
        $casilla = compact_text((string) ($abogado['casilla_electronica'] ?? ''));

        if ($colegiatura !== '') {
            $parts[] = 'con colegiatura N° ' . $colegiatura;
        }
        if ($registro !== '') {
            $parts[] = 'registro N° ' . $registro;
        }
        if ($domicilio !== '') {
            $parts[] = 'domicilio procesal en ' . $domicilio;
        }
        if ($casilla !== '') {
            $parts[] = 'casilla electrónica ' . $casilla;
        }

        $clauses[] = implode(', ', $parts);
    }

    if ($clauses === []) {
        return '';
    }

    return ' con la participación de su abogado defensor ' . implode('; ', $clauses);
}

function manifestacion_fiscal_clause(array $context): string
{
    $fiscal = compact_text((string) ($context['fiscal_nombre'] ?? ''));
    $cargo = compact_text((string) ($context['fiscal_cargo'] ?? ''));
    $fiscalia = compact_text((string) ($context['fiscalia_nombre'] ?? ''));

    if ($fiscal === '' && $fiscalia === '') {
        return '';
    }

    $clause = ' con la participación del representante del Ministerio Público';
    if ($fiscal !== '') {
        $clause .= ', ' . $fiscal;
    }
    if ($cargo !== '') {
        $clause .= ', ' . $cargo;
    }
    if ($fiscalia !== '') {
        $clause .= ' de ' . $fiscalia;
    }

    return $clause;
}

function manifestacion_narrative_text(array $manifestacion, array $abogados, array $context): string
{
    $date = fecha_generales_ley((string) ($manifestacion['fecha'] ?? ''));
    $start = simple_time_text((string) ($manifestacion['horario_inicio'] ?? ''));
    $end = simple_time_text((string) ($manifestacion['hora_termino'] ?? ''));
    $modalidad = compact_text((string) ($manifestacion['modalidad'] ?? ''));

    $text = 'Se recepcionó la manifestación';
    if ($modalidad !== '') {
        $text .= ' bajo la modalidad de ' . $modalidad;
    }
    if ($date !== '') {
        $text .= ', el ' . $date;
    }
    if ($start !== '' || $end !== '') {
        $text .= ', desde las ' . ($start !== '' ? $start : '--:--') . ' horas';
        if ($end !== '') {
            $text .= ' hasta las ' . $end . ' horas';
        }
    }

    $text .= manifestacion_abogado_clause($abogados);
    $text .= manifestacion_fiscal_clause($context);

    return $text . '.';
}

function render_manifestacion_narrative_block(array $manifestaciones, array $abogados, array $context): string
{
    if ($manifestaciones === []) {
        return '';
    }

    $html = '<div class="manifestation-story-block">';
    foreach ($manifestaciones as $index => $manifestacion) {
        $text = manifestacion_narrative_text($manifestacion, $abogados, $context);
        $html .= '<div class="manifestation-story-item">';
        $html .= '<h4 class="manifestation-story-title">' . h(($index + 3) . ') Manifestación') . '</h4>';
        $html .= '<div class="manifestation-story-line">';
        $html .= '<p class="manifestation-story-text">' . h($text) . '</p>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($text) . '" aria-label="Copiar manifestación" title="Copiar manifestación">⧉</button>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

function abogado_narrative_text(array $abogado): string
{
    $name = abogado_nombre_text($abogado);
    $parts = $name !== '' ? [$name] : [];
    $colegiatura = upper_text((string) ($abogado['colegiatura'] ?? ''));
    $registro = upper_text((string) ($abogado['registro'] ?? ''));
    $casilla = compact_text((string) ($abogado['casilla_electronica'] ?? ''));
    $domicilio = compact_text((string) ($abogado['domicilio_procesal'] ?? ''));
    $celular = compact_text((string) ($abogado['celular'] ?? ''));
    $email = compact_text((string) ($abogado['email'] ?? ''));

    if ($colegiatura !== '') {
        $parts[] = 'colegiatura N° ' . $colegiatura;
    }
    if ($registro !== '') {
        $parts[] = 'registro N° ' . $registro;
    }
    if ($casilla !== '') {
        $parts[] = 'casilla electrónica ' . $casilla;
    }
    if ($domicilio !== '') {
        $parts[] = 'domicilio procesal en ' . $domicilio;
    }
    if ($celular !== '') {
        $parts[] = 'celular ' . $celular;
    }
    if ($email !== '') {
        $parts[] = 'correo ' . $email;
    }

    if ($parts === []) {
        return 'Registra abogado defensor sin datos complementarios.';
    }

    return ($name !== '' ? 'Registra como abogado defensor a ' : 'Registra abogado defensor con ') . implode(', ', $parts) . '.';
}

function render_summary_abogado_block(array $abogados): string
{
    if ($abogados === []) {
        return '';
    }

    $html = '<div class="section-block"><h3>Abogado defensor</h3><div class="summary-doc-stack">';
    foreach ($abogados as $index => $abogado) {
        $text = abogado_narrative_text($abogado);
        $html .= '<div class="manifestation-story-item">';
        $html .= '<h4 class="manifestation-story-title">' . h(($index + 1) . ') Abogado defensor · ' . (!empty($abogado['es_actual']) ? '✅' : 'Anterior')) . '</h4>';
        $html .= '<div class="manifestation-story-line">';
        $html .= '<p class="manifestation-story-text">' . h($text) . '</p>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($text) . '" aria-label="Copiar abogado" title="Copiar abogado">⧉</button>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div></div>';

    return $html;
}

function narrative_lines(?string $value): array
{
    $text = compact_text(str_replace(["\r\n", "\r"], "\n", (string) ($value ?? '')));
    if ($text === '') {
        return [];
    }

    $items = preg_split('/\n+/u', trim((string) ($value ?? ''))) ?: [];
    $clean = [];
    foreach ($items as $item) {
        $item = trim((string) preg_replace('/^[\-\x{2022}\*\s]+/u', '', (string) $item));
        if ($item !== '') {
            $clean[] = $item;
        }
    }

    return $clean;
}

function occiso_levantamiento_fiscal_clause(array $context): string
{
    $fiscal = compact_text((string) ($context['fiscal_nombre'] ?? ''));
    $cargo = compact_text((string) ($context['fiscal_cargo'] ?? ''));
    $fiscalia = compact_text((string) ($context['fiscalia_nombre'] ?? ''));

    if ($fiscal === '' && $fiscalia === '') {
        return '';
    }

    $clause = 'el representante del Ministerio Público';
    if ($fiscal !== '') {
        $clause .= ', ' . $fiscal;
    }
    if ($cargo !== '') {
        $clause .= ', ' . $cargo;
    }
    if ($fiscalia !== '') {
        $clause .= ' de ' . $fiscalia;
    }

    return $clause;
}

function occiso_levantamiento_text(array $occiso, array $context): string
{
    $date = fecha_generales_ley((string) ($occiso['fecha_levantamiento'] ?? ''));
    $time = simple_time_text((string) ($occiso['hora_levantamiento'] ?? ''));
    $place = compact_text((string) ($occiso['lugar_levantamiento'] ?? ''));
    $position = compact_text((string) ($occiso['posicion_cuerpo_levantamiento'] ?? ''));
    $legista = compact_text((string) ($occiso['legista_levantamiento'] ?? ''));
    $cmp = upper_text((string) ($occiso['cmp_legista'] ?? ''));
    $fiscal = occiso_levantamiento_fiscal_clause($context);

    $text = 'Diligencia llevada a cabo';
    if ($date !== '') {
        $text .= ' el ' . $date;
    }
    if ($time !== '') {
        $text .= ', a las ' . $time . ' horas';
    }
    if ($place !== '') {
        $text .= ' en ' . $place;
    }

    $participants = ['por el personal policial de la UIAT Norte'];
    if ($legista !== '') {
        $legistaText = 'el médico legista ' . $legista;
        if ($cmp !== '') {
            $legistaText .= ' con CMP N° ' . $cmp;
        }
        $participants[] = $legistaText;
    }
    if ($fiscal !== '') {
        $participants[] = $fiscal;
    }

    if ($participants !== []) {
        $text .= ', ' . implode(', ', array_slice($participants, 0, -1));
        $text .= count($participants) > 1 ? ' y ' . end($participants) : $participants[0];
    }
    if ($position !== '') {
        $text .= ', con el cuerpo en posición ' . $position;
    }

    return $text . '.';
}

function render_occiso_levantamiento_narrative_block(array $occisos, array $context, int $startIndex = 2): string
{
    if ($occisos === []) {
        return '';
    }

    $html = '<div class="occiso-story-block">';
    foreach ($occisos as $index => $occiso) {
        $text = occiso_levantamiento_text($occiso, $context);
        $lesiones = narrative_lines((string) ($occiso['lesiones_levantamiento'] ?? ''));
        $diagnostico = compact_text((string) ($occiso['presuntivo_levantamiento'] ?? ''));
        $copyText = $text;
        if ($lesiones !== []) {
            $copyText .= "\n\nDescripción de lesiones:\n- " . implode("\n- ", $lesiones);
        }
        if ($diagnostico !== '') {
            $copyText .= "\n\nDiagnóstico presuntivo de muerte\n" . $diagnostico;
        }

        $html .= '<div class="occiso-story-item">';
        $html .= '<h4 class="occiso-story-title">' . h(($startIndex + $index) . ') Acta de levantamiento de cadáver') . '</h4>';
        $html .= '<div class="occiso-story-line">';
        $html .= '<p class="occiso-story-text">' . h($text) . '</p>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($copyText) . '" aria-label="Copiar levantamiento de cadáver" title="Copiar levantamiento de cadáver">⧉</button>';
        $html .= '</div>';
        if ($lesiones !== []) {
            $html .= '<div class="occiso-story-section"><h5>Descripción de lesiones:</h5>';
            foreach ($lesiones as $lesion) {
                $html .= '<div>- ' . h($lesion) . '</div>';
            }
            $html .= '</div>';
        }
        if ($diagnostico !== '') {
            $html .= '<div class="occiso-story-section"><h5>Diagnóstico presuntivo de muerte</h5><p>' . h($diagnostico) . '</p></div>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

function occiso_pericia_has_content(array $occiso): bool
{
    return compact_text((string) ($occiso['numero_pericial'] ?? '')) !== ''
        || compact_text((string) ($occiso['fecha_pericial'] ?? '')) !== ''
        || compact_text((string) ($occiso['observaciones_pericial'] ?? '')) !== '';
}

function occiso_pericia_text(array $occiso, array $person): string
{
    $number = upper_text((string) ($occiso['numero_pericial'] ?? ''));
    $date = fecha_generales_ley((string) ($occiso['fecha_pericial'] ?? ''));
    $observaciones = compact_text((string) ($occiso['observaciones_pericial'] ?? ''));
    $name = person_name_generales_ley($person);
    if ($name === '') {
        $name = person_label($person);
    }

    $text = '';
    if ($number !== '') {
        $text .= 'N° ' . $number;
    } else {
        $text .= 'Informe pericial';
    }
    if ($date !== '') {
        $text .= ' de fecha ' . $date;
    }

    $text .= ', expedido por la DITANFOR-Lima';
    if ($name !== '') {
        $text .= ', el cual se adjunta al presente correspondiente a Q.E.V.F. ' . $name;
    } else {
        $text .= ', el cual se adjunta al presente';
    }

    if ($observaciones !== '' && !in_array($observaciones, ['—', '-'], true)) {
        $text .= ', con la observación: ' . $observaciones;
    }

    return $text . '.';
}

function render_occiso_pericia_narrative_block(array $occisos, array $person, int $startIndex = 3): string
{
    if ($occisos === []) {
        return '';
    }

    $html = '<div class="occiso-story-block">';
    foreach ($occisos as $index => $occiso) {
        if (!occiso_pericia_has_content($occiso)) {
            continue;
        }

        $text = occiso_pericia_text($occiso, $person);
        $html .= '<div class="occiso-story-item">';
        $html .= '<h4 class="occiso-story-title">' . h(($startIndex + $index) . ') Informe pericial de recepción de cadáver') . '</h4>';
        $html .= '<div class="occiso-story-line">';
        $html .= '<p class="occiso-story-text">' . h($text) . '</p>';
        $html .= '<button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="' . h($text) . '" aria-label="Copiar informe pericial de recepción de cadáver" title="Copiar informe pericial de recepción de cadáver">⧉</button>';
        $html .= '</div>';
        $html .= '</div>';
    }
    $html .= '</div>';

    return $html;
}

function render_summary_manifestacion_block(array $manifestaciones, array $abogados, array $context): string
{
    if ($manifestaciones === []) {
        return '';
    }

    return '<div class="section-block"><h3>Manifestaciones</h3><div class="summary-doc-stack">' .
        render_manifestacion_narrative_block($manifestaciones, $abogados, $context) .
        '</div></div>';
}

function summary_records_for_person_ids(array $recordsByPersona, array $personIds): array
{
    $records = [];
    $seen = [];
    foreach ($personIds as $personId) {
        $personId = (int) $personId;
        if ($personId <= 0 || empty($recordsByPersona[$personId])) {
            continue;
        }

        foreach ($recordsByPersona[$personId] as $index => $record) {
            $key = array_key_exists('id', $record) ? (string) $record['id'] : $personId . ':' . $index;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $records[] = $record;
        }
    }

    return $records;
}

function render_participant_manifestation_section(
    array $manifestaciones,
    int $personaId,
    int $accidenteId,
    string $workbenchId,
    string $frameId,
    string $returnTo,
    string $emptyText = 'No hay manifestaciones registradas para esta persona en este accidente.',
    bool $renderLocalWorkbench = false,
    string $downloadUrl = ''
): string {
    if ($personaId <= 0) {
        return '<div class="empty-state">No hay persona vinculada para registrar manifestación.</div>';
    }

    $html = '<div class="section-block">';
    $html .= '<h3>Manifestaciones</h3>';
    $returnParam=rawurlencode($returnTo);
    if(\App\Support\Access::canEdit($accidenteId)){
        $createUrl='documento_manifestacion_nuevo.php?'.http_build_query(['persona_id'=>$personaId,'accidente_id'=>$accidenteId]);
        $html.='<div class="record-actions"><a class="btn-shell" data-participant-document data-document-title="Nueva manifestación" href="'.h($createUrl).'">+ Nueva manifestación</a></div>';
    }

    if ($downloadUrl !== '') {
        $html .= '<div class="record-actions" style="margin-top:0;margin-bottom:8px">';
        $html .= '<a class="btn-shell btn-docx" href="' . h($downloadUrl) . '">DOCX</a>';
        $html .= '</div>';
    }
    if ($renderLocalWorkbench) {
        $html .= '<div class="inline-workbench" id="' . h($workbenchId) . '" hidden>';
        $html .= '<div class="inline-head">';
        $html .= '<strong>Manifestación</strong>';
        $html .= '<button type="button" class="btn-shell js-inline-close" data-workbench="' . h($workbenchId) . '" data-frame="' . h($frameId) . '">Cerrar</button>';
        $html .= '</div>';
        $html .= '<iframe class="inline-frame" id="' . h($frameId) . '" src="about:blank" loading="lazy"></iframe>';
        $html .= '</div>';
    }

    if ($manifestaciones === []) {
        $html .= '<div class="empty-state">' . h($emptyText) . '</div>';
    } else {
        $html .= '<div class="record-stack">';
        foreach ($manifestaciones as $manifestacion) {
            $title = compact_text((string) ($manifestacion['modalidad'] ?? ''));
            if ($title === '') {
                $title = 'Sin modalidad';
            }
            $start = simple_time_text((string) ($manifestacion['horario_inicio'] ?? ''));
            $end = simple_time_text((string) ($manifestacion['hora_termino'] ?? ''));

            $html .= '<article class="record-card dosage-record">';
            $html .= '<header class="dosage-record-head"><h5>Registro de manifestación</h5></header>';
            $html .= '<dl class="dosage-detail-grid">';
            $html .= render_record_detail_line('Modalidad', $title);
            $html .= render_record_detail_line('Fecha', fecha_simple($manifestacion['fecha'] ?? null));
            $html .= render_record_detail_line('Hora de inicio', $start !== '' ? $start : '--:--');
            $html .= render_record_detail_line('Hora de término', $end !== '' ? $end : '--:--');
            $html .= '</dl>';
            $html .= '<div class="record-actions">';
            $html .= '<a class="btn-shell js-inline-open" href="documento_manifestacion_editar.php?id=' . (int) ($manifestacion['id'] ?? 0) . '&embed=1&return_to=' . $returnParam . '" data-workbench="' . h($workbenchId) . '" data-frame="' . h($frameId) . '" data-title="Manifestación">Ver / Editar</a>';
            $html .= '<button type="button" class="btn-shell danger js-manifestacion-delete" data-manifestacion-id="' . (int) ($manifestacion['id'] ?? 0) . '">Eliminar X</button>';
            $html .= '</div>';
            $html .= '</article>';
        }
        $html .= '</div>';
    }

    $html .= '</div>';

    return $html;
}

function render_summary_vehicle_block(array $vehicle, array $documents, string $title, array $vehicleFields, array $docSections): string
{
    $subtitleParts = [];
    if (!empty($vehicle['veh_participacion'])) {
        $subtitleParts[] = (string) $vehicle['veh_participacion'];
    }
    if (!empty($vehicle['veh_placa'])) {
        $subtitleParts[] = (string) $vehicle['veh_placa'];
    }

    $html = '<div class="summary-subcard" data-collapsible-card>';
    $html .= '<div class="summary-header"><div><h4>' . h($title) . '</h4>';
    $html .= '<p>' . h($subtitleParts !== [] ? implode(' · ', $subtitleParts) : 'Vehículo vinculado') . '</p></div>';
    $html .= '<div class="module-card-controls"><button type="button" class="module-toggle-btn js-card-toggle" aria-expanded="false" aria-label="Mostrar detalle" title="Mostrar detalle">+</button></div></div>';
    $html .= '<div class="module-card-panel js-card-panel" hidden>';
    $html .= render_vehicle_story_block($vehicle);
    $html .= '<div class="section-block"><h3>Documentos del vehículo</h3>';
    $html .= render_vehicle_documents_story($documents);

    $html .= '</div>';
    $html .= '</div>';

    return $html;
}

function render_summary_person_block(
    array $person,
    array $extras,
    string $title,
    array $personSections,
    array $lcFields,
    array $rmlFields,
    array $dosajeFields,
    array $manifestacionFields,
    array $occLevantamientoFields,
    array $occPericialFields,
    array $occProtocoloFields,
    array $occEpicrisisFields
): string {
    $wa = preg_replace('/\D+/', '', (string) ($person['celular'] ?? ''));
    $messages = whatsapp_message_pack($GLOBALS['modalidades'] ?? [], $GLOBALS['A']['fecha_accidente'] ?? null, \App\Support\AccidentPlace::fromRecord($GLOBALS['A'], 'lugar', (int) ($GLOBALS['A']['id'] ?? 0)), $GLOBALS['A']['registro_sidpol'] ?? null);
    $whatsAppActions = render_whatsapp_message_actions($wa, $messages);

    $html = '<article class="record-card summary-person-card" data-collapsible-card>';
    $html .= '<div class="summary-header"><div><h5 class="summary-person-name">' . h($title . ' · ' . person_label($person)) . '</h5>';
    $html .= '<p>' . h(tab_person_label($person)) . person_heading_suffix($person) . '</p></div>';
    $html .= '<div class="summary-chipline">';
    $html .= '<span class="person-quick-actions summary-whatsapp-actions">' . $whatsAppActions . '</span>';
    $html .= '<span class="' . h(role_chip_class((string) ($person['rol_nombre'] ?? ''))) . '">' . h((string) (($person['rol_nombre'] ?? '') !== '' ? $person['rol_nombre'] : 'Sin rol')) . '</span>';
    if ((string) ($person['lesion'] ?? '') !== '') {
        $html .= '<span class="' . h(lesion_chip_class((string) ($person['lesion'] ?? ''))) . '">' . h((string) $person['lesion']) . '</span>';
    }
    if ((string) ($person['orden_participacion'] ?? '') !== '') {
        $html .= '<span class="chip-simple">' . h((string) $person['orden_participacion']) . '</span>';
    }
    if ((string) ($person['veh_chip_text'] ?? '') !== '') {
        $html .= '<span class="chip-simple">' . h((string) $person['veh_chip_text']) . '</span>';
    }
    $html .= '<button type="button" class="module-toggle-btn js-card-toggle" aria-expanded="false" aria-label="Mostrar detalle" title="Mostrar detalle">+</button>';
    $html .= '</div></div>';
    $html .= '<div class="module-card-panel js-card-panel" hidden>';
    $html .= '<div class="section-block">';
    $html .= render_persona_story_block($person, 'Generales de ley');
    $html .= '</div>';
    $html .= render_summary_abogado_block($extras['abogados'] ?? []);

    if (!empty($extras['lc'])) {
        $html .= '<div class="section-block"><h3>Licencias</h3><div class="summary-doc-stack">';
        if (is_conductor($person)) {
            $html .= render_license_narrative_block($person, $extras['lc']);
        } else {
            foreach ($extras['lc'] as $index => $row) {
                $html .= '<div class="summary-subcard"><div class="summary-header"><div><h4>' . h('Licencia #' . ($index + 1)) . '</h4></div></div>';
                $html .= '<div class="field-grid">' . render_field_cards($row, $lcFields) . '</div></div>';
            }
        }
        $html .= '</div></div>';
    }

    if (!empty($extras['dos'])) {
        $html .= '<div class="section-block"><h3>Dosajes</h3><div class="summary-doc-stack">';
        $html .= render_dosaje_narrative_block($extras['dos']);
        $html .= '</div></div>';
    }

    if (!empty($extras['rml'])) {
        $html .= '<div class="section-block"><h3>RML</h3><div class="summary-doc-stack">';
        $html .= render_rml_narrative_block($extras['rml'], 3);
        $html .= '</div></div>';
    }

    if (!empty($extras['man'])) {
        $html .= render_summary_manifestacion_block(
            $extras['man'],
            $extras['abogados'] ?? [],
            $extras['manifestacion_context'] ?? []
        );
    }

    if (!empty($extras['occ'])) {
        $html .= '<div class="section-block"><h3>Documentos de occiso</h3><div class="summary-doc-stack">';
        $html .= render_occiso_levantamiento_narrative_block($extras['occ'], $extras['manifestacion_context'] ?? [], 2);
        $html .= render_occiso_pericia_narrative_block($extras['occ'], $person, 2 + count($extras['occ']));
        foreach ($extras['occ'] as $index => $row) {
            $remainingSections = render_summary_field_sections($row, [
                'Protocolo' => $occProtocoloFields,
                'Epicrisis' => $occEpicrisisFields,
            ]);
            if ($remainingSections !== '') {
                $html .= '<div class="summary-subcard"><div class="summary-header"><div><h4>' . h('Otros documentos de occiso #' . ($index + 1)) . '</h4></div></div>';
                $html .= $remainingSections;
                $html .= '</div>';
            }
        }
        $html .= '</div></div>';
    }

    $html .= '</div>';
    $html .= '</article>';

    return $html;
}

function oficio_status_class(?string $estado): string
{
    $estado = mb_strtolower(trim((string) ($estado ?? '')), 'UTF-8');

    return match ($estado) {
        'borrador' => 'status-borrador',
        'firmado' => 'status-firmado',
        'enviado' => 'status-enviado',
        'anulado' => 'status-anulado',
        'archivado' => 'status-archivado',
        default => '',
    };
}

function document_icon_from_text(?string $text): string
{
    $haystack = mb_strtolower(trim((string) ($text ?? '')), 'UTF-8');

    if ($haystack === '') {
        return '📁';
    }
    if (str_contains($haystack, 'protocolo')) {
        return '💀';
    }
    if (str_contains($haystack, 'peritaje')) {
        return '🚗';
    }
    if (str_contains($haystack, 'camara') || str_contains($haystack, 'cámara')) {
        return '📷';
    }
    if (str_contains($haystack, 'otros documentos') || str_contains($haystack, 'otro documento')) {
        return '📁';
    }

    return '📁';
}

function oficio_icon(array $row): string
{
    return document_icon_from_text((string) (($row['asunto_nombre'] ?? '') . ' ' . ($row['asunto_detalle'] ?? '')));
}

function documento_recibido_icon(array $row): string
{
    return document_icon_from_text((string) (($row['tipo_documento'] ?? '') . ' ' . ($row['asunto'] ?? '') . ' ' . ($row['contenido'] ?? '')));
}

function render_editable_fields(array $record, array $fields, string $idPrefix = ''): string
{
    $html = '';

    foreach ($fields as $field) {
        $name = (string) ($field['name'] ?? '');
        if ($name === '') {
            continue;
        }

        $valueKey = (string) ($field['value_key'] ?? $name);
        $label = (string) ($field['label'] ?? human_label($valueKey));
        $type = (string) ($field['type'] ?? 'text');
        $class = trim('field-card edit-field ' . (string) ($field['class'] ?? ''));
        $value = (string) ($record[$valueKey] ?? ($field['value'] ?? ''));
        $inputId = $idPrefix !== '' ? $idPrefix . '-' . $name : $name;
        $attrs = [];
        if (preg_match('/^(?:persona-|policia-persona-|propietario-persona-|familiar-persona-)/', $idPrefix)) {
            $identity = ['num_doc','apellido_paterno','apellido_materno','nombres','fecha_nacimiento','departamento_nac','provincia_nac','distrito_nac','nombre_padre','nombre_madre'];
            if ((in_array($name, $identity, true) && trim($value) !== '') || ($name === 'tipo_doc' && trim((string)($record['num_doc'] ?? '')) !== '')) {
                if ($type === 'select') $field['disabled'] = true;
                else $field['readonly'] = true;
            }
            if (in_array($name, ['num_doc','sexo','fecha_nacimiento'], true)) $field['required'] = false;
        }

        if (!empty($field['required'])) {
            $attrs[] = 'required';
        }
        if (!empty($field['readonly'])) {
            $attrs[] = 'readonly';
        }
        if (!empty($field['disabled'])) {
            $attrs[] = 'disabled';
        }
        if (!empty($field['maxlength'])) {
            $attrs[] = 'maxlength="' . (int) $field['maxlength'] . '"';
        }
        if (!empty($field['rows'])) {
            $attrs[] = 'rows="' . (int) $field['rows'] . '"';
        }
        if (!empty($field['step'])) {
            $attrs[] = 'step="' . h((string) $field['step']) . '"';
        }
        if (!empty($field['inputmode'])) {
            $attrs[] = 'inputmode="' . h((string) $field['inputmode']) . '"';
        }
        if (array_key_exists('placeholder', $field)) {
            $attrs[] = 'placeholder="' . h((string) $field['placeholder']) . '"';
        }

        $html .= '<div class="' . h($class) . '">';
        $html .= '<label class="edit-label" for="' . h($inputId) . '">' . h($label) . '</label>';

        if ($type === 'textarea') {
            $html .= '<textarea class="edit-control" id="' . h($inputId) . '" name="' . h($name) . '" ' . implode(' ', $attrs) . '>' . h($value) . '</textarea>';
        } elseif ($type === 'select') {
            $html .= '<select class="edit-control" id="' . h($inputId) . '" name="' . h($name) . '" ' . implode(' ', $attrs) . '>';
            foreach ((array) ($field['options'] ?? []) as $optionValue => $optionLabel) {
                $selected = (string) $optionValue === $value ? ' selected' : '';
                $html .= '<option value="' . h((string) $optionValue) . '"' . $selected . '>' . h((string) $optionLabel) . '</option>';
            }
            $html .= '</select>';
        } else {
            $html .= '<input class="edit-control" type="' . h($type) . '" id="' . h($inputId) . '" name="' . h($name) . '" value="' . h($value) . '" ' . implode(' ', $attrs) . '>';
        }

        $html .= '</div>';
    }

    return $html;
}

function json_response(array $payload, int $status = 200): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function is_ajax_request(): bool
{
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
}

function ini_size_to_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }

    $unit = strtolower(substr($value, -1));
    $number = (float) $value;
    return match ($unit) {
        'g' => (int) ($number * 1024 * 1024 * 1024),
        'm' => (int) ($number * 1024 * 1024),
        'k' => (int) ($number * 1024),
        default => (int) $number,
    };
}

function upload_limit_bytes(): int
{
    $limits = array_filter([
        ini_size_to_bytes((string) ini_get('upload_max_filesize')),
        ini_size_to_bytes((string) ini_get('post_max_size')),
    ], static fn(int $bytes): bool => $bytes > 0);

    return $limits !== [] ? min($limits) : 0;
}

function human_file_size(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        return rtrim(rtrim(number_format($bytes / (1024 * 1024), 1, '.', ''), '0'), '.') . ' MB';
    }

    if ($bytes >= 1024) {
        return rtrim(rtrim(number_format($bytes / 1024, 1, '.', ''), '0'), '.') . ' KB';
    }

    return $bytes . ' bytes';
}

function safe_table_exists(PDO $pdo, string $table): bool
{
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $st->execute([$table]);
        return (int) $st->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function analysis_media_table_name(): string
{
    return 'accidente_analisis_imagenes';
}

function analysis_media_sections(): array
{
    return [
        'danos' => 'danos',
        'lesiones' => 'lesiones',
    ];
}

function normalize_uploaded_files(array $fileBag): array
{
    $normalized = [];
    $names = (array) ($fileBag['name'] ?? []);
    $tmpNames = (array) ($fileBag['tmp_name'] ?? []);
    $errors = (array) ($fileBag['error'] ?? []);
    $sizes = (array) ($fileBag['size'] ?? []);
    $types = (array) ($fileBag['type'] ?? []);

    foreach ($names as $index => $name) {
        $normalized[] = [
            'name' => (string) $name,
            'tmp_name' => (string) ($tmpNames[$index] ?? ''),
            'error' => (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($sizes[$index] ?? 0),
            'type' => (string) ($types[$index] ?? ''),
        ];
    }

    return $normalized;
}

function upload_error_message(int $errorCode): string
{
    return match ($errorCode) {
        UPLOAD_ERR_OK => '',
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'La imagen supera el tamaño permitido.',
        UPLOAD_ERR_PARTIAL => 'La imagen no se cargó completamente.',
        UPLOAD_ERR_NO_FILE => 'No se recibió ninguna imagen.',
        UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal del servidor.',
        UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir la imagen en disco.',
        UPLOAD_ERR_EXTENSION => 'La carga de la imagen fue detenida por una extensión de PHP.',
        default => 'No se pudo procesar la imagen subida.',
    };
}

function analysis_original_extension(string $fileName): string
{
    $extension = strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION));
    return preg_replace('/[^a-z0-9]/', '', $extension) ?: '';
}

function analysis_is_heic_like_upload(string $fileName, string $mimeType): bool
{
    $extension = analysis_original_extension($fileName);
    if (in_array($extension, ['heic', 'heif'], true)) {
        return true;
    }

    $mimeType = strtolower(trim($mimeType));
    return in_array($mimeType, ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'], true);
}

function analysis_detect_image_mime(string $path): string
{
    $imageInfo = @getimagesize($path);
    if (!is_array($imageInfo)) {
        return '';
    }

    return match ((int) ($imageInfo[2] ?? 0)) {
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        IMAGETYPE_GIF => 'image/gif',
        default => '',
    };
}

function analysis_try_convert_heic_to_jpeg(string $sourcePath, string $destPath): bool
{
    $tempScript = tempnam(sys_get_temp_dir(), 'heic_convert_');
    if ($tempScript === false) {
        return false;
    }

    $scriptPath = $tempScript . '.ps1';
    @rename($tempScript, $scriptPath);

    $script = <<<'PS1'
Add-Type -AssemblyName PresentationCore
$src = $args[0]
$dst = $args[1]
$input = [System.IO.File]::OpenRead($src)
try {
    $decoder = [System.Windows.Media.Imaging.BitmapDecoder]::Create(
        $input,
        [System.Windows.Media.Imaging.BitmapCreateOptions]::PreservePixelFormat,
        [System.Windows.Media.Imaging.BitmapCacheOption]::OnLoad
    )
} finally {
    $input.Close()
}
$encoder = New-Object System.Windows.Media.Imaging.JpegBitmapEncoder
$encoder.QualityLevel = 92
$encoder.Frames.Add($decoder.Frames[0])
$output = [System.IO.File]::Open($dst, [System.IO.FileMode]::Create, [System.IO.FileAccess]::Write)
try {
    $encoder.Save($output)
} finally {
    $output.Close()
}
PS1;

    if (@file_put_contents($scriptPath, $script) === false) {
        @unlink($scriptPath);
        return false;
    }

    $command = 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -File '
        . escapeshellarg($scriptPath) . ' '
        . escapeshellarg($sourcePath) . ' '
        . escapeshellarg($destPath);

    $output = [];
    $exitCode = 1;
    @exec($command, $output, $exitCode);
    @unlink($scriptPath);

    return $exitCode === 0 && is_file($destPath) && filesize($destPath) > 0;
}

function analysis_store_uploaded_images(PDO $pdo, int $accidenteId, string $section, array $uploadedFiles): int
{
    if ($accidenteId <= 0) {
        throw new InvalidArgumentException('Accidente no encontrado.');
    }

    $sections = analysis_media_sections();
    if (!isset($sections[$section])) {
        throw new InvalidArgumentException('Sección de análisis no válida.');
    }

    if (!safe_table_exists($pdo, analysis_media_table_name())) {
        throw new RuntimeException('La tabla de imágenes de análisis no existe aún. Ejecuta la migración correspondiente.');
    }

    $files = array_values(array_filter(
        normalize_uploaded_files($uploadedFiles),
        static fn(array $file): bool => (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
    ));

    if ($files === []) {
        throw new InvalidArgumentException('Selecciona al menos una imagen para subir.');
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM ' . analysis_media_table_name() . ' WHERE accidente_id = ? AND seccion = ?');
    $countStmt->execute([$accidenteId, $section]);
    $currentCount = (int) $countStmt->fetchColumn();
    if ($currentCount >= 5) {
        throw new InvalidArgumentException('Ya alcanzaste el máximo de 5 imágenes para esta sección.');
    }
    if ($currentCount + count($files) > 5) {
        throw new InvalidArgumentException('Solo puedes guardar hasta 5 imágenes por sección.');
    }

    $allowedMimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    $maxBytes = 10 * 1024 * 1024;
    $targetDir = __DIR__ . '/uploads/analisis/accidente_' . $accidenteId . '/' . $section;
    if (!is_dir($targetDir)) {
        $mkdirOk = @mkdir($targetDir, 0775, true);
        if (!$mkdirOk && !is_dir($targetDir)) {
            $mkdirError = error_get_last();
            $detail = is_array($mkdirError) && isset($mkdirError['message']) ? ' Detalle: ' . $mkdirError['message'] : '';
            throw new RuntimeException('No se pudo crear la carpeta de destino para las imágenes: ' . $targetDir . '.' . $detail);
        }
    }
    if (!is_writable($targetDir)) {
        throw new RuntimeException('La carpeta de destino no tiene permiso de escritura: ' . $targetDir . '.');
    }

    $finfo = class_exists('finfo') ? new \finfo(FILEINFO_MIME_TYPE) : null;
    $savedPaths = [];
    $inserted = 0;

    $pdo->beginTransaction();
    try {
        $insertStmt = $pdo->prepare(
            'INSERT INTO ' . analysis_media_table_name() . ' (accidente_id, seccion, sort_order, archivo_path, archivo_nombre, mime_type, file_size, creado_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        );

        foreach ($files as $offset => $file) {
            $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($errorCode !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException(upload_error_message($errorCode));
            }
            if ((int) ($file['size'] ?? 0) <= 0) {
                throw new InvalidArgumentException('Una de las imágenes está vacía.');
            }
            if ((int) ($file['size'] ?? 0) > $maxBytes) {
                throw new InvalidArgumentException('Cada imagen debe pesar como máximo 10 MB.');
            }

            $tmpName = (string) ($file['tmp_name'] ?? '');
            if ($tmpName === '' || !is_uploaded_file($tmpName)) {
                throw new InvalidArgumentException('No se pudo validar una de las imágenes subidas.');
            }

            $sortOrder = $currentCount + $offset + 1;
            $safeBaseName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($file['name'] ?? 'imagen')) ?: 'imagen';
            $mimeType = '';
            if ($finfo instanceof \finfo) {
                $mimeType = strtolower((string) $finfo->file($tmpName));
            } elseif (function_exists('mime_content_type')) {
                $mimeType = strtolower((string) mime_content_type($tmpName));
            }
            $originalName = (string) ($file['name'] ?? 'imagen');

            if ($mimeType === '') {
                $mimeType = match (analysis_original_extension($originalName)) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'webp' => 'image/webp',
                    'gif' => 'image/gif',
                    'heic' => 'image/heic',
                    'heif' => 'image/heif',
                    default => '',
                };
            }

            if (!isset($allowedMimeToExt[$mimeType]) && !analysis_is_heic_like_upload($originalName, $mimeType)) {
                $detectedImageMime = analysis_detect_image_mime($tmpName);
                if ($detectedImageMime !== '') {
                    $mimeType = $detectedImageMime;
                }
            }

            if (analysis_is_heic_like_upload($originalName, $mimeType)) {
                $fileName = sprintf('%02d_%s.jpg', $sortOrder, bin2hex(random_bytes(8)));
                $absolutePath = $targetDir . '/' . $fileName;
                $relativePath = 'uploads/analisis/accidente_' . $accidenteId . '/' . $section . '/' . $fileName;

                if (!analysis_try_convert_heic_to_jpeg($tmpName, $absolutePath)) {
                    throw new InvalidArgumentException('La imagen HEIC/HEIF no se pudo convertir automáticamente. Intenta con JPG o PNG.');
                }

                $savedPaths[] = $absolutePath;
                $insertStmt->execute([
                    $accidenteId,
                    $section,
                    $sortOrder,
                    $relativePath,
                    $safeBaseName,
                    'image/jpeg',
                    is_file($absolutePath) ? (int) filesize($absolutePath) : (int) ($file['size'] ?? 0),
                ]);
                $inserted++;
                continue;
            }

            if (!isset($allowedMimeToExt[$mimeType])) {
                throw new InvalidArgumentException('Solo se permiten imágenes JPG, PNG, WEBP, GIF o HEIC.');
            }

            $extension = $allowedMimeToExt[$mimeType];
            $fileName = sprintf('%02d_%s.%s', $sortOrder, bin2hex(random_bytes(8)), $extension);
            $absolutePath = $targetDir . '/' . $fileName;
            $relativePath = 'uploads/analisis/accidente_' . $accidenteId . '/' . $section . '/' . $fileName;

            if (!move_uploaded_file($tmpName, $absolutePath)) {
                throw new RuntimeException('No se pudo guardar una de las imágenes en disco.');
            }

            $savedPaths[] = $absolutePath;
            $insertStmt->execute([
                $accidenteId,
                $section,
                $sortOrder,
                $relativePath,
                $safeBaseName,
                $mimeType,
                (int) ($file['size'] ?? 0),
            ]);
            $inserted++;
        }

        $pdo->commit();
        return $inserted;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($savedPaths as $savedPath) {
            if (is_file($savedPath)) {
                @unlink($savedPath);
            }
        }
        throw $e;
    }
}

function analysis_delete_image(PDO $pdo, int $accidenteId, int $mediaId): void
{
    if ($accidenteId <= 0 || $mediaId <= 0) {
        throw new InvalidArgumentException('Imagen no encontrada.');
    }

    if (!safe_table_exists($pdo, analysis_media_table_name())) {
        throw new RuntimeException('La tabla de imágenes de análisis no existe aún.');
    }

    $pdo->beginTransaction();
    try {
        $selectStmt = $pdo->prepare(
            'SELECT id, seccion, sort_order, archivo_path
               FROM ' . analysis_media_table_name() . '
              WHERE id = ? AND accidente_id = ?
              LIMIT 1'
        );
        $selectStmt->execute([$mediaId, $accidenteId]);
        $media = $selectStmt->fetch(PDO::FETCH_ASSOC);
        if (!$media) {
            throw new InvalidArgumentException('Imagen no encontrada para este accidente.');
        }

        $section = trim((string) ($media['seccion'] ?? ''));
        if (!isset(analysis_media_sections()[$section])) {
            throw new InvalidArgumentException('Sección de análisis no válida.');
        }

        $deleteStmt = $pdo->prepare('DELETE FROM ' . analysis_media_table_name() . ' WHERE id = ? AND accidente_id = ?');
        $deleteStmt->execute([$mediaId, $accidenteId]);

        $reorderStmt = $pdo->prepare(
            'UPDATE ' . analysis_media_table_name() . '
                SET sort_order = sort_order - 1
              WHERE accidente_id = ? AND seccion = ? AND sort_order > ?'
        );
        $reorderStmt->execute([$accidenteId, $section, (int) ($media['sort_order'] ?? 0)]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $relativePath = trim((string) ($media['archivo_path'] ?? ''));
    if ($relativePath === '') {
        return;
    }

    $baseDir = realpath(__DIR__ . '/uploads/analisis/accidente_' . $accidenteId . '/' . $section);
    $absolutePath = realpath(__DIR__ . '/' . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath));
    if ($baseDir !== false && $absolutePath !== false && str_starts_with($absolutePath, $baseDir . DIRECTORY_SEPARATOR) && is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === '' && is_ajax_request()) {
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $uploadLimit = upload_limit_bytes();
        if ($contentLength > 0 && $uploadLimit > 0 && $contentLength > $uploadLimit) {
            json_response([
                'ok' => false,
                'message' => 'La imagen supera el límite del servidor (' . human_file_size($uploadLimit) . '). Reduce el tamaño o guarda la captura como JPG.',
            ], 413);
        }

        json_response([
            'ok' => false,
            'message' => 'No se recibieron los datos de la imagen. Intenta con una imagen más liviana o vuelve a seleccionar el archivo.',
        ], 422);
    }

    if ($action === 'save_analysis_images') {
        try {
            $accidenteId = (int) ($_POST['accidente_id'] ?? 0);
            $section = trim((string) ($_POST['section'] ?? ''));
            $saved = analysis_store_uploaded_images($pdo, $accidenteId, $section, $_FILES['images'] ?? []);
            json_response([
                'ok' => true,
                'message' => $saved === 1 ? 'Imagen guardada correctamente.' : 'Imágenes guardadas correctamente.',
                'saved' => $saved,
            ]);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'delete_analysis_image') {
        try {
            $accidenteId = (int) ($_POST['accidente_id'] ?? 0);
            $mediaId = (int) ($_POST['media_id'] ?? 0);
            analysis_delete_image($pdo, $accidenteId, $mediaId);
            json_response([
                'ok' => true,
                'message' => 'Imagen eliminada correctamente.',
            ]);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_accidente_estado_inline') {
        try {
            $accidenteId = (int) ($_POST['accidente_id'] ?? 0);
            $estado = trim((string) ($_POST['estado'] ?? 'Pendiente'));
            if ($accidenteId <= 0) {
                throw new InvalidArgumentException('Accidente no encontrado.');
            }

            $acc = $accidenteRepo->accidenteById($accidenteId);
            if (!$acc) {
                throw new InvalidArgumentException('Accidente no encontrado.');
            }

            $result = $accidenteService->updateAccidente($accidenteId, [
                'registro_sidpol' => $acc['registro_sidpol'] ?? '',
                'tipo_registro' => $acc['tipo_registro'] ?? '',
                'lugar' => $acc['lugar'] ?? '',
                'referencia' => $acc['referencia'] ?? '',
                'cod_dep' => $acc['cod_dep'] ?? '',
                'cod_prov' => $acc['cod_prov'] ?? '',
                'cod_dist' => $acc['cod_dist'] ?? '',
                'comisaria_id' => $acc['comisaria_id'] ?? '',
                'fecha_accidente' => $acc['fecha_accidente'] ?? '',
                'fecha_comunicacion' => $acc['fecha_comunicacion'] ?? '',
                'fecha_intervencion' => $acc['fecha_intervencion'] ?? '',
                'comunicante_nombre' => $acc['comunicante_nombre'] ?? '',
                'comunicante_telefono' => $acc['comunicante_telefono'] ?? '',
                'comunicacion_decreto' => $acc['comunicacion_decreto'] ?? '',
                'comunicacion_oficio' => $acc['comunicacion_oficio'] ?? '',
                'comunicacion_carpeta_nro' => $acc['comunicacion_carpeta_nro'] ?? '',
                'fiscalia_id' => $acc['fiscalia_id'] ?? '',
                'fiscal_id' => $acc['fiscal_id'] ?? '',
                'nro_informe_policial' => $acc['nro_informe_policial'] ?? '',
                'sentido' => $acc['sentido'] ?? '',
                'secuencia' => $acc['secuencia'] ?? '',
                'modalidad_ids' => $accidenteRepo->modalidadIdsForAccidente($accidenteId),
                'consecuencia_ids' => $accidenteRepo->consecuenciaIdsForAccidente($accidenteId),
                'estado' => $estado,
            ]);

            json_response(['ok' => true, 'message' => 'Estado actualizado correctamente.', 'id' => $result['id']]);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'geo_search') {
        try {
            $q = trim((string) ($_POST['q'] ?? $_GET['q'] ?? ''));
            $limit = (int) ($_POST['limit'] ?? $_GET['limit'] ?? 6);
            json_response(['ok' => true, 'data' => GeoSearch::searchPeruLima($q, $limit)]);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_accidente_inline') {
        try {
            $accidenteId = (int) ($_POST['accidente_id'] ?? 0);
            if ($accidenteId <= 0) {
                throw new InvalidArgumentException('Accidente no encontrado.');
            }

            $result = $accidenteService->updateAccidente($accidenteId, [
                'registro_sidpol' => $_POST['registro_sidpol'] ?? '',
                'tipo_registro' => $_POST['tipo_registro'] ?? '',
                'lugar' => $_POST['lugar'] ?? '',
                'referencia' => $_POST['referencia'] ?? '',
                'latitud' => $_POST['latitud'] ?? '',
                'longitud' => $_POST['longitud'] ?? '',
                'cod_dep' => $_POST['cod_dep'] ?? '',
                'cod_prov' => $_POST['cod_prov'] ?? '',
                'cod_dist' => $_POST['cod_dist'] ?? '',
                'comisaria_id' => $_POST['comisaria_id'] ?? '',
                'fecha_accidente' => $_POST['fecha_accidente'] ?? '',
                'fecha_comunicacion' => $_POST['fecha_comunicacion'] ?? '',
                'fecha_intervencion' => $_POST['fecha_intervencion'] ?? '',
                'comunicante_nombre' => $_POST['comunicante_nombre'] ?? '',
                'comunicante_telefono' => $_POST['comunicante_telefono'] ?? '',
                'comunicacion_decreto' => $_POST['comunicacion_decreto'] ?? '',
                'comunicacion_oficio' => $_POST['comunicacion_oficio'] ?? '',
                'comunicacion_carpeta_nro' => $_POST['comunicacion_carpeta_nro'] ?? '',
                'fiscalia_id' => $_POST['fiscalia_id'] ?? '',
                'fiscal_id' => $_POST['fiscal_id'] ?? '',
                'nro_informe_policial' => $_POST['nro_informe_policial'] ?? '',
                'sentido' => $_POST['sentido'] ?? '',
                'secuencia' => $_POST['secuencia'] ?? '',
                'modalidad_ids' => $_POST['modalidad_ids'] ?? [],
                'consecuencia_ids' => $_POST['consecuencia_ids'] ?? [],
                'estado' => $_POST['estado'] ?? 'Pendiente',
            ]);

            json_response(['ok' => true, 'message' => 'Accidente actualizado correctamente.', 'id' => $result['id']]);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_persona_inline') {
        try {
            $personaId = (int) ($_POST['persona_id'] ?? 0);
            if ($personaId <= 0) {
                throw new InvalidArgumentException('Persona no encontrada.');
            }

            $personaService = new PersonaService(new PersonaRepository($pdo));
            $current = $personaService->find($personaId);
            if ($current === null) {
                throw new InvalidArgumentException('Persona no encontrada.');
            }

            $payload = [];
            foreach ([
                'tipo_doc', 'num_doc', 'apellido_paterno', 'apellido_materno', 'nombres',
                'sexo', 'fecha_nacimiento', 'estado_civil', 'nacionalidad',
                'departamento_nac', 'provincia_nac', 'distrito_nac',
                'domicilio', 'domicilio_departamento', 'domicilio_provincia', 'domicilio_distrito',
                'ocupacion', 'grado_instruccion', 'numero_hijos', 'nombre_padre', 'nombre_madre',
                'celular', 'email', 'notas', 'foto_path', 'api_fuente', 'api_ref',
            ] as $field) {
                $payload[$field] = array_key_exists($field, $_POST) ? $_POST[$field] : ($current[$field] ?? '');
            }
            $payload['tipo_doc'] = $payload['tipo_doc'] !== '' ? $payload['tipo_doc'] : 'DNI';
            $payload['nacionalidad'] = $payload['nacionalidad'] !== '' ? $payload['nacionalidad'] : 'PERUANA';

            if ((string)($_POST['partial_persona'] ?? '') === '1') {
                $changed = array_filter((array)($_POST['changed_fields'] ?? []), 'is_string');
                $payload = array_intersect_key($payload, array_flip($changed));
            }
            $caseId = (int)($_GET['accidente_id'] ?? $_GET['id'] ?? $_POST['accidente_id'] ?? 0);
            (new \App\Services\PersonaCaseService($pdo))->update($personaId, $caseId, $payload);
            json_response(['ok' => true, 'message' => 'Datos actualizados en este expediente y en la ficha para futuras reutilizaciones.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_participacion_inline') {
        try {
            $involucradoId = (int) ($_POST['involucrado_id'] ?? 0);
            if ($involucradoId <= 0) {
                throw new InvalidArgumentException('Participación no encontrada.');
            }

            $involucradoRepo = new InvolucradoPersonaRepository($pdo);
            $registro = $involucradoRepo->involucradoById($involucradoId);
            if ($registro === null) {
                throw new InvalidArgumentException('Participación no encontrada.');
            }

            $involucradoService = new InvolucradoPersonaService($involucradoRepo);
            $involucradoService->actualizar($involucradoId, [
                'persona_id' => (int) ($registro['persona_id'] ?? 0),
                'rol_id' => (int) ($_POST['rol_id'] ?? ($registro['rol_id'] ?? 0)),
                'vehiculo_id' => ($_POST['vehiculo_id'] ?? '') === '' ? null : (int) $_POST['vehiculo_id'],
                'lesion' => $_POST['lesion'] ?? ($registro['lesion'] ?? ''),
                'observaciones' => $_POST['observaciones'] ?? ($registro['observaciones'] ?? ''),
                'orden_persona' => strtoupper(trim((string) ($_POST['orden_persona'] ?? ($registro['orden_persona'] ?? '')))),
                'dni' => $registro['num_doc'] ?? '',
            ]);

            json_response(['ok' => true, 'message' => 'Participación actualizada correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_policial_inline') {
        try {
            $policialId = (int) ($_POST['policial_id'] ?? 0);
            if ($policialId <= 0) {
                throw new InvalidArgumentException('Registro policial no encontrado.');
            }

            $policialService = new PolicialIntervinienteService(new PolicialIntervinienteRepository($pdo));
            $personaService = new PersonaService(new PersonaRepository($pdo));

            $registro = $policialService->detalle($policialId);
            if ($registro === null) {
                throw new InvalidArgumentException('Registro policial no encontrado.');
            }

            $personaId = (int) ($registro['persona_id'] ?? 0);
            if ($personaId <= 0) {
                throw new InvalidArgumentException('Persona no encontrada.');
            }

            $current = $personaService->find($personaId);
            if ($current === null) {
                throw new InvalidArgumentException('Persona no encontrada.');
            }

            $personaPayload = [
                'tipo_doc' => $_POST['tipo_doc'] ?? 'DNI',
                'num_doc' => $_POST['num_doc'] ?? '',
                'apellido_paterno' => $_POST['apellido_paterno'] ?? '',
                'apellido_materno' => $_POST['apellido_materno'] ?? '',
                'nombres' => $_POST['nombres'] ?? '',
                'sexo' => $_POST['sexo'] ?? '',
                'fecha_nacimiento' => $_POST['fecha_nacimiento'] ?? '',
                'estado_civil' => $_POST['estado_civil'] ?? '',
                'nacionalidad' => $_POST['nacionalidad'] ?? '',
                'departamento_nac' => $_POST['departamento_nac'] ?? '',
                'provincia_nac' => $_POST['provincia_nac'] ?? '',
                'distrito_nac' => $_POST['distrito_nac'] ?? '',
                'domicilio' => $_POST['domicilio'] ?? '',
                'domicilio_departamento' => $_POST['domicilio_departamento'] ?? '',
                'domicilio_provincia' => $_POST['domicilio_provincia'] ?? '',
                'domicilio_distrito' => $_POST['domicilio_distrito'] ?? '',
                'ocupacion' => $_POST['ocupacion'] ?? '',
                'grado_instruccion' => $_POST['grado_instruccion'] ?? '',
                'nombre_padre' => $_POST['nombre_padre'] ?? '',
                'nombre_madre' => $_POST['nombre_madre'] ?? '',
                'celular' => $_POST['celular'] ?? '',
                'email' => $_POST['email'] ?? '',
                'notas' => $_POST['notas'] ?? '',
                'foto_path' => $_POST['foto_path'] ?? ($current['foto_path'] ?? ''),
                'api_fuente' => $_POST['api_fuente'] ?? ($current['api_fuente'] ?? ''),
                'api_ref' => $_POST['api_ref'] ?? ($current['api_ref'] ?? ''),
            ];
            $personaService->update($personaId, $personaPayload);

            $policialService->update($policialId, [
                'accidente_id' => (int) ($registro['accidente_id'] ?? 0),
                'persona_id' => $personaId,
                'grado_policial' => $_POST['grado_policial'] ?? '',
                'cip' => $_POST['cip'] ?? '',
                'dependencia_policial' => $_POST['dependencia_policial'] ?? '',
                'rol_funcion' => $_POST['rol_funcion'] ?? '',
                'observaciones' => $_POST['observaciones'] ?? '',
                'celular' => $_POST['celular'] ?? '',
                'email' => $_POST['email'] ?? '',
            ]);

            json_response(['ok' => true, 'message' => 'Efectivo policial actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_policial_record_inline') {
        try {
            $policialId = (int) ($_POST['policial_id'] ?? 0);
            if ($policialId <= 0) {
                throw new InvalidArgumentException('Registro policial no encontrado.');
            }

            $policialService = new PolicialIntervinienteService(new PolicialIntervinienteRepository($pdo));
            $registro = $policialService->detalle($policialId);
            if ($registro === null) {
                throw new InvalidArgumentException('Registro policial no encontrado.');
            }

            $policialService->update($policialId, [
                'accidente_id' => (int) ($registro['accidente_id'] ?? 0),
                'persona_id' => (int) ($registro['persona_id'] ?? 0),
                'grado_policial' => $_POST['grado_policial'] ?? '',
                'cip' => $_POST['cip'] ?? '',
                'dependencia_policial' => $_POST['dependencia_policial'] ?? '',
                'rol_funcion' => $_POST['rol_funcion'] ?? '',
                'observaciones' => $_POST['observaciones'] ?? '',
            ]);

            json_response(['ok' => true, 'message' => 'Registro policial actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'delete_manifestacion_inline') {
        try {
            $manifestacionId = (int) ($_POST['manifestacion_id'] ?? 0);
            if ($manifestacionId <= 0) {
                throw new InvalidArgumentException('Manifestación no encontrada.');
            }

            $manifestacionService = new DocumentoManifestacionService(new DocumentoManifestacionRepository($pdo));
            $manifestacionService->eliminar($manifestacionId);

            json_response(['ok' => true, 'message' => 'Manifestación eliminada correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_vehiculo_inline') {
        try {
            $vehiculoId = (int) ($_POST['vehiculo_id'] ?? 0);
            if ($vehiculoId <= 0) {
                throw new InvalidArgumentException('Vehículo no encontrado.');
            }

            $vehiculoService = new VehiculoService(new VehiculoRepository($pdo));
            $vehiculoService->actualizar($vehiculoId, $_POST);
            json_response(['ok' => true, 'message' => 'Vehículo actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_propietario_inline') {
        try {
            $propietarioId = (int) ($_POST['propietario_id'] ?? 0);
            if ($propietarioId <= 0) {
                throw new InvalidArgumentException('Propietario no encontrado.');
            }

            $propietarioService = new PropietarioVehiculoService(new PropietarioVehiculoRepository($pdo));
            $personaService = new PersonaService(new PersonaRepository($pdo));

            $registro = $propietarioService->detalle($propietarioId);
            if ($registro === null) {
                throw new InvalidArgumentException('Propietario no encontrado.');
            }

            $tipo = mb_strtoupper(trim((string) ($registro['tipo_propietario'] ?? 'NATURAL')), 'UTF-8');
            $personaId = $tipo === 'JURIDICA'
                ? (int) ($registro['representante_persona_id'] ?? 0)
                : (int) ($registro['propietario_persona_id'] ?? 0);

            if ($personaId > 0) {
                $current = $personaService->find($personaId);
                if ($current === null) {
                    throw new InvalidArgumentException('Persona no encontrada.');
                }

                $personaPayload = [
                    'tipo_doc' => $_POST['tipo_doc'] ?? 'DNI',
                    'num_doc' => $_POST['num_doc'] ?? '',
                    'apellido_paterno' => $_POST['apellido_paterno'] ?? '',
                    'apellido_materno' => $_POST['apellido_materno'] ?? '',
                    'nombres' => $_POST['nombres'] ?? '',
                    'sexo' => $_POST['sexo'] ?? '',
                    'fecha_nacimiento' => $_POST['fecha_nacimiento'] ?? '',
                    'estado_civil' => $_POST['estado_civil'] ?? '',
                    'nacionalidad' => $_POST['nacionalidad'] ?? '',
                    'departamento_nac' => $_POST['departamento_nac'] ?? '',
                    'provincia_nac' => $_POST['provincia_nac'] ?? '',
                    'distrito_nac' => $_POST['distrito_nac'] ?? '',
                    'domicilio' => $_POST['domicilio'] ?? '',
                    'domicilio_departamento' => $_POST['domicilio_departamento'] ?? '',
                    'domicilio_provincia' => $_POST['domicilio_provincia'] ?? '',
                    'domicilio_distrito' => $_POST['domicilio_distrito'] ?? '',
                    'ocupacion' => $_POST['ocupacion'] ?? '',
                    'grado_instruccion' => $_POST['grado_instruccion'] ?? '',
                    'nombre_padre' => $_POST['nombre_padre'] ?? '',
                    'nombre_madre' => $_POST['nombre_madre'] ?? '',
                    'celular' => $_POST['celular'] ?? '',
                    'email' => $_POST['email'] ?? '',
                    'notas' => $_POST['notas'] ?? '',
                    'foto_path' => $_POST['foto_path'] ?? ($current['foto_path'] ?? ''),
                    'api_fuente' => $_POST['api_fuente'] ?? ($current['api_fuente'] ?? ''),
                    'api_ref' => $_POST['api_ref'] ?? ($current['api_ref'] ?? ''),
                ];
                $personaService->update($personaId, $personaPayload);
            }

            $propietarioService->update($propietarioId, [
                'accidente_id' => (int) ($registro['accidente_id'] ?? 0),
                'vehiculo_inv_id' => (int) ($_POST['vehiculo_inv_id'] ?? ($registro['vehiculo_inv_id'] ?? 0)),
                'tipo_propietario' => $tipo,
                'propietario_persona_id' => (int) ($registro['propietario_persona_id'] ?? 0),
                'representante_persona_id' => (int) ($registro['representante_persona_id'] ?? 0),
                'ruc' => $_POST['ruc'] ?? ($registro['ruc'] ?? ''),
                'razon_social' => $_POST['razon_social'] ?? ($registro['razon_social'] ?? ''),
                'domicilio_fiscal' => $_POST['domicilio_fiscal'] ?? ($registro['domicilio_fiscal'] ?? ''),
                'rol_legal' => $_POST['rol_legal'] ?? ($registro['rol_legal'] ?? ''),
                'observaciones' => $_POST['observaciones'] ?? ($registro['observaciones'] ?? ''),
                'celular_nat' => $tipo === 'NATURAL' ? ($_POST['celular'] ?? '') : '',
                'email_nat' => $tipo === 'NATURAL' ? ($_POST['email'] ?? '') : '',
                'celular_rep' => $tipo === 'JURIDICA' ? ($_POST['celular'] ?? '') : '',
                'email_rep' => $tipo === 'JURIDICA' ? ($_POST['email'] ?? '') : '',
            ]);

            json_response(['ok' => true, 'message' => 'Propietario actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_propietario_record_inline') {
        try {
            $propietarioId = (int) ($_POST['propietario_id'] ?? 0);
            if ($propietarioId <= 0) {
                throw new InvalidArgumentException('Propietario no encontrado.');
            }

            $propietarioService = new PropietarioVehiculoService(new PropietarioVehiculoRepository($pdo));
            $registro = $propietarioService->detalle($propietarioId);
            if ($registro === null) {
                throw new InvalidArgumentException('Propietario no encontrado.');
            }

            $tipo = mb_strtoupper(trim((string) ($registro['tipo_propietario'] ?? 'NATURAL')), 'UTF-8');
            $propietarioService->update($propietarioId, [
                'accidente_id' => (int) ($registro['accidente_id'] ?? 0),
                'vehiculo_inv_id' => (int) ($_POST['vehiculo_inv_id'] ?? ($registro['vehiculo_inv_id'] ?? 0)),
                'tipo_propietario' => $tipo,
                'propietario_persona_id' => (int) ($registro['propietario_persona_id'] ?? 0),
                'representante_persona_id' => (int) ($registro['representante_persona_id'] ?? 0),
                'ruc' => $_POST['ruc'] ?? ($registro['ruc'] ?? ''),
                'razon_social' => $_POST['razon_social'] ?? ($registro['razon_social'] ?? ''),
                'domicilio_fiscal' => $_POST['domicilio_fiscal'] ?? ($registro['domicilio_fiscal'] ?? ''),
                'rol_legal' => $_POST['rol_legal'] ?? ($registro['rol_legal'] ?? ''),
                'observaciones' => $_POST['observaciones'] ?? ($registro['observaciones'] ?? ''),
                'celular_nat' => $registro['cel_nat'] ?? '',
                'email_nat' => $registro['em_nat'] ?? '',
                'celular_rep' => $registro['cel_rep'] ?? '',
                'email_rep' => $registro['em_rep'] ?? '',
            ]);

            json_response(['ok' => true, 'message' => 'Registro propietario actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_abogado_inline') {
        try {
            $abogadoId = (int) ($_POST['abogado_id'] ?? 0);
            if ($abogadoId <= 0) {
                throw new InvalidArgumentException('Abogado no encontrado.');
            }

            $abogadoService = new AbogadoService(new AbogadoRepository($pdo));
            $registro = $abogadoService->detalle($abogadoId);
            if ($registro === null) {
                throw new InvalidArgumentException('Abogado no encontrado.');
            }

            $abogadoService->update($abogadoId, [
                'accidente_id' => (int) ($registro['accidente_id'] ?? 0),
                'persona_id' => $_POST['persona_id'] ?? ($registro['persona_id'] ?? 0),
                'nombres' => $_POST['nombres'] ?? '',
                'apellido_paterno' => $_POST['apellido_paterno'] ?? '',
                'apellido_materno' => $_POST['apellido_materno'] ?? '',
                'colegiatura' => $_POST['colegiatura'] ?? '',
                'registro' => $_POST['registro'] ?? '',
                'casilla_electronica' => $_POST['casilla_electronica'] ?? '',
                'domicilio_procesal' => $_POST['domicilio_procesal'] ?? '',
                'celular' => $_POST['celular'] ?? '',
                'email' => $_POST['email'] ?? '',
            ]);

            json_response(['ok' => true, 'message' => 'Abogado actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_itp_inline') {
        try {
            $itpId = (int) ($_POST['itp_id'] ?? 0);
            if ($itpId <= 0) {
                throw new InvalidArgumentException('ITP no encontrado.');
            }

            $itpService = new ItpService(new ItpRepository($pdo));
            $registro = $itpService->detalle($itpId);
            if ($registro === null) {
                throw new InvalidArgumentException('ITP no encontrado.');
            }

            $via2Flag = (int) ($_POST['via2_flag'] ?? 0) === 1 ? 1 : 0;

            $itpService->update($itpId, [
                'accidente_id' => (int) ($registro['accidente_id'] ?? 0),
                'fecha_itp' => $_POST['fecha_itp'] ?? '',
                'hora_itp' => $_POST['hora_itp'] ?? '',
                'ocurrencia_policial' => $_POST['ocurrencia_policial'] ?? '',
                'llegada_lugar' => $_POST['llegada_lugar'] ?? '',
                'localizacion_unidades' => $_POST['localizacion_unidades'] ?? '',
                'forma_via' => $_POST['forma_via'] ?? '',
                'punto_referencia' => $_POST['punto_referencia'] ?? '',
                'ubicacion_gps' => $_POST['ubicacion_gps'] ?? '',
                'descripcion_via1' => $_POST['descripcion_via1'] ?? '',
                'configuracion_via1' => $_POST['configuracion_via1'] ?? '',
                'material_via1' => $_POST['material_via1'] ?? '',
                'senializacion_via1' => $_POST['senializacion_via1'] ?? '',
                'ordenamiento_via1' => $_POST['ordenamiento_via1'] ?? '',
                'iluminacion_via1' => $_POST['iluminacion_via1'] ?? '',
                'visibilidad_via1' => $_POST['visibilidad_via1'] ?? '',
                'intensidad_via1' => $_POST['intensidad_via1'] ?? '',
                'fluidez_via1' => $_POST['fluidez_via1'] ?? '',
                'medidas_via1' => $_POST['medidas_via1'] ?? '',
                'observaciones_via1' => $_POST['observaciones_via1'] ?? '',
                'via2_flag' => $via2Flag,
                'descripcion_via2' => $_POST['descripcion_via2'] ?? '',
                'configuracion_via2' => $_POST['configuracion_via2'] ?? '',
                'material_via2' => $_POST['material_via2'] ?? '',
                'senializacion_via2' => $_POST['senializacion_via2'] ?? '',
                'ordenamiento_via2' => $_POST['ordenamiento_via2'] ?? '',
                'iluminacion_via2' => $_POST['iluminacion_via2'] ?? '',
                'visibilidad_via2' => $_POST['visibilidad_via2'] ?? '',
                'intensidad_via2' => $_POST['intensidad_via2'] ?? '',
                'fluidez_via2' => $_POST['fluidez_via2'] ?? '',
                'medidas_via2' => $_POST['medidas_via2'] ?? '',
                'observaciones_via2' => $_POST['observaciones_via2'] ?? '',
                'evidencia_biologica' => $_POST['evidencia_biologica'] ?? '',
                'evidencia_fisica' => $_POST['evidencia_fisica'] ?? '',
                'evidencia_material' => $_POST['evidencia_material'] ?? '',
            ]);

            json_response(['ok' => true, 'message' => 'ITP actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_diligencia_inline') {
        try {
            $diligenciaId = (int) ($_POST['diligencia_id'] ?? 0);
            if ($diligenciaId <= 0) {
                throw new InvalidArgumentException('Diligencia no encontrada.');
            }

            $diligenciaService = new DiligenciaPendienteService(new DiligenciaPendienteRepository($pdo));
            $detail = $diligenciaService->detalle($diligenciaId);
            if ($detail === null) {
                throw new InvalidArgumentException('Diligencia no encontrada.');
            }

            $current = $detail['row'] ?? [];
            $diligenciaService->actualizar($diligenciaId, [
                'accidente_id' => (int) ($current['accidente_id'] ?? 0),
                'tipo_diligencia_id' => (int) ($_POST['tipo_diligencia_id'] ?? ($current['tipo_diligencia_id'] ?? 0)),
                'contenido' => $_POST['contenido'] ?? '',
                'estado' => $_POST['estado'] ?? ($current['estado'] ?? 'Pendiente'),
                'oficio_id' => $_POST['oficio_id'] ?? ($current['oficio_id'] ?? ''),
                'citacion_id' => !empty($current['citacion_id']) ? [(int) $current['citacion_id']] : [],
                'documento_realizado' => $_POST['documento_realizado'] ?? '',
                'documentos_recibidos' => $_POST['documentos_recibidos'] ?? '',
            ]);

            json_response(['ok' => true, 'message' => 'Diligencia actualizada correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'bulk_create_diligencias_ocr') {
        try {
            $accidenteId = (int) ($_POST['accidente_id'] ?? 0);
            if ($accidenteId <= 0) {
                throw new InvalidArgumentException('Accidente no encontrado.');
            }

            $items = $_POST['items'] ?? [];
            if (!is_array($items)) {
                $items = [];
            }

            $contents = [];
            foreach ($items as $item) {
                $text = trim((string) $item);
                if ($text !== '') {
                    $contents[] = $text;
                }
            }
            $contents = array_values(array_unique($contents));
            if ($contents === []) {
                throw new InvalidArgumentException('No se detectaron diligencias para registrar.');
            }

            $diligenciaService = new DiligenciaPendienteService(new DiligenciaPendienteRepository($pdo));
            $created = [];
            $pdo->beginTransaction();
            foreach ($contents as $contenido) {
                $created[] = $diligenciaService->crear([
                    'accidente_id' => $accidenteId,
                    'tipo_diligencia_id' => '',
                    'contenido' => $contenido,
                    'estado' => 'Pendiente',
                    'oficio_id' => '',
                    'citacion_id' => [],
                    'documento_realizado' => '',
                    'documentos_recibidos' => '',
                ]);
            }
            $pdo->commit();

            json_response([
                'ok' => true,
                'created' => count($created),
                'message' => count($created) === 1 ? '1 diligencia creada correctamente.' : count($created) . ' diligencias creadas correctamente.',
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_diligencia_estado_inline') {
        try {
            $diligenciaId = (int) ($_POST['diligencia_id'] ?? 0);
            if ($diligenciaId <= 0) {
                throw new InvalidArgumentException('Diligencia no encontrada.');
            }

            $estadoUi = trim((string) ($_POST['estado'] ?? 'Pendiente'));
            $estadoReal = $estadoUi === 'Resuelto' ? 'Realizado' : $estadoUi;
            if (!in_array($estadoReal, ['Pendiente', 'En proceso', 'Realizado'], true)) {
                throw new InvalidArgumentException('Estado inválido.');
            }

            $diligenciaService = new DiligenciaPendienteService(new DiligenciaPendienteRepository($pdo));
            $documentoRealizado = null;
            if ($estadoReal === 'Realizado') {
                $documentoRealizado = trim((string) ($_POST['documento_realizado'] ?? ''));
                if ($documentoRealizado === '') {
                    throw new InvalidArgumentException('Indica el documento realizado para completar la diligencia.');
                }
            }
            $diligenciaService->cambiarEstado($diligenciaId, $estadoReal, $documentoRealizado);

            json_response(['ok' => true, 'message' => 'Estado de la diligencia actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    if ($action === 'save_oficio_estado_inline') {
        try {
            $oficioId = (int) ($_POST['oficio_id'] ?? 0);
            $estado = trim((string) ($_POST['estado'] ?? 'BORRADOR'));
            if ($oficioId <= 0) {
                throw new InvalidArgumentException('Oficio no encontrado.');
            }

            $oficioService->changeEstado($oficioId, $estado);
            json_response(['ok' => true, 'message' => 'Estado del oficio actualizado correctamente.']);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }
}

if (isset($_GET['ajax'])) {
    $ajax = trim((string) $_GET['ajax']);

    if ($ajax === 'prov') {
        $dep = substr((string) ($_GET['dep'] ?? ''), 0, 2);
        json_response(['ok' => true, 'data' => $accidenteRepo->provinciasByDepartamento($dep)]);
    }

    if ($ajax === 'dist') {
        $dep = substr((string) ($_GET['dep'] ?? ''), 0, 2);
        $prov = substr((string) ($_GET['prov'] ?? ''), 0, 2);
        json_response(['ok' => true, 'data' => $accidenteRepo->distritos($dep, $prov)]);
    }

    if ($ajax === 'comisarias_dist') {
        $dep = substr((string) ($_GET['dep'] ?? ''), 0, 2);
        $prov = substr((string) ($_GET['prov'] ?? ''), 0, 2);
        $dist = substr((string) ($_GET['dist'] ?? ''), 0, 2);
        json_response(['ok' => true, 'data' => $accidenteRepo->comisariasByDistrito($dep, $prov, $dist)]);
    }

    if ($ajax === 'fiscales') {
        $fiscaliaId = (int) ($_GET['fiscalia_id'] ?? 0);
        json_response(['ok' => true, 'data' => $accidenteRepo->fiscalesByFiscalia($fiscaliaId)]);
    }

    if ($ajax === 'fiscal_info') {
        $fiscalId = (int) ($_GET['fiscal_id'] ?? 0);
        json_response(['ok' => true, 'data' => $accidenteRepo->fiscalTelefono($fiscalId)]);
    }
}

$paramSidpol = trim((string) ($_GET['sidpol'] ?? ''));
$paramId = (int) ($_GET['accidente_id'] ?? 0);

$accidente = null;
if ($paramSidpol !== '') {
    $accidente = safe_query_one($pdo, "SELECT * FROM accidentes_activos WHERE sidpol = ? LIMIT 1", [$paramSidpol]);
}
if (!$accidente && $paramId > 0) {
    $accidente = safe_query_one($pdo, "SELECT * FROM accidentes_activos WHERE id = ? LIMIT 1", [$paramId]);
}
if (!$accidente) {
    $accidente = safe_query_one($pdo, "SELECT * FROM accidentes_activos ORDER BY id DESC LIMIT 1");
}
if (!$accidente) {
    exit('No hay accidentes registrados.');
}

$accidente_id = (int) $accidente['id'];
\App\Support\Access::requireInvestigationCase($accidente_id);
\App\Support\RecentAccidents::record($pdo, $accidente_id);
$_SESSION['accidente_ultimo_abierto'] = $accidente_id;
$recentOpenedIds = array_values(array_filter(
    array_map('intval', (array)($_SESSION['accidentes_ultimos_abiertos'] ?? [])),
    static fn($id) => $id > 0 && $id !== $accidente_id
));
array_unshift($recentOpenedIds, $accidente_id);
$_SESSION['accidentes_ultimos_abiertos'] = array_slice($recentOpenedIds, 0, 6);
$requestedListUrl = is_string($_GET['lista'] ?? null) ? \App\Support\AccidentNavigation::listUrl($_GET['lista']) : null;
$lastListFilters = $_SESSION['accidente_listar_ultimo_filtro'] ?? null;
if ($requestedListUrl === 'accidente_listar.php' && is_array($lastListFilters)) {
    $rememberedListUrl = \App\Support\AccidentNavigation::listUrl('accidente_listar.php?' . http_build_query($lastListFilters));
    if ($rememberedListUrl !== null && $rememberedListUrl !== 'accidente_listar.php') {
        $requestedListUrl = $rememberedListUrl;
    }
}
if ($requestedListUrl !== null) $_SESSION['accidente_lista_origen'][$accidente_id] = $requestedListUrl;
$listReturnUrl = $requestedListUrl
    ?? \App\Support\AccidentNavigation::listUrl((string)($_SESSION['accidente_lista_origen'][$accidente_id] ?? ''))
    ?? 'accidente_listar.php?ver_todos=1&estado=todos';
$userTopbarBreadcrumbs = \App\Support\AccidentNavigation::breadcrumbs(
    $listReturnUrl,
    'Expediente '.(trim((string)($accidente['registro_sidpol'] ?? '')) ?: '#'.$accidente_id)
);
$abogadoInlineService = new AbogadoService(new AbogadoRepository($pdo));
$abogadoInlineContext = $abogadoInlineService->formContext($accidente_id);
$accidenteBase = $accidenteRepo->accidenteById($accidente_id) ?: $accidente;
$deps = $accidenteRepo->departamentos();
$fiscaliasCatalog = $accidenteRepo->fiscalias();
$modalidadesCatalog = $accidenteRepo->modalidades();
$consecuenciasCatalog = $accidenteRepo->consecuencias();
$modSel = $accidenteRepo->modalidadIdsForAccidente($accidente_id);
$conSel = $accidenteRepo->consecuenciaIdsForAccidente($accidente_id);

$provs = !empty($accidenteBase['cod_dep']) ? $accidenteRepo->provinciasByDepartamento((string) $accidenteBase['cod_dep']) : [];
$dists = (!empty($accidenteBase['cod_dep']) && !empty($accidenteBase['cod_prov']))
    ? $accidenteRepo->distritos((string) $accidenteBase['cod_dep'], (string) $accidenteBase['cod_prov'])
    : [];
$comis = (!empty($accidenteBase['cod_dep']) && !empty($accidenteBase['cod_prov']) && !empty($accidenteBase['cod_dist']))
    ? $accidenteRepo->comisariasByDistrito((string) $accidenteBase['cod_dep'], (string) $accidenteBase['cod_prov'], (string) $accidenteBase['cod_dist'])
    : [];
$comisIds = array_map(static fn(array $x): int => (int) $x['id'], $comis);
if (!empty($accidenteBase['comisaria_id']) && !in_array((int) $accidenteBase['comisaria_id'], $comisIds, true)) {
    $row = $accidenteRepo->comisariaById((int) $accidenteBase['comisaria_id']);
    if ($row) {
        $row['_fuera'] = 1;
        array_unshift($comis, $row);
    }
}
$fiscalesDeFiscalia = !empty($accidenteBase['fiscalia_id']) ? $accidenteRepo->fiscalesByFiscalia((int) $accidenteBase['fiscalia_id']) : [];
$fiscalTelData = !empty($accidenteBase['fiscal_id']) ? $accidenteRepo->fiscalTelefono((int) $accidenteBase['fiscal_id']) : [];

$fiscalCargoSelect = safe_column_exists($pdo, 'fiscales', 'cargo') ? 'fi.cargo' : "''";
$accidenteInfo = safe_query_one(
    $pdo,
    "SELECT a.*,
            d.nombre AS dep_nom,
            p.nombre AS prov_nom,
            t.nombre AS dist_nom,
            c.nombre AS comisaria_nom,
            fa.nombre AS fiscalia_nom,
            CONCAT(fi.nombres,' ',fi.apellido_paterno,' ',fi.apellido_materno) AS fiscal_nom,
            {$fiscalCargoSelect} AS fiscal_cargo
       FROM accidentes_activos a
  LEFT JOIN ubigeo_departamento d ON d.cod_dep = a.cod_dep
  LEFT JOIN ubigeo_provincia p ON p.cod_dep = a.cod_dep AND p.cod_prov = a.cod_prov
  LEFT JOIN ubigeo_distrito t ON t.cod_dep = a.cod_dep AND t.cod_prov = a.cod_prov AND t.cod_dist = a.cod_dist
  LEFT JOIN comisarias c ON c.id = a.comisaria_id
  LEFT JOIN fiscalia fa ON fa.id = a.fiscalia_id
  LEFT JOIN fiscales fi ON fi.id = a.fiscal_id
      WHERE a.id = ?
      LIMIT 1",
    [$accidente_id]
);
$A = $accidenteInfo ?: $accidente;

$ubicacion = implode(' / ', array_values(array_filter([
    $A['dep_nom'] ?? '',
    $A['prov_nom'] ?? '',
    $A['dist_nom'] ?? '',
])));

$rowsMods = safe_query_all(
    $pdo,
    "SELECT m.nombre
       FROM accidente_modalidad_activos am
       JOIN modalidad_accidente m ON m.id = am.modalidad_id
      WHERE am.accidente_id = ?
   ORDER BY am.id",
    [$accidente_id]
);
if ($rowsMods === []) {
    $rowsMods = safe_query_all(
        $pdo,
        "SELECT m.nombre
           FROM accidente_modalidad_activos am
           JOIN modalidad_accidente m ON m.id = am.modalidad_id
          WHERE am.accidente_id = ?
       ORDER BY am.modalidad_id",
        [$accidente_id]
    );
}
$rowsCons = safe_query_all(
    $pdo,
    "SELECT c.nombre
       FROM accidente_consecuencia_activos ac
       JOIN consecuencia_accidente c ON c.id = ac.consecuencia_id
      WHERE ac.accidente_id = ?
   ORDER BY ac.id",
    [$accidente_id]
);
if ($rowsCons === []) {
    $rowsCons = safe_query_all(
        $pdo,
        "SELECT c.nombre
           FROM accidente_consecuencia_activos ac
           JOIN consecuencia_accidente c ON c.id = ac.consecuencia_id
          WHERE ac.accidente_id = ?
       ORDER BY ac.consecuencia_id",
        [$accidente_id]
    );
}

$modalidades = array_column($rowsMods, 'nombre');
$consecuencias = array_column($rowsCons, 'nombre');
$modsConcat = join_con_y($modalidades);
$consConcat = join_con_y($consecuencias);

$personas = safe_query_all(
    $pdo,
    "SELECT
            ip.id AS involucrado_id,
            ip.accidente_id,
            ip.persona_id,
            ip.rol_id,
            ip.orden_persona,
            ip.vehiculo_id,
            ip.lesion,
            ip.observaciones AS involucrado_observaciones,
            ip.creado_en AS involucrado_creado_en,
            ip.actualizado_en AS involucrado_actualizado_en,
            p.*,
            IF(ip.snapshot_guardado=1,ip.edad_snapshot,TIMESTAMPDIFF(YEAR,p.fecha_nacimiento,a.fecha_accidente)) AS edad,
            IF(ip.snapshot_guardado=1,ip.estado_civil_snapshot,p.estado_civil) AS estado_civil,
            IF(ip.snapshot_guardado=1,ip.grado_instruccion_snapshot,p.grado_instruccion) AS grado_instruccion,
            IF(ip.snapshot_guardado=1,ip.numero_hijos_snapshot,p.numero_hijos) AS numero_hijos,
            IF(ip.snapshot_guardado=1,ip.domicilio_snapshot,p.domicilio) AS domicilio,
            IF(ip.snapshot_guardado=1,ip.domicilio_departamento_snapshot,p.domicilio_departamento) AS domicilio_departamento,
            IF(ip.snapshot_guardado=1,ip.domicilio_provincia_snapshot,p.domicilio_provincia) AS domicilio_provincia,
            IF(ip.snapshot_guardado=1,ip.domicilio_distrito_snapshot,p.domicilio_distrito) AS domicilio_distrito,
            IF(ip.snapshot_guardado=1,ip.celular_snapshot,p.celular) AS celular,
            IF(ip.snapshot_guardado=1,ip.email_snapshot,p.email) AS email,
            COALESCE(pp.Nombre, '') AS rol_nombre,
            COALESCE(pp.RequiereVehiculo, 0) AS rol_requiere_vehiculo,
            COALESCE(pp.Orden, 999) AS rol_orden,
            iv.id AS inv_vehiculo_id,
            iv.orden_participacion,
            iv.tipo AS veh_participacion,
            iv.observaciones AS inv_vehiculo_observaciones,
            v.id AS veh_id,
            v.categoria_id AS veh_categoria_id,
            v.tipo_id AS veh_tipo_id,
            v.carroceria_id AS veh_carroceria_id,
            v.marca_id AS veh_marca_id,
            v.modelo_id AS veh_modelo_id,
            v.placa AS veh_placa,
            v.serie_vin AS veh_serie_vin,
            v.nro_motor AS veh_nro_motor,
            TRIM(CONCAT_WS(' - ', cv.codigo, cv.descripcion)) AS veh_categoria,
            TRIM(CONCAT_WS(' - ', tv.codigo, tv.nombre)) AS veh_tipo,
            COALESCE(car.nombre, '') AS veh_carroceria,
            COALESCE(mar.nombre, '') AS veh_marca,
            COALESCE(modv.nombre, '') AS veh_modelo,
            v.anio AS veh_anio,
            v.color AS veh_color,
            v.largo_mm AS veh_largo_mm,
            v.ancho_mm AS veh_ancho_mm,
            v.alto_mm AS veh_alto_mm,
            v.notas AS veh_notas,
            v.creado_en AS veh_creado_en,
            v.actualizado_en AS veh_actualizado_en
       FROM involucrados_personas_activos ip
       JOIN accidentes_activos a ON a.id = ip.accidente_id
       JOIN personas p ON p.id = ip.persona_id
  LEFT JOIN participacion_persona pp ON pp.Id = ip.rol_id
  LEFT JOIN involucrados_vehiculos_activos iv ON iv.accidente_id = ip.accidente_id AND iv.vehiculo_id = ip.vehiculo_id
  LEFT JOIN vehiculos v ON v.id = ip.vehiculo_id
  LEFT JOIN categoria_vehiculos cv ON cv.id = v.categoria_id
  LEFT JOIN tipos_vehiculo tv ON tv.id = v.tipo_id
  LEFT JOIN carroceria_vehiculo car ON car.id = v.carroceria_id
  LEFT JOIN marcas_vehiculo mar ON mar.id = v.marca_id
  LEFT JOIN modelos_vehiculo modv ON modv.id = v.modelo_id
      WHERE ip.accidente_id = ?
   ORDER BY
            CASE COALESCE(iv.orden_participacion, '')
                WHEN 'UT-1' THEN 1
                WHEN 'UT-2' THEN 2
                WHEN 'UT-3' THEN 3
                WHEN 'UT-4' THEN 4
                WHEN 'UT-5' THEN 5
                WHEN 'UT-6' THEN 6
                WHEN 'UT-7' THEN 7
                ELSE 99
            END,
            CASE WHEN COALESCE(ip.vehiculo_id, 0) > 0 THEN 0 ELSE 1 END,
            COALESCE(pp.Orden, 999),
            COALESCE(ip.orden_persona, 'Z'),
            p.apellido_paterno,
            p.apellido_materno,
            p.nombres",
    [$accidente_id]
);

$participantVehicleRows = safe_query_all(
    $pdo,
    "SELECT
            iv.id AS inv_vehiculo_id,
            iv.accidente_id,
            iv.orden_participacion,
            iv.tipo AS veh_participacion,
            v.id AS veh_id,
            v.categoria_id AS veh_categoria_id,
            v.tipo_id AS veh_tipo_id,
            v.carroceria_id AS veh_carroceria_id,
            v.marca_id AS veh_marca_id,
            v.modelo_id AS veh_modelo_id,
            v.placa AS veh_placa,
            v.serie_vin AS veh_serie_vin,
            v.nro_motor AS veh_nro_motor,
            TRIM(CONCAT_WS(' - ', cv.codigo, cv.descripcion)) AS veh_categoria,
            TRIM(CONCAT_WS(' - ', tv.codigo, tv.nombre)) AS veh_tipo,
            COALESCE(car.nombre, '') AS veh_carroceria,
            COALESCE(mar.nombre, '') AS veh_marca,
            COALESCE(modv.nombre, '') AS veh_modelo,
            v.anio AS veh_anio,
            v.color AS veh_color,
            v.largo_mm AS veh_largo_mm,
            v.ancho_mm AS veh_ancho_mm,
            v.alto_mm AS veh_alto_mm,
            v.notas AS veh_notas,
            v.creado_en AS veh_creado_en,
            v.actualizado_en AS veh_actualizado_en
       FROM involucrados_vehiculos_activos iv
       JOIN vehiculos v ON v.id = iv.vehiculo_id
  LEFT JOIN categoria_vehiculos cv ON cv.id = v.categoria_id
  LEFT JOIN tipos_vehiculo tv ON tv.id = v.tipo_id
  LEFT JOIN carroceria_vehiculo car ON car.id = v.carroceria_id
  LEFT JOIN marcas_vehiculo mar ON mar.id = v.marca_id
  LEFT JOIN modelos_vehiculo modv ON modv.id = v.modelo_id
      WHERE iv.accidente_id = ?
   ORDER BY
            CASE COALESCE(iv.orden_participacion, '')
                WHEN 'UT-1' THEN 1
                WHEN 'UT-2' THEN 2
                WHEN 'UT-3' THEN 3
                WHEN 'UT-4' THEN 4
                WHEN 'UT-5' THEN 5
                WHEN 'UT-6' THEN 6
                WHEN 'UT-7' THEN 7
                ELSE 99
            END,
            FIELD(iv.tipo, 'Combinado vehicular 1', 'Combinado vehicular 2'),
            v.placa",
    [$accidente_id]
);

$comboVehiculosRows = array_values(array_filter($participantVehicleRows, static fn(array $vehicle): bool => in_array((string) ($vehicle['veh_participacion'] ?? ''), ['Combinado vehicular 1', 'Combinado vehicular 2'], true)));
$comboVehiculosPorUnidad = [];
foreach ($comboVehiculosRows as $comboVehiculo) {
    $ut = trim((string) ($comboVehiculo['orden_participacion'] ?? ''));
    if ($ut === '') {
        continue;
    }

    $comboVehiculo['veh_numero'] = (string) ($comboVehiculo['veh_participacion'] ?? '') === 'Combinado vehicular 2' ? '2' : '1';
    $comboVehiculo['veh_placa'] = vehiculo_placa_visible((string) ($comboVehiculo['veh_placa'] ?? ''));
    $comboVehiculosPorUnidad[$ut][] = $comboVehiculo;
}

$vehiculoInvIds = [];
foreach ($personas as $persona) {
    if (!empty($persona['inv_vehiculo_id'])) {
        $vehiculoInvIds[] = (int) $persona['inv_vehiculo_id'];
    }
}
foreach ($comboVehiculosRows as $comboVehiculo) {
    if (!empty($comboVehiculo['inv_vehiculo_id'])) {
        $vehiculoInvIds[] = (int) $comboVehiculo['inv_vehiculo_id'];
    }
}
$vehiculoInvIds = array_values(array_unique(array_filter($vehiculoInvIds)));

$docVehiculoPorInvolucrado = [];
$docVehiculoCantidadPorInvolucrado = [];
$docVehiculoTodosPorInvolucrado = [];
if ($vehiculoInvIds !== []) {
    $placeholders = implode(',', array_fill(0, count($vehiculoInvIds), '?'));
    $docVehiculoRows = safe_query_all(
        $pdo,
        "SELECT *
           FROM documento_vehiculo_activos
          WHERE involucrado_vehiculo_id IN ($placeholders)
       ORDER BY involucrado_vehiculo_id, id DESC",
        $vehiculoInvIds
    );

    foreach ($docVehiculoRows as $docVehiculo) {
        $involucradoVehiculoId = (int) ($docVehiculo['involucrado_vehiculo_id'] ?? 0);
        if ($involucradoVehiculoId <= 0) {
            continue;
        }

        $docVehiculoCantidadPorInvolucrado[$involucradoVehiculoId] = ($docVehiculoCantidadPorInvolucrado[$involucradoVehiculoId] ?? 0) + 1;
        $docVehiculoTodosPorInvolucrado[$involucradoVehiculoId][] = $docVehiculo;
        if (!isset($docVehiculoPorInvolucrado[$involucradoVehiculoId])) {
            $docVehiculoPorInvolucrado[$involucradoVehiculoId] = $docVehiculo;
        }
    }
}

foreach ($personas as &$persona) {
    $persona['veh_chip_text'] = '';
    if (!empty($persona['veh_placa'])) {
        $persona['veh_chip_text'] = vehiculo_placa_visible((string) $persona['veh_placa']);
    }

    if (!es_participacion_combinada($persona['veh_participacion'] ?? null)) {
        continue;
    }

    $ut = trim((string) ($persona['orden_participacion'] ?? ''));
    if ($ut === '' || empty($comboVehiculosPorUnidad[$ut])) {
        continue;
    }

    $placas = [];
    foreach ($comboVehiculosPorUnidad[$ut] as $comboVehiculo) {
        $placa = trim((string) ($comboVehiculo['veh_placa'] ?? ''));
        if ($placa !== '') {
            $placas[] = $placa;
        }
    }

    if ($placas) {
        $persona['veh_combo_placas'] = implode(' + ', $placas);
        $persona['veh_chip_text'] = $ut . ' - ' . $persona['veh_combo_placas'];
    }
}
unset($persona);

$participacionRolOptions = ['' => 'Selecciona'];
$participacionRoles = safe_query_all(
    $pdo,
    "SELECT Id AS id, Nombre AS nombre
       FROM participacion_persona
      WHERE Activo = 1
   ORDER BY Orden, Nombre"
);
foreach ($participacionRoles as $rolOption) {
    $rolId = (string) ($rolOption['id'] ?? '');
    if ($rolId !== '') {
        $participacionRolOptions[$rolId] = (string) ($rolOption['nombre'] ?? '');
    }
}

$participacionVehiculoOptions = ['' => 'Sin vehículo'];
$participacionVehiculos = safe_query_all(
    $pdo,
    "SELECT iv.orden_participacion, iv.tipo, v.id, v.placa, v.color, v.anio
       FROM involucrados_vehiculos_activos iv
       JOIN vehiculos v ON v.id = iv.vehiculo_id
      WHERE iv.accidente_id = ?
   ORDER BY
            CASE COALESCE(iv.orden_participacion, '')
                WHEN 'UT-1' THEN 1
                WHEN 'UT-2' THEN 2
                WHEN 'UT-3' THEN 3
                WHEN 'UT-4' THEN 4
                WHEN 'UT-5' THEN 5
                WHEN 'UT-6' THEN 6
                WHEN 'UT-7' THEN 7
                ELSE 99
            END,
            FIELD(iv.tipo, 'Combinado vehicular 1', 'Combinado vehicular 2', 'Unidad', 'Fugado'),
            v.placa",
    [$accidente_id]
);
foreach ($participacionVehiculos as $vehiculoOption) {
    $vehiculoId = (string) ($vehiculoOption['id'] ?? '');
    if ($vehiculoId === '') {
        continue;
    }

    $vehiculoPlaca = vehiculo_placa_visible((string) ($vehiculoOption['placa'] ?? ''));
    if ($vehiculoPlaca === '') {
        $vehiculoPlaca = 'SIN PLACA';
    }
    $participacionVehiculoOptions[$vehiculoId] = trim((string) (($vehiculoOption['orden_participacion'] ?? '') !== '' ? $vehiculoOption['orden_participacion'] . ' - ' : '') . $vehiculoPlaca . (!empty($vehiculoOption['color']) ? ' - ' . $vehiculoOption['color'] : '') . (!empty($vehiculoOption['anio']) ? ' (' . $vehiculoOption['anio'] . ')' : ''));
}

$policias = safe_query_all(
    $pdo,
    "SELECT pi.*,
            p.tipo_doc,
            p.num_doc,
            p.apellido_paterno,
            p.apellido_materno,
            p.nombres,
            p.sexo,
            p.fecha_nacimiento,
            p.edad,
            p.estado_civil,
            p.nacionalidad,
            p.departamento_nac,
            p.provincia_nac,
            p.distrito_nac,
            IF(pi.snapshot_guardado=1,pi.domicilio_snapshot,p.domicilio) AS domicilio,
            p.domicilio_departamento,
            p.domicilio_provincia,
            p.domicilio_distrito,
            p.ocupacion,
            p.grado_instruccion,
            p.nombre_padre,
            p.nombre_madre,
            IF(pi.snapshot_guardado=1,pi.celular_snapshot,p.celular) AS celular,
            IF(pi.snapshot_guardado=1,pi.email_snapshot,p.email) AS email,
            p.notas,
            p.foto_path,
            p.api_fuente,
            p.api_ref,
            p.creado_en AS persona_creado_en
       FROM policial_interviniente_activos pi
       JOIN personas p ON p.id = pi.persona_id
      WHERE pi.accidente_id = ?
   ORDER BY pi.id ASC",
    [$accidente_id]
);

$propietarios = safe_query_all(
    $pdo,
    "SELECT pv.*,
            iv.orden_participacion,
            v.placa,
            pn.tipo_doc AS owner_tipo_doc,
            pn.num_doc AS owner_num_doc,
            pn.apellido_paterno AS owner_apellido_paterno,
            pn.apellido_materno AS owner_apellido_materno,
            pn.nombres AS owner_nombres,
            pn.sexo AS owner_sexo,
            pn.fecha_nacimiento AS owner_fecha_nacimiento,
            pn.edad AS owner_edad,
            pn.estado_civil AS owner_estado_civil,
            pn.nacionalidad AS owner_nacionalidad,
            pn.departamento_nac AS owner_departamento_nac,
            pn.provincia_nac AS owner_provincia_nac,
            pn.distrito_nac AS owner_distrito_nac,
            IF(pv.snapshot_guardado=1,pv.domicilio_nat_snapshot,pn.domicilio) AS owner_domicilio,
            pn.domicilio_departamento AS owner_domicilio_departamento,
            pn.domicilio_provincia AS owner_domicilio_provincia,
            pn.domicilio_distrito AS owner_domicilio_distrito,
            pn.ocupacion AS owner_ocupacion,
            pn.grado_instruccion AS owner_grado_instruccion,
            pn.nombre_padre AS owner_nombre_padre,
            pn.nombre_madre AS owner_nombre_madre,
            IF(pv.snapshot_guardado=1,pv.celular_nat_snapshot,pn.celular) AS owner_celular,
            IF(pv.snapshot_guardado=1,pv.email_nat_snapshot,pn.email) AS owner_email,
            pn.notas AS owner_notas,
            pn.foto_path AS owner_foto_path,
            pn.api_fuente AS owner_api_fuente,
            pn.api_ref AS owner_api_ref,
            pn.creado_en AS owner_persona_creado_en,
            pr.tipo_doc AS rep_tipo_doc,
            pr.num_doc AS rep_num_doc,
            pr.apellido_paterno AS rep_apellido_paterno,
            pr.apellido_materno AS rep_apellido_materno,
            pr.nombres AS rep_nombres,
            pr.sexo AS rep_sexo,
            pr.fecha_nacimiento AS rep_fecha_nacimiento,
            pr.edad AS rep_edad,
            pr.estado_civil AS rep_estado_civil,
            pr.nacionalidad AS rep_nacionalidad,
            pr.departamento_nac AS rep_departamento_nac,
            pr.provincia_nac AS rep_provincia_nac,
            pr.distrito_nac AS rep_distrito_nac,
            IF(pv.snapshot_guardado=1,pv.domicilio_rep_snapshot,pr.domicilio) AS rep_domicilio,
            pr.domicilio_departamento AS rep_domicilio_departamento,
            pr.domicilio_provincia AS rep_domicilio_provincia,
            pr.domicilio_distrito AS rep_domicilio_distrito,
            pr.ocupacion AS rep_ocupacion,
            pr.grado_instruccion AS rep_grado_instruccion,
            pr.nombre_padre AS rep_nombre_padre,
            pr.nombre_madre AS rep_nombre_madre,
            IF(pv.snapshot_guardado=1,pv.celular_rep_snapshot,pr.celular) AS rep_celular,
            IF(pv.snapshot_guardado=1,pv.email_rep_snapshot,pr.email) AS rep_email,
            pr.notas AS rep_notas,
            pr.foto_path AS rep_foto_path,
            pr.api_fuente AS rep_api_fuente,
            pr.api_ref AS rep_api_ref,
            pr.creado_en AS rep_persona_creado_en
       FROM propietario_vehiculo_activos pv
       JOIN involucrados_vehiculos_activos iv ON iv.id = pv.vehiculo_inv_id
       JOIN vehiculos v ON v.id = iv.vehiculo_id
  LEFT JOIN personas pn ON pn.id = pv.propietario_persona_id
  LEFT JOIN personas pr ON pr.id = pv.representante_persona_id
      WHERE pv.accidente_id = ?
   ORDER BY
            CASE COALESCE(iv.orden_participacion, '')
                WHEN 'UT-1' THEN 1
                WHEN 'UT-2' THEN 2
                WHEN 'UT-3' THEN 3
                WHEN 'UT-4' THEN 4
                WHEN 'UT-5' THEN 5
                WHEN 'UT-6' THEN 6
                WHEN 'UT-7' THEN 7
                ELSE 99
            END,
            pv.id ASC",
    [$accidente_id]
);

$propietarioVehiculoInlineOptions = safe_query_all(
    $pdo,
    "SELECT iv.id AS inv_id, iv.orden_participacion, v.placa
       FROM involucrados_vehiculos_activos iv
       JOIN vehiculos v ON v.id = iv.vehiculo_id
      WHERE iv.accidente_id = ?
   ORDER BY
            CASE COALESCE(iv.orden_participacion, '')
                WHEN 'UT-1' THEN 1
                WHEN 'UT-2' THEN 2
                WHEN 'UT-3' THEN 3
                WHEN 'UT-4' THEN 4
                WHEN 'UT-5' THEN 5
                WHEN 'UT-6' THEN 6
                WHEN 'UT-7' THEN 7
                ELSE 99
            END,
            v.placa",
    [$accidente_id]
);

$familiares = safe_query_all(
    $pdo,
    "SELECT ff.*,
            ip.persona_id AS fallecido_persona_id,
            pf.tipo_doc AS fall_tipo_doc,
            pf.num_doc AS fall_num_doc,
            pf.apellido_paterno AS fall_apellido_paterno,
            pf.apellido_materno AS fall_apellido_materno,
            pf.nombres AS fall_nombres,
            pf.sexo AS fall_sexo,
            pf.fecha_nacimiento AS fall_fecha_nacimiento,
            pf.edad AS fall_edad,
            pf.estado_civil AS fall_estado_civil,
            pf.nacionalidad AS fall_nacionalidad,
            pf.departamento_nac AS fall_departamento_nac,
            pf.provincia_nac AS fall_provincia_nac,
            pf.distrito_nac AS fall_distrito_nac,
            pf.domicilio AS fall_domicilio,
            pf.domicilio_departamento AS fall_domicilio_departamento,
            pf.domicilio_provincia AS fall_domicilio_provincia,
            pf.domicilio_distrito AS fall_domicilio_distrito,
            pf.ocupacion AS fall_ocupacion,
            pf.grado_instruccion AS fall_grado_instruccion,
            pf.nombre_padre AS fall_nombre_padre,
            pf.nombre_madre AS fall_nombre_madre,
            pf.celular AS fall_celular,
            pf.email AS fall_email,
            pf.notas AS fall_notas,
            pf.foto_path AS fall_foto_path,
            pf.api_fuente AS fall_api_fuente,
            pf.api_ref AS fall_api_ref,
            pf.creado_en AS fall_persona_creado_en,
            pr.tipo_doc AS fam_tipo_doc,
            pr.num_doc AS fam_num_doc,
            pr.apellido_paterno AS fam_apellido_paterno,
            pr.apellido_materno AS fam_apellido_materno,
            pr.nombres AS fam_nombres,
            pr.sexo AS fam_sexo,
            pr.fecha_nacimiento AS fam_fecha_nacimiento,
            pr.edad AS fam_edad,
            pr.estado_civil AS fam_estado_civil,
            pr.nacionalidad AS fam_nacionalidad,
            pr.departamento_nac AS fam_departamento_nac,
            pr.provincia_nac AS fam_provincia_nac,
            pr.distrito_nac AS fam_distrito_nac,
            IF(ff.snapshot_guardado=1,ff.domicilio_snapshot,pr.domicilio) AS fam_domicilio,
            pr.domicilio_departamento AS fam_domicilio_departamento,
            pr.domicilio_provincia AS fam_domicilio_provincia,
            pr.domicilio_distrito AS fam_domicilio_distrito,
            pr.ocupacion AS fam_ocupacion,
            pr.grado_instruccion AS fam_grado_instruccion,
            pr.nombre_padre AS fam_nombre_padre,
            pr.nombre_madre AS fam_nombre_madre,
            IF(ff.snapshot_guardado=1,ff.celular_snapshot,pr.celular) AS fam_celular,
            IF(ff.snapshot_guardado=1,ff.email_snapshot,pr.email) AS fam_email,
            pr.notas AS fam_notas,
            pr.foto_path AS fam_foto_path,
            pr.api_fuente AS fam_api_fuente,
            pr.api_ref AS fam_api_ref,
            pr.creado_en AS fam_persona_creado_en
       FROM familiar_fallecido_activos ff
       JOIN involucrados_personas_activos ip ON ip.id = ff.fallecido_inv_id
       JOIN personas pf ON pf.id = ip.persona_id
       JOIN personas pr ON pr.id = ff.familiar_persona_id
      WHERE ff.accidente_id = ?
   ORDER BY ff.id ASC",
    [$accidente_id]
);

$abogados = safe_query_all(
    $pdo,
    "SELECT a.*,
            (a.id = (SELECT MAX(actual.id) FROM abogados_activos actual
                       WHERE actual.accidente_id = a.accidente_id AND actual.persona_id = a.persona_id)) AS es_actual,
            TRIM(CONCAT(COALESCE(pr.apellido_paterno,''), ' ', COALESCE(pr.apellido_materno,''), ', ', COALESCE(pr.nombres,''))) AS persona_rep_nom,
            COALESCE(prr.roles, '') AS condicion_representado
       FROM abogados_activos a
  LEFT JOIN personas pr ON pr.id = a.persona_id
  LEFT JOIN (
        SELECT accidente_id, persona_id, GROUP_CONCAT(DISTINCT rol ORDER BY rol SEPARATOR ', ') AS roles
          FROM (
                SELECT ip.accidente_id, ip.persona_id, COALESCE(pp.Nombre, 'Involucrado') AS rol
                  FROM involucrados_personas_activos ip
             LEFT JOIN participacion_persona pp ON pp.Id = ip.rol_id

                UNION ALL

                SELECT pv.accidente_id, pv.propietario_persona_id AS persona_id, 'Propietario vehiculo' AS rol
                  FROM propietario_vehiculo_activos pv

                UNION ALL

                SELECT pv.accidente_id, pv.representante_persona_id AS persona_id,
                       CONCAT('Representante legal de ', COALESCE(NULLIF(TRIM(pv.razon_social), ''), 'persona jurídica')) AS rol
                  FROM propietario_vehiculo_activos pv
                 WHERE pv.tipo_propietario = 'JURIDICA' AND pv.representante_persona_id IS NOT NULL

                UNION ALL

                SELECT ff.accidente_id, ff.familiar_persona_id AS persona_id, 'Familiar fallecido' AS rol
                  FROM familiar_fallecido_activos ff
          ) roles_base
      GROUP BY accidente_id, persona_id
   ) prr ON prr.accidente_id = a.accidente_id AND prr.persona_id = a.persona_id
      WHERE a.accidente_id = ?
   ORDER BY a.apellido_paterno, a.apellido_materno, a.nombres, a.id",
    [$accidente_id]
);

$abogadosPorPersona = [];
foreach ($abogados as $abogado) {
    $personaRepresentadaId = (int) ($abogado['persona_id'] ?? 0);
    if ($personaRepresentadaId <= 0) {
        continue;
    }
    $abogadosPorPersona[$personaRepresentadaId][] = $abogado;
}

$manifestacionesPorPersona = [];
$manifestacionesAccidente = safe_query_all(
    $pdo,
    "SELECT id, persona_id, fecha, horario_inicio, hora_termino, modalidad, '' AS observaciones
       FROM Manifestacion_activos
      WHERE accidente_id = ?
   ORDER BY COALESCE(fecha, '9999-12-31') DESC, id DESC",
    [$accidente_id]
);
foreach ($manifestacionesAccidente as $manifestacionAccidente) {
    $manifestacionPersonaId = (int) ($manifestacionAccidente['persona_id'] ?? 0);
    if ($manifestacionPersonaId <= 0) {
        continue;
    }
    $manifestacionesPorPersona[$manifestacionPersonaId][] = $manifestacionAccidente;
}

function manifestacion_persona_icono(?string $condicion): string
{
    $normalizada = mb_strtolower(trim((string) $condicion), 'UTF-8');
    $normalizada = strtr($normalizada, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
    if (str_contains($normalizada, 'efectivo') || str_contains($normalizada, 'policial')) return '👮';
    if (str_contains($normalizada, 'propietario')) return '🔑';
    if (str_contains($normalizada, 'familiar')) return '👥';
    if (str_contains($normalizada, 'peaton')) return '🚶';
    if (str_contains($normalizada, 'conductor')) return '🚘';
    if (str_contains($normalizada, 'ciclista')) return '🚲';
    if (str_contains($normalizada, 'ocupante') || str_contains($normalizada, 'pasajero') || str_contains($normalizada, 'copiloto') || str_contains($normalizada, 'acompanante')) return '🧍';
    if (str_contains($normalizada, 'testigo')) return '👁️';
    return '👤';
}

$manifestacionPersonaOptions = [];
$addManifestacionPersonaOption = static function (int $personaId, string $nombre, string $condicion, int $rolId = 0) use (&$manifestacionPersonaOptions): void {
    if ($personaId <= 0 || isset($manifestacionPersonaOptions[$personaId])) {
        return;
    }
    $nombre = compact_text($nombre);
    if ($nombre === '') {
        return;
    }
    $manifestacionPersonaOptions[$personaId] = [
        'persona_id' => $personaId,
        'rol_id' => $rolId,
        'nombre' => $nombre,
        'condicion' => compact_text($condicion),
    ];
};
foreach ($personas as $persona) {
    $addManifestacionPersonaOption(
        (int) ($persona['persona_id'] ?? 0),
        person_label($persona),
        (string) ($persona['rol_nombre'] ?? 'Persona involucrada'),
        (int) ($persona['rol_id'] ?? 0)
    );
}
foreach ($policias as $policia) {
    $addManifestacionPersonaOption((int) ($policia['persona_id'] ?? 0), person_label($policia), 'Efectivo policial');
}
foreach ($propietarios as $propietario) {
    $addManifestacionPersonaOption(
        (int) ($propietario['propietario_persona_id'] ?? 0),
        trim((string) (($propietario['owner_nombres'] ?? '') . ' ' . ($propietario['owner_apellido_paterno'] ?? '') . ' ' . ($propietario['owner_apellido_materno'] ?? ''))),
        'Propietario de vehículo'
    );
}
foreach ($familiares as $familiar) {
    $addManifestacionPersonaOption(
        (int) ($familiar['familiar_persona_id'] ?? 0),
        trim((string) (($familiar['fam_nombres'] ?? '') . ' ' . ($familiar['fam_apellido_paterno'] ?? '') . ' ' . ($familiar['fam_apellido_materno'] ?? ''))),
        'Familiar de fallecido'
    );
}
uasort($manifestacionPersonaOptions, static fn(array $a, array $b): int => strcasecmp($a['nombre'], $b['nombre']));

$oficios = safe_query_all(
    $pdo,
    "SELECT o.id,
            o.numero,
            o.anio,
            o.fecha_emision,
            o.estado,
            COALESCE(o.categoria, '') AS categoria,
            o.referencia_texto,
            o.motivo,
            COALESCE(o.persona_destino_manual, '') AS persona_destino_manual,
            COALESCE(NULLIF(e.siglas, ''), e.nombre) AS entidad,
            COALESCE(a2.nombre, '') AS asunto_nombre,
            COALESCE(a2.detalle, '') AS asunto_detalle,
            COALESCE(a2.tipo, '') AS asunto_tipo,
            COALESCE(iv.orden_participacion, '') AS veh_ut,
            COALESCE(v.placa, '') AS veh_placa,
            o.involucrado_persona_id AS inv_per_id,
            EXISTS (
                SELECT 1
                  FROM documentos_recibidos_activos dr
                 WHERE dr.referencia_oficio_id = o.id
            ) AS tiene_documento_recibido,
            TRIM(CONCAT(COALESCE(p.apellido_paterno, ''), ' ', COALESCE(p.apellido_materno, ''), ' ', COALESCE(p.nombres, ''))) AS persona_nombre
       FROM oficios_activos o
  LEFT JOIN oficio_entidad e ON e.id = o.entidad_id_destino
  LEFT JOIN oficio_asunto a2 ON a2.id = o.asunto_id
  LEFT JOIN involucrados_vehiculos_activos iv ON iv.id = o.involucrado_vehiculo_id
  LEFT JOIN vehiculos v ON v.id = iv.vehiculo_id
  LEFT JOIN involucrados_personas_activos ip ON ip.id = o.involucrado_persona_id
  LEFT JOIN personas p ON p.id = ip.persona_id
      WHERE o.accidente_id = ?
   ORDER BY o.fecha_emision DESC, o.id DESC",
            [$accidente_id]
);

$documentoFechaRecepcionExpr = safe_column_exists($pdo, 'documentos_recibidos', 'fecha_recepcion')
    ? 'dr.fecha_recepcion'
    : 'dr.fecha';
$documentoFechaDocumentoExpr = safe_column_exists($pdo, 'documentos_recibidos', 'fecha_documento')
    ? 'dr.fecha_documento'
    : 'dr.fecha';

$documentosRecibidos = safe_query_all(
    $pdo,
    "SELECT dr.*,
            {$documentoFechaRecepcionExpr} AS fecha_recepcion_resuelta,
            {$documentoFechaDocumentoExpr} AS fecha_documento_resuelta,
            COALESCE(o.numero, '') AS oficio_numero,
            COALESCE(o.anio, '') AS oficio_anio
       FROM documentos_recibidos_activos dr
  LEFT JOIN oficios_activos o ON o.id = dr.referencia_oficio_id
      WHERE dr.accidente_id = ?
   ORDER BY COALESCE({$documentoFechaRecepcionExpr}, '9999-12-31') DESC, dr.id DESC",
    [$accidente_id]
);

$receivedAnnexes = [];
if (safe_table_exists($pdo, 'documentos_recibidos_anexos')) {
    foreach (safe_query_all($pdo, 'SELECT an.documento_recibido_id, an.descripcion FROM documentos_recibidos_anexos an JOIN documentos_recibidos_activos dr ON dr.id=an.documento_recibido_id WHERE dr.accidente_id=? ORDER BY an.orden,an.id', [$accidente_id]) as $annex) {
        $receivedAnnexes[(int)$annex['documento_recibido_id']][] = (string)$annex['descripcion'];
    }
}

$actas = safe_table_exists($pdo, 'actas')
    ? (new \App\Repositories\ActaRepository($pdo))->listByAccidente((int) $accidente_id)
    : [];
$actasVisualizacion = safe_table_exists($pdo, 'actas_visualizacion')
    ? (new \App\Repositories\ActaVisualizacionRepository($pdo))->listByAccidente((int) $accidente_id)
    : [];
$actasRecepcionVideo = safe_table_exists($pdo, 'actas_recepcion_video')
    ? (new \App\Repositories\ActaRecepcionVideoRepository($pdo))->listByAccidente((int) $accidente_id)
    : [];
$actaEntregaTemplateAvailable = is_file(__DIR__ . '/plantillas/acta_entrega_vehiculo.docx') || is_file(__DIR__ . '/acta_entrega_vehiculo.docx');
$actaVisualizacionTemplateAvailable = is_file(__DIR__ . '/plantillas/acta_visualizacion_video.docx') || is_file(__DIR__ . '/acta_visualizacion_video.docx');

$itps = safe_query_all(
    $pdo,
    "SELECT i.*,
            i.`señalizacion_via1` AS senializacion_via1,
            i.`señalizacion_via2` AS senializacion_via2,
            a.registro_sidpol,
            a.fecha_accidente,
            a.lugar
       FROM itp_activos i
  LEFT JOIN accidentes_activos a ON a.id = i.accidente_id
      WHERE i.accidente_id = ?
   ORDER BY COALESCE(i.fecha_itp, '9999-12-31') DESC,
            COALESCE(i.hora_itp, '23:59:59') DESC,
            i.id DESC",
    [$accidente_id]
);

$caseSceneSnapshot = (new \App\Services\CaseSceneService($pdo))->get((int)$accidente_id);
$itps = array_map(static fn(array $row): array => \App\Services\CaseSceneService::overlayItp($row, $caseSceneSnapshot), $itps);

$mapPoint = null;
$mapPointLabel = '';
$accidentLat = is_numeric((string) ($A['latitud'] ?? null)) ? (float) $A['latitud'] : null;
$accidentLng = is_numeric((string) ($A['longitud'] ?? null)) ? (float) $A['longitud'] : null;

if ($accidentLat !== null && $accidentLng !== null && $accidentLat >= -90 && $accidentLat <= 90 && $accidentLng >= -180 && $accidentLng <= 180) {
    $mapPoint = ['lat' => $accidentLat, 'lng' => $accidentLng];
    $mapPointLabel = 'GPS del accidente';
} else {
    foreach ($itps as $itpRow) {
        $parsedGps = parse_gps_string((string) ($itpRow['ubicacion_gps'] ?? ''));
        if ($parsedGps !== null) {
            $mapPoint = $parsedGps;
            $mapPointLabel = 'GPS del ITP #' . (int) ($itpRow['id'] ?? 0);
            break;
        }
    }
}

$googleMapsUrl = $mapPoint !== null ? build_google_maps_url($mapPoint['lat'], $mapPoint['lng']) : '';
$googleMapsCoords = $mapPoint !== null
    ? number_format((float) $mapPoint['lat'], 6, '.', '') . ', ' . number_format((float) $mapPoint['lng'], 6, '.', '')
    : '';

$diligenciaEstadoSql = (new \App\Support\DiligenciaEstado($pdo))->expression();
$diligencias = safe_query_all(
    $pdo,
    "SELECT dp.*, {$diligenciaEstadoSql} AS estado,
            td.nombre AS tipo_nombre
       FROM diligencias_pendientes_activos dp
  LEFT JOIN tipo_diligencia td ON td.id = dp.tipo_diligencia_id
      WHERE dp.accidente_id = ?
   ORDER BY dp.creado_en DESC, dp.id DESC",
    [$accidente_id]
);

$diligenciasPendientesSolo = array_values(array_filter(
    $diligencias,
    static fn(array $row): bool => trim((string) ($row['estado'] ?? 'Pendiente')) !== 'Realizado'
));
$diligenciasRealizadas = array_values(array_filter(
    $diligencias,
    static fn(array $row): bool => trim((string) ($row['estado'] ?? 'Pendiente')) === 'Realizado'
));

$renderDiligenciaCards = static function (array $items): string {
    ob_start();
    if (!$items): ?>
      <div class="empty-state">No hay diligencias en esta pestaña.</div>
    <?php else: ?>
      <div class="received-table-scroll diligencia-table-scroll" role="region" aria-label="Diligencias por columnas" tabindex="0">
        <table class="received-table diligencia-table">
          <thead><tr><th scope="col">Realizada</th><th scope="col">Estado</th><th scope="col">Fecha de creación</th><th scope="col">Acción</th><th scope="col">Tipo de diligencia</th><th scope="col">Contenido</th><th scope="col">Opciones</th></tr></thead>
          <tbody>
        <?php foreach ($items as $row): ?>
          <?php
            $estadoDiligenciaRaw = trim((string) ($row['estado'] ?? 'Pendiente'));
            $estadoDiligenciaUi = $estadoDiligenciaRaw === 'Realizado' ? 'Resuelto' : 'Pendiente';
            $tipoDiligencia = trim((string) (($row['tipo_nombre'] ?? '') !== '' ? $row['tipo_nombre'] : (($row['tipo_diligencia'] ?? '') !== '' ? $row['tipo_diligencia'] : 'Sin tipo')));
            $contenidoLista = trim((string) preg_replace('/\s+/u', ' ', (string) ($row['contenido'] ?? '')));
            $contenidoLista = $contenidoLista !== '' ? $contenidoLista : 'Sin contenido registrado.';
          ?>
          <tr class="diligencia-list-row<?= $estadoDiligenciaRaw === 'Realizado' ? ' is-completed' : '' ?>" data-documento-realizado="<?= h((string) ($row['documento_realizado'] ?? '')) ?>">
            <td class="diligencia-check-cell"><label class="diligencia-completed">
              <input type="checkbox" class="js-quick-diligencia-status" aria-label="Marcar diligencia como realizada" data-diligencia-id="<?= (int) $row['id'] ?>" <?= $estadoDiligenciaRaw === 'Realizado' ? 'checked' : '' ?>>
            </label></td>
            <td><select class="diligencia-table-status js-diligencia-state-select <?= $estadoDiligenciaRaw === 'Realizado' ? 'is-done' : ($estadoDiligenciaRaw === 'En proceso' ? 'is-progress' : 'is-pending') ?>" aria-label="Estado de diligencia #<?= (int) $row['id'] ?>" data-diligencia-id="<?= (int) $row['id'] ?>" data-prev="<?= h($estadoDiligenciaRaw) ?>">
              <?php foreach (['Pendiente', 'En proceso', 'Realizado'] as $estadoOpcion): ?><option value="<?= h($estadoOpcion) ?>" <?= $estadoDiligenciaRaw === $estadoOpcion ? 'selected' : '' ?>><?= h($estadoOpcion) ?></option><?php endforeach; ?>
            </select></td>
            <td class="diligencia-created"><?= !empty($row['creado_en']) ? h(fecha_hora_simple($row['creado_en'])) : '—' ?></td>
            <td class="diligencia-list-title"><?= h(trim((string) ($row['accion'] ?? '')) ?: 'Sin acción registrada') ?></td>
            <td><?= h($tipoDiligencia) ?></td>
            <td class="diligencia-list-summary"><?= h($contenidoLista) ?></td>
            <td><div class="diligencia-list-actions">
              <a class="btn-shell js-inline-open" href="diligenciapendiente_realizar.php?id=<?= (int) $row['id'] ?>" data-workbench="diligencia-modal" data-frame="diligencia-modal-frame" data-presentation="modal" data-title="Realizar acción de la diligencia #<?= (int) $row['id'] ?>">Realizar acción</a>
              <?php foreach (\App\Support\DiligenciaDocumentLink::optionsForAction((string) ($row['accion'] ?? '')) as $documentMode => $documentLabel): ?>
                <a class="btn-shell js-inline-open" href="<?= $documentMode === 'actas' ? 'diligenciapendiente_actas.php' : 'diligenciapendiente_ver.php' ?>?id=<?= (int) $row['id'] ?>&amp;embed=1&amp;mode=<?= h($documentMode) ?>" data-workbench="diligencia-modal" data-frame="diligencia-modal-frame" data-presentation="modal" data-title="<?= h($documentLabel) ?> de la diligencia #<?= (int) $row['id'] ?>"><?= h($documentLabel) ?></a>
              <?php endforeach; ?>
              <a class="btn-shell js-inline-open" href="diligenciapendiente_ver.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . ((int) ($row['accidente_id'] ?? 0)))) ?>" data-workbench="diligencia-modal" data-frame="diligencia-modal-frame" data-title="Ver diligencia #<?= (int) $row['id'] ?>">Ver</a>
              <a class="btn-shell danger js-inline-open" href="diligenciapendiente_eliminar.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . ((int) ($row['accidente_id'] ?? 0)))) ?>" data-workbench="diligencia-modal" data-frame="diligencia-modal-frame" data-title="Eliminar diligencia #<?= (int) $row['id'] ?>">Eliminar</a>
            </div></td>
          </tr>
        <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif;
    return (string) ob_get_clean();
};

$personaSections = [
    'Identidad' => [
        'tipo_doc', 'num_doc', 'apellido_paterno', 'apellido_materno', 'nombres',
        'sexo', 'fecha_nacimiento', 'edad', 'estado_civil', 'nacionalidad',
    ],
    'Nacimiento y Contacto' => [
        'departamento_nac', 'provincia_nac', 'distrito_nac',
        ['key' => 'domicilio', 'class' => 'span-2'],
        'domicilio_departamento', 'domicilio_provincia', 'domicilio_distrito',
        'celular', 'email',
    ],
    'Perfil Complementario' => [
        'ocupacion', 'grado_instruccion', 'numero_hijos',
        ['key' => 'nombre_padre', 'class' => 'span-2'],
        ['key' => 'nombre_madre', 'class' => 'span-2'],
        ['key' => 'notas', 'class' => 'span-2'],
        ['key' => 'foto_path', 'class' => 'span-2'],
        'api_fuente', 'api_ref', 'creado_en',
    ],
];

$involucradoFields = [
    'rol_nombre', 'orden_persona', 'lesion', 'orden_participacion', 'veh_participacion',
    ['key' => 'involucrado_observaciones', 'class' => 'span-2'],
    ['key' => 'inv_vehiculo_observaciones', 'class' => 'span-2'],
    'involucrado_creado_en', 'involucrado_actualizado_en',
];

$participacionEditFields = [
    ['name' => 'rol_id', 'label' => 'Rol', 'type' => 'select', 'required' => true, 'options' => $participacionRolOptions],
    ['name' => 'vehiculo_id', 'label' => 'Vehículo', 'type' => 'select', 'options' => $participacionVehiculoOptions],
    ['name' => 'lesion', 'label' => 'Lesión', 'type' => 'select', 'options' => ['Ileso' => 'Ileso', 'Herido' => 'Herido', 'Fallecido' => 'Fallecido']],
    ['name' => 'orden_persona', 'label' => 'Orden persona', 'type' => 'select', 'options' => array_merge(['' => '—'], array_combine(range('A', 'Z'), range('A', 'Z')))],
    ['name' => 'observaciones', 'value_key' => 'involucrado_observaciones', 'label' => 'Observaciones', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
];

$vehiculoFields = [
    'veh_placa', 'veh_marca', 'veh_modelo', 'veh_anio', 'veh_color',
    'veh_categoria', 'veh_tipo', 'veh_carroceria',
    ['key' => 'veh_serie_vin', 'class' => 'span-2'],
    ['key' => 'veh_nro_motor', 'class' => 'span-2'],
    'veh_largo_mm', 'veh_ancho_mm', 'veh_alto_mm',
    ['key' => 'veh_notas', 'class' => 'span-2'],
    'veh_creado_en', 'veh_actualizado_en',
];

$docVehiculoSections = [
    'propiedad' => [
        'label' => 'Tarjeta de propiedad',
        'fields' => ['numero_propiedad', 'titulo_propiedad', 'partida_propiedad', 'sede_propiedad'],
    ],
    'soat' => [
        'label' => 'SOAT',
        'fields' => ['numero_soat', 'aseguradora_soat', 'vigente_soat', 'vencimiento_soat'],
    ],
    'peritaje' => [
        'label' => 'Peritaje',
        'fields' => [
            'numero_peritaje', 'fecha_peritaje', 'perito_peritaje',
            'sistema_electrico_peritaje', 'sistema_frenos_peritaje', 'sistema_direccion_peritaje',
            'sistema_transmision_peritaje', 'sistema_suspension_peritaje', 'planta_motriz_peritaje',
            ['key' => 'otros_peritaje', 'class' => 'span-2'],
            ['key' => 'danos_peritaje', 'class' => 'span-2'],
            ['key' => 'imagen_peritaje_path', 'class' => 'span-2'],
        ],
    ],
    'revision' => [
        'label' => 'Revisión técnica',
        'fields' => ['numero_revision', 'certificadora_revision', 'vigente_revision', 'vencimiento_revision'],
    ],
];

$renderVehiculoSubtabs = static function (
    array $vehiculoRecord,
    ?array $documentoVehiculo,
    int $documentoVehiculoCount,
    string $tabPrefix,
    string $workbenchId,
    string $frameId,
    string $returnTo,
    array $vehiculoFields,
    array $docVehiculoSections,
    ?array $unidadRecord = null
): string {
    $documentoVehiculoId = (int) ($documentoVehiculo['id'] ?? 0);
    $involucradoVehiculoId = (int) ($vehiculoRecord['inv_vehiculo_id'] ?? 0);
    $vehiculoNumero = trim((string) ($vehiculoRecord['veh_numero'] ?? ''));
    $vehiculoTitulo = $vehiculoNumero !== '' ? 'Vehículo ' . $vehiculoNumero : 'Vehículo del expediente';
    $returnToEncoded = urlencode($returnTo);

    ob_start();
    ?>
    <div class="vehicle-detail-view">
    <div class="inner-tabs nav nav-tabs flex-nowrap" id="<?= h($tabPrefix) ?>-subtabs" role="tablist">
      <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#<?= h($tabPrefix) ?>-resumen" type="button" role="tab">
        Resumen
        <span class="tab-mini">Ficha del vehículo</span>
      </button>
      <?php foreach ($docVehiculoSections as $slug => $section): ?>
        <?php $sectionHasData = $documentoVehiculoId > 0 && record_has_any_content($documentoVehiculo ?? [], $section['fields']); ?>
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($tabPrefix) ?>-<?= h($slug) ?>" type="button" role="tab">
          <?= h((string) $section['label']) ?>
          <span class="tab-mini"><?= $sectionHasData ? '1 registro(s)' : '0 registro(s)' ?></span>
        </button>
      <?php endforeach; ?>
    </div>

    <div class="tab-content mt-2">
      <div class="tab-pane fade show active" id="<?= h($tabPrefix) ?>-resumen" role="tabpanel">
        <div class="inner-panel">
          <?php if ($unidadRecord !== null): ?>
            <article class="record-card dosage-record vehicle-summary-record vehicle-combined-record">
              <header class="dosage-record-head"><h5>Unidad combinada vinculada al conductor</h5></header>
              <dl class="dosage-detail-grid vehicle-combined-grid"><?= render_record_field_lines($unidadRecord, ['orden_participacion', 'veh_combo_placas']) ?></dl>
            </article>
          <?php endif; ?>
          <div class="vehicle-summary-title"><?= h($vehiculoTitulo) ?></div>
          <?php if(!empty($vehiculoRecord['veh_id'])): ?><a class="btn-shell" data-participant-document data-document-title="Editar vehículo" href="vehiculo_editar.php?id=<?= (int)$vehiculoRecord['veh_id'] ?>&amp;accidente_id=<?= (int)($vehiculoRecord['accidente_id']??0) ?>">Editar datos del vehículo</a><?php endif; ?>
          <div class="vehicle-summary-block-grid">
            <article class="record-card dosage-record vehicle-summary-record vehicle-description-record">
              <header class="dosage-record-head"><h5>Descripción</h5></header>
              <dl class="dosage-detail-grid vehicle-summary-grid"><?= render_record_field_lines($vehiculoRecord, ['veh_tipo', 'veh_placa', 'veh_categoria', 'veh_marca', 'veh_modelo', 'veh_carroceria', 'veh_color', 'veh_anio']) ?></dl>
            </article>
            <article class="record-card dosage-record vehicle-summary-record vehicle-measures-record">
              <header class="dosage-record-head"><h5>Medidas</h5></header>
              <dl class="dosage-detail-grid vehicle-summary-grid"><?= render_record_field_lines($vehiculoRecord, ['veh_largo_mm', 'veh_ancho_mm', 'veh_alto_mm']) ?></dl>
            </article>
            <article class="record-card dosage-record vehicle-summary-record vehicle-identification-record">
              <header class="dosage-record-head"><h5>Identificación y registro</h5></header>
              <dl class="dosage-detail-grid vehicle-summary-grid"><?= render_record_field_lines($vehiculoRecord, ['veh_nro_motor', 'veh_serie_vin', 'veh_notas', 'veh_creado_en', 'veh_actualizado_en']) ?></dl>
            </article>
          </div>
        </div>
      </div>

      <?php foreach ($docVehiculoSections as $slug => $section): ?>
        <?php $sectionHasData = $documentoVehiculoId > 0 && record_has_any_content($documentoVehiculo ?? [], $section['fields']); ?>
        <div class="tab-pane fade" id="<?= h($tabPrefix) ?>-<?= h($slug) ?>" role="tabpanel">
          <div class="inner-panel">
            <div class="module-actions" style="margin-bottom:8px;">
              <?php if ($slug === 'peritaje' && $involucradoVehiculoId > 0): ?>
                <a class="btn-shell btn-peritaje" href="oficio_peritaje_express.php?accidente_id=<?= (int) ($vehiculoRecord['accidente_id'] ?? 0) ?>&invol_id=<?= $involucradoVehiculoId ?>&return_to=<?= $returnToEncoded ?>">Generar oficio peritaje</a>
              <?php endif; ?>
              <?php if ($documentoVehiculoId > 0): ?>
                <a class="btn-shell js-inline-open" href="documento_vehiculo_editar.php?id=<?= $documentoVehiculoId ?>&section=<?= urlencode((string) $slug) ?>&embed=1&return_to=<?= $returnToEncoded ?>" data-workbench="vehiculo-documento-modal" data-frame="vehiculo-documento-modal-frame" data-title="Documento de vehículo">Editar documento</a>
              <?php elseif ($involucradoVehiculoId > 0): ?>
                <a class="btn-shell js-inline-open" href="documento_vehiculo_nuevo.php?invol_id=<?= $involucradoVehiculoId ?>&section=<?= urlencode((string) $slug) ?>&embed=1&return_to=<?= $returnToEncoded ?>" data-workbench="vehiculo-documento-modal" data-frame="vehiculo-documento-modal-frame" data-title="Documento de vehículo">+ Nuevo documento</a>
              <?php endif; ?>
            </div>

            <?php if ($sectionHasData): ?>
              <article class="record-card dosage-record">
                <header class="dosage-record-head"><h5>Registro de <?= h((string) $section['label']) ?></h5></header>
                <dl class="dosage-detail-grid">
                  <?= render_record_detail_line('Documento', '#' . $documentoVehiculoId) ?>
                  <?= render_record_field_lines($documentoVehiculo ?? [], $section['fields']) ?>
                </dl>
              </article>
            <?php elseif ($documentoVehiculoId > 0): ?>
              <div class="empty-state">El documento existe, pero esta sección aún no tiene datos registrados.</div>
            <?php else: ?>
              <div class="empty-state">No hay <?= h(mb_strtolower((string) $section['label'], 'UTF-8')) ?> registrada para este vehículo.</div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    </div>
    <?php

    return (string) ob_get_clean();
};

$personaEditSections = [
    'Identidad' => [
        ['name' => 'tipo_doc', 'type' => 'select', 'required' => true, 'options' => ['DNI' => 'DNI', 'CE' => 'CE', 'PAS' => 'PAS', 'OTRO' => 'OTRO']],
        ['name' => 'num_doc', 'required' => true, 'maxlength' => 20],
        ['name' => 'apellido_paterno', 'required' => true],
        ['name' => 'apellido_materno', 'required' => true],
        ['name' => 'nombres', 'required' => true],
        ['name' => 'sexo', 'type' => 'select', 'required' => true, 'options' => ['' => 'Selecciona', 'M' => 'Masculino', 'F' => 'Femenino']],
        ['name' => 'fecha_nacimiento', 'type' => 'date', 'required' => true],
        ['name' => 'edad_preview', 'value_key' => 'edad', 'label' => 'Edad', 'type' => 'number', 'readonly' => true],
        ['name' => 'estado_civil', 'type' => 'select', 'options' => ['' => 'Selecciona', 'Soltero' => 'Soltero', 'Casado' => 'Casado', 'Viudo' => 'Viudo', 'Divorciado' => 'Divorciado', 'Conviviente' => 'Conviviente']],
        ['name' => 'nacionalidad'],
    ],
    'Nacimiento y Contacto' => [
        ['name' => 'departamento_nac'],
        ['name' => 'provincia_nac'],
        ['name' => 'distrito_nac'],
        ['name' => 'domicilio', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
        ['name' => 'domicilio_departamento'],
        ['name' => 'domicilio_provincia'],
        ['name' => 'domicilio_distrito'],
        ['name' => 'celular'],
        ['name' => 'email', 'type' => 'email'],
    ],
    'Perfil Complementario' => [
        ['name' => 'ocupacion'],
        ['name' => 'numero_hijos', 'type' => 'number', 'min' => 0, 'max' => 255, 'label' => 'Número de hijos'],
        ['name' => 'grado_instruccion'],
        ['name' => 'nombre_padre', 'class' => 'span-2'],
        ['name' => 'nombre_madre', 'class' => 'span-2'],
        ['name' => 'notas', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
    ],
];

$policiaPersonaSections = [
    'Identidad' => [
        'tipo_doc', 'num_doc', 'apellido_paterno', 'apellido_materno', 'nombres',
        'sexo', 'fecha_nacimiento', 'edad', 'estado_civil', 'nacionalidad',
    ],
    'Nacimiento y Contacto' => [
        'departamento_nac', 'provincia_nac', 'distrito_nac',
        ['key' => 'domicilio', 'class' => 'span-2'],
        'domicilio_departamento', 'domicilio_provincia', 'domicilio_distrito',
        'celular', 'email',
    ],
    'Perfil Complementario' => [
        'ocupacion', 'grado_instruccion',
        ['key' => 'nombre_padre', 'class' => 'span-2'],
        ['key' => 'nombre_madre', 'class' => 'span-2'],
        ['key' => 'notas', 'class' => 'span-2'],
        ['key' => 'foto_path', 'class' => 'span-2'],
        'api_fuente', 'api_ref', 'persona_creado_en',
    ],
];

$policiaPersonaTabSections = [
    'Datos personales' => array_merge($policiaPersonaSections['Identidad'], $policiaPersonaSections['Nacimiento y Contacto']),
    'Datos complementarios' => $policiaPersonaSections['Perfil Complementario'],
];

$policiaPersonaEditSections = [
    'Datos personales' => array_merge($personaEditSections['Identidad'], $personaEditSections['Nacimiento y Contacto']),
    'Datos complementarios' => $personaEditSections['Perfil Complementario'],
];

$abogadoSections = [
    'Datos personales' => [
        'apellido_paterno', 'apellido_materno', 'nombres',
        'persona_rep_nom', 'condicion_representado',
    ],
    'Registro profesional' => [
        'colegiatura', 'registro', 'casilla_electronica',
    ],
    'Contacto y dirección' => [
        'celular', 'email',
        ['key' => 'domicilio_procesal', 'class' => 'span-2'],
    ],
];

$policialRecordEditFields = [
    ['name' => 'grado_policial', 'label' => 'Grado policial', 'required' => true],
    ['name' => 'cip', 'label' => 'CIP', 'required' => true],
    ['name' => 'dependencia_policial', 'label' => 'Dependencia policial', 'required' => true, 'class' => 'span-2'],
    ['name' => 'rol_funcion', 'label' => 'Rol / función'],
    ['name' => 'observaciones', 'label' => 'Observaciones', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
];

$propietarioVehiculoSelectOptions = ['' => 'Selecciona'];
foreach ($propietarioVehiculoInlineOptions as $vehiculoOption) {
    $optionId = (string) ($vehiculoOption['inv_id'] ?? '');
    if ($optionId === '') {
        continue;
    }

    $optionPlaca = vehiculo_placa_visible((string) ($vehiculoOption['placa'] ?? ''));
    if ($optionPlaca === '') {
        $optionPlaca = 'SIN PLACA';
    }
    $propietarioVehiculoSelectOptions[$optionId] = trim((string) (($vehiculoOption['orden_participacion'] ?? '') !== '' ? $vehiculoOption['orden_participacion'] . ' - ' : '') . $optionPlaca);
}

$propietarioNaturalEditFields = [
    ['name' => 'vehiculo_inv_id', 'label' => 'Vehículo del accidente', 'type' => 'select', 'required' => true, 'options' => $propietarioVehiculoSelectOptions, 'class' => 'span-2'],
    ['name' => 'tipo_propietario', 'label' => 'Tipo de propietario', 'readonly' => true],
    ['name' => 'orden_participacion', 'label' => 'Unidad de tránsito', 'readonly' => true],
    ['name' => 'placa', 'label' => 'Placa', 'readonly' => true],
    ['name' => 'observaciones', 'label' => 'Observaciones', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
];

$propietarioJuridicaEditFields = [
    ['name' => 'vehiculo_inv_id', 'label' => 'Vehículo del accidente', 'type' => 'select', 'required' => true, 'options' => $propietarioVehiculoSelectOptions, 'class' => 'span-2'],
    ['name' => 'tipo_propietario', 'label' => 'Tipo de propietario', 'readonly' => true],
    ['name' => 'ruc', 'label' => 'RUC', 'required' => true, 'maxlength' => 11],
    ['name' => 'rol_legal', 'label' => 'Rol legal'],
    ['name' => 'razon_social', 'label' => 'Razón social', 'required' => true, 'class' => 'span-2'],
    ['name' => 'domicilio_fiscal', 'label' => 'Domicilio fiscal', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
    ['name' => 'observaciones', 'label' => 'Observaciones', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
];

$propietarioRecordViewFields = [
    'tipo_propietario',
    'rol_legal',
    'orden_participacion',
    'placa',
    ['key' => 'ruc', 'class' => 'span-2'],
    ['key' => 'razon_social', 'class' => 'span-2'],
    ['key' => 'domicilio_fiscal', 'class' => 'span-2'],
    ['key' => 'observaciones', 'class' => 'span-2'],
];

$abogadoEditSections = [
    'Datos del abogado' => [
        ['name' => 'persona_id', 'label' => 'Representa a', 'type' => 'select', 'required' => true, 'options' => array_reduce(
            $abogadoInlineContext['personas'] ?? [],
            static function (array $carry, array $persona): array {
                $carry[(string) ($persona['id'] ?? '')] = trim((string) (($persona['nombre'] ?? '') . (($persona['roles'] ?? '') !== '' ? ' - ' . $persona['roles'] : '')));
                return $carry;
            },
            ['' => 'Selecciona']
        )],
        ['name' => 'colegiatura', 'label' => 'Colegiatura', 'required' => true],
        ['name' => 'apellido_paterno', 'label' => 'Apellido paterno', 'required' => true],
        ['name' => 'apellido_materno', 'label' => 'Apellido materno'],
        ['name' => 'nombres', 'label' => 'Nombres', 'required' => true],
        ['name' => 'registro', 'label' => 'Registro'],
        ['name' => 'casilla_electronica', 'label' => 'Casilla electrónica'],
        ['name' => 'celular', 'label' => 'Celular'],
        ['name' => 'email', 'label' => 'Email', 'type' => 'email'],
        ['name' => 'domicilio_procesal', 'label' => 'Domicilio procesal', 'class' => 'span-2'],
    ],
];

$vehiculoRepo = new VehiculoRepository($pdo);
$vehiculoService = new VehiculoService($vehiculoRepo);
$vehiculoCatalogos = $vehiculoService->catalogos();
$vehiculoCategoriasOptions = ['' => '(Selecciona)'];
foreach ($vehiculoCatalogos['categorias'] as $categoria) {
    $vehiculoCategoriasOptions[(string) $categoria['id']] = trim((string) ($categoria['codigo'] . (!empty($categoria['descripcion']) ? ' - ' . $categoria['descripcion'] : '')));
}
$vehiculoMarcasOptions = ['' => '(Selecciona)'];
foreach ($vehiculoCatalogos['marcas'] as $marca) {
    $vehiculoMarcasOptions[(string) $marca['id']] = (string) $marca['nombre'];
}

$personaExtras = [];
foreach ($personas as $persona) {
    $personaId = (int) ($persona['persona_id'] ?? 0);
    $invId = (int) ($persona['involucrado_id'] ?? 0);
    $personaExtras[$invId] = [
        'lc' => $personaId > 0 ? safe_query_all(
            $pdo,
            "SELECT id, clase, categoria, numero, expedido_por, vigente_desde, vigente_hasta, restricciones
               FROM documento_lc
              WHERE persona_id = ?
           ORDER BY COALESCE(vigente_hasta, '9999-12-31') DESC, id DESC",
            [$personaId]
        ) : [],
        'rml' => $personaId > 0 ? safe_query_all(
            $pdo,
            "SELECT id, numero, fecha, incapacidad_medico, atencion_facultativo, observaciones
               FROM documento_rml_activos
              WHERE persona_id = ?
           ORDER BY COALESCE(fecha, '9999-12-31') DESC, id DESC",
            [$personaId]
        ) : [],
        'dos' => $personaId > 0 ? safe_query_all(
            $pdo,
            "SELECT id, numero, numero_registro, fecha_extraccion, resultado_cualitativo, resultado_cuantitativo, observaciones
               FROM documento_dosaje
              WHERE persona_id = ?
           ORDER BY COALESCE(fecha_extraccion, '9999-12-31 23:59:59') DESC, id DESC",
            [$personaId]
        ) : [],
        'man' => $personaId > 0 ? safe_query_all(
            $pdo,
            "SELECT id, fecha, horario_inicio, hora_termino, modalidad, '' AS observaciones
               FROM Manifestacion_activos
              WHERE persona_id = ? AND accidente_id = ?
           ORDER BY COALESCE(fecha, '9999-12-31') DESC, id DESC",
            [$personaId, $accidente_id]
        ) : [],
        'abogados' => $abogadosPorPersona[$personaId] ?? [],
        'manifestacion_context' => [
            'fiscalia_nombre' => $A['fiscalia_nombre'] ?? ($A['fiscalia_nom'] ?? ''),
            'fiscal_nombre' => $A['fiscal_nombre'] ?? ($A['fiscal_nom'] ?? ''),
            'fiscal_cargo' => $A['fiscal_cargo'] ?? '',
        ],
        'occ' => $personaId > 0 ? safe_query_all(
            $pdo,
            "SELECT id,
                    fecha_levantamiento, hora_levantamiento, lugar_levantamiento,
                    posicion_cuerpo_levantamiento, lesiones_levantamiento, presuntivo_levantamiento,
                    legista_levantamiento, cmp_legista, observaciones_levantamiento,
                    numero_pericial, fecha_pericial, hora_pericial, observaciones_pericial,
                    numero_protocolo, fecha_protocolo, hora_protocolo, lesiones_protocolo,
                    presuntivo_protocolo, dosaje_protocolo, toxicologico_protocolo,
                    nosocomio_epicrisis, numero_historia_epicrisis, tratamiento_epicrisis, fecha_fallecimiento_epicrisis, hora_alta_epicrisis
               FROM documento_occiso_activos
              WHERE persona_id = ? AND accidente_id = ?
           ORDER BY COALESCE(fecha_levantamiento, '9999-12-31') DESC, id DESC",
            [$personaId, $accidente_id]
        ) : [],
        'show_lc' => needs_lc($persona),
        'show_rml' => needs_rml($persona),
        'show_dos' => needs_dos($persona),
        'show_man' => needs_man($persona),
        'show_occ' => needs_occ($persona),
    ];
}

$analysisVehiclesByInvId = [];
foreach ($personas as $persona) {
    $invVehiculoId = (int) ($persona['inv_vehiculo_id'] ?? 0);
    if ($invVehiculoId <= 0 || isset($analysisVehiclesByInvId[$invVehiculoId])) {
        continue;
    }

    $analysisVehiclesByInvId[$invVehiculoId] = [
        'involucrado_vehiculo_id' => $invVehiculoId,
        'veh_id' => (int) ($persona['veh_id'] ?? 0),
        'orden_participacion' => trim((string) ($persona['orden_participacion'] ?? '')),
        'veh_participacion' => trim((string) ($persona['veh_participacion'] ?? '')),
        'veh_placa' => vehiculo_placa_visible((string) ($persona['veh_placa'] ?? '')),
        'veh_marca' => trim((string) ($persona['veh_marca'] ?? '')),
        'veh_modelo' => trim((string) ($persona['veh_modelo'] ?? '')),
        'veh_color' => trim((string) ($persona['veh_color'] ?? '')),
    ];
}
foreach ($comboVehiculosRows as $comboVehiculo) {
    $invVehiculoId = (int) ($comboVehiculo['inv_vehiculo_id'] ?? 0);
    if ($invVehiculoId <= 0 || isset($analysisVehiclesByInvId[$invVehiculoId])) {
        continue;
    }

    $analysisVehiclesByInvId[$invVehiculoId] = [
        'involucrado_vehiculo_id' => $invVehiculoId,
        'veh_id' => (int) ($comboVehiculo['veh_id'] ?? 0),
        'orden_participacion' => trim((string) ($comboVehiculo['orden_participacion'] ?? '')),
        'veh_participacion' => trim((string) ($comboVehiculo['veh_participacion'] ?? '')),
        'veh_placa' => vehiculo_placa_visible((string) ($comboVehiculo['veh_placa'] ?? '')),
        'veh_marca' => trim((string) ($comboVehiculo['veh_marca'] ?? '')),
        'veh_modelo' => trim((string) ($comboVehiculo['veh_modelo'] ?? '')),
        'veh_color' => trim((string) ($comboVehiculo['veh_color'] ?? '')),
    ];
}
$analysisDamageByInvId = [];
foreach ($analysisVehiclesByInvId as $invVehiculoId => $vehicle) {
    $documents = $docVehiculoTodosPorInvolucrado[$invVehiculoId] ?? [];
    $damageDocument = null;
    foreach ($documents as $document) {
        if (
            trim((string) ($document['danos_peritaje'] ?? '')) !== ''
            || trim((string) ($document['sistema_electrico_peritaje'] ?? '')) !== ''
            || trim((string) ($document['sistema_frenos_peritaje'] ?? '')) !== ''
            || trim((string) ($document['sistema_direccion_peritaje'] ?? '')) !== ''
            || trim((string) ($document['sistema_transmision_peritaje'] ?? '')) !== ''
            || trim((string) ($document['sistema_suspension_peritaje'] ?? '')) !== ''
            || trim((string) ($document['planta_motriz_peritaje'] ?? '')) !== ''
            || trim((string) ($document['otros_peritaje'] ?? '')) !== ''
        ) {
            $damageDocument = $document;
            break;
        }
    }

    if ($damageDocument === null) {
        continue;
    }

    $analysisDamageByInvId[$invVehiculoId] = [
        'veh_id' => (int) ($vehicle['veh_id'] ?? 0),
        'orden_participacion' => (string) ($vehicle['orden_participacion'] ?? ''),
        'veh_participacion' => (string) ($vehicle['veh_participacion'] ?? ''),
        'veh_placa' => (string) ($vehicle['veh_placa'] ?? ''),
        'veh_marca' => (string) ($vehicle['veh_marca'] ?? ''),
        'veh_modelo' => (string) ($vehicle['veh_modelo'] ?? ''),
        'veh_color' => (string) ($vehicle['veh_color'] ?? ''),
        'numero_peritaje' => trim((string) ($damageDocument['numero_peritaje'] ?? '')),
        'fecha_peritaje' => $damageDocument['fecha_peritaje'] ?? null,
        'sistema_electrico_peritaje' => trim((string) ($damageDocument['sistema_electrico_peritaje'] ?? '')),
        'sistema_frenos_peritaje' => trim((string) ($damageDocument['sistema_frenos_peritaje'] ?? '')),
        'sistema_direccion_peritaje' => trim((string) ($damageDocument['sistema_direccion_peritaje'] ?? '')),
        'sistema_transmision_peritaje' => trim((string) ($damageDocument['sistema_transmision_peritaje'] ?? '')),
        'sistema_suspension_peritaje' => trim((string) ($damageDocument['sistema_suspension_peritaje'] ?? '')),
        'planta_motriz_peritaje' => trim((string) ($damageDocument['planta_motriz_peritaje'] ?? '')),
        'otros_peritaje' => trim((string) ($damageDocument['otros_peritaje'] ?? '')),
        'danos_peritaje' => trim((string) ($damageDocument['danos_peritaje'] ?? '')),
    ];
}

$analysisDriverRows = [];
foreach ($personas as $persona) {
    if (!is_conductor($persona)) {
        continue;
    }

    $invVehiculoId = (int) ($persona['inv_vehiculo_id'] ?? 0);
    $damageRow = $analysisDamageByInvId[$invVehiculoId] ?? null;
    $vehiculoLabel = trim((string) ($persona['veh_chip_text'] ?? ''));
    if ($vehiculoLabel === '') {
        $vehiculoLabel = vehiculo_placa_visible((string) ($persona['veh_placa'] ?? ''));
    }
    if ($vehiculoLabel === '') {
        $vehiculoLabel = 'Sin vehículo registrado';
    }

    $analysisDriverRows[] = [
        'nombre' => person_label($persona),
        'vehiculo' => $vehiculoLabel,
        'peritaje' => $damageRow,
        'danos' => trim((string) ($damageRow['danos_peritaje'] ?? '')),
    ];
}

$analysisFallecidoRows = [];
foreach ($personas as $persona) {
    if (!needs_occ($persona)) {
        continue;
    }

    $extras = $personaExtras[(int) ($persona['involucrado_id'] ?? 0)] ?? ['occ' => []];
    $lesiones = [];
    $lesionesPorDocumento = ['levantamiento'=>[], 'protocolo'=>[]];
    foreach (($extras['occ'] ?? []) as $occ) {
        $lesionProtocolo = trim((string) ($occ['lesiones_protocolo'] ?? ''));
        $lesionLevantamiento = trim((string) ($occ['lesiones_levantamiento'] ?? ''));
        if ($lesionProtocolo !== '') {
            $lesiones[] = $lesionProtocolo;
            $lesionesPorDocumento['protocolo'][] = $lesionProtocolo;
        }
        if ($lesionLevantamiento !== '') {
            $lesiones[] = $lesionLevantamiento;
            $lesionesPorDocumento['levantamiento'][] = $lesionLevantamiento;
        }
    }
    $lesiones = array_values(array_unique(array_filter($lesiones)));

$analysisFallecidoRows[] = [
        'nombre' => person_label($persona),
        'lesiones_documentos' => array_map(static fn(array $texts): string => implode("\n\n", array_values(array_unique($texts))), $lesionesPorDocumento),
        'lesiones' => $lesiones !== [] ? implode("\n", $lesiones) : trim((string) ($persona['lesion'] ?? '')),
    ];
}

$analysisComparisonDamageRows = array_values(array_filter(
    $analysisDriverRows,
    static fn(array $driver): bool => !empty($driver['peritaje'])
));
$analysisTabCount = count($analysisDriverRows) + count($analysisFallecidoRows);
$analysisMediaBySection = [
    'danos' => [],
    'lesiones' => [],
];
if (safe_table_exists($pdo, analysis_media_table_name())) {
    $analysisMediaRows = safe_query_all(
        $pdo,
        'SELECT id, accidente_id, seccion, sort_order, archivo_path, archivo_nombre, mime_type, file_size, creado_en
           FROM ' . analysis_media_table_name() . '
          WHERE accidente_id = ?
       ORDER BY seccion ASC, sort_order ASC, id ASC',
        [$accidente_id]
    );
    foreach ($analysisMediaRows as $mediaRow) {
        $section = trim((string) ($mediaRow['seccion'] ?? ''));
        if (!isset($analysisMediaBySection[$section])) {
            continue;
        }
        $analysisMediaBySection[$section][] = $mediaRow;
    }
}

$summaryAccidentSections = [
    'Identificación' => ['registro_sidpol', 'nro_informe_policial', 'estado', 'folder', ['key' => 'comisaria_nombre', 'class' => 'span-2']],
    'Fechas' => ['fecha_accidente', 'fecha_comunicacion', 'fecha_intervencion'],
    'Ubicación' => [['key' => 'lugar', 'class' => 'span-2'], ['key' => 'ubicacion_accidente', 'class' => 'span-2'], ['key' => 'referencia', 'class' => 'span-2']],
    'Autoridades' => [['key' => 'fiscalia_nombre', 'class' => 'span-2'], ['key' => 'fiscal_nombre', 'class' => 'span-2']],
    'Comunicación' => ['comunicante_nombre', 'comunicante_telefono'],
    'Carpeta Fiscal' => ['comunicacion_decreto', 'comunicacion_oficio', 'comunicacion_carpeta_nro'],
    'Descripción' => [['key' => 'sentido', 'class' => 'span-2'], ['key' => 'secuencia', 'class' => 'span-4']],
];
$summaryAccidentRecord = $A;
$summaryAccidentRecord['comisaria_nombre'] = $A['comisaria_nombre'] ?? ($A['comisaria_nom'] ?? ($A['comisaria'] ?? ''));
$summaryAccidentRecord['fiscalia_nombre'] = $A['fiscalia_nombre'] ?? ($A['fiscalia_nom'] ?? '');
$summaryAccidentRecord['fiscal_nombre'] = $A['fiscal_nombre'] ?? ($A['fiscal_nom'] ?? '');
$summaryManifestacionContext = [
    'fiscalia_nombre' => $summaryAccidentRecord['fiscalia_nombre'],
    'fiscal_nombre' => $summaryAccidentRecord['fiscal_nombre'],
    'fiscal_cargo' => $A['fiscal_cargo'] ?? '',
];
$summaryAccidentRecord['ubicacion_accidente'] = trim((string) implode(' / ', array_filter([
    $A['departamento_nombre'] ?? '',
    $A['provincia_nombre'] ?? '',
    $A['distrito_nombre'] ?? '',
])));

$summaryPersonSections = $policiaPersonaSections;
$summaryPersonSections['Participación'] = [
    'rol_nombre',
    'lesion',
    'orden_participacion',
    ['key' => 'veh_participacion', 'class' => 'span-2'],
    ['key' => 'involucrado_observaciones', 'class' => 'span-2'],
];
$summaryLcFields = ['clase', 'categoria', 'numero', ['key' => 'expedido_por', 'class' => 'span-2'], 'vigente_desde', 'vigente_hasta', ['key' => 'restricciones', 'class' => 'span-4']];
$summaryRmlFields = ['numero', 'fecha', 'incapacidad_medico', 'atencion_facultativo', ['key' => 'observaciones', 'class' => 'span-4']];
$summaryDosajeFields = ['numero', 'numero_registro', 'fecha_extraccion', 'resultado_cualitativo', 'resultado_cuantitativo', ['key' => 'observaciones', 'class' => 'span-4']];
$summaryManifestacionFields = ['fecha', 'horario_inicio', 'hora_termino', 'modalidad', ['key' => 'observaciones', 'class' => 'span-4']];
$summaryVehiculoFields = [
    'veh_placa', 'veh_marca', 'veh_modelo', 'veh_anio', 'veh_color',
    'veh_categoria', 'veh_tipo', 'veh_carroceria',
    ['key' => 'veh_serie_vin', 'class' => 'span-2'],
    ['key' => 'veh_nro_motor', 'class' => 'span-2'],
    'veh_largo_mm', 'veh_ancho_mm', 'veh_alto_mm',
    ['key' => 'veh_notas', 'class' => 'span-2'],
];
$summaryDocVehiculoSections = [
    'propiedad' => [
        'label' => 'Tarjeta de propiedad',
        'fields' => ['numero_propiedad', 'titulo_propiedad', 'partida_propiedad', 'sede_propiedad'],
    ],
    'soat' => [
        'label' => 'SOAT',
        'fields' => ['numero_soat', 'aseguradora_soat', 'vigente_soat', 'vencimiento_soat'],
    ],
    'peritaje' => [
        'label' => 'Peritaje',
        'fields' => [
            'numero_peritaje', 'fecha_peritaje', 'perito_peritaje',
            'sistema_electrico_peritaje', 'sistema_frenos_peritaje', 'sistema_direccion_peritaje',
            'sistema_transmision_peritaje', 'sistema_suspension_peritaje', 'planta_motriz_peritaje',
            ['key' => 'otros_peritaje', 'class' => 'span-2'],
            ['key' => 'danos_peritaje', 'class' => 'span-2'],
            ['key' => 'imagen_peritaje_path', 'class' => 'span-2'],
        ],
    ],
    'revision' => [
        'label' => 'Revisión técnica',
        'fields' => ['numero_revision', 'certificadora_revision', 'vigente_revision', 'vencimiento_revision'],
    ],
];
$summaryOccLevantamientoFields = [
    'fecha_levantamiento', 'hora_levantamiento', ['key' => 'lugar_levantamiento', 'class' => 'span-2'],
    'posicion_cuerpo_levantamiento', ['key' => 'lesiones_levantamiento', 'class' => 'span-2'],
    'presuntivo_levantamiento', 'legista_levantamiento', 'cmp_legista',
    ['key' => 'observaciones_levantamiento', 'class' => 'span-4'],
];
$summaryOccPericialFields = ['numero_pericial', 'fecha_pericial', 'hora_pericial', ['key' => 'observaciones_pericial', 'class' => 'span-4']];
$summaryOccProtocoloFields = [
    'numero_protocolo', 'fecha_protocolo', 'hora_protocolo',
    ['key' => 'lesiones_protocolo', 'class' => 'span-2'],
    'presuntivo_protocolo', 'dosaje_protocolo', 'toxicologico_protocolo',
];
$summaryOccEpicrisisFields = [
    ['key' => 'nosocomio_epicrisis', 'class' => 'span-2'],
    'numero_historia_epicrisis',
    'fecha_fallecimiento_epicrisis',
    'hora_alta_epicrisis',
    ['key' => 'tratamiento_epicrisis', 'class' => 'span-4'],
];
$summaryOwnerRecordFields = ['tipo_propietario', 'rol_legal', ['key' => 'ruc', 'class' => 'span-2'], ['key' => 'razon_social', 'class' => 'span-2'], ['key' => 'domicilio_fiscal', 'class' => 'span-2'], ['key' => 'observaciones', 'class' => 'span-2']];
$summaryFamiliarRecordFields = ['parentesco', ['key' => 'observaciones', 'class' => 'span-4']];
$summaryOficioFields = ['numero', 'anio', 'fecha_emision', 'estado', ['key' => 'entidad', 'class' => 'span-2'], ['key' => 'asunto_nombre', 'class' => 'span-2'], ['key' => 'referencia_texto', 'class' => 'span-4'], ['key' => 'motivo', 'class' => 'span-4'], 'veh_ut', 'veh_placa', ['key' => 'persona_nombre', 'class' => 'span-2']];

$summaryUnits = [];
foreach ($participantVehicleRows as $comboVehiculo) {
    $ut = trim((string) ($comboVehiculo['orden_participacion'] ?? ''));
    if ($ut === '') {
        continue;
    }

    $summaryUnits[$ut] ??= ['ut' => $ut, 'vehiculos' => [], 'personas' => []];
    $summaryUnits[$ut]['vehiculos'][(int) ($comboVehiculo['inv_vehiculo_id'] ?? 0)] = $comboVehiculo;
}
foreach ($personas as $persona) {
    $ut = trim((string) ($persona['orden_participacion'] ?? ''));
    $hasVehicle = (int) ($persona['vehiculo_id'] ?? 0) > 0;

    if ($ut !== '' && ($hasVehicle || is_conductor($persona) || is_pasajero_ocupante($persona))) {
        $summaryUnits[$ut] ??= ['ut' => $ut, 'vehiculos' => [], 'personas' => []];
        $summaryUnits[$ut]['personas'][] = $persona;

        $invVehiculoId = (int) ($persona['inv_vehiculo_id'] ?? 0);
        if ($hasVehicle && $invVehiculoId > 0 && !isset($summaryUnits[$ut]['vehiculos'][$invVehiculoId])) {
            $summaryUnits[$ut]['vehiculos'][$invVehiculoId] = vehicle_summary_record($persona);
        }
    }
}
uasort($summaryUnits, static fn(array $a, array $b): int => ut_sort_index($a['ut'] ?? '') <=> ut_sort_index($b['ut'] ?? ''));
foreach ($summaryUnits as &$summaryUnit) {
    $summaryUnit['vehiculos'] = array_values($summaryUnit['vehiculos']);
    usort($summaryUnit['vehiculos'], static function (array $a, array $b): int {
        return strcmp((string) ($a['veh_numero'] ?? ''), (string) ($b['veh_numero'] ?? ''));
    });
    usort($summaryUnit['personas'], static function (array $a, array $b): int {
        $priority = person_summary_priority($a) <=> person_summary_priority($b);
        if ($priority !== 0) {
            return $priority;
        }

        return strcmp((string) ($a['orden_persona'] ?? 'Z'), (string) ($b['orden_persona'] ?? 'Z'));
    });
}
unset($summaryUnit);

$summaryPeatones = [];
$summaryPasajerosOcupantesSinUnidad = [];
$summaryOtrosSinUnidad = [];
foreach ($personas as $persona) {
    $ut = trim((string) ($persona['orden_participacion'] ?? ''));
    $hasVehicle = (int) ($persona['vehiculo_id'] ?? 0) > 0;
    if ($ut !== '' && ($hasVehicle || is_conductor($persona) || is_pasajero_ocupante($persona))) {
        continue;
    }

    if (str_contains(role_key($persona), 'peat')) {
        $summaryPeatones[] = $persona;
        continue;
    }

    if (is_pasajero_ocupante($persona)) {
        $summaryPasajerosOcupantesSinUnidad[] = $persona;
        continue;
    }

    $summaryOtrosSinUnidad[] = $persona;
}
$sortSummaryPeople = static function (array &$rows): void {
    usort($rows, static function (array $a, array $b): int {
        $priority = person_summary_priority($a) <=> person_summary_priority($b);
        if ($priority !== 0) {
            return $priority;
        }

        return strcmp((string) ($a['orden_persona'] ?? 'Z'), (string) ($b['orden_persona'] ?? 'Z'));
    });
};
$sortSummaryPeople($summaryPeatones);
$sortSummaryPeople($summaryPasajerosOcupantesSinUnidad);
$sortSummaryPeople($summaryOtrosSinUnidad);

$caseSummarySidpol = compact_text((string) ($A['registro_sidpol'] ?? ''));
if ($caseSummarySidpol === '') {
    $caseSummarySidpol = compact_text((string) ($A['sidpol'] ?? ''));
}
$caseSummaryFolder = compact_text((string) ($A['folder'] ?? ''));
$caseSummaryDate = fecha_simple($A['fecha_accidente'] ?? null);
$caseSummaryTime = '—';
if (!empty($A['fecha_accidente']) && strtotime((string) $A['fecha_accidente'])) {
    $caseSummaryTime = date('H:i', strtotime((string) $A['fecha_accidente']));
}
$caseSummaryDistrict = compact_text((string) ($A['dist_nom'] ?? ($A['distrito_nombre'] ?? '')));
$caseSummaryJurisdiction = compact_text((string) ($summaryAccidentRecord['comisaria_nombre'] ?? ''));
$caseHeaderDate = '—';
if (!empty($A['fecha_accidente']) && ($caseHeaderTimestamp = strtotime((string) $A['fecha_accidente'])) !== false) {
    $caseHeaderMonths = [1 => 'ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
    $caseHeaderDate = date('d', $caseHeaderTimestamp) . ' ' . $caseHeaderMonths[(int) date('n', $caseHeaderTimestamp)] . ' ' . date('Y', $caseHeaderTimestamp);
}
$caseHeaderStatusKey = mb_strtolower(trim((string) ($A['estado'] ?? '')), 'UTF-8');
$caseHeaderStatusClass = $caseHeaderStatusKey === 'pendiente' ? 'status-pendiente' : ($caseHeaderStatusKey === 'resuelto' ? 'status-resuelto' : ($caseHeaderStatusKey === 'con diligencias' ? 'status-diligencias' : ''));
$caseSummaryParticipantRows = [];
$caseSummaryVehicleText = static function (array $vehicle): string {
    $parts = [];
    $ut = compact_text((string) ($vehicle['orden_participacion'] ?? ''));
    if ($ut !== '') {
        $parts[] = $ut;
    }
    $type = title_text((string) ($vehicle['veh_tipo'] ?? ''));
    if ($type !== '') {
        $parts[] = $type;
    }
    $plate = compact_text((string) ($vehicle['veh_placa'] ?? ''));
    if ($plate !== '') {
        $parts[] = 'placa ' . $plate;
    }

    return compact_text(implode(' - ', $parts));
};
$caseSummaryPersonRow = static function (array $person, string $context = '', string $vehicleText = '', array $plates = []): array {
    $role = title_text((string) ($person['rol_nombre'] ?? 'Participante'));
    $name = compact_text(person_label($person));
    $lesion = title_text((string) ($person['lesion'] ?? ''));
    $label = compact_text(trim(($context !== '' ? $context . ' ' : '') . $role));
    $meta = array_values(array_filter([$lesion, $vehicleText], static fn(string $value): bool => trim($value) !== ''));
    $docType = person_doc_label((string) ($person['tipo_doc'] ?? 'DNI'));
    $docNumber = compact_text((string) ($person['num_doc'] ?? ''));
    $personPlate = compact_text((string) ($person['veh_placa'] ?? ''));
    if ($personPlate !== '') {
        $plates[] = $personPlate;
    }
    $plates = unique_text_values(array_values(array_filter($plates, static fn(string $value): bool => trim($value) !== '')));

    return [
        'label' => $label !== '' ? $label : 'Participante',
        'name' => $name !== '' ? $name : 'Persona sin identificar',
        'meta' => $meta !== [] ? implode(' · ', $meta) : '',
        'doc_label' => $docType !== '' ? $docType : 'Doc.',
        'doc_value' => $docNumber,
        'plates' => $plates,
    ];
};
foreach ($summaryUnits as $summaryUnit) {
    $ut = compact_text((string) ($summaryUnit['ut'] ?? ''));
    $vehicleLabels = array_values(array_filter(array_map($caseSummaryVehicleText, $summaryUnit['vehiculos'] ?? [])));
    $vehiclePlates = unique_text_values(array_values(array_filter(array_map(
        static fn(array $vehicle): string => compact_text((string) ($vehicle['veh_placa'] ?? '')),
        $summaryUnit['vehiculos'] ?? []
    ))));
    $vehicleText = $vehicleLabels !== [] ? implode(' / ', $vehicleLabels) : '';
    foreach (($summaryUnit['personas'] ?? []) as $person) {
        $caseSummaryParticipantRows[] = $caseSummaryPersonRow($person, $ut, $vehicleText, $vehiclePlates);
    }
}
foreach ($summaryPeatones as $person) {
    $caseSummaryParticipantRows[] = $caseSummaryPersonRow($person, 'Peatón');
}
foreach ($summaryPasajerosOcupantesSinUnidad as $person) {
    $caseSummaryParticipantRows[] = $caseSummaryPersonRow($person, 'Ocupante', compact_text((string) ($person['veh_chip_text'] ?? '')));
}
foreach ($summaryOtrosSinUnidad as $person) {
    $caseSummaryParticipantRows[] = $caseSummaryPersonRow($person, '', compact_text((string) ($person['veh_chip_text'] ?? '')));
}

$summaryBlocksCount = 1
    + count($summaryUnits)
    + (count($summaryPeatones) > 0 ? 1 : 0)
    + (count($summaryPasajerosOcupantesSinUnidad) > 0 ? 1 : 0)
    + (count($summaryOtrosSinUnidad) > 0 ? 1 : 0)
    + (count($policias) > 0 ? 1 : 0)
    + (count($familiares) > 0 ? 1 : 0)
    + (count($propietarios) > 0 ? 1 : 0)
    + (count($abogados) > 0 ? 1 : 0)
    + (count($oficios) > 0 ? 1 : 0);

$itpResumen = $itps[0] ?? [];
$resumenComisaria = compact_text((string) ($summaryAccidentRecord['comisaria_nombre'] ?? ''));
if ($resumenComisaria !== '' && mb_stripos($resumenComisaria, 'comisaria', 0, 'UTF-8') === false) {
    $resumenComisaria = 'Comisaría PNP ' . $resumenComisaria;
}
$resumenLugarJurisdiccion = join_location_parts([
    compact_text(\App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['id'] ?? 0))),
    $resumenComisaria,
]);
$claseViaZonaParts = unique_text_values([
    title_text((string) ($itpResumen['forma_via'] ?? '')),
    title_text((string) ($itpResumen['configuracion_via1'] ?? '')),
]);
if ($claseViaZonaParts === []) {
    $claseViaZonaParts = unique_text_values([
        title_text((string) ($itpResumen['descripcion_via1'] ?? '')),
    ]);
}
$resumenClaseViaZona = $claseViaZonaParts !== [] ? implode('-', $claseViaZonaParts) : '—';
$resumenInterventionRows = [
    ['index' => '1.', 'label' => 'SIDPOL N°', 'value' => compact_text((string) ($A['sidpol'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($A['sidpol'] ?? '')) ?: '—'],
    ['index' => '2.', 'label' => 'Informe N°', 'value' => compact_text((string) ($A['nro_informe_policial'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($A['nro_informe_policial'] ?? '')) ?: '—'],
    ['index' => '3.', 'label' => 'Decreto N°', 'value' => compact_text((string) ($A['comunicacion_decreto'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($A['comunicacion_decreto'] ?? '')) ?: '—'],
    ['index' => '4.', 'label' => 'Carpeta Fiscal N°', 'value' => compact_text((string) ($A['comunicacion_carpeta_nro'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($A['comunicacion_carpeta_nro'] ?? '')) ?: '—'],
    ['index' => '5.', 'label' => 'Clase de accidente', 'value' => join_con_y_text($modalidades) ?: '—', 'copy_text' => join_con_y_text($modalidades) ?: '—'],
    ['index' => '6.', 'label' => 'Consecuencia', 'value' => join_con_y_text($consecuencias) ?: '—', 'copy_text' => join_con_y_text($consecuencias) ?: '—'],
    ['index' => '7.', 'label' => 'Lugar y jurisdicción policial', 'value' => $resumenLugarJurisdiccion !== '' ? $resumenLugarJurisdiccion : '—', 'copy_text' => $resumenLugarJurisdiccion !== '' ? $resumenLugarJurisdiccion : '—'],
    ['index' => '8.', 'label' => 'Fecha y hora del accidente', 'value' => fecha_hora_aprox_text($A['fecha_accidente'] ?? null), 'copy_text' => fecha_hora_aprox_text($A['fecha_accidente'] ?? null)],
    ['index' => '9.', 'label' => 'Fecha y hora de comunicación', 'value' => fecha_hora_aprox_text($A['fecha_comunicacion'] ?? null), 'copy_text' => fecha_hora_aprox_text($A['fecha_comunicacion'] ?? null)],
    ['index' => '10.', 'label' => 'Fecha y hora de intervención', 'value' => fecha_hora_aprox_text($A['fecha_intervencion'] ?? null), 'copy_text' => fecha_hora_aprox_text($A['fecha_intervencion'] ?? null)],
    ['index' => '11.', 'label' => 'Unidades participantes', 'value_html' => summary_units_intervention_html($summaryUnits, $summaryPeatones, $summaryOtrosSinUnidad), 'copy_text' => summary_units_intervention_text($summaryUnits, $summaryPeatones, $summaryOtrosSinUnidad)],
    ['index' => '12.', 'label' => 'Clase de vía y zona', 'value' => $resumenClaseViaZona, 'copy_text' => $resumenClaseViaZona],
    ['index' => '13.', 'label' => 'Fiscalía', 'value' => compact_text((string) ($summaryAccidentRecord['fiscalia_nombre'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($summaryAccidentRecord['fiscalia_nombre'] ?? '')) ?: '—'],
    ['index' => '14.', 'label' => 'Fiscal a cargo', 'value' => compact_text((string) ($summaryAccidentRecord['fiscal_nombre'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($summaryAccidentRecord['fiscal_nombre'] ?? '')) ?: '—'],
    ['index' => '15.', 'label' => 'Sentido', 'value' => compact_text((string) ($A['sentido'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($A['sentido'] ?? '')) ?: '—'],
    ['index' => '16.', 'label' => 'Secuencia', 'value' => compact_text((string) ($A['secuencia'] ?? '')) ?: '—', 'copy_text' => compact_text((string) ($A['secuencia'] ?? '')) ?: '—'],
];

?>
<?php $caseStatePanel = \App\Support\CaseStatePanel::render($pdo, (int) $accidente_id); ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Accidente · Vista por pestañas</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
<style>
  :root{
    --page:#f5f7fb;
    --card:#ffffff;
    --line:#d9e1ee;
    --muted:#6f7b8e;
    --ink:#243246;
    --title-blue:#3a628f;
    --title-blue-soft:#617792;
    --gold:#9a7a1b;
    --gold-soft:#fff8e2;
    --blue:#3257a8;
    --chip:#eef2f8;
    --page-grad-start:#f7f9fc;
    --page-grad-end:#eef3fa;
  }
  html[data-theme-resolved="dark"]{
    --page:#0b1220;
    --card:#0f172a;
    --line:#263247;
    --muted:#94a3b8;
    --ink:#e5edf8;
    --title-blue:#93c5fd;
    --title-blue-soft:#bfd4ef;
    --gold:#f0c654;
    --gold-soft:#2a2312;
    --blue:#60a5fa;
    --chip:#131d33;
    --page-grad-start:#0a1220;
    --page-grad-end:#101a2d;
  }
  body{background:linear-gradient(180deg,var(--page-grad-start) 0%,var(--page-grad-end) 100%);color:var(--ink);font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif}
  .page{max-width:1380px;margin:10px auto;padding:0 10px 14px}
  .case-sticky-header{position:sticky;top:0;z-index:1000;display:flow-root;background:var(--page-grad-start)}
  .topbar{
    position:relative;z-index:1000;isolation:isolate;overflow:visible;
    display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:stretch;gap:18px;margin-bottom:12px;padding:13px 15px;
    border:1px solid rgba(166,184,210,.78);border-radius:18px;background:linear-gradient(135deg,rgba(255,255,255,.96) 0%,rgba(246,250,255,.9) 62%,rgba(239,247,255,.94) 100%);
    box-shadow:0 14px 34px rgba(35,58,94,.10),inset 0 1px 0 rgba(255,255,255,.9);backdrop-filter:blur(10px);
  }
  .topbar::before{content:"";position:absolute;inset:0 18px auto;height:3px;border-radius:0 0 999px 999px;background:linear-gradient(90deg,#0ea5a0 0%,#4f86e8 38%,#8b5cf6 68%,#e0a829 100%);opacity:.78}
  .accident-case-header{display:grid;grid-template-columns:22fr 28fr 25fr 25fr;min-height:188px;margin:0 0 12px;border:1px solid #cad8e9;border-radius:17px;background:linear-gradient(135deg,#fff 0%,#fbfdff 58%,#f3f7fc 100%);box-shadow:0 8px 24px rgba(35,58,94,.08);overflow:hidden}
  .accident-case-block{display:flex;flex-direction:column;justify-content:center;gap:13px;min-width:0;padding:16px 18px}.accident-case-block+.accident-case-block{border-left:1px solid #dbe4ef}
  .accident-case-item{display:grid;grid-template-columns:42px minmax(0,1fr);align-items:start;gap:11px;min-width:0}.accident-case-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:#edf4fd;color:#4775ad}.accident-case-icon svg{width:25px;height:25px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
  .accident-case-icon--modal{color:#172a48;background:#eef2f7}.accident-case-icon--place{color:#ed3457;background:#fff0f3}.accident-case-icon--date{color:#30a973;background:#edfbf4}.accident-case-icon--direction{color:#8751d1;background:#f5efff}.accident-case-icon--record{width:58px;height:58px;color:#3d6fa9;background:linear-gradient(145deg,#f4f8fd,#e8f0fa);box-shadow:0 7px 18px rgba(55,91,136,.10)}.accident-case-icon--record svg{width:31px;height:31px}
  .accident-case-eyebrow{margin:0 0 3px;color:#526b8a;font-size:10px;font-weight:900;letter-spacing:.08em;line-height:1.2;text-transform:uppercase}.accident-case-value{margin:0;color:#102344;font-size:14px;font-weight:800;line-height:1.28;overflow-wrap:anywhere}.accident-case-subvalue{margin:3px 0 0;color:#263b59;font-size:11px;font-weight:700;line-height:1.3;overflow-wrap:anywhere}
  .accident-case-ident{display:grid;grid-template-columns:58px minmax(0,1fr);align-items:start;gap:13px}.accident-case-type{margin:0 0 8px;color:#355c8d;font-size:11px;font-weight:900;letter-spacing:.11em;text-transform:uppercase}.accident-case-sidpol-label{margin:0;color:#102344;font-size:15px;font-weight:900;line-height:1}.accident-case-sidpol{max-width:100%;margin:4px 0 0;color:#081a37;font-size:clamp(25px,2.35vw,34px);font-weight:950;letter-spacing:-.035em;line-height:1;overflow-wrap:anywhere}.accident-case-station{margin:14px 0 0;padding-top:11px;border-top:1px solid #cfdbe9;color:#263b59;font-size:12px;font-weight:800;line-height:1.3}
  .accident-case-status{margin-bottom:1px}.accident-case-status .quick-status-select{display:block;width:100%;min-height:36px;border-radius:10px;font-size:12px;text-align:center;text-align-last:center}.accident-case-meta,.accident-case-authority{display:grid;grid-template-columns:minmax(108px,.8fr) 9px minmax(0,1.2fr);gap:4px 7px;padding:8px 10px;border:1px solid #dce5f0;border-radius:10px;background:rgba(244,248,253,.8);font-size:10.5px;line-height:1.25}.accident-case-meta dt{margin:0;color:#415a79;font-weight:900;text-transform:uppercase}.accident-case-meta dd{margin:0;color:#263b59;font-weight:800;overflow-wrap:anywhere}.accident-case-authority strong{color:#415a79;font-weight:900;text-transform:uppercase}.accident-case-authority span{color:#263b59;font-weight:800;overflow-wrap:anywhere}.accident-case-meta .sep,.accident-case-authority .sep{color:#59708d;font-weight:900}
  .title-wrap{display:grid;grid-template-columns:auto minmax(0,1fr);align-content:center;align-items:center;gap:5px 14px;min-width:0}
  .case-identity-row{grid-column:1/-1;display:flex;align-items:center;gap:9px;min-width:0;margin-bottom:2px}
  .case-identity-icon{display:grid;place-items:center;flex:0 0 auto;width:34px;height:34px;border:1px solid #bdd3ee;border-radius:11px;background:linear-gradient(145deg,#eff7ff,#dfeeff);font-size:17px;box-shadow:0 6px 14px rgba(37,99,235,.10)}
  .case-identity-copy{display:grid;gap:1px;min-width:0}
  .case-identity-copy span,.case-command-label,.top-actions-label{color:#77869a;font-size:9px;font-weight:900;text-transform:uppercase;letter-spacing:.075em}
  .case-identity-copy strong{color:#203a5c;font-size:15px;font-weight:900;line-height:1.1}
  .case-command-label{align-self:center;white-space:nowrap}
  .title-heading-row{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
  .title-wrap p{display:flex;align-items:center;gap:5px;flex-wrap:wrap;margin:0;color:var(--muted);font-size:10.5px;font-weight:700}
  .sidpol-summary-trigger{display:inline-flex;align-items:center;gap:6px;margin-left:5px;padding:5px 9px;border:1px solid #b9cdea;border-radius:9px;background:rgba(255,255,255,.9);color:#315a87;font:inherit;font-size:10px;font-weight:850;line-height:1.2;cursor:pointer;box-shadow:0 4px 10px rgba(17,24,39,.06)}
  .sidpol-summary-trigger:hover{border-color:#8fb3e0;background:#f5f9ff;color:#1d4f91}
  .case-summary-modal{position:fixed;inset:0;z-index:2147483000;display:grid;place-items:start center;padding:92px 14px 20px;background:rgba(15,23,42,.26);backdrop-filter:blur(2px);overflow:auto}
  dialog.case-summary-modal{margin:0;width:100%;height:100%;max-width:none;max-height:none;border:0;box-sizing:border-box;color:inherit}
  dialog.case-summary-modal::backdrop{background:transparent}
  .case-summary-modal[hidden]{display:none}
  .report-summary-heading{display:flex;align-items:center;flex-wrap:wrap;gap:8px 16px}
  a.report-summary-link{display:inline-flex;align-items:center;flex-shrink:0;color:#245b9b;font-size:12px;font-weight:600;line-height:1.4;text-decoration:underline;text-underline-offset:3px;letter-spacing:normal;text-transform:none}
  a.report-summary-link:hover{color:#173e70}
  a.report-summary-link:focus-visible{outline:2px solid #3985d6;outline-offset:4px;border-radius:3px}
  html[data-theme-resolved="dark"] a.report-summary-link{color:#bfdbfe}
  .case-summary-dialog{width:min(390px,100%);border:1px solid #cbd8e8;border-radius:14px;background:#fff;box-shadow:0 24px 58px rgba(15,23,42,.28);overflow:hidden}
  .case-summary-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:10px 12px;border-bottom:1px solid #e2e8f0;background:linear-gradient(180deg,#f8fbff 0%,#eef5ff 100%)}
  .case-summary-head h2{margin:0;color:#1f3f68;font-size:13px;font-weight:900;line-height:1.2}
  .case-summary-head p{margin:2px 0 0;color:#64748b;font-size:10.5px;font-weight:700;line-height:1.25}
  .case-summary-close{flex:0 0 auto;padding:4px 8px;border-radius:8px;border:1px solid #cbd8e8;background:#fff;color:#334155;font-size:11px;font-weight:800;cursor:pointer}
  .case-summary-body{display:grid;gap:8px;padding:10px 12px 12px}
  .case-summary-fields{display:grid;grid-template-columns:112px minmax(0,1fr);gap:5px 8px;padding:8px;border:1px dashed #d5e0ef;border-radius:10px;background:#fbfdff;font-size:11px;line-height:1.25}
  .case-summary-fields dt{margin:0;color:#7c5e12;font-weight:900}
  .case-summary-fields dd{margin:0;color:#1f2937;font-weight:700;overflow-wrap:anywhere}
  .case-summary-people{display:grid;gap:5px;max-height:220px;overflow:auto;padding-right:2px}
  .case-summary-person{display:grid;grid-template-columns:78px minmax(0,1fr);gap:6px;padding:6px 7px;border:1px solid #dbe4f0;border-radius:9px;background:#f8fafc;font-size:11px;line-height:1.22}
  .case-summary-person-role{color:#315a87;font-weight:900;overflow-wrap:anywhere}
  .case-summary-person-name{color:#0f172a;font-weight:800;overflow-wrap:anywhere}
  .case-summary-person-meta{display:block;margin-top:2px;color:#64748b;font-size:10.5px;font-weight:600}
  .case-summary-copyline{display:flex;flex-wrap:wrap;gap:4px;margin-top:5px}
  .case-summary-copychip{display:inline-flex;align-items:center;gap:4px;min-height:21px;padding:2px 6px;border:1px solid #cfd8e7;border-radius:999px;background:#fff;color:#334155;font-size:10.5px;font-weight:800;line-height:1;box-shadow:none;cursor:pointer}
  .case-summary-copychip:hover{background:#f2f7ff;border-color:#9fbbe0;color:#1d4f91}
  .case-summary-copychip.is-copied{background:#e8f7ef;border-color:#86d6a4;color:#166534}
  .top-actions{display:flex;align-content:center;align-items:center;justify-content:flex-end;gap:7px;flex-wrap:wrap;max-width:395px;padding:10px 0 10px 18px;border-left:1px solid rgba(166,184,210,.65)}
  .top-actions-label{flex:1 0 100%;text-align:right}
  .top-actions .btn-shell{min-height:34px;padding:7px 10px;border-color:#cad7e8;background:rgba(255,255,255,.92);color:#334b69;box-shadow:0 5px 13px rgba(30,64,175,.06)}
  .top-actions .btn-shell:hover{transform:translateY(-1px);border-color:#91add0;background:#fff;color:#1f4f89;box-shadow:0 8px 17px rgba(37,99,235,.11)}
  .case-new-actions{position:relative;z-index:80}
  .case-doc-actions{position:relative;z-index:79}
  .case-manifest-actions{position:relative;z-index:78}
  .case-command-button{min-height:38px;padding:8px 12px;border-radius:11px;font-size:11px;font-weight:850;letter-spacing:.015em;white-space:nowrap}
  .case-command-icon{font-size:14px;line-height:1}
  .case-new-trigger{cursor:pointer}
  .case-new-trigger::after{content:"⌄";margin-left:1px;font-size:12px;line-height:1;transition:transform .16s ease}
  .case-new-trigger[aria-expanded="true"]::after{transform:rotate(180deg)}
  .case-new-menu{
    position:absolute;z-index:90;top:calc(100% + 7px);left:0;width:238px;padding:7px;
    border:1px solid #cbd8e8;border-radius:13px;background:#fff;
    box-shadow:0 20px 48px rgba(15,23,42,.24);animation:caseNewMenuIn .15s ease-out both;
  }
  .case-new-menu[hidden]{display:none}
  @keyframes caseNewMenuIn{from{opacity:0;transform:translateY(-5px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
  .case-new-item{
    display:grid;grid-template-columns:28px minmax(0,1fr);align-items:center;gap:8px;min-height:40px;padding:7px 9px;
    border-radius:9px;color:#24324a;text-decoration:none;font-size:11px;font-weight:800;line-height:1.2;
  }
  .case-new-item:hover{background:#eef6ff;color:#1d4ed8}
  .case-new-icon{display:grid;place-items:center;width:28px;height:28px;border-radius:8px;background:#e8f1ff;font-size:15px}
  .case-new-item:nth-child(2n) .case-new-icon{background:#ecfdf5}
  .case-new-item small{display:block;margin-top:2px;color:#718096;font-size:9.5px;font-weight:650}
  .case-doc-trigger{
    min-height:38px;padding:8px 12px;border-color:#8b5cf6;border-radius:12px;
    background:linear-gradient(135deg,#6d28d9,#8b5cf6 58%,#a78bfa);color:#fff;
    box-shadow:0 9px 20px rgba(109,40,217,.20);font-size:11px;font-weight:850;cursor:pointer;
  }
  .case-doc-trigger::after{content:"⌄";font-size:12px;line-height:1;transition:transform .16s ease}
  .case-doc-trigger:hover,.case-doc-trigger[aria-expanded="true"]{transform:translateY(-1px);border-color:#7c3aed;background:linear-gradient(135deg,#5b21b6,#7c3aed 58%,#8b5cf6);color:#fff;box-shadow:0 13px 25px rgba(109,40,217,.28)}
  .case-doc-trigger[aria-expanded="true"]::after{transform:rotate(180deg)}
  .case-manifest-trigger{
    min-height:38px;padding:8px 12px;border-color:#f59e0b;border-radius:12px;
    background:linear-gradient(135deg,#b45309,#d97706 58%,#f59e0b);color:#fff;
    box-shadow:0 9px 20px rgba(217,119,6,.20);font-size:11px;font-weight:850;cursor:pointer;
  }
  .case-manifest-trigger::after{content:"⌄";font-size:12px;line-height:1;transition:transform .16s ease}
  .case-manifest-trigger:hover,.case-manifest-trigger[aria-expanded="true"]{transform:translateY(-1px);border-color:#d97706;background:linear-gradient(135deg,#92400e,#b45309 58%,#d97706);color:#fff;box-shadow:0 13px 25px rgba(180,83,9,.28)}
  .case-manifest-trigger[aria-expanded="true"]::after{transform:rotate(180deg)}
  .case-manifest-menu{width:285px;padding:10px}
  .case-manifest-form{display:grid;gap:8px}
  .case-manifest-form label{margin:0;color:#334155;font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.06em}
  .case-manifest-form select{width:100%;min-width:0;padding:8px 9px;border:1px solid #cbd8e8;border-radius:9px;background:#fff;color:#1f2937;font-size:11px;font-weight:700}
  .case-manifest-empty{padding:8px;color:#64748b;font-size:10.5px;font-weight:700;line-height:1.35}
  .btn-shell{display:inline-flex;align-items:center;gap:5px;padding:6px 9px;border-radius:9px;border:1px solid var(--line);background:var(--card);color:var(--ink);text-decoration:none;font-weight:700;font-size:11px;line-height:1.1;box-shadow:0 5px 14px rgba(17,24,39,.05)}
  .btn-shell.btn-nuevo:not(.participant-create-btn){
    gap:8px;
    min-height:38px;
    padding:8px 13px 8px 9px;
    border-color:#0b9f98;
    border-radius:12px;
    background:linear-gradient(135deg,#087f76 0%,#0aa79a 55%,#22c7b6 100%);
    box-shadow:0 9px 20px rgba(8,145,132,.20),0 0 0 1px rgba(15,159,145,.16);
    color:#fff;
    font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;
    font-size:12px;
    font-weight:800;
    letter-spacing:0;
    text-shadow:none;
    transform:translateY(0);
    transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease;
  }
  .btn-shell.btn-nuevo:not(.participant-create-btn)::before{
    content:"+";
    display:grid;
    place-items:center;
    width:24px;
    height:24px;
    flex:0 0 24px;
    border-radius:8px;
    background:rgba(255,255,255,.22);
    box-shadow:inset 0 0 0 1px rgba(255,255,255,.30);
    font-size:16px;
    font-weight:800;
    line-height:1;
  }
  .btn-shell.btn-nuevo:not(.participant-create-btn):hover{
    transform:translateY(-2px);
    border-color:#087f79;
    background:linear-gradient(135deg,#076d66 0%,#088f85 55%,#14b8a6 100%);
    color:#fff;
    box-shadow:0 14px 26px rgba(8,127,121,.27),0 0 0 2px rgba(255,255,255,.28) inset;
  }
  .btn-shell.btn-citacion{border-color:#60a5fa;background:linear-gradient(180deg,#f8fbff 0%,#edf5ff 100%);box-shadow:0 0 0 1px rgba(96,165,250,.18),0 8px 18px rgba(59,130,246,.12);color:#1d4ed8}
  .btn-shell.btn-citacion:hover{border-color:#3b82f6;background:#e0efff;color:#1e40af}
  .btn-shell.btn-mtc-license{border-color:#38bdf8;background:linear-gradient(180deg,#f0f9ff 0%,#e0f2fe 100%);color:#0369a1;box-shadow:0 0 0 1px rgba(56,189,248,.15),0 7px 17px rgba(14,165,233,.12)}
  .btn-shell.btn-mtc-license:hover{transform:translateY(-1px);border-color:#0284c7;background:#bae6fd;color:#075985;box-shadow:0 0 0 1px rgba(14,165,233,.24),0 10px 20px rgba(2,132,199,.18)}
  .topbar .case-command-button{min-height:37px;padding:8px 12px;border-radius:11px;font-size:10.5px;letter-spacing:.025em;box-shadow:0 6px 14px rgba(30,41,59,.08);transition:transform .16s ease,box-shadow .16s ease,border-color .16s ease,background .16s ease}
  .topbar .case-command-button:hover{transform:translateY(-1px)}
  .topbar .case-doc-trigger{border-color:#b6a5ef;background:linear-gradient(180deg,#fbf9ff 0%,#f0ebff 100%);color:#6436b3;box-shadow:0 6px 14px rgba(109,40,217,.10)}
  .topbar .case-doc-trigger:hover,.topbar .case-doc-trigger[aria-expanded="true"]{border-color:#8b5cf6;background:linear-gradient(180deg,#f5f1ff 0%,#e8ddff 100%);color:#5525a4;box-shadow:0 9px 19px rgba(109,40,217,.17)}
  .topbar .case-manifest-trigger{border-color:#e8c16a;background:linear-gradient(180deg,#fffdf6 0%,#fff3d8 100%);color:#99620b;box-shadow:0 6px 14px rgba(180,83,9,.10)}
  .topbar .case-manifest-trigger:hover,.topbar .case-manifest-trigger[aria-expanded="true"]{border-color:#d99d2b;background:linear-gradient(180deg,#fff9e9 0%,#ffe9bc 100%);color:#7c4a05;box-shadow:0 9px 19px rgba(180,83,9,.17)}
  .btn-shell.btn-peritaje{border-color:#ff9f43;background:linear-gradient(180deg,#fffaf3 0%,#fff1df 100%);box-shadow:0 0 0 1px rgba(255,159,67,.24),0 0 14px rgba(255,140,0,.22),0 8px 18px rgba(255,140,0,.12);color:#c2410c}
  .btn-shell.btn-peritaje:hover{border-color:#ff7a00;background:#ffedd5;color:#9a3412;box-shadow:0 0 0 1px rgba(255,122,0,.32),0 0 18px rgba(255,122,0,.28),0 10px 20px rgba(255,122,0,.16)}
  .btn-shell.btn-necropsia{border-color:#14b8a6;background:linear-gradient(180deg,#f1fffd 0%,#dcfdf7 100%);box-shadow:0 0 0 1px rgba(20,184,166,.22),0 0 14px rgba(13,148,136,.18),0 8px 18px rgba(15,118,110,.12);color:#0f766e}
  .btn-shell.btn-necropsia:hover{border-color:#0d9488;background:#ccfbf1;color:#115e59;box-shadow:0 0 0 1px rgba(13,148,136,.3),0 0 18px rgba(13,148,136,.22),0 10px 20px rgba(15,118,110,.15)}
  .btn-shell.danger{border-color:#ef4444;background:linear-gradient(180deg,#fff5f5 0%,#fee2e2 100%);color:#b91c1c}
  .btn-shell.danger:hover{border-color:#dc2626;background:#fecaca;color:#991b1b}
  .btn-shell.btn-docx{border-color:#a855f7;border-radius:8px;background:linear-gradient(180deg,#faf5ff 0%,#f3e8ff 100%);box-shadow:0 0 0 1px rgba(168,85,247,.34),0 0 16px rgba(168,85,247,.35),0 8px 18px rgba(109,40,217,.14);color:#6d28d9;text-shadow:0 0 10px rgba(168,85,247,.22)}
  .btn-shell.btn-docx:hover{border-color:#d946ef;background:linear-gradient(180deg,#f5d0fe 0%,#e9d5ff 100%);box-shadow:0 0 0 1px rgba(217,70,239,.44),0 0 22px rgba(217,70,239,.42),0 10px 22px rgba(109,40,217,.2);color:#581c87}
  .btn-shell.btn-documento-recibido{border:2px solid #0284c7;background:linear-gradient(180deg,#f0f9ff 0%,#dff4ff 100%);color:#075985;box-shadow:0 0 0 2px rgba(14,165,233,.15),0 7px 16px rgba(2,132,199,.17)}.btn-shell.btn-documento-recibido:hover{border-color:#0369a1;background:#bae6fd;color:#0c4a6e;box-shadow:0 0 0 3px rgba(14,165,233,.2),0 9px 20px rgba(2,132,199,.22)}
  .panel{background:rgba(255,255,255,.92);border:1px solid var(--line);border-radius:18px;padding:6px 8px;box-shadow:0 10px 26px rgba(17,24,39,.08);backdrop-filter:blur(8px)}
  .main-module-panel{
    --module-accent:#2563eb;
    --module-soft:#eef5ff;
    --module-glow:rgba(37,99,235,.16);
    border-color:color-mix(in srgb,var(--module-accent) 48%,#d7dfec) !important;
    background:
      linear-gradient(180deg,rgba(255,255,255,.97) 0%,color-mix(in srgb,var(--module-soft) 72%,#fff) 46%,rgba(255,255,255,.96) 100%) !important;
    box-shadow:
      0 16px 34px rgba(17,24,39,.08),
      0 0 0 1px color-mix(in srgb,var(--module-accent) 14%,transparent) inset,
      0 0 24px var(--module-glow) !important;
  }
  .main-module-panel::before{
    content:"";
    position:absolute;
    inset:0 0 auto 0;
    height:4px;
    border-radius:inherit;
    background:linear-gradient(90deg,transparent 0%,var(--module-accent) 18%,color-mix(in srgb,var(--module-accent) 42%,#fff) 50%,var(--module-accent) 82%,transparent 100%);
    opacity:.9;
    pointer-events:none;
  }
  .panel.main-module-panel{position:relative;overflow:hidden}
  .panel.main-module-panel > *{position:relative;z-index:1}
  .main-panel-datos{--module-accent:#64748b;--module-soft:#eef2f7;--module-glow:rgba(100,116,139,.16)}
  .main-panel-participantes{--module-accent:#3b82f6;--module-soft:#e5f0ff;--module-glow:rgba(59,130,246,.16)}
  .main-panel-itp{--module-accent:#14b8a6;--module-soft:#dbfaf3;--module-glow:rgba(20,184,166,.17)}
  .main-panel-documentos{--module-accent:#d6a130;--module-soft:#ffefc1;--module-glow:rgba(217,119,6,.18)}
  .main-panel-diligencias{--module-accent:#8b5cf6;--module-soft:#f0e8ff;--module-glow:rgba(124,58,237,.16)}
  .main-panel-analisis{--module-accent:#22c55e;--module-soft:#e0fbe8;--module-glow:rgba(34,197,94,.16)}
  .main-panel-componentes{--module-accent:#0ea5e9;--module-soft:#e0f2fe;--module-glow:rgba(14,165,233,.16)}
  .main-panel-resumen{--module-accent:#7c8fb8;--module-soft:#eef3ff;--module-glow:rgba(124,143,184,.16)}
  .summary-stack{display:grid;gap:4px;margin-bottom:5px}
  .summary-pill{display:grid;grid-template-columns:150px 10px minmax(0,1fr);align-items:center;column-gap:4px;background:#f2f4f8;border:1px dashed var(--line);border-radius:10px;padding:5px 10px;font-size:11.5px;font-weight:600;line-height:1.18;color:#425166}
  .summary-pill strong{color:#8b6a12;text-align:left}
  .summary-pill .summary-sep{color:#8b6a12;font-weight:900;text-align:center}
  .section-block{margin-top:5px}
  [data-edit-view="general-accidente"]{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:8px;align-items:start}
  [data-edit-view="general-accidente"] > .summary-stack{
    grid-column:1 / span 6;
    grid-row:2;
    margin-bottom:0;
    padding:9px;
    border:1px solid #dbe4f2;
    border-radius:12px;
    background:linear-gradient(180deg,rgba(255,255,255,.98) 0%,rgba(248,250,253,.95) 100%);
    box-shadow:0 5px 14px rgba(17,24,39,.045);
  }
  [data-edit-view="general-accidente"] > .summary-stack::before{
    content:"Clasificación";
    color:var(--title-blue);
    font-weight:800;
    font-size:13px;
    letter-spacing:.01em;
    margin-bottom:3px;
  }
  [data-edit-view="general-accidente"] > .section-block{
    margin-top:0;
    padding:9px;
    border:2px solid #dbe4f2;
    border-radius:12px;
    background:linear-gradient(180deg,rgba(255,255,255,.98) 0%,rgba(248,250,253,.95) 100%);
    box-shadow:0 5px 14px rgba(17,24,39,.045);
  }
  [data-edit-view="general-accidente"] > .general-block-fechas{grid-column:1 / span 6;grid-row:3}
  [data-edit-view="general-accidente"] > .general-block-ident{grid-column:span 12;grid-row:1;order:-1}
  [data-edit-view="general-accidente"] > .general-block-ubicacion{grid-column:7 / span 6;grid-row:2 / span 2;align-self:stretch}
  [data-edit-view="general-accidente"] > .general-block-autoridades{grid-column:span 4}
  [data-edit-view="general-accidente"] > .general-block-comunicacion{grid-column:span 4}
  [data-edit-view="general-accidente"] > .general-block-carpeta{grid-column:span 4}
  [data-edit-view="general-accidente"] > .general-block-descripcion{grid-column:span 12}
  [data-edit-view="general-accidente"] > .summary-stack{border-width:2px;border-style:solid;border-color:#c4afe8;box-shadow:inset 4px 0 0 #b49add,0 6px 16px rgba(124,58,237,.09)}
  [data-edit-view="general-accidente"] > .general-block-ident{border-color:#9fc6eb;box-shadow:inset 4px 0 0 #87b6e3,0 6px 16px rgba(37,99,235,.09)}
  [data-edit-view="general-accidente"] > .general-block-ubicacion{border-color:#95d2b4;box-shadow:inset 4px 0 0 #7bc59f,0 6px 16px rgba(22,163,74,.09)}
  [data-edit-view="general-accidente"] > .general-block-fechas{border-color:#e3c278;box-shadow:inset 4px 0 0 #d8ad50,0 6px 16px rgba(217,119,6,.09)}
  [data-edit-view="general-accidente"] > .general-block-autoridades{border-color:#adbce7;box-shadow:inset 4px 0 0 #96a8dc,0 6px 16px rgba(79,70,229,.08)}
  [data-edit-view="general-accidente"] > .general-block-comunicacion{border-color:#9dcfd9;box-shadow:inset 4px 0 0 #83bdca,0 6px 16px rgba(8,145,178,.08)}
  [data-edit-view="general-accidente"] > .general-block-carpeta{border-color:#d8acca;box-shadow:inset 4px 0 0 #ca91b8,0 6px 16px rgba(190,24,93,.075)}
  [data-edit-view="general-accidente"] > .general-block-descripcion{border-color:#bdc5d2;box-shadow:inset 4px 0 0 #aab4c3,0 6px 16px rgba(71,85,105,.075)}
  [data-edit-view="general-accidente"] > .general-block-fechas .line-grid{grid-template-columns:1fr}
  [data-edit-view="general-accidente"] > .general-block-fechas .line-card{display:grid;grid-template-columns:150px 10px minmax(0,1fr);align-items:center;column-gap:4px}
  [data-edit-view="general-accidente"] > .general-block-fechas .line-card strong{text-align:left}
  [data-edit-view="general-accidente"] > .general-block-fechas .line-card .date-sep{color:#8b6a12;font-weight:900;text-align:center}
  [data-edit-view="general-accidente"] > .general-block-ubicacion .general-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
  [data-edit-view="general-accidente"] > .general-block-ubicacion .data-card{grid-column:span 1}
  [data-edit-view="general-accidente"] .data-card,
  [data-edit-view="general-accidente"] .line-card{
    background:#f5f7fb;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.7);
  }
  .section-title{margin:0 0 3px;color:var(--title-blue);font-weight:800;font-size:13px;letter-spacing:.01em}
  .general-grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:5px}
  .ident-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:5px}
  .g-3{grid-column:span 3}.g-4{grid-column:span 4}.g-6{grid-column:span 6}.g-12{grid-column:span 12}
  .data-card{background:#f7f8fb;border:1px solid var(--line);border-radius:10px;padding:5px 9px;min-height:42px}
  .data-card.highlight{border-color:#dfb94d;background:linear-gradient(180deg,#fffdf7 0%,#fff7df 100%)}
  .data-card.centered{text-align:center;display:flex;flex-direction:column;justify-content:center}
  .data-card .label{font-size:7.5px;font-weight:900;text-transform:uppercase;letter-spacing:.05em;color:#8b6a12;margin-bottom:1px}
  .data-card .value{font-size:11.5px;line-height:1.14;font-weight:700;word-break:break-word;color:#2d3c52}
  .data-card .value.status-pendiente{color:#c81e1e}
  .data-card .value.status-resuelto{color:#19734d}
  .data-card .value.status-diligencias{color:#9a6a00}
  .quick-status-select{width:100%;max-width:170px;margin:0 auto;border:1px solid #d5ddeb;border-radius:9px;background:#fff;padding:4px 9px;font-size:11.5px;font-weight:700;color:#314157;text-align:center;text-align-last:center}
  .quick-status-select:focus{outline:none;border-color:#d6b44c;box-shadow:0 0 0 3px rgba(214,180,76,.16)}
  .module-status-select{border:1px solid #d5ddeb;border-radius:999px;background:#fff;padding:5px 10px;font-size:11px;font-weight:700;line-height:1.1;color:#314157;min-width:126px;text-align:center;text-align-last:center}
  .module-status-select:focus{outline:none;border-color:#d6b44c;box-shadow:0 0 0 3px rgba(214,180,76,.14)}
  .module-status-select.status-borrador{border-color:#cbd5e1;background:#f8fafc;color:#475569}
  .module-status-select.status-firmado{border-color:#93c5fd;background:#eff6ff;color:#1d4ed8}
  .module-status-select.status-enviado{border-color:#86efac;background:#ecfdf5;color:#166534}
  .module-status-select.status-anulado{border-color:#fca5a5;background:#fff1f2;color:#b91c1c}
  .module-status-select.status-archivado{border-color:#d8b4fe;background:#faf5ff;color:#7c3aed}
  .line-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:5px}
  .line-card{background:#f7f8fb;border:1px solid var(--line);border-radius:10px;padding:5px 9px;font-size:11.5px;font-weight:700;line-height:1.15;color:#314157}
  .line-card strong{color:#8b6a12}
  .tabs-shell{margin-top:10px}
  .tabs-shell-main{position:relative;z-index:1;display:flex;flex-direction:column}
  .tabs-shell-main > .main-tabs{order:1}
  .tabs-shell-main > .tab-content{order:2}
  .tabs-shell-main > .general-tab-content{margin-top:0 !important}
  .tabs-toolbar{display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin:0 0 6px}
  .participant-primary-actions{gap:14px;padding:8px 4px 14px;margin-bottom:8px;border-bottom:1px solid rgba(188,198,216,.65)}
  .btn-shell.participant-create-btn{
    min-width:245px;
    padding:12px 16px;
    gap:11px;
    border-width:1px;
    border-radius:15px;
    font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;
    text-shadow:none;
    transform:translateY(0);
    transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease;
  }
  .participant-create-btn .participant-create-icon{
    display:grid;
    place-items:center;
    flex:0 0 38px;
    width:38px;
    height:38px;
    border-radius:12px;
    background:rgba(255,255,255,.22);
    box-shadow:inset 0 0 0 1px rgba(255,255,255,.3);
    font-size:20px;
  }
  .participant-create-btn .participant-create-copy{display:grid;gap:2px;text-align:left}
  .participant-create-btn .participant-create-title{font-size:14px;font-weight:850;letter-spacing:-.01em}
  .participant-create-btn .participant-create-sub{font-size:10px;font-weight:700;letter-spacing:.02em;opacity:.82}
  .btn-shell.participant-create-person{
    border-color:#0f9f91;
    background:linear-gradient(135deg,#087f76 0%,#0aa79a 54%,#22c7b6 100%);
    color:#fff;
    box-shadow:0 12px 24px rgba(8,145,132,.22),0 0 0 1px rgba(15,159,145,.18);
  }
  .btn-shell.participant-create-vehicle{
    border-color:#3b82f6;
    background:linear-gradient(135deg,#1d4ed8 0%,#2563eb 54%,#60a5fa 100%);
    color:#fff;
    box-shadow:0 12px 24px rgba(37,99,235,.22),0 0 0 1px rgba(59,130,246,.18);
  }
  .btn-shell.participant-create-btn:hover{
    transform:translateY(-2px);
    color:#fff;
    box-shadow:0 16px 30px rgba(17,24,39,.22),0 0 0 2px rgba(255,255,255,.36) inset;
  }
  .participant-primary-actions .btn-citacion{margin-left:4px;padding:10px 14px;border-radius:13px;font-size:12px}
  .tabs-header{display:flex;gap:6px;overflow:auto;padding-bottom:6px}
  .tabs-header .nav-link{border:1px solid var(--line);background:#eef2f8;color:#4a5870;border-radius:10px;padding:7px 9px;font-weight:700;font-size:12px;line-height:1.1;white-space:nowrap}
  .tabs-header .nav-link.active{background:linear-gradient(180deg,#fff5cf 0%,#ffe7a0 100%);border-color:#e7c75c;color:#6f5410}
  .main-tabs{gap:10px;padding:8px 6px 12px;margin-bottom:8px;border-bottom:1px solid rgba(188,198,216,.7)}
  .main-tabs .nav-link{
    --tab-accent:#2563eb;
    position:relative;
    overflow:hidden;
    min-width:140px;
    border-radius:14px;
    padding:13px 18px 12px;
    border:1px solid #d7dfec;
    background:
      linear-gradient(180deg,rgba(255,255,255,.95) 0%,rgba(241,245,252,.94) 100%);
    color:#44546d;
    box-shadow:
      0 12px 28px rgba(17,24,39,.07),
      inset 0 1px 0 rgba(255,255,255,.88);
    transition:transform .18s ease, box-shadow .18s ease, border-color .18s ease, background .18s ease, color .18s ease;
  }
  .main-tabs .nav-link::before{
    content:"";
    position:absolute;
    inset:0 auto 0 0;
    width:5px;
    border-radius:14px 0 0 14px;
    background:linear-gradient(180deg,color-mix(in srgb,var(--tab-accent) 72%,#fff) 0%,var(--tab-accent) 100%);
    opacity:.72;
  }
  .main-tabs .nav-link::after{
    content:"";
    position:absolute;
    left:18px;
    right:18px;
    bottom:6px;
    height:4px;
    border-radius:0 0 999px 999px;
    background:
      radial-gradient(circle at 50% 0,color-mix(in srgb,var(--tab-accent) 70%,#fff) 0 28%,transparent 30%),
      linear-gradient(90deg,transparent 0%,var(--tab-accent) 18%,color-mix(in srgb,var(--tab-accent) 45%,#fff) 50%,var(--tab-accent) 82%,transparent 100%);
    opacity:0;
    transform:scaleX(.5) translateY(4px);
    filter:drop-shadow(0 8px 10px color-mix(in srgb,var(--tab-accent) 34%,transparent));
    transition:opacity .2s ease, transform .2s ease;
  }
  .main-tabs .nav-link:hover{
    transform:translateY(-1px);
    border-color:#c5d2e5;
    color:#22344f;
    box-shadow:
      0 16px 34px rgba(17,24,39,.11),
      0 0 0 1px rgba(148,163,184,.08) inset;
  }
  .main-tabs .nav-link.active{
    color:#2c3b51;
    border-color:color-mix(in srgb,var(--tab-accent) 42%,#d7dfec);
    background:
      linear-gradient(135deg,rgba(255,255,255,.98) 0%,rgba(240,247,255,.96) 38%,rgba(230,241,255,.98) 100%);
    box-shadow:
      0 16px 32px color-mix(in srgb,var(--tab-accent) 18%,transparent),
      0 5px 0 -2px color-mix(in srgb,var(--tab-accent) 64%,transparent),
      0 0 0 1px rgba(255,255,255,.55) inset;
  }
  .main-tabs .nav-link.active::after{
    opacity:1;
    transform:scaleX(1) translateY(0);
  }
  .main-tabs .nav-link.tab-itp{--tab-accent:#14b8a6}
  .main-tabs .nav-link.tab-datos-generales{--tab-accent:#64748b}
  .main-tabs .nav-link.tab-participantes{--tab-accent:#3b82f6}
  .main-tabs .nav-link.tab-documentos{--tab-accent:#d6a130}
  .main-tabs .nav-link.tab-diligencias,
  .main-tabs .nav-link.tab-diligencias-pendientes{--tab-accent:#8b5cf6}
  .main-tabs .nav-link.tab-analisis{--tab-accent:#22c55e}
  .main-tabs .nav-link.tab-componentes-informe{--tab-accent:#0ea5e9}
  .main-tabs .nav-link.tab-resumen-integral{--tab-accent:#7c8fb8}
  .main-tabs .nav-link.tab-itp.active{
    background:linear-gradient(135deg,#f2fffc 0%,#dbfaf3 48%,#c8f4ec 100%);
    box-shadow:0 18px 38px rgba(20,184,166,.17), 0 0 0 1px rgba(255,255,255,.58) inset;
  }
  .main-tabs .nav-link.tab-datos-generales.active{
    background:linear-gradient(135deg,#f8fafc 0%,#eef2f7 48%,#e2e8f0 100%);
    box-shadow:0 18px 38px rgba(71,85,105,.16), 0 0 0 1px rgba(255,255,255,.58) inset;
  }
  .main-tabs .nav-link.tab-participantes.active{
    background:linear-gradient(135deg,#f5f9ff 0%,#e5f0ff 48%,#d8e8ff 100%);
    box-shadow:0 18px 38px rgba(37,99,235,.16), 0 0 0 1px rgba(255,255,255,.58) inset;
  }
  .main-tabs .nav-link.tab-documentos.active{
    background:linear-gradient(135deg,#fffaf0 0%,#ffefc1 52%,#ffe39c 100%);
    box-shadow:0 18px 38px rgba(217,119,6,.18), 0 0 0 1px rgba(255,255,255,.52) inset;
  }
  .main-tabs .nav-link.tab-diligencias.active,
  .main-tabs .nav-link.tab-diligencias-pendientes.active{
    background:linear-gradient(135deg,#faf5ff 0%,#f0e8ff 50%,#e5d8ff 100%);
    box-shadow:0 18px 38px rgba(124,58,237,.16), 0 0 0 1px rgba(255,255,255,.56) inset;
  }
  .main-tabs .nav-link.tab-analisis.active{
    background:linear-gradient(135deg,#f3fff7 0%,#e0fbe8 50%,#cbf7d8 100%);
    box-shadow:0 18px 38px rgba(34,197,94,.16), 0 0 0 1px rgba(255,255,255,.56) inset;
  }
  .main-tabs .nav-link.tab-componentes-informe.active{
    background:linear-gradient(135deg,#f0f9ff 0%,#e0f2fe 50%,#bae6fd 100%);
    box-shadow:0 18px 38px rgba(14,165,233,.16), 0 0 0 1px rgba(255,255,255,.56) inset;
  }
  .main-tabs .nav-link.tab-resumen-integral.active{
    background:linear-gradient(135deg,#f8fbff 0%,#eef3ff 50%,#dfe8ff 100%);
    box-shadow:0 18px 38px rgba(124,143,184,.16), 0 0 0 1px rgba(255,255,255,.56) inset;
  }
  .main-tabs .main-tab-title{
    display:block;
    margin-bottom:3px;
    font-size:16px;
    font-weight:800;
    letter-spacing:-.02em;
  }
  .main-tabs .tab-sub{
    display:flex;
    align-items:center;
    gap:6px;
    font-size:11px;
    font-weight:700;
    letter-spacing:.01em;
    opacity:.72;
  }
  .main-tabs .tab-sub::before{
    content:"";
    width:7px;
    height:7px;
    border-radius:999px;
    background:currentColor;
    opacity:.4;
    flex:0 0 auto;
  }
  .tabs-header .nav-link.tab-driver{border-color:#44f7b2;background:linear-gradient(180deg,#f2fff9 0%,#ecfff7 100%);color:#0e7a5a;box-shadow:0 0 0 1px rgba(68,247,178,.08) inset}
  .tabs-header .nav-link.tab-driver.active{background:linear-gradient(180deg,#dcfff0 0%,#c4ffe6 100%);border-color:#22e39d;color:#0a7f57;box-shadow:0 0 0 1px rgba(34,227,157,.18) inset, 0 8px 18px rgba(34,227,157,.16)}
  .tabs-header .nav-link.tab-herido{border-color:#f2d15e;background:linear-gradient(180deg,#fffdf1 0%,#fff9df 100%);color:#9a7300;box-shadow:0 0 0 1px rgba(242,209,94,.08) inset}
  .tabs-header .nav-link.tab-herido.active{background:linear-gradient(180deg,#fff1b8 0%,#ffe89a 100%);border-color:#e0ba36;color:#8a6500;box-shadow:0 0 0 1px rgba(224,186,54,.16) inset, 0 8px 18px rgba(224,186,54,.16)}
  .tabs-header .nav-link.tab-occiso{border-color:#efb0b0;background:linear-gradient(180deg,#fff6f6 0%,#fff0f0 100%);color:#8f2121}
  .tabs-header .nav-link.tab-occiso.active{background:linear-gradient(180deg,#ffe3e3 0%,#ffcaca 100%);border-color:#df6a6a;color:#8f1111;box-shadow:0 0 0 1px rgba(223,106,106,.12) inset, 0 8px 18px rgba(185,28,28,.10)}
  .tabs-header .tab-sub{display:block;font-size:9px;font-weight:700;opacity:.75;margin-top:1px}
  .participant-tabs{gap:10px;margin:0 0 10px;padding:4px 2px 12px;border-bottom:1px solid rgba(188,198,216,.65)}
  .participant-tabs .nav-link{
    --tab-accent:#2563eb;
    position:relative;
    overflow:hidden;
    min-width:150px;
    padding:11px 14px 10px 18px;
    border:1px solid #d7dfec;
    border-radius:15px;
    background:linear-gradient(180deg,#fff 0%,#f1f5fb 100%);
    color:#42526a;
    box-shadow:0 8px 18px rgba(17,24,39,.07),inset 0 1px 0 rgba(255,255,255,.9);
    font-weight:800;
    font-size:12px;
    line-height:1.12;
    white-space:nowrap;
    transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease,background .18s ease;
  }
  .participant-tabs .nav-link::before{
    content:"";
    position:absolute;
    inset:0 auto 0 0;
    width:5px;
    border-radius:15px 0 0 15px;
    background:linear-gradient(180deg,color-mix(in srgb,var(--tab-accent) 68%,#fff) 0%,var(--tab-accent) 100%);
  }
  .participant-tabs .nav-link::after{
    content:"";
    position:absolute;
    left:16px;
    right:16px;
    bottom:5px;
    height:4px;
    border-radius:0 0 999px 999px;
    background:
      radial-gradient(circle at 50% 0,color-mix(in srgb,var(--tab-accent) 72%,#fff) 0 28%,transparent 30%),
      linear-gradient(90deg,transparent 0%,var(--tab-accent) 16%,color-mix(in srgb,var(--tab-accent) 42%,#fff) 50%,var(--tab-accent) 84%,transparent 100%);
    opacity:0;
    transform:scaleX(.52) translateY(4px);
    filter:drop-shadow(0 8px 10px color-mix(in srgb,var(--tab-accent) 32%,transparent));
    transition:opacity .2s ease,transform .2s ease;
  }
  .participant-tabs .nav-link:hover{transform:translateY(-2px);box-shadow:0 13px 24px rgba(17,24,39,.12)}
  .participant-tabs .nav-link.active{transform:translateY(-2px);border-color:color-mix(in srgb,var(--tab-accent) 46%,#d7dfec);background:linear-gradient(135deg,#f8fbff 0%,#e7f0ff 100%);color:#244d87;box-shadow:0 14px 28px color-mix(in srgb,var(--tab-accent) 18%,transparent),0 5px 0 -2px color-mix(in srgb,var(--tab-accent) 62%,transparent),inset 0 0 0 1px rgba(255,255,255,.65)}
  .participant-tabs .nav-link.active::after{opacity:1;transform:scaleX(1) translateY(0)}
  .participant-tabs .nav-link.tab-driver{--tab-accent:#22e39d;border-color:#44f7b2;background:linear-gradient(180deg,#f2fff9 0%,#ecfff7 100%);color:#0e7a5a;box-shadow:0 0 0 1px rgba(68,247,178,.08) inset}
  .participant-tabs .nav-link.tab-driver.active{background:linear-gradient(180deg,#dcfff0 0%,#c4ffe6 100%);border-color:#22e39d;color:#0a7f57;box-shadow:0 0 0 1px rgba(34,227,157,.18) inset, 0 8px 18px rgba(34,227,157,.16)}
  .participant-tabs .nav-link.tab-herido{--tab-accent:#e0ba36;border-color:#f2d15e;background:linear-gradient(180deg,#fffdf1 0%,#fff9df 100%);color:#9a7300;box-shadow:0 0 0 1px rgba(242,209,94,.08) inset}
  .participant-tabs .nav-link.tab-herido.active{background:linear-gradient(180deg,#fff1b8 0%,#ffe89a 100%);border-color:#e0ba36;color:#8a6500;box-shadow:0 0 0 1px rgba(224,186,54,.16) inset, 0 8px 18px rgba(224,186,54,.16)}
  .participant-tabs .nav-link.tab-occiso{--tab-accent:#df6a6a;border-color:#efb0b0;background:linear-gradient(180deg,#fff6f6 0%,#fff0f0 100%);color:#8f2121}
  .participant-tabs .nav-link.tab-occiso.active{background:linear-gradient(180deg,#ffe3e3 0%,#ffcaca 100%);border-color:#df6a6a;color:#8f1111;box-shadow:0 0 0 1px rgba(223,106,106,.12) inset, 0 8px 18px rgba(185,28,28,.10)}
  .participant-tabs .nav-link.tab-policial{--tab-accent:#38bdf8}
  .participant-tabs .nav-link.tab-propietario{--tab-accent:#818cf8}
  .participant-tabs .nav-link.tab-familiar{--tab-accent:#c084fc}
  .participant-tabs .nav-link.tab-abogados{--tab-accent:#f2cf72}
  .participant-tabs .nav-link.tab-policial.active{border-color:#7dd3fc;background:linear-gradient(135deg,#f0f9ff 0%,#dbeafe 100%);color:#075985}
  .participant-tabs .nav-link.tab-propietario.active{border-color:#a5b4fc;background:linear-gradient(135deg,#f5f3ff 0%,#e0e7ff 100%);color:#3730a3}
  .participant-tabs .nav-link.tab-familiar.active{border-color:#d8b4fe;background:linear-gradient(135deg,#faf5ff 0%,#f3e8ff 100%);color:#7e22ce}
  .participant-tabs .nav-link.tab-abogados.active{border-color:#f2cf72;background:linear-gradient(135deg,#fffaf0 0%,#ffefbd 100%);color:#805b08}
  .participant-tabs .tab-sub{display:block;font-size:10px;font-weight:700;opacity:.72;margin-top:3px}
  .tab-panel{position:relative;overflow:visible;background:rgba(255,255,255,.94);border:1px solid var(--line);border-radius:16px;padding:11px}
  .tab-panel::before,.tab-panel::after{z-index:0}
  .tab-panel > *{position:relative;z-index:1}
  .tab-panel.driver-panel{
    border-color:#44f7b2;
    background:
      linear-gradient(180deg,rgba(241,255,250,.98) 0%,rgba(255,255,255,.96) 42%,rgba(248,255,252,.96) 100%);
    box-shadow:
      0 12px 30px rgba(17,24,39,.08),
      0 0 0 1px rgba(68,247,178,.18) inset,
      0 0 22px rgba(55,255,179,.24),
      0 0 44px rgba(55,255,179,.14);
  }
  .tab-panel.driver-panel::before{
    content:"";
    position:absolute;
    inset:-40% auto auto -18%;
    width:58%;
    height:180%;
    transform:rotate(18deg);
    background:linear-gradient(180deg,rgba(255,255,255,.0) 0%,rgba(255,255,255,.34) 35%,rgba(255,255,255,.08) 72%,rgba(255,255,255,0) 100%);
    filter:blur(4px);
    pointer-events:none;
    animation:driverSheen 7.5s ease-in-out infinite;
  }
  .tab-panel.driver-panel::after{
    content:"";
    position:absolute;
    inset:0;
    border-radius:inherit;
    pointer-events:none;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.86), inset 0 -1px 0 rgba(55,255,179,.16);
  }
  .tab-panel.driver-panel .person-title h2{
    text-shadow:0 1px 0 rgba(255,255,255,.55);
  }
  .tab-panel.herido-panel{
    border-color:#e0ba36;
    background:
      linear-gradient(180deg,rgba(255,252,235,.98) 0%,rgba(255,255,255,.96) 42%,rgba(255,252,244,.96) 100%);
    box-shadow:
      0 12px 30px rgba(17,24,39,.08),
      0 0 0 1px rgba(224,186,54,.14) inset,
      0 0 20px rgba(224,186,54,.14);
  }
  .tab-panel.herido-panel::after{
    content:"";
    position:absolute;
    inset:0;
    border-radius:inherit;
    pointer-events:none;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.86), inset 0 -1px 0 rgba(224,186,54,.14);
  }
  .tab-panel.occiso-panel{
    border-color:#e06a6a;
    background:
      linear-gradient(180deg,rgba(255,245,245,.98) 0%,rgba(255,255,255,.96) 42%,rgba(255,248,248,.96) 100%);
    box-shadow:
      0 12px 30px rgba(17,24,39,.08),
      0 0 0 1px rgba(224,106,106,.16) inset,
      0 0 20px rgba(220,38,38,.16);
  }
  .tab-panel.occiso-panel::after{
    content:"";
    position:absolute;
    inset:0;
    border-radius:inherit;
    pointer-events:none;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.86), inset 0 -1px 0 rgba(220,38,38,.14);
  }
  .tab-panel.policial-panel{border-color:#7dd3fc;background:linear-gradient(180deg,rgba(240,249,255,.98) 0%,rgba(255,255,255,.96) 45%,rgba(240,249,255,.96) 100%);box-shadow:0 12px 30px rgba(17,24,39,.08),0 0 0 1px rgba(56,189,248,.16) inset,0 0 20px rgba(56,189,248,.16)}
  .tab-panel.propietario-panel{border-color:#a5b4fc;background:linear-gradient(180deg,rgba(245,243,255,.98) 0%,rgba(255,255,255,.96) 45%,rgba(238,242,255,.96) 100%);box-shadow:0 12px 30px rgba(17,24,39,.08),0 0 0 1px rgba(129,140,248,.16) inset,0 0 20px rgba(99,102,241,.14)}
  .tab-panel.familiar-panel{border-color:#d8b4fe;background:linear-gradient(180deg,rgba(250,245,255,.98) 0%,rgba(255,255,255,.96) 45%,rgba(243,232,255,.96) 100%);box-shadow:0 12px 30px rgba(17,24,39,.08),0 0 0 1px rgba(192,132,252,.16) inset,0 0 20px rgba(168,85,247,.14)}
  .tab-panel.abogados-panel{border-color:#f2cf72;background:linear-gradient(180deg,rgba(255,250,240,.98) 0%,rgba(255,255,255,.96) 45%,rgba(255,244,207,.96) 100%);box-shadow:0 12px 30px rgba(17,24,39,.08),0 0 0 1px rgba(242,207,114,.18) inset,0 0 20px rgba(183,121,31,.12)}
  @keyframes driverSheen{
    0%, 100%{transform:translateX(-18%) rotate(18deg);opacity:.52}
    50%{transform:translateX(138%) rotate(18deg);opacity:.82}
  }
  .person-hero{display:flex;justify-content:space-between;align-items:flex-start;gap:8px;flex-wrap:wrap;margin-bottom:8px}
  .person-title h2{margin:0;font-size:17px;font-weight:800;line-height:1.15;color:var(--title-blue);letter-spacing:-.01em;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
  .person-title p{margin:3px 0 0;color:var(--muted);font-weight:600;font-size:12px}
  .person-name-copy{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap}
  .person-quick-actions{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap}
  .person-contact-trigger{flex:none;width:32px;min-width:32px;padding:0;border-radius:50%}
  .person-contact-options{position:fixed;inset:auto;margin:0;padding:8px;border:1px solid #9fe0b7;border-radius:12px;background:#fff;box-shadow:0 8px 24px rgba(17,24,39,.18);overflow:visible}
  .person-contact-options:popover-open{display:flex;gap:6px;align-items:center}
  html[data-theme-resolved="dark"] .person-contact-options{background:#1b2c45;border-color:#39835d}
  .copy-name-btn{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:30px;padding:0 10px;border:1px solid #cfd8e7;border-radius:999px;background:#fff;color:#4d5b72;font-size:12px;font-weight:700;line-height:1;box-shadow:0 6px 16px rgba(17,24,39,.06);transition:background .16s ease,border-color .16s ease,color .16s ease,transform .16s ease}
  .copy-name-btn:hover{background:#f6f9ff;border-color:#b8cae7;color:#234a84}
  .copy-name-btn.is-copied{background:#e8f7ef;border-color:#86d6a4;color:#166534}
  .quick-pill-btn{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:30px;padding:0 10px;border:1px solid #cfd8e7;border-radius:999px;background:#fff;color:#4d5b72;font-family:inherit;font-size:12px;font-weight:700;line-height:1;text-decoration:none;box-shadow:0 6px 16px rgba(17,24,39,.06);transition:background .16s ease,border-color .16s ease,color .16s ease,transform .16s ease;cursor:pointer}
  .quick-pill-btn:hover{background:#f6f9ff;border-color:#b8cae7;color:#234a84}
  .quick-pill-btn.whatsapp{border-color:#9fe0b7;background:#f0fff5;color:#178248}
  .quick-pill-btn.whatsapp:hover{background:#25d366;color:#fff;border-color:#25d366}
  .quick-pill-btn.whatsapp-citacion{border-color:#93c5fd;background:#eff6ff;color:#1d4ed8}
  .quick-pill-btn.whatsapp-citacion:hover{background:#3b82f6;color:#fff;border-color:#3b82f6}
  .quick-pill-btn.whatsapp-meet{border-color:#f0abfc;background:#fdf4ff;color:#a21caf}
  .quick-pill-btn.whatsapp-meet:hover{background:#c026d3;color:#fff;border-color:#c026d3}
  .quick-pill-btn.download{border-color:#a855f7;border-radius:8px;background:linear-gradient(180deg,#faf5ff 0%,#f3e8ff 100%);box-shadow:0 0 0 1px rgba(168,85,247,.32),0 0 16px rgba(168,85,247,.34),0 8px 18px rgba(109,40,217,.14);color:#6d28d9;text-shadow:0 0 10px rgba(168,85,247,.22)}
  .quick-pill-btn.download:hover{background:linear-gradient(180deg,#f5d0fe 0%,#e9d5ff 100%);color:#581c87;border-color:#d946ef;box-shadow:0 0 0 1px rgba(217,70,239,.44),0 0 22px rgba(217,70,239,.42),0 10px 22px rgba(109,40,217,.2)}
  .chip-row{display:flex;flex-wrap:wrap;gap:6px}
  .chip-role,.chip-status,.chip-simple{display:inline-flex;align-items:center;padding:3px 7px;border-radius:999px;border:1px solid var(--line);font-size:10px;font-weight:700;background:#fff;line-height:1.1}
  .chip-conductor{background:#e8fbef;border-color:#b7e6c3;color:#19734d}
  .chip-peaton{background:#e8f1ff;border-color:#bed3ff;color:#2157c5}
  .chip-pasajero{background:#f2f3f7;border-color:#d7dce5;color:#374151}
  .chip-ocupante{background:#f4ebff;border-color:#ddc8ff;color:#6b3cc6}
  .chip-testigo{background:#fff0df;border-color:#ffd7ae;color:#a04f00}
  .chip-status-ok{background:#e8fbef;border-color:#b7e6c3;color:#19734d}
  .chip-status-warn{background:#fff7db;border-color:#ffe08a;color:#996700}
  .chip-status-danger{background:#ffe8e8;border-color:#ffb6b6;color:#c81e1e}
  .action-row{display:flex;gap:8px;flex-wrap:wrap}
  .section-block{margin-top:8px}
  .section-block h3{margin:0 0 5px;font-size:12px;font-weight:800;color:var(--title-blue);letter-spacing:.01em}
  .persona-story-block{padding:14px 16px;border:1px solid #f2c7c7;border-radius:14px;background:linear-gradient(180deg,#fffdfd 0%,#fff6f6 100%);box-shadow:0 10px 24px rgba(127,29,29,.06)}
  .persona-story-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin:0 0 8px}
  .persona-story-block h3.persona-story-title{margin:0;font-size:14px !important;font-weight:900;line-height:1.1;color:#111827 !important;letter-spacing:-.02em}
  .persona-story-block p.persona-story-text{margin:0;color:#111827 !important;font-size:14px !important;line-height:1.5;font-weight:500}
  .persona-story-name{display:inline-block;padding:0 6px;background:rgba(200,30,30,.12);font-weight:900}
  .vehicle-story-block{padding:14px 16px;border:1px solid #f2c7c7;border-radius:14px;background:linear-gradient(180deg,#fffdfd 0%,#fff6f6 100%);box-shadow:0 10px 24px rgba(127,29,29,.06)}
  .vehicle-story-title{margin:0 0 12px;font-size:14px;font-weight:900;line-height:1.15;color:#c81e1e;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:5px}
  .vehicle-story-section + .vehicle-story-section{margin-top:14px}
  .vehicle-story-subtitle{margin:0 0 8px;font-size:14px;font-weight:900;line-height:1.15;color:#c81e1e;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .vehicle-story-list{display:grid;gap:4px}
  .vehicle-story-row{display:grid;grid-template-columns:minmax(150px,220px) 18px minmax(0,1fr);gap:10px;align-items:start}
  .vehicle-story-key,.vehicle-story-sep,.vehicle-story-value{font-size:14px;line-height:1.3}
  .vehicle-story-key{font-weight:700;color:#111827}
  .vehicle-story-sep{font-weight:900;text-align:center;color:#111827}
  .vehicle-story-value{font-weight:500;color:#111827}
  .vehicle-story-value-wrap{display:inline-flex;align-items:flex-start;gap:8px;flex-wrap:wrap}
  .copy-inline-btn{min-width:24px;height:24px;padding:0 6px;border-radius:8px;font-size:12px;box-shadow:0 4px 10px rgba(17,24,39,.06)}
  .vehicle-docs-story-block{padding:10px 0 0}
  .vehicle-docs-story-title{margin:0 0 8px;font-size:14px;font-weight:900;line-height:1.15;color:#111827;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .vehicle-docs-story-list{display:grid;gap:6px}
  .vehicle-docs-story-item{display:flex;align-items:flex-start;gap:8px}
  .vehicle-docs-story-text{margin:0;color:#111827;font-size:14px;line-height:1.45;font-weight:500;flex:1}
  .hyphen-list{display:grid;gap:4px;margin-top:4px}
  .license-story-block{display:grid;gap:10px}
  .license-story-item{padding:10px 12px;border:1px solid #f2c7c7;border-radius:8px;background:linear-gradient(180deg,#fffdfd 0%,#fff6f6 100%)}
  .license-story-title{margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .license-story-line{display:flex;align-items:flex-start;gap:8px}
  .license-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .dosage-story-block{display:grid;gap:10px}
  .dosage-story-item{padding:10px 12px;border:1px solid #f2c7c7;border-radius:8px;background:linear-gradient(180deg,#fffdfd 0%,#fff6f6 100%)}
  .dosage-story-title{margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .dosage-story-line{display:flex;align-items:flex-start;gap:8px}
  .dosage-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .rml-story-block{display:grid;gap:10px}
  .rml-story-item{padding:10px 12px;border:1px solid #f2c7c7;border-radius:8px;background:linear-gradient(180deg,#fffdfd 0%,#fff6f6 100%)}
  .rml-story-title{margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .rml-story-line{display:flex;align-items:flex-start;gap:8px}
  .rml-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .occiso-story-block{display:grid;gap:10px}
  .occiso-story-item{padding:10px 12px;border:1px solid #f2c7c7;border-radius:8px;background:linear-gradient(180deg,#fffdfd 0%,#fff6f6 100%)}
  .occiso-story-title{margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .occiso-story-line{display:flex;align-items:flex-start;gap:8px}
  .occiso-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .occiso-story-section{margin-top:14px;color:#e11d1d}
  .occiso-story-section h5{margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:800;line-height:1.25;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:3px}
  .occiso-story-section ul{margin:0;padding-left:18px;display:grid;gap:4px}
  .occiso-story-section li,.occiso-story-section p,.occiso-story-section > div{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600}
  .manifestation-story-block{display:grid;gap:10px}
  .manifestation-story-item{padding:10px 12px;border:1px solid #f2c7c7;border-radius:8px;background:linear-gradient(180deg,#fffdfd 0%,#fff6f6 100%)}
  .manifestation-story-title{margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .manifestation-story-line{display:flex;align-items:flex-start;gap:8px}
  .manifestation-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .field-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:5px}
  .field-card{background:#f7f9fc;border:1px solid var(--line);border-radius:10px;padding:5px 9px}
  .field-card.span-2{grid-column:span 2}
  .field-card.span-4{grid-column:span 4}
  .field-label{font-size:8px;font-weight:900;text-transform:uppercase;letter-spacing:.05em;color:#8b6a12;margin-bottom:2px}
  .edit-label{display:block;font-size:8px;font-weight:900;text-transform:uppercase;letter-spacing:.05em;color:var(--title-blue-soft);margin-bottom:2px}
  .field-value{font-size:11.5px;line-height:1.18;font-weight:700;word-break:break-word;color:#2b3950}
  .editable-shell{display:grid;gap:8px}
  .editable-toolbar{display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap}
  .editable-actions{display:flex;gap:6px;flex-wrap:wrap}
  .editable-actions[hidden]{display:none}
  .btn-shell.btn-primary{background:linear-gradient(180deg,#fff1bc 0%,#ffd86e 100%);border-color:#e2ba47;color:#5f4700}
  .general-edit-shell{display:grid;gap:5px}
  .general-edit-grid{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:5px}
  .general-edit-card{background:#f7f9fc;border:1px solid var(--line);border-radius:10px;padding:6px 9px}
  .general-edit-card.g-3{grid-column:span 3}
  .general-edit-card.g-4{grid-column:span 4}
  .general-edit-card.g-6{grid-column:span 6}
  .general-edit-card.g-9{grid-column:span 9}
  .general-edit-card.g-12{grid-column:span 12}
  .general-edit-card label{display:block;font-size:8px;font-weight:900;text-transform:uppercase;letter-spacing:.05em;color:var(--title-blue-soft);margin:0 0 2px}
  .general-edit-card .edit-control{font-size:11.5px}
  .general-checkbox-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px}
  .general-checkbox{display:flex;align-items:flex-start;gap:6px;padding:5px 8px;border:1px solid var(--line);border-radius:9px;background:#fff;font-size:10.5px;font-weight:700;line-height:1.18;color:#36455b}
  .general-checkbox input{margin-top:2px}
  .general-help{font-size:10px;color:var(--muted);font-weight:700}
  .general-inline-note{font-size:10px;color:var(--muted);font-weight:700}
  .inline-edit-error{display:none;padding:8px 10px;border:1px solid #f1b3b3;background:#fff1f1;color:#aa2222;border-radius:10px;font-size:11px;font-weight:800}
  .inline-edit-error.is-visible{display:block}
  .geo-inline-actions{display:flex;gap:6px;flex-wrap:wrap}
  .geo-inline-status{display:flex;align-items:center;gap:6px;min-height:34px;padding:8px 10px;border:1px dashed #d6dfec;border-radius:10px;background:#fffdf5;color:#5f6674;font-size:11px;font-weight:700;line-height:1.35}
  .geo-inline-status.is-ready{border-style:solid;border-color:#b8d9c5;background:#f2fff7;color:#166534}
  .geo-inline-modal{position:fixed;inset:0;z-index:2147483000;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.52)}
  .geo-inline-modal.is-open{display:flex}
  .geo-inline-modal-card{width:min(960px,96vw);max-height:92vh;overflow:auto;background:#fff;border:1px solid var(--line);border-radius:18px;padding:18px;box-shadow:0 22px 60px rgba(15,23,42,.28)}
  .geo-inline-modal-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap;margin-bottom:12px}
  .geo-inline-modal-sub{color:var(--muted);font-size:12px;font-weight:700}
  .geo-inline-toolbar{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:10px;margin-bottom:12px}
  .geo-search-wrap{position:relative}
  .geo-suggest-list{position:absolute;top:calc(100% + 6px);left:0;right:0;z-index:1600;margin:0;padding:6px;list-style:none;border:1px solid var(--line);border-radius:14px;background:#fff;box-shadow:0 16px 32px rgba(15,23,42,.18);max-height:260px;overflow:auto}
  .geo-suggest-list[hidden]{display:none !important}
  .geo-suggest-item{width:100%;display:block;padding:10px 12px;border:0;border-radius:10px;background:transparent;color:var(--ink);text-align:left;cursor:pointer}
  .geo-suggest-item:hover,.geo-suggest-item.is-active{background:#f5f7fb}
  .geo-suggest-primary{display:block;font-weight:800}
  .geo-suggest-secondary{display:block;margin-top:3px;color:var(--muted);font-size:12px;font-weight:600}
  .geo-suggest-empty{padding:10px 12px;color:var(--muted);font-size:12px;font-weight:800}
  .pac-container{z-index:1400 !important;border-radius:14px;border:1px solid var(--line);box-shadow:0 16px 32px rgba(15,23,42,.18);overflow:hidden}
  .geo-inline-map{height:420px;border:1px solid var(--line);border-radius:16px;overflow:hidden;background:#eef2f7}
  .geo-marker-pin{position:relative;width:30px !important;height:42px !important;margin:0 !important;background:transparent}
  .geo-marker-pin span{position:absolute;left:50%;top:1px;width:26px;height:26px;border:3px solid #fff;border-radius:50% 50% 50% 0;background:#dc2626;box-shadow:0 8px 18px rgba(15,23,42,.28);transform:translateX(-50%) rotate(-45deg)}
  .geo-marker-pin span::before{content:'';position:absolute;inset:6px;border-radius:50%;background:#fff}
  .geo-marker-pin span::after{content:'';position:absolute;left:50%;top:34px;width:18px;height:6px;border-radius:999px;background:rgba(15,23,42,.25);transform:translateX(-50%) rotate(45deg);filter:blur(1px)}
  .geo-inline-coords{margin-top:10px;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:#f7f9fc;font-size:12px;font-weight:700;color:#314157}
  .geo-inline-modal-actions{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-top:12px}
  @media (max-width: 900px){
    .geo-inline-toolbar{grid-template-columns:1fr}
    .geo-inline-map{height:320px}
  }
  .edit-field{padding:6px 8px}
  .edit-control{width:100%;border:1px solid #d5ddeb;border-radius:9px;background:#fff;padding:7px 9px;font-size:12px;font-weight:600;color:#314157;line-height:1.25}
  .edit-control:focus{outline:none;border-color:#d6b44c;box-shadow:0 0 0 3px rgba(214,180,76,.16)}
  textarea.edit-control{min-height:76px;resize:vertical}
  .editable-form[hidden],.editable-view[hidden]{display:none}
  .person-primary-grid{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr))!important;align-items:start;gap:12px;width:100%}
  .person-primary-record{position:relative;height:auto;min-width:0;border-width:1px;border-top-width:4px;border-radius:14px;padding:12px;box-shadow:0 10px 22px rgba(15,23,42,.07)}
  .person-primary-record:nth-child(1){border-color:#86b8f5;background:linear-gradient(180deg,#f8fbff 0%,#eef6ff 100%)}
  .person-primary-record:nth-child(2){border-color:#69d9ba;background:linear-gradient(180deg,#f7fffc 0%,#ebfbf5 100%)}
  .person-primary-record:nth-child(3){border-color:#e8c56e;background:linear-gradient(180deg,#fffdf8 0%,#fff7e7 100%)}
  .person-primary-record .dosage-record-head{margin:-2px 0 11px;padding:0 0 9px}
  .person-primary-record .dosage-detail{grid-template-columns:minmax(112px,42%) 10px minmax(0,1fr);gap:5px}
  .person-primary-record .record-detail-value-wrap{gap:5px}
  .participation-primary-record{border-top:4px solid #9b7be8;background:linear-gradient(180deg,#fcfaff 0%,#f5f0ff 100%);border-radius:14px;padding:12px;box-shadow:0 10px 22px rgba(91,44,160,.08)}
  .participation-detail-grid{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:24px;row-gap:7px}
  .participation-detail-grid .dosage-detail{grid-template-columns:minmax(150px,42%) 10px minmax(0,1fr);gap:6px}
  .vehicle-summary-record{border-top:4px solid #38b98b;background:linear-gradient(180deg,#fbfffd 0%,#edf9f4 100%);border-radius:14px;padding:12px;box-shadow:0 10px 22px rgba(5,150,105,.08)}
  .vehicle-summary-title{margin:11px 2px 8px;color:#31567f;font-size:13px;font-weight:850}
  .vehicle-summary-block-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));align-items:start;gap:12px}
  .vehicle-summary-grid{grid-template-columns:1fr;row-gap:7px}
  .vehicle-summary-grid .dosage-detail{grid-template-columns:minmax(106px,40%) 10px minmax(0,1fr);gap:5px}
  .vehicle-measures-record{border-top-color:#52a9e5;background:linear-gradient(180deg,#f9fcff 0%,#edf6ff 100%)}
  .vehicle-identification-record{border-top-color:#d6a130;background:linear-gradient(180deg,#fffdf8 0%,#fff7e8 100%)}
  .vehicle-combined-record{border-top-color:#d6a130;background:linear-gradient(180deg,#fffdf8 0%,#fff7e8 100%)}
  .vehicle-combined-grid{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:20px}
  .participant-registry-record{max-width:760px;border-top:4px solid #4aa8d8;border-radius:14px;padding:12px;background:linear-gradient(180deg,#fbfdff 0%,#edf7fc 100%);box-shadow:0 10px 22px rgba(14,116,144,.08)}
  .participant-registry-record .dosage-detail-grid{gap:7px}
  .participant-registry-record .dosage-detail{grid-template-columns:180px 12px minmax(0,1fr)}
  .owner-registry-record{border-top-color:#818cf8;background:linear-gradient(180deg,#fcfbff 0%,#f1f0ff 100%)}
  .persona-edit-modal:not([hidden]){position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding:22px;background:rgba(15,23,42,.58);backdrop-filter:blur(4px)}
  .persona-edit-dialog{display:flex;flex-direction:column;width:min(980px,100%);max-height:calc(100vh - 44px);overflow:hidden;border:1px solid #cbd8e8;border-radius:18px;background:#f8fbff;box-shadow:0 28px 70px rgba(15,23,42,.32)}
  .persona-edit-head{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:14px 16px;border-bottom:1px solid #d7e1ef;background:#fff}
  .persona-edit-head span{display:block;margin-bottom:2px;color:#6b7a90;font-size:9px;font-weight:900;text-transform:uppercase;letter-spacing:.07em}
  .persona-edit-head h3{margin:0;color:#243b5c;font-size:16px;font-weight:850}
  .persona-edit-body{display:grid;gap:9px;padding:13px 15px 17px;overflow:auto}
  body.has-persona-edit-modal{overflow:hidden}
  .module-grid{display:grid;gap:6px}
  .module-card{background:#f7f9fc;border:1px solid var(--line);border-radius:13px;padding:9px 11px}
  .module-card header{display:flex;justify-content:space-between;gap:6px;align-items:flex-start;flex-wrap:wrap;margin-bottom:4px}
  .module-card h4{margin:0;font-size:14px;font-weight:800;line-height:1.15;color:#8b6a12;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
  .document-link-check{display:inline-flex;align-items:center;justify-content:center;font-size:15px;line-height:1;filter:drop-shadow(0 1px 1px rgba(15,23,42,.12))}
  .module-card p{margin:0;color:var(--muted);font-weight:600;font-size:11px;line-height:1.25}
  .module-card h4.license-story-title{display:block;margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .module-card p.license-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .module-card h4.dosage-story-title{display:block;margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .module-card p.dosage-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .module-card h4.rml-story-title{display:block;margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .module-card p.rml-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .module-card h4.occiso-story-title{display:block;margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .module-card p.occiso-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .module-card h4.manifestation-story-title{display:block;margin:0 0 6px;color:#e11d1d;font-size:10pt;font-weight:900;line-height:1.2;text-decoration:underline;text-decoration-thickness:2px;text-underline-offset:4px}
  .module-card p.manifestation-story-text{margin:0;color:#e11d1d;font-size:10pt;line-height:1.45;font-weight:600;flex:1}
  .module-card-controls{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap}
  .module-meta{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
  .module-title-copy{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap}
  .module-toggle-btn{width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;border:1px solid #d7dfec;background:#fff;color:#8b6a12;font-size:18px;font-weight:700;line-height:1;box-shadow:0 6px 14px rgba(17,24,39,.05);transition:.18s ease}
  .module-toggle-btn:hover{border-color:#d6b44c;background:#fff8e7}
  .module-toggle-btn[aria-expanded="true"]{background:#d6b44c;border-color:#d6b44c;color:#fff}
  .module-card-panel{margin-top:8px}
  .module-card-panel[hidden]{display:none}
  .module-actions{display:flex;gap:9px;flex-wrap:wrap;align-items:center;margin-top:6px}
  .module-category-filter{display:inline-flex;align-items:center;gap:7px;margin:0;padding:5px 8px;border:1px solid var(--line);border-radius:9px;background:#fff;color:#52627a;font-size:11px;font-weight:800}.module-category-filter select{min-height:30px;max-width:220px;padding:4px 28px 4px 8px;border:1px solid #cbd8e8;border-radius:7px;background:#fff;color:#26364d;font:inherit}
  .summary-sheet{display:grid;gap:10px}
  .summary-block-card{
    --summary-accent:#8b5cf6;
    --summary-soft:#fbf8ff;
    --summary-glow:rgba(91,44,160,.08);
    position:relative;
    border-color:color-mix(in srgb,var(--summary-accent) 42%,#d7dfec);
    background:linear-gradient(180deg,#ffffff 0%,color-mix(in srgb,var(--summary-soft) 78%,#fff) 100%);
    box-shadow:0 14px 32px var(--summary-glow), 0 10px 22px rgba(17,24,39,.05);
    overflow:hidden;
  }
  .summary-block-card::before{
    content:"";
    position:absolute;
    inset:0 0 auto 0;
    height:4px;
    background:linear-gradient(90deg,var(--summary-accent) 0%,color-mix(in srgb,var(--summary-accent) 42%,#fff) 52%,var(--summary-accent) 100%);
  }
  .summary-block-card > header{
    margin:-9px -11px 10px;
    padding:14px 14px 10px;
    background:linear-gradient(180deg,color-mix(in srgb,var(--summary-accent) 9%,#fff) 0%,color-mix(in srgb,var(--summary-soft) 62%,#fff) 100%);
    border-bottom:1px solid color-mix(in srgb,var(--summary-accent) 22%,#d7dfec);
  }
  .summary-block-card.is-summary-accordion > header{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:12px;
    margin-bottom:0;
    cursor:pointer;
    user-select:none;
  }
  .summary-block-card.is-summary-accordion.is-open > header{margin-bottom:10px}
  .summary-block-card.is-summary-accordion > header:focus{
    outline:none;
    box-shadow:0 0 0 3px color-mix(in srgb,var(--summary-accent) 24%,transparent) inset;
  }
  .summary-block-panel[hidden]{display:none !important}
  .summary-block-toggle{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    flex:0 0 30px;
    width:30px;
    height:30px;
    border-radius:999px;
    border:1px solid color-mix(in srgb,var(--summary-accent) 40%,#d7dfec);
    background:#fff;
    color:var(--summary-accent);
    font-size:18px;
    font-weight:900;
    line-height:1;
    box-shadow:0 6px 14px rgba(17,24,39,.08);
  }
  .summary-block-card.is-summary-accordion.is-open .summary-block-toggle{
    background:var(--summary-accent);
    border-color:var(--summary-accent);
    color:#fff;
  }
  .summary-block-card--intervention{--summary-accent:#8b5cf6;--summary-soft:#fff7dd;--summary-glow:rgba(91,44,160,.08)}
  .summary-block-card--ut{--summary-accent:#f0b429;--summary-soft:#fff7db;--summary-glow:rgba(217,119,6,.12)}
  .summary-block-card--peatones{--summary-accent:#ef4444;--summary-soft:#fff1f2;--summary-glow:rgba(220,38,38,.10)}
  .summary-block-card--otros{--summary-accent:#64748b;--summary-soft:#f1f5f9;--summary-glow:rgba(100,116,139,.10)}
  .summary-block-card--policial{--summary-accent:#0ea5e9;--summary-soft:#e0f2fe;--summary-glow:rgba(14,165,233,.12)}
  .summary-block-card--familiar{--summary-accent:#a855f7;--summary-soft:#f3e8ff;--summary-glow:rgba(168,85,247,.11)}
  .summary-block-card--propietario{--summary-accent:#6366f1;--summary-soft:#eef2ff;--summary-glow:rgba(99,102,241,.11)}
  .summary-block-card--abogados{--summary-accent:#d6a130;--summary-soft:#fff4cf;--summary-glow:rgba(183,121,31,.11)}
  .summary-block-card--oficios{--summary-accent:#14b8a6;--summary-soft:#dcfdf7;--summary-glow:rgba(20,184,166,.11)}
  .summary-block-card--ut .summary-block-title{color:#8a5f00;background:none;-webkit-background-clip:initial;background-clip:initial}
  .summary-block-card--peatones .summary-block-title{color:#b91c1c;background:none;-webkit-background-clip:initial;background-clip:initial}
  .summary-block-card--policial .summary-block-title{color:#075985;background:none;-webkit-background-clip:initial;background-clip:initial}
  .summary-block-card--familiar .summary-block-title{color:#7e22ce;background:none;-webkit-background-clip:initial;background-clip:initial}
  .summary-block-card--propietario .summary-block-title{color:#3730a3;background:none;-webkit-background-clip:initial;background-clip:initial}
  .summary-block-card--abogados .summary-block-title{color:#805b08;background:none;-webkit-background-clip:initial;background-clip:initial}
  .summary-block-card--otros .summary-block-title,.summary-block-card--oficios .summary-block-title{color:#334155;background:none;-webkit-background-clip:initial;background-clip:initial}
  .summary-subcard{border:1px solid var(--line);border-radius:13px;background:#fbfcfe;padding:10px}
  .summary-block-title{
    margin:0;
    font-size:22px;
    font-weight:900;
    line-height:1.04;
    letter-spacing:-.03em;
    background:linear-gradient(135deg,#4d248f 0%,#7c3aed 32%,#b07b14 74%,#f0c654 100%);
    -webkit-background-clip:text;
    background-clip:text;
    color:transparent;
  }
  .summary-block-card--intervention > header{padding-bottom:8px}
  .intervention-main-title{
    font-size:18px;
    font-weight:900;
    line-height:1.05;
    letter-spacing:-.02em;
    color:#111111 !important;
    background:none !important;
    -webkit-background-clip:initial !important;
    background-clip:initial !important;
  }
  .intervention-subtitle{
    margin:4px 0 0;
    font-size:16px;
    font-weight:900;
    line-height:1.08;
    color:#111111;
    text-decoration:underline;
    text-decoration-thickness:2px;
    text-underline-offset:3px;
  }
  .intervention-sheet{display:grid;gap:6px;color:#111111}
  .intervention-row{
    display:grid;
    grid-template-columns:44px minmax(220px, 390px) 18px minmax(0,1fr);
    gap:8px;
    align-items:start;
  }
  .intervention-index,
  .intervention-label,
  .intervention-sep,
  .intervention-value{
    font-size:14px;
    line-height:1.28;
    color:#111111;
  }
  .intervention-index,
  .intervention-sep{font-weight:800}
  .intervention-label{font-weight:500}
  .intervention-value{font-weight:500;min-width:0}
  .intervention-value-wrap{display:inline-flex;align-items:flex-start;gap:8px;max-width:100%}
  .intervention-value-main{min-width:0}
  .intervention-value strong{font-weight:900}
  .intervention-unit-block + .intervention-unit-block{margin-top:4px}
  .intervention-unit-title,
  .intervention-unit-role,
  .intervention-unit-person{
    font-size:14px;
    line-height:1.28;
    color:#111111;
  }
  .intervention-unit-title + .intervention-unit-role,
  .intervention-unit-person + .intervention-unit-role{margin-top:2px}
  .intervention-unit-person{padding-left:0}
  .summary-header{display:flex;justify-content:space-between;align-items:flex-start;gap:8px;flex-wrap:wrap;margin-bottom:6px}
  .summary-person-name,
  .summary-person-card .summary-person-name,
  .summary-subcard .summary-person-name{
    margin:0;
    font-size:16px;
    font-weight:900;
    line-height:1.08;
    letter-spacing:-.02em;
    color:#7b1e3a !important;
  }
  .summary-header p{margin:3px 0 0;color:var(--muted);font-size:11px;font-weight:600}
  .summary-oficio-inline{display:grid;gap:3px;margin-top:6px;color:#334155;font-size:11px;line-height:1.3;font-weight:650}
  .summary-oficio-inline strong{color:#0f766e;font-weight:900}
  .summary-chipline{display:flex;gap:6px;flex-wrap:wrap}
  .summary-person-card{display:grid;gap:8px}
  .summary-doc-stack{display:grid;gap:8px}
  .summary-empty{padding:12px;border:1px dashed var(--line);border-radius:12px;background:rgba(148,163,184,.06);color:var(--muted);font-size:12px;font-weight:600}
  .analysis-two-cols{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
  .analysis-two-cols .module-card{height:100%;display:flex;flex-direction:column}
  .analysis-two-cols .module-card > header{order:1}
  .analysis-two-cols .module-card > .analysis-upload{order:2}
  .analysis-two-cols .module-card > .summary-doc-stack,
  .analysis-two-cols .module-card > .summary-empty{order:3}
  .analysis-upload{margin-top:10px;padding:10px;border:1px dashed #c9d5e6;border-radius:14px;background:linear-gradient(180deg,#fbfdff 0%,#f4f8fd 100%)}
  .analysis-upload-form{display:grid;gap:8px}
  .analysis-upload label{display:block;margin:0 0 8px;font-size:11px;font-weight:800;color:var(--title-blue);letter-spacing:.01em}
  .analysis-upload-input{display:block;width:100%;font-size:12px;font-weight:600;color:var(--ink)}
  .analysis-upload-hint{margin:8px 0 0;font-size:11px;color:var(--muted);font-weight:600}
  .analysis-upload-status{font-size:11px;font-weight:700;color:var(--muted)}
  .analysis-preview{margin-top:10px;border:1px solid var(--line);border-radius:14px;background:#fff;padding:8px;min-height:180px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;overflow:hidden}
  .analysis-preview[hidden]{display:none}
  .analysis-preview img{display:block;max-width:100%;max-height:320px;border-radius:10px;object-fit:contain}
  .analysis-inline-slider{margin-top:10px;border:1px solid var(--line);border-radius:16px;background:#fff;padding:10px;display:grid;gap:10px}
  .analysis-inline-stage{position:relative;height:420px;border-radius:14px;background:linear-gradient(180deg,#fbfdff 0%,#eef4fb 100%);display:flex;align-items:center;justify-content:center;overflow:hidden}
  .analysis-inline-image{display:block;width:100%;height:100%;max-width:100%;object-fit:contain;border-radius:12px}
  .analysis-inline-nav{position:absolute;top:50%;transform:translateY(-50%);width:42px;height:42px;border-radius:999px;border:1px solid rgba(15,23,42,.12);background:rgba(255,255,255,.9);color:#1f2937;font-size:22px;font-weight:800;line-height:1;display:inline-flex;align-items:center;justify-content:center}
  .analysis-inline-nav:hover{background:#fff}
  .analysis-inline-prev{left:12px}
  .analysis-inline-next{right:12px}
  .analysis-inline-meta{display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap}
  .analysis-image-order{display:inline-flex;align-items:center;padding:3px 8px;border-radius:999px;background:#ecfdf5;border:1px solid #a7f3d0;color:#166534;font-size:10px;font-weight:800}
  .analysis-image-name{font-size:11px;font-weight:700;color:var(--muted);word-break:break-word}
  .analysis-delete-btn{margin-left:auto;border-color:#fecaca;background:#fff7f7;color:#b91c1c}
  .analysis-delete-btn:hover{background:#fee2e2;border-color:#fca5a5;color:#991b1b}
  .analysis-compare-btn{border-color:#34d399;background:linear-gradient(135deg,#087f5b,#0f9f75);color:#fff;box-shadow:0 9px 20px rgba(5,150,105,.20)}
  .analysis-compare-btn:hover{border-color:#10b981;background:linear-gradient(135deg,#06694c,#0b8a65);color:#fff}
  .analysis-compare-modal{position:fixed;inset:0;z-index:2147483000;display:grid;place-items:center;padding:22px;background:rgba(15,23,42,.62);backdrop-filter:blur(4px);overflow:auto}
  .analysis-compare-modal[hidden]{display:none}
  .analysis-compare-dialog{width:min(1180px,100%);max-height:calc(100vh - 44px);display:grid;grid-template-rows:auto minmax(0,1fr);overflow:hidden;border:1px solid #cbd8e8;border-radius:20px;background:#fff;box-shadow:0 30px 80px rgba(15,23,42,.34)}
  .analysis-compare-head{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:15px 18px;border-bottom:1px solid #dbe4ef;background:linear-gradient(135deg,#f7fffb,#f5f8ff)}
  .analysis-compare-head h3{margin:0;color:#17375d;font-size:16px;font-weight:900}
  .analysis-compare-head p{margin:3px 0 0;color:#69798e;font-size:11px;font-weight:650}
  .analysis-compare-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));min-height:0;overflow:auto}
  .analysis-compare-side{min-width:0;padding:16px;overflow:auto}
  .analysis-compare-side + .analysis-compare-side{border-left:1px solid #dfe6f0}
  .analysis-compare-side.damage{background:linear-gradient(180deg,#fffaf4,#fff 180px)}
  .analysis-compare-side.injury{background:linear-gradient(180deg,#fff6f7,#fff 180px)}
  .analysis-compare-side-head{display:flex;align-items:center;gap:10px;margin-bottom:13px;padding-bottom:11px;border-bottom:2px solid}
  .analysis-compare-side.damage .analysis-compare-side-head{border-color:#fb923c;color:#9a3412}
  .analysis-compare-side.injury .analysis-compare-side-head{border-color:#fb7185;color:#9f1239}
  .analysis-compare-icon{display:grid;place-items:center;width:38px;height:38px;border-radius:11px;font-size:18px;font-weight:900}
  .damage .analysis-compare-icon{background:#ffedd5;color:#c2410c}.injury .analysis-compare-icon{background:#ffe4e6;color:#be123c}
  .analysis-compare-side-head h4{margin:0;font-size:14px}.analysis-compare-side-head span{display:block;margin-top:2px;font-size:10px;font-weight:750;opacity:.72}
  .analysis-compare-records{display:grid;gap:10px}
  .analysis-compare-record{padding:12px;border:1px solid #dde5ef;border-radius:13px;background:rgba(255,255,255,.9);box-shadow:0 6px 16px rgba(30,41,59,.055)}
  .analysis-compare-record h5{margin:0 0 7px;color:#263750;font-size:12px;font-weight:900}
  .analysis-compare-meta{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:9px}.analysis-compare-meta span{padding:4px 7px;border-radius:999px;background:#f1f5f9;color:#5d6c80;font-size:9px;font-weight:800}
  .analysis-compare-record .section-block{margin:0;padding:10px;box-shadow:none}.analysis-compare-record .summary-empty{padding:10px}
  .analysis-compare-record,.analysis-compare-record *{font-family:Inter,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}
  .analysis-compare-record .vehicle-docs-story-title,.analysis-compare-record .field-label{margin:0 0 8px;color:#596a80;font-size:11px;font-weight:850;line-height:1.3;text-transform:uppercase;letter-spacing:.045em;text-decoration:none}
  .analysis-compare-record .vehicle-story-key,.analysis-compare-record .vehicle-story-sep,.analysis-compare-record .vehicle-story-value,.analysis-compare-record .vehicle-docs-story-text,.analysis-compare-record .field-value,.analysis-compare-record .hyphen-list,.analysis-compare-record .hyphen-list div{font-size:13px;font-weight:600;line-height:1.5;color:#2f3e53}
  .analysis-compare-record .vehicle-story-key{font-weight:750}.analysis-compare-record .vehicle-story-sep{font-weight:850}.analysis-compare-record .vehicle-docs-story-text strong{font-size:13px;font-weight:800}
  html[data-theme-resolved="dark"] .analysis-compare-dialog{background:#10192b;border-color:#34445f}
  html[data-theme-resolved="dark"] .analysis-compare-head{background:linear-gradient(135deg,#10231f,#111b30);border-color:#2c3b54}
  html[data-theme-resolved="dark"] .analysis-compare-head h3{color:#e5edf8}html[data-theme-resolved="dark"] .analysis-compare-head p{color:#9cabc0}
  html[data-theme-resolved="dark"] .analysis-compare-side.damage{background:linear-gradient(180deg,#2a1c12,#10192b 180px)}html[data-theme-resolved="dark"] .analysis-compare-side.injury{background:linear-gradient(180deg,#2a151c,#10192b 180px)}
  html[data-theme-resolved="dark"] .analysis-compare-side + .analysis-compare-side{border-color:#2d3b53}html[data-theme-resolved="dark"] .analysis-compare-record{background:#111d31;border-color:#30405a;box-shadow:none}html[data-theme-resolved="dark"] .analysis-compare-record h5{color:#e5edf8}html[data-theme-resolved="dark"] .analysis-compare-meta span{background:#17243a;color:#aab8ca}
  .diligencia-card{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:start}
  .diligencia-main{display:grid;gap:6px;min-width:0}
  .diligencia-head{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:start}
  .diligencia-side{display:grid;gap:6px;justify-items:end;align-content:start}
  .diligencia-content-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap}
  .diligencia-content{flex:1 1 420px;margin:0;color:#5f6d82;font-weight:600;font-size:11px;line-height:1.4}
  .diligencia-actions{display:flex;gap:6px;flex-wrap:wrap;align-items:center;justify-content:flex-end}
  .diligencia-completed{display:flex;align-items:center;gap:8px;color:var(--text);font-size:12px;font-weight:700;cursor:pointer}.diligencia-completed input{width:18px;height:18px;accent-color:#16a34a}
  .diligencia-status-select{min-width:130px;padding:6px 30px 6px 10px;border-radius:999px;border:1px solid var(--line);background:#fff;color:#314157;font-size:12px;font-weight:700;line-height:1.1;box-shadow:0 6px 16px rgba(17,24,39,.06)}
  .diligencia-status-select.status-pendiente{border-color:#f0b8b8;background:#fff3f3;color:#b42318}
  .diligencia-status-select.status-resuelto{border-color:#b9e2c5;background:#effcf3;color:#157347}
  .diligencia-inline-fields{display:grid;gap:6px}
  .diligencia-inline-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px}
  .diligencia-inline-box{padding:7px 9px;border:1px solid var(--line);border-radius:10px;background:#fff}
  .diligencia-inline-box strong{display:block;margin:0 0 3px;color:#8b6a12;font-size:9px;line-height:1.15;text-transform:uppercase;letter-spacing:.05em}
  .diligencia-inline-box div{font-size:12px;font-weight:700;color:#2d3c52;line-height:1.35}
  .diligencia-list{display:grid;gap:9px}
  .diligencia-list-row{position:relative;isolation:isolate;display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:13px;align-items:center;padding:11px 13px 11px 16px;border:1px solid #dce4f0;border-radius:14px;background:linear-gradient(135deg,#fff 0%,#fbfcff 72%,#f5f2ff 100%);box-shadow:0 7px 18px rgba(31,45,72,.06);overflow:hidden;transition:transform .16s ease,border-color .16s ease,box-shadow .16s ease}
  .diligencia-list-row::before{content:"";position:absolute;inset:0 auto 0 0;width:4px;background:linear-gradient(180deg,#8b5cf6,#6366f1);opacity:.72}
  .diligencia-list-row:hover{transform:translateY(-1px);border-color:#c9bdf8;box-shadow:0 11px 25px rgba(79,70,229,.11)}
  .diligencia-list-body{min-width:0;display:grid;grid-template-columns:minmax(125px,185px) minmax(0,1fr) auto;gap:14px;align-items:center}
  .diligencia-list-title{position:relative;padding-left:12px;font-size:12px;font-weight:900;color:#263550;line-height:1.25}
  .diligencia-list-row.is-completed .diligencia-list-title,.diligencia-list-row.is-completed .diligencia-list-summary{text-decoration:line-through;opacity:.55}
  .diligencia-list-title::before{content:"";position:absolute;left:0;top:50%;width:6px;height:6px;border-radius:50%;background:#8b5cf6;transform:translateY(-50%);box-shadow:0 0 0 4px rgba(139,92,246,.10)}
  .diligencia-list-summary{margin:0;color:#5e6d83;font-size:11px;font-weight:650;line-height:1.45;white-space:normal;overflow:visible}
  .diligencia-list-date{justify-self:start;width:max-content;max-width:100%;margin:0;padding:4px 7px;border-radius:999px;background:#f3f6fa;color:#7a8799;font-size:9px;font-weight:800;white-space:nowrap}
  .diligencia-list-actions{display:flex;align-items:center;gap:7px;white-space:nowrap}
  .diligencia-list-actions .btn-shell{min-height:34px;padding:7px 12px;border-radius:10px;font-size:11px;box-shadow:none}
  .diligencia-list-actions .btn-shell:not(.danger){border-color:#cfdced;background:#fff;color:#29496f}
  .diligencia-list-actions .btn-shell:not(.danger):hover{border-color:#8bb4e6;background:#eef6ff;color:#183b64}
  .diligencia-list-actions .btn-shell.danger{border-color:#fecaca;background:#fff7f7;color:#b42318}
  .diligencia-list-actions .btn-shell.danger:hover{border-color:#fca5a5;background:#feecec;color:#991b1b}
  .diligencia-list-row .diligencia-status-select{min-width:132px;min-height:36px;padding-top:7px;padding-bottom:7px;box-shadow:none}
  .diligencias-ocr-panel{margin:0 0 10px}
  .diligencias-ocr-card{border:1px solid var(--line);border-radius:14px;background:#fff;padding:12px;box-shadow:0 10px 24px rgba(17,24,39,.08)}
  .diligencias-ocr-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;margin-bottom:10px}
  .diligencias-ocr-head strong{display:block;color:#24344d;font-size:13px}
  .diligencias-ocr-head p{margin:3px 0 0;color:#6a7688;font-size:11px;font-weight:700}
  .diligencias-ocr-paste{margin-top:8px;padding:10px;border:1px dashed var(--line);border-radius:12px;background:#f7faff;color:#64748b;font-size:12px;font-weight:700}
  .diligencias-ocr-preview{margin-top:10px}
  .diligencias-ocr-preview img{display:block;width:100%;max-height:220px;object-fit:contain;border:1px solid var(--line);border-radius:12px;background:#fff}
  .diligencias-ocr-status{min-height:20px;margin-top:8px;color:#64748b;font-size:12px;font-weight:700}
  .diligencias-ocr-text{width:100%;min-height:130px;margin-top:8px;padding:10px;border:1px solid var(--line);border-radius:12px;background:#fff;color:#334155;font-size:12px;box-sizing:border-box}
  .empty-state{padding:18px 12px;text-align:center;color:var(--muted);font-weight:700;font-size:12px}
  .inner-tabs{display:flex;gap:8px;overflow:auto;padding:4px 2px 9px;margin:8px 0 7px;border-bottom:1px solid rgba(188,198,216,.58)}
  .inner-tabs .nav-link{
    position:relative;
    overflow:hidden;
    min-width:112px;
    border:1px solid #d6dfec;
    background:linear-gradient(180deg,#fff 0%,#f1f5fb 100%);
    color:#506078;
    border-radius:12px;
    padding:8px 10px 7px 14px;
    font-size:11px;
    font-weight:800;
    line-height:1.08;
    white-space:nowrap;
    box-shadow:0 6px 14px rgba(17,24,39,.06),inset 0 1px 0 rgba(255,255,255,.9);
    transition:transform .16s ease,box-shadow .16s ease,border-color .16s ease,background .16s ease;
  }
  .inner-tabs .nav-link::before{
    content:"";
    position:absolute;
    inset:0 auto 0 0;
    width:4px;
    border-radius:12px 0 0 12px;
    background:linear-gradient(180deg,#64748b 0%,#94a3b8 100%);
  }
  .inner-tabs .nav-link:hover{transform:translateY(-2px);border-color:#b8c9e2;box-shadow:0 10px 20px rgba(17,24,39,.10)}
  .inner-tabs .nav-link.active{transform:translateY(-2px);background:linear-gradient(135deg,#f8fbff 0%,#e4efff 100%);border-color:#90b6e7;color:#24518c;box-shadow:0 12px 24px rgba(37,99,235,.14),inset 0 0 0 1px rgba(255,255,255,.65)}
  .inner-tabs .nav-link[data-bs-target$="-persona"]::before{background:linear-gradient(180deg,#2563eb 0%,#60a5fa 100%)}
  .inner-tabs .nav-link[data-bs-target$="-participacion"]::before{background:linear-gradient(180deg,#7c3aed 0%,#a78bfa 100%)}
  .inner-tabs .nav-link[data-bs-target*="-vehiculo"]::before{background:linear-gradient(180deg,#d97706 0%,#fbbf24 100%)}
  .inner-tabs .nav-link[data-bs-target$="-lc"]::before{background:linear-gradient(180deg,#0891b2 0%,#22d3ee 100%)}
  .inner-tabs .nav-link[data-bs-target$="-rml"]::before{background:linear-gradient(180deg,#db2777 0%,#f472b6 100%)}
  .inner-tabs .nav-link[data-bs-target$="-dos"]::before{background:linear-gradient(180deg,#0f766e 0%,#2dd4bf 100%)}
  .inner-tabs .nav-link[data-bs-target$="-man"]::before{background:linear-gradient(180deg,#4f46e5 0%,#818cf8 100%)}
  .inner-tabs .nav-link[data-bs-target$="-occ"]::before{background:linear-gradient(180deg,#dc2626 0%,#fb7185 100%)}
  .inner-tabs .tab-mini{display:block;font-size:9px;font-weight:700;opacity:.70;margin-top:3px}
  .tabs-header .nav-link:not(.active),
  .inner-tabs .nav-link:not(.active){
    opacity:.58;
    filter:saturate(.64);
  }
  .tabs-header .nav-link,
  .inner-tabs .nav-link{
    transition-property:transform,box-shadow,border-color,background,color,opacity,filter;
    transition-duration:.18s;
    transition-timing-function:ease;
  }
  .tabs-header .nav-link:not(.active):hover,
  .tabs-header .nav-link:not(.active):focus-visible,
  .inner-tabs .nav-link:not(.active):hover,
  .inner-tabs .nav-link:not(.active):focus-visible{
    opacity:.94;
    filter:saturate(.94);
  }
  .tabs-header .nav-link.active,
  .inner-tabs .nav-link.active{
    opacity:1;
    filter:none;
  }
  .inner-panel{
    border:2px solid #b7cfea;
    border-radius:15px;
    background:linear-gradient(180deg,#fff 0%,#f9fbfe 100%);
    padding:10px;
    box-shadow:inset 4px 0 0 #8fb5df,0 8px 20px rgba(37,99,235,.07);
  }
  .tab-panel.driver-panel .inner-panel{border-color:#99dabe;box-shadow:inset 4px 0 0 #63c696,0 8px 20px rgba(5,150,105,.08)}
  .tab-panel.herido-panel .inner-panel{border-color:#e8cf85;box-shadow:inset 4px 0 0 #d7ad38,0 8px 20px rgba(202,138,4,.08)}
  .tab-panel.occiso-panel .inner-panel{border-color:#e7a5a5;box-shadow:inset 4px 0 0 #dc6b6b,0 8px 20px rgba(220,38,38,.08)}
  .tab-panel.policial-panel .inner-panel{border-color:#9bd9f5;box-shadow:inset 4px 0 0 #38bdf8,0 8px 20px rgba(14,165,233,.08)}
  .tab-panel.propietario-panel .inner-panel{border-color:#bfc7ff;box-shadow:inset 4px 0 0 #818cf8,0 8px 20px rgba(99,102,241,.08)}
  .tab-panel.familiar-panel .inner-panel{border-color:#debdf6;box-shadow:inset 4px 0 0 #c084fc,0 8px 20px rgba(168,85,247,.08)}
  .tab-panel.abogados-panel .inner-panel{border-color:#efd38c;box-shadow:inset 4px 0 0 #f2cf72,0 8px 20px rgba(183,121,31,.08)}
  .record-stack{display:grid;gap:6px}
  .record-card{border:1px solid var(--line);border-radius:11px;background:#fff;padding:8px 9px}
  .record-card h5{margin:0 0 4px;font-size:12px;font-weight:800;line-height:1.2;color:#8b6a12}
  .record-card p{margin:0;color:var(--muted);font-size:11px;line-height:1.3;font-weight:600}
  .record-actions{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
  .record-chipline{display:flex;gap:5px;flex-wrap:wrap;margin-top:5px}
  .dosage-record{padding:12px 13px}
  .dosage-record-head{padding-bottom:9px;margin-bottom:10px;border-bottom:1px solid #dbe4ef}
  .dosage-record-head h5{margin:0;font-size:13px;color:#8b6a12}
  .dosage-detail-grid{display:grid;gap:5px;margin:0}
  .dosage-detail{display:grid;grid-template-columns:150px 12px minmax(0,1fr);align-items:start;gap:7px;min-width:0}
  .dosage-detail dt{margin:0;color:#43536a;font-size:11.5px;font-weight:750;line-height:1.3}
  .dosage-detail-separator{color:#43536a;font-size:11.5px;font-weight:800;line-height:1.3;text-align:center}
  .dosage-detail dd{margin:0;color:#17263d;font-size:11.5px;font-weight:750;line-height:1.3;overflow-wrap:anywhere}
  .record-detail-value-wrap{display:inline-flex;align-items:flex-start;gap:7px;max-width:100%}
  .record-detail-copy{position:relative;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;width:24px;height:24px;padding:0;border:1px solid #c7d6e8;border-radius:8px;background:linear-gradient(180deg,#fff 0%,#edf4fc 100%);color:#42658f;box-shadow:0 4px 10px rgba(30,64,175,.09),inset 0 1px 0 rgba(255,255,255,.95);cursor:pointer;transition:transform .16s ease,border-color .16s ease,background .16s ease,color .16s ease,box-shadow .16s ease}
  .record-detail-copy svg{width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;pointer-events:none}
  .record-detail-copy:hover{transform:translateY(-1px);border-color:#7fb1e8;background:linear-gradient(180deg,#f8fbff 0%,#e3efff 100%);color:#1d5fa7;box-shadow:0 7px 14px rgba(37,99,235,.16)}
  .record-detail-copy:focus-visible{outline:2px solid #60a5fa;outline-offset:2px}
  .record-detail-copy.is-copied{border-color:#69c98d;background:linear-gradient(180deg,#effcf4 0%,#dff7e8 100%);color:#168144}
  .record-detail-copy[data-copy-state]::after{content:attr(data-copy-state);position:absolute;z-index:20;left:50%;bottom:calc(100% + 7px);transform:translateX(-50%);padding:5px 7px;border-radius:7px;background:#17263d;color:#fff;font-size:9px;font-weight:800;line-height:1;white-space:nowrap;box-shadow:0 7px 16px rgba(15,23,42,.2);animation:copyTipIn .16s ease both}
  .record-detail-copy[data-copy-state]::before{content:"";position:absolute;z-index:21;left:50%;bottom:calc(100% + 3px);width:7px;height:7px;background:#17263d;transform:translateX(-50%) rotate(45deg)}
  @keyframes copyTipIn{from{opacity:0;transform:translateX(-50%) translateY(3px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}
  .dosage-record .record-actions{margin-top:10px}
  .itp-list{margin:0;padding-left:18px;color:#2d3b50;font-size:12px;font-weight:700;line-height:1.35}
  .itp-list li + li{margin-top:4px}
  .itp-builder{border:1px dashed var(--line);border-radius:12px;padding:10px;background:#fbfcfe}
  .itp-builder-list{display:flex;flex-direction:column;gap:8px;margin-top:10px}
  .itp-builder-item{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--line);border-radius:10px;background:rgba(148,163,184,.08)}
  .itp-builder-item span{font-size:12px;font-weight:700;line-height:1.35;color:#334257}
  .itp-builder-row{display:flex;gap:8px;flex-wrap:wrap}
  .itp-builder-row .edit-control{flex:1}
  .itp-builder-row .btn-shell{flex:0 0 auto}
  .inline-workbench{margin:0 0 8px;border:1px solid #d8e0ed;border-radius:13px;background:#f7f9fd;overflow:hidden}
  .inline-workbench[hidden]{display:none}
  .inline-head{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:7px 9px;border-bottom:1px solid var(--line);background:#eef3fb}
  .inline-head strong{font-size:11px;letter-spacing:.03em;text-transform:uppercase;color:#51627d}
  .inline-frame{width:100%;height:520px;border:0;background:#fff}
  body.modal-workbench-open{overflow:hidden}
  .modal-workbench{
    position:fixed;
    inset:0;
    z-index:2147483000;
    margin:0;
    padding:24px;
    border:0;
    border-radius:0;
    background:rgba(15,23,42,.58);
    backdrop-filter:blur(3px);
    display:grid;
    place-items:center;
    overflow:auto;
  }
  .modal-workbench[hidden]{display:none}
  .modal-workbench-dialog{
    width:min(960px,100%);
    max-height:calc(100vh - 48px);
    border:1px solid #cbd8e8;
    border-radius:18px;
    background:#fff;
    box-shadow:0 28px 70px rgba(15,23,42,.30);
    overflow:hidden;
    display:grid;
    grid-template-rows:auto minmax(0,1fr);
  }
  .modal-workbench .inline-head{padding:12px 16px;background:linear-gradient(180deg,#f8fbff 0%,#edf4fc 100%)}
  .modal-workbench .inline-head strong{font-size:13px;color:#294a70}
  .modal-workbench .inline-frame{height:min(720px,calc(100vh - 112px))}
  html[data-theme-resolved="dark"] .modal-workbench{background:rgba(2,6,23,.76)!important}
  html[data-theme-resolved="dark"] .modal-workbench-dialog{background:#111b30;border-color:#34445f}
  @media (max-width:700px){
    .modal-workbench{padding:10px}
    .modal-workbench-dialog{max-height:calc(100vh - 20px);border-radius:14px}
    .modal-workbench .inline-frame{height:calc(100vh - 78px)}
  }
  .componentes-informe-frame{height:760px;min-height:70vh;border-radius:12px}
  html[data-theme-resolved="dark"] .btn-shell{
    background:#10192c;
    color:var(--ink);
    border-color:#32415a;
    box-shadow:0 8px 18px rgba(2,6,23,.26);
  }
  html[data-theme-resolved="dark"] .btn-shell.btn-citacion{
    background:linear-gradient(180deg,#0f1b33 0%,#13233f 100%);
    border-color:#3b82f6;
    color:#93c5fd;
  }
  html[data-theme-resolved="dark"] .btn-shell.btn-nuevo:not(.participant-create-btn){
    border-color:#2dd4bf;
    background:linear-gradient(135deg,#0f524b 0%,#087f76 55%,#0ea695 100%);
    box-shadow:0 10px 22px rgba(2,6,23,.30),0 0 0 1px rgba(45,212,191,.18);
  }
  html[data-theme-resolved="dark"] .participant-primary-actions{border-bottom-color:#2a3852}
  html[data-theme-resolved="dark"] .btn-shell.participant-create-person{
    border-color:#2dd4bf;
    background:linear-gradient(135deg,#0f524b 0%,#087f76 54%,#0ea695 100%);
  }
  html[data-theme-resolved="dark"] .btn-shell.participant-create-vehicle{
    border-color:#60a5fa;
    background:linear-gradient(135deg,#173f91 0%,#1d4ed8 54%,#2563eb 100%);
  }
  html[data-theme-resolved="dark"] .btn-shell.danger{
    background:linear-gradient(180deg,#37151c 0%,#45171f 100%);
    border-color:#f43f5e;
    color:#fecdd3;
  }
  html[data-theme-resolved="dark"] .btn-shell.btn-peritaje{
    background:linear-gradient(180deg,#2a1d12 0%,#352414 100%);
    border-color:#f59e0b;
    color:#fdba74;
  }
  html[data-theme-resolved="dark"] .btn-shell.btn-necropsia{
    background:linear-gradient(180deg,#112723 0%,#14312c 100%);
    border-color:#14b8a6;
    color:#5eead4;
  }
  html[data-theme-resolved="dark"] .btn-shell.btn-docx{
    background:linear-gradient(180deg,#2e1065 0%,#4c1d95 100%);
    border-color:#c084fc;
    box-shadow:0 0 0 1px rgba(192,132,252,.35),0 0 18px rgba(192,132,252,.45),0 10px 22px rgba(88,28,135,.35);
    color:#f5d0fe;
    text-shadow:0 0 12px rgba(245,208,254,.32);
  }
  html[data-theme-resolved="dark"] .btn-shell.btn-docx:hover{
    background:linear-gradient(180deg,#4c1d95 0%,#6b21a8 100%);
    border-color:#e879f9;
    box-shadow:0 0 0 1px rgba(232,121,249,.42),0 0 24px rgba(232,121,249,.48),0 12px 24px rgba(88,28,135,.42);
    color:#fff;
  }
  html[data-theme-resolved="dark"] .panel,
  html[data-theme-resolved="dark"] .tab-panel{
    background:rgba(15,23,42,.92);
    border-color:#2a3852;
    box-shadow:0 14px 30px rgba(2,6,23,.34);
  }
  html[data-theme-resolved="dark"] .sidpol-summary-trigger{background:#111b30;border-color:#33435e;color:#bfdbfe}
  html[data-theme-resolved="dark"] .sidpol-summary-trigger:hover{background:#17243b;border-color:#4e6688;color:#dbeafe}
  html[data-theme-resolved="dark"] .case-summary-modal{background:rgba(2,6,23,.58)}
  html[data-theme-resolved="dark"] .case-summary-dialog{background:#101a2d;border-color:#34445f}
  html[data-theme-resolved="dark"] .case-summary-head{background:linear-gradient(180deg,#16243a 0%,#111b30 100%);border-color:#2f405a}
  html[data-theme-resolved="dark"] .case-summary-head h2{color:#dbeafe}
  html[data-theme-resolved="dark"] .case-summary-head p{color:#9fb0c8}
  html[data-theme-resolved="dark"] .case-summary-close{background:#0f172a;border-color:#33445f;color:#dbe6f4}
  html[data-theme-resolved="dark"] .case-summary-fields{background:#0f172a;border-color:#33445f}
  html[data-theme-resolved="dark"] .case-summary-fields dd,
  html[data-theme-resolved="dark"] .case-summary-person-name{color:#e5edf8}
  html[data-theme-resolved="dark"] .case-summary-person{background:#111b30;border-color:#33445f}
  html[data-theme-resolved="dark"] .case-summary-person-role{color:#93c5fd}
  html[data-theme-resolved="dark"] .case-summary-person-meta{color:#aebdd2}
  html[data-theme-resolved="dark"] .case-summary-copychip{background:#0f172a;border-color:#33445f;color:#dbe6f4}
  html[data-theme-resolved="dark"] .case-summary-copychip:hover{background:#17243b;border-color:#4e6688;color:#bfdbfe}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .section-block{
    background:linear-gradient(180deg,rgba(15,23,42,.98) 0%,rgba(19,29,51,.95) 100%);
    border-color:#2f3d56;
    box-shadow:0 8px 18px rgba(2,6,23,.24);
  }
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .summary-stack{
    background:linear-gradient(180deg,rgba(15,23,42,.98) 0%,rgba(19,29,51,.95) 100%);
    border-color:#2f3d56;
    box-shadow:0 8px 18px rgba(2,6,23,.24);
  }
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .summary-stack{border-color:#7966a1;box-shadow:inset 4px 0 0 #8b72bb,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .general-block-ident{border-color:#4778a9;box-shadow:inset 4px 0 0 #5590c8,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .general-block-ubicacion{border-color:#427c61;box-shadow:inset 4px 0 0 #4d9673,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .general-block-fechas{border-color:#8a713f;box-shadow:inset 4px 0 0 #a48647,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .general-block-autoridades{border-color:#5c6997;box-shadow:inset 4px 0 0 #6f7db0,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .general-block-comunicacion{border-color:#417986;box-shadow:inset 4px 0 0 #4c929f,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .general-block-carpeta{border-color:#865d76;box-shadow:inset 4px 0 0 #a06d8d,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] [data-edit-view="general-accidente"] > .general-block-descripcion{border-color:#59677b;box-shadow:inset 4px 0 0 #6b7a91,0 8px 18px rgba(2,6,23,.24)}
  html[data-theme-resolved="dark"] .summary-pill,
  html[data-theme-resolved="dark"] .data-card,
  html[data-theme-resolved="dark"] .line-card,
  html[data-theme-resolved="dark"] .field-card,
  html[data-theme-resolved="dark"] .general-edit-card,
  html[data-theme-resolved="dark"] .module-card,
  html[data-theme-resolved="dark"] .summary-subcard,
  html[data-theme-resolved="dark"] .inner-panel,
  html[data-theme-resolved="dark"] .record-card,
  html[data-theme-resolved="dark"] .itp-builder,
  html[data-theme-resolved="dark"] .inline-workbench{
    background:#111b30;
    border-color:#2a3852;
    color:var(--ink);
  }
  html[data-theme-resolved="dark"] .data-card.highlight{
    background:linear-gradient(180deg,#2b2412 0%,#3a2f14 100%);
    border-color:#d6b44c;
  }
  html[data-theme-resolved="dark"] .quick-status-select,
  html[data-theme-resolved="dark"] .module-status-select,
  html[data-theme-resolved="dark"] .edit-control,
  html[data-theme-resolved="dark"] .diligencia-status-select,
  html[data-theme-resolved="dark"] .diligencia-inline-box,
  html[data-theme-resolved="dark"] .general-checkbox,
  html[data-theme-resolved="dark"] .copy-name-btn,
  html[data-theme-resolved="dark"] .quick-pill-btn,
  html[data-theme-resolved="dark"] .module-toggle-btn,
  html[data-theme-resolved="dark"] .chip-role,
  html[data-theme-resolved="dark"] .chip-status,
  html[data-theme-resolved="dark"] .chip-simple{
    background:#0f172a;
    color:var(--ink);
    border-color:#32415a;
  }
  html[data-theme-resolved="dark"] .diligencia-list-row{background:linear-gradient(135deg,#111b30 0%,#10192b 72%,#19152e 100%);border-color:#2f3d58;box-shadow:0 7px 18px rgba(2,6,23,.22)}
  html[data-theme-resolved="dark"] .diligencia-list-row:hover{border-color:#6557a3;box-shadow:0 12px 26px rgba(2,6,23,.34)}
  html[data-theme-resolved="dark"] .diligencia-list-title{color:#e5edf8}
  html[data-theme-resolved="dark"] .diligencia-list-title::before{background:#a78bfa;box-shadow:0 0 0 4px rgba(167,139,250,.12)}
  html[data-theme-resolved="dark"] .diligencia-list-summary{color:#a8b5c8}
  html[data-theme-resolved="dark"] .diligencia-list-date{background:#172238;color:#93a2b8}
  html[data-theme-resolved="dark"] .diligencia-list-actions .btn-shell:not(.danger){background:#121d31;border-color:#344763;color:#bfdbfe}
  html[data-theme-resolved="dark"] .diligencia-list-actions .btn-shell.danger{background:#35191f;border-color:#6f2934;color:#fecaca}
  html[data-theme-resolved="dark"] .quick-pill-btn.download{
    background:linear-gradient(180deg,#2e1065 0%,#4c1d95 100%);
    border-color:#c084fc;
    box-shadow:0 0 0 1px rgba(192,132,252,.35),0 0 18px rgba(192,132,252,.45),0 10px 22px rgba(88,28,135,.35);
    color:#f5d0fe;
    text-shadow:0 0 12px rgba(245,208,254,.32);
  }
  html[data-theme-resolved="dark"] .quick-pill-btn.download:hover{
    background:linear-gradient(180deg,#4c1d95 0%,#6b21a8 100%);
    border-color:#e879f9;
    box-shadow:0 0 0 1px rgba(232,121,249,.42),0 0 24px rgba(232,121,249,.48),0 12px 24px rgba(88,28,135,.42);
    color:#fff;
  }
  html[data-theme-resolved="dark"] .tabs-header .nav-link,
  html[data-theme-resolved="dark"] .participant-tabs .nav-link,
  html[data-theme-resolved="dark"] .inner-tabs .nav-link{
    background:#152036;
    color:#c4d2e7;
    border-color:#31415c;
  }
  html[data-theme-resolved="dark"] .tabs-header .nav-link.active,
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.active,
  html[data-theme-resolved="dark"] .inner-tabs .nav-link.active{
    background:linear-gradient(180deg,#3a3115 0%,#5a4a1d 100%);
    border-color:#d6b44c;
    color:#fff2bf;
    box-shadow:0 10px 22px rgba(240,198,84,.14), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .inner-tabs{border-bottom-color:#2a3852}
  html[data-theme-resolved="dark"] .inner-tabs .nav-link{
    background:linear-gradient(180deg,#17243b 0%,#111b30 100%);
    border-color:#344763;
    color:#c8d5e8;
    box-shadow:0 8px 18px rgba(2,6,23,.24),inset 0 1px 0 rgba(255,255,255,.035);
  }
  html[data-theme-resolved="dark"] .inner-tabs .nav-link.active{
    background:linear-gradient(135deg,#18345a 0%,#214c80 100%);
    border-color:#60a5fa;
    color:#eff6ff;
    box-shadow:0 12px 24px rgba(2,6,23,.34),inset 0 0 0 1px rgba(255,255,255,.04);
  }
  html[data-theme-resolved="dark"] .inner-panel{
    background:linear-gradient(180deg,#111b30 0%,#0f192b 100%);
    border-color:#49698d;
    box-shadow:inset 4px 0 0 #4d78a8,0 10px 24px rgba(2,6,23,.28);
  }
  html[data-theme-resolved="dark"] .tab-panel.driver-panel .inner-panel{border-color:#3f8064;box-shadow:inset 4px 0 0 #4b9c76,0 10px 24px rgba(2,6,23,.28)}
  html[data-theme-resolved="dark"] .tab-panel.herido-panel .inner-panel{border-color:#88713d;box-shadow:inset 4px 0 0 #a48647,0 10px 24px rgba(2,6,23,.28)}
  html[data-theme-resolved="dark"] .tab-panel.occiso-panel .inner-panel{border-color:#8b4b53;box-shadow:inset 4px 0 0 #aa5864,0 10px 24px rgba(2,6,23,.28)}
  html[data-theme-resolved="dark"] .tab-panel.policial-panel .inner-panel{border-color:#2f6d88;box-shadow:inset 4px 0 0 #3283aa,0 10px 24px rgba(2,6,23,.28)}
  html[data-theme-resolved="dark"] .tab-panel.propietario-panel .inner-panel{border-color:#555b9e;box-shadow:inset 4px 0 0 #6971c9,0 10px 24px rgba(2,6,23,.28)}
  html[data-theme-resolved="dark"] .tab-panel.familiar-panel .inner-panel{border-color:#704798;box-shadow:inset 4px 0 0 #8d5fc0,0 10px 24px rgba(2,6,23,.28)}
  html[data-theme-resolved="dark"] .tab-panel.abogados-panel .inner-panel{border-color:#806d3b;box-shadow:inset 4px 0 0 #a48948,0 10px 24px rgba(2,6,23,.28)}
  html[data-theme-resolved="dark"] .tabs-header .nav-link.tab-driver.active,
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.tab-driver.active{
    background:linear-gradient(180deg,#12342e 0%,#165247 100%);
    border-color:#2dd4bf;
    color:#d1fae5;
    box-shadow:0 10px 22px rgba(45,212,191,.14), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .tabs-header .nav-link.tab-herido.active,
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.tab-herido.active{
    background:linear-gradient(180deg,#4d3d12 0%,#6e5618 100%);
    border-color:#f0c654;
    color:#fff4c7;
    box-shadow:0 10px 22px rgba(240,198,84,.16), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .tabs-header .nav-link.tab-occiso.active,
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.tab-occiso.active{
    background:linear-gradient(180deg,#4a1818 0%,#681f1f 100%);
    border-color:#f87171;
    color:#ffe2e2;
    box-shadow:0 10px 22px rgba(248,113,113,.16), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.tab-policial.active{
    background:linear-gradient(135deg,#123b5a 0%,#15567d 100%);
    border-color:#38bdf8;
    color:#e0f2fe;
  }
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.tab-propietario.active{
    background:linear-gradient(135deg,#29265d 0%,#3d3a86 100%);
    border-color:#818cf8;
    color:#eef2ff;
  }
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.tab-familiar.active{
    background:linear-gradient(135deg,#42205e 0%,#642d8c 100%);
    border-color:#c084fc;
    color:#faf5ff;
  }
  html[data-theme-resolved="dark"] .participant-tabs .nav-link.tab-abogados.active{
    background:linear-gradient(135deg,#4b3511 0%,#76551a 100%);
    border-color:#f6c453;
    color:#fff7d6;
  }
  html[data-theme-resolved="dark"] .tab-panel.policial-panel{border-color:#2f6d88;background:linear-gradient(180deg,rgba(17,42,58,.96) 0%,rgba(19,26,38,.95) 100%)}
  html[data-theme-resolved="dark"] .tab-panel.propietario-panel{border-color:#555b9e;background:linear-gradient(180deg,rgba(31,31,68,.96) 0%,rgba(19,26,38,.95) 100%)}
  html[data-theme-resolved="dark"] .tab-panel.familiar-panel{border-color:#704798;background:linear-gradient(180deg,rgba(44,29,66,.96) 0%,rgba(19,26,38,.95) 100%)}
  html[data-theme-resolved="dark"] .tab-panel.abogados-panel{border-color:#806d3b;background:linear-gradient(180deg,rgba(54,44,24,.96) 0%,rgba(19,26,38,.95) 100%)}
  html[data-theme-resolved="dark"] .main-module-panel{
    border-color:color-mix(in srgb,var(--module-accent) 46%,#31415c) !important;
    background:
      linear-gradient(180deg,color-mix(in srgb,var(--module-accent) 18%,#111827) 0%,rgba(15,23,42,.96) 54%,color-mix(in srgb,var(--module-accent) 10%,#111827) 100%) !important;
    box-shadow:
      0 18px 38px rgba(2,6,23,.34),
      0 0 0 1px color-mix(in srgb,var(--module-accent) 16%,transparent) inset,
      0 0 22px color-mix(in srgb,var(--module-accent) 18%,transparent) !important;
  }
  html[data-theme-resolved="dark"] .main-tabs{
    border-bottom-color:#2a3852;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link{
    border-color:#31415c;
    background:linear-gradient(180deg,rgba(20,30,50,.96) 0%,rgba(16,24,39,.98) 100%);
    color:#d4deec;
    box-shadow:0 14px 28px rgba(2,6,23,.28), inset 0 1px 0 rgba(255,255,255,.04);
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link:hover{
    color:#f8fbff;
    border-color:#4b638b;
    box-shadow:0 18px 34px rgba(2,6,23,.34);
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.active{
    color:#f8fbff;
    box-shadow:0 18px 38px rgba(2,6,23,.42), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-itp.active{
    background:linear-gradient(135deg,#103b36 0%,#14554c 52%,#177265 100%);
    color:#e8fffb;
    box-shadow:0 18px 38px rgba(20,184,166,.18), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-datos-generales.active{
    background:linear-gradient(135deg,#273449 0%,#34445d 52%,#475b78 100%);
    color:#f1f5f9;
    box-shadow:0 18px 38px rgba(100,116,139,.20), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-participantes.active{
    background:linear-gradient(135deg,#18335f 0%,#214982 52%,#2f68ad 100%);
    color:#eef6ff;
    box-shadow:0 18px 38px rgba(59,130,246,.20), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-documentos.active{
    background:linear-gradient(135deg,#4b3511 0%,#6d4b15 52%,#95681d 100%);
    color:#fff5d1;
    box-shadow:0 18px 38px rgba(217,119,6,.20), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-diligencias.active,
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-diligencias-pendientes.active{
    background:linear-gradient(135deg,#37205d 0%,#503084 52%,#6d47b3 100%);
    color:#f5eeff;
    box-shadow:0 18px 38px rgba(124,58,237,.20), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-analisis.active{
    background:linear-gradient(135deg,#123b2d 0%,#18553f 52%,#22875e 100%);
    color:#edfff4;
    box-shadow:0 18px 38px rgba(34,197,94,.20), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-componentes-informe.active{
    background:linear-gradient(135deg,#0b3551 0%,#0f5276 52%,#1476a8 100%);
    color:#e8f7ff;
    box-shadow:0 18px 38px rgba(14,165,233,.20), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-resumen-integral.active{
    background:linear-gradient(135deg,#273449 0%,#354562 52%,#4b638b 100%);
    color:#eef4ff;
    box-shadow:0 18px 38px rgba(124,143,184,.20), 0 0 0 1px rgba(255,255,255,.04) inset;
  }
  html[data-theme-resolved="dark"] .tab-panel.driver-panel{
    background:linear-gradient(180deg,rgba(10,44,37,.95) 0%,rgba(15,23,42,.96) 52%,rgba(11,35,31,.96) 100%);
  }
  html[data-theme-resolved="dark"] .tab-panel.herido-panel{
    background:linear-gradient(180deg,rgba(54,42,12,.96) 0%,rgba(15,23,42,.96) 52%,rgba(43,35,13,.96) 100%);
  }
  html[data-theme-resolved="dark"] .tab-panel.occiso-panel{
    background:linear-gradient(180deg,rgba(58,18,18,.96) 0%,rgba(15,23,42,.96) 52%,rgba(48,18,18,.96) 100%);
  }
  html[data-theme-resolved="dark"] .inline-head{
    background:#162238;
    border-bottom-color:#2a3852;
  }
  html[data-theme-resolved="dark"] .inline-head strong{
    color:#b7c7df;
  }
  html[data-theme-resolved="dark"] .inline-frame{
    background:#0b1220;
  }
  html[data-theme-resolved="dark"] .person-title h2,
  html[data-theme-resolved="dark"] .section-title,
  html[data-theme-resolved="dark"] .section-block h3{
    color:#93c5fd;
  }
  html[data-theme-resolved="dark"] .persona-story-block{
    background:linear-gradient(180deg,#2d1418 0%,#241015 100%);
    border-color:#7f1d1d;
    box-shadow:0 16px 30px rgba(2,6,23,.28);
  }
  html[data-theme-resolved="dark"] .vehicle-story-block{
    background:linear-gradient(180deg,#2d1418 0%,#241015 100%);
    border-color:#7f1d1d;
    box-shadow:0 16px 30px rgba(2,6,23,.28);
  }
  html[data-theme-resolved="dark"] .persona-story-block h3.persona-story-title,
  html[data-theme-resolved="dark"] .persona-story-block p.persona-story-text{
    color:#f8fafc !important;
  }
  html[data-theme-resolved="dark"] .vehicle-story-title,
  html[data-theme-resolved="dark"] .vehicle-story-subtitle,
  html[data-theme-resolved="dark"] .vehicle-story-key,
  html[data-theme-resolved="dark"] .vehicle-story-sep,
  html[data-theme-resolved="dark"] .vehicle-story-value{
    color:#fecaca;
  }
  html[data-theme-resolved="dark"] .vehicle-docs-story-title,
  html[data-theme-resolved="dark"] .vehicle-docs-story-text{
    color:#fecaca;
  }
  html[data-theme-resolved="dark"] .license-story-item{
    background:linear-gradient(180deg,#2d1418 0%,#241015 100%);
    border-color:#7f1d1d;
  }
  html[data-theme-resolved="dark"] .dosage-story-item{
    background:linear-gradient(180deg,#2d1418 0%,#241015 100%);
    border-color:#7f1d1d;
  }
  html[data-theme-resolved="dark"] .rml-story-item{
    background:linear-gradient(180deg,#2d1418 0%,#241015 100%);
    border-color:#7f1d1d;
  }
  html[data-theme-resolved="dark"] .occiso-story-item{
    background:linear-gradient(180deg,#2d1418 0%,#241015 100%);
    border-color:#7f1d1d;
  }
  html[data-theme-resolved="dark"] .manifestation-story-item{
    background:linear-gradient(180deg,#2d1418 0%,#241015 100%);
    border-color:#7f1d1d;
  }
  html[data-theme-resolved="dark"] .license-story-title,
  html[data-theme-resolved="dark"] .license-story-text,
  html[data-theme-resolved="dark"] .dosage-story-title,
  html[data-theme-resolved="dark"] .dosage-story-text,
  html[data-theme-resolved="dark"] .rml-story-title,
  html[data-theme-resolved="dark"] .rml-story-text,
  html[data-theme-resolved="dark"] .occiso-story-title,
  html[data-theme-resolved="dark"] .occiso-story-text,
  html[data-theme-resolved="dark"] .occiso-story-section,
  html[data-theme-resolved="dark"] .occiso-story-section h5,
  html[data-theme-resolved="dark"] .occiso-story-section li,
  html[data-theme-resolved="dark"] .occiso-story-section p,
  html[data-theme-resolved="dark"] .manifestation-story-title,
  html[data-theme-resolved="dark"] .manifestation-story-text{
    color:#fecaca;
  }
  html[data-theme-resolved="dark"] .persona-story-name{
    background:rgba(248,113,113,.18);
  }
  html[data-theme-resolved="dark"] .title-wrap h1{
    color:#8ec1ff;
    font-weight:800;
  }
  html[data-theme-resolved="dark"] .case-new-menu{background:#111827;border-color:#334155;box-shadow:0 20px 50px rgba(0,0,0,.46)}
  html[data-theme-resolved="dark"] .case-new-item{color:#dbe7f5}
  html[data-theme-resolved="dark"] .case-new-item:hover{background:#1e3a5f;color:#bfdbfe}
  html[data-theme-resolved="dark"] .case-new-icon{background:#1e3a8a}
  html[data-theme-resolved="dark"] .case-new-item:nth-child(2n) .case-new-icon{background:#14532d}
  html[data-theme-resolved="dark"] .case-new-item small{color:#9fb0c6}
  html[data-theme-resolved="dark"] .case-doc-trigger{border-color:#a78bfa;background:linear-gradient(135deg,#5b21b6,#7c3aed 58%,#8b5cf6);color:#fff}
  html[data-theme-resolved="dark"] .case-manifest-trigger{border-color:#f59e0b;background:linear-gradient(135deg,#92400e,#b45309 58%,#d97706);color:#fff}
  html[data-theme-resolved="dark"] .case-manifest-form label{color:#cbd5e1}
  html[data-theme-resolved="dark"] .case-manifest-form select{background:#0f172a;border-color:#475569;color:#e5edf8}
  html[data-theme-resolved="dark"] .topbar{background:rgba(15,23,42,.82);border-color:#2a3852;box-shadow:0 10px 28px rgba(0,0,0,.28)}
  html[data-theme-resolved="dark"] .accident-case-header{border-color:#2b3b55;background:linear-gradient(135deg,#111b2e 0%,#0f172a 62%,#121e33 100%);box-shadow:0 12px 28px rgba(0,0,0,.25)}html[data-theme-resolved="dark"] .accident-case-block+.accident-case-block{border-left-color:#2b3b55}html[data-theme-resolved="dark"] .accident-case-eyebrow{color:#90a7c3}html[data-theme-resolved="dark"] .accident-case-value,html[data-theme-resolved="dark"] .accident-case-sidpol-label,html[data-theme-resolved="dark"] .accident-case-sidpol{color:#eef5ff}html[data-theme-resolved="dark"] .accident-case-subvalue,html[data-theme-resolved="dark"] .accident-case-station{color:#c4d1e2}html[data-theme-resolved="dark"] .accident-case-station{border-top-color:#33445e}html[data-theme-resolved="dark"] .accident-case-icon{background:#18263d}html[data-theme-resolved="dark"] .accident-case-meta,html[data-theme-resolved="dark"] .accident-case-authority{border-color:#2c3d57;background:rgba(18,29,49,.85)}html[data-theme-resolved="dark"] .accident-case-meta dt,html[data-theme-resolved="dark"] .accident-case-authority strong{color:#9eb1c9}html[data-theme-resolved="dark"] .accident-case-meta dd,html[data-theme-resolved="dark"] .accident-case-authority span{color:#d8e2ef}
  html[data-theme-resolved="dark"] .case-identity-icon{background:#17243a;border-color:#365071}
  html[data-theme-resolved="dark"] .case-identity-copy strong{color:#e5edf8}
  html[data-theme-resolved="dark"] .case-identity-copy span,
  html[data-theme-resolved="dark"] .case-command-label,
  html[data-theme-resolved="dark"] .top-actions-label{color:#91a4bd}
  html[data-theme-resolved="dark"] .top-actions{border-left-color:#334155}
  html[data-theme-resolved="dark"] .top-actions .btn-shell{background:#111827}
  html[data-theme-resolved="dark"] .data-card .value,
  html[data-theme-resolved="dark"] .field-value,
  html[data-theme-resolved="dark"] .diligencia-inline-box div,
  html[data-theme-resolved="dark"] .itp-list,
  html[data-theme-resolved="dark"] .itp-builder-item span{
    color:#d6e0ee;
    font-weight:700;
  }
  html[data-theme-resolved="dark"] #itp .field-value,
  html[data-theme-resolved="dark"] #itp .itp-list,
  html[data-theme-resolved="dark"] #itp .itp-builder-item span{
    color:#b8c4d3;
    font-weight:600;
    line-height:1.42;
  }
  html[data-theme-resolved="dark"] .line-card,
  html[data-theme-resolved="dark"] .person-title p,
  html[data-theme-resolved="dark"] .module-card p,
  html[data-theme-resolved="dark"] .record-card p,
  html[data-theme-resolved="dark"] .diligencia-content{
    color:#9fb1ca;
    font-weight:600;
  }
  html[data-theme-resolved="dark"] .dosage-record-head{border-bottom-color:#334155}
  html[data-theme-resolved="dark"] .dosage-detail dt{color:#9fb1ca}
  html[data-theme-resolved="dark"] .dosage-detail-separator{color:#9fb1ca}
  html[data-theme-resolved="dark"] .dosage-detail dd{color:#e5edf8}
  html[data-theme-resolved="dark"] .record-detail-copy{border-color:#405774;background:linear-gradient(180deg,#1d2b42 0%,#142036 100%);color:#9dc7f5;box-shadow:0 5px 12px rgba(0,0,0,.2)}
  html[data-theme-resolved="dark"] .record-detail-copy:hover{border-color:#60a5fa;background:#1e3a5f;color:#dbeafe}
  html[data-theme-resolved="dark"] .record-detail-copy.is-copied{border-color:#34d399;background:#123b30;color:#a7f3d0}
  html[data-theme-resolved="dark"] .persona-edit-dialog{border-color:#334155;background:#0f172a;box-shadow:0 30px 75px rgba(0,0,0,.55)}
  html[data-theme-resolved="dark"] .persona-edit-head{border-bottom-color:#334155;background:#111b30}
  html[data-theme-resolved="dark"] .persona-edit-head span{color:#94a3b8}
  html[data-theme-resolved="dark"] .persona-edit-head h3{color:#e5edf8}
  html[data-theme-resolved="dark"] .person-title h2,
  html[data-theme-resolved="dark"] .section-title,
  html[data-theme-resolved="dark"] .section-block h3,
  html[data-theme-resolved="dark"] .module-card h4,
  html[data-theme-resolved="dark"] .record-card h5{
    font-weight:800;
  }
  html[data-theme-resolved="dark"] .main-tabs .main-tab-title{
    font-weight:800;
    color:#dce6f5;
  }
  html[data-theme-resolved="dark"] .main-tabs .tab-sub{
    font-weight:700;
    color:#9fb1ca;
    opacity:.72;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link{
    color:#c7d3e2;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link:hover{
    color:#e4edf8;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.active{
    color:#dbe7f5;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-itp.active{
    color:#d9f8f2;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-participantes.active{
    color:#dce9f8;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-documentos.active{
    color:#f6e8bd;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-diligencias.active,
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-diligencias-pendientes.active{
    color:#e8dcf9;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-analisis.active{
    color:#ddfce7;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-componentes-informe.active{
    color:#dff4ff;
  }
  html[data-theme-resolved="dark"] .main-tabs .nav-link.tab-resumen-integral.active{
    color:#e6eefb;
  }
  html[data-theme-resolved="dark"] .tabs-header .nav-link,
  html[data-theme-resolved="dark"] .participant-tabs .nav-link,
  html[data-theme-resolved="dark"] .inner-tabs .nav-link{
    font-weight:700;
  }
  html[data-theme-resolved="dark"] .copy-name-btn,
  html[data-theme-resolved="dark"] .quick-pill-btn,
  html[data-theme-resolved="dark"] .chip-role,
  html[data-theme-resolved="dark"] .chip-status,
  html[data-theme-resolved="dark"] .chip-simple,
  html[data-theme-resolved="dark"] .module-toggle-btn,
  html[data-theme-resolved="dark"] .quick-status-select,
  html[data-theme-resolved="dark"] .module-status-select,
  html[data-theme-resolved="dark"] .diligencia-status-select{
    color:#c9d5e4;
    font-weight:700;
  }
  html[data-theme-resolved="dark"] .field-label,
  html[data-theme-resolved="dark"] .edit-label,
  html[data-theme-resolved="dark"] .general-edit-card label,
  html[data-theme-resolved="dark"] .data-card .label,
  html[data-theme-resolved="dark"] .line-card strong,
  html[data-theme-resolved="dark"] .record-card h5,
  html[data-theme-resolved="dark"] .module-card h4,
  html[data-theme-resolved="dark"] .diligencia-inline-box strong,
  html[data-theme-resolved="dark"] .summary-pill strong{
    color:#f0c654;
  }
  html[data-theme-resolved="dark"] .module-card h4.license-story-title,
  html[data-theme-resolved="dark"] .module-card p.license-story-text,
  html[data-theme-resolved="dark"] .module-card h4.dosage-story-title,
  html[data-theme-resolved="dark"] .module-card p.dosage-story-text,
  html[data-theme-resolved="dark"] .module-card h4.rml-story-title,
  html[data-theme-resolved="dark"] .module-card p.rml-story-text,
  html[data-theme-resolved="dark"] .module-card h4.occiso-story-title,
  html[data-theme-resolved="dark"] .module-card p.occiso-story-text,
  html[data-theme-resolved="dark"] .module-card h4.manifestation-story-title,
  html[data-theme-resolved="dark"] .module-card p.manifestation-story-text{
    color:#fecaca;
  }
  html[data-theme-resolved="dark"] .module-card p,
  html[data-theme-resolved="dark"] .record-card p,
  html[data-theme-resolved="dark"] .person-title p,
  html[data-theme-resolved="dark"] .summary-header p,
  html[data-theme-resolved="dark"] .general-help,
  html[data-theme-resolved="dark"] .general-inline-note,
  html[data-theme-resolved="dark"] .empty-state{
    color:#9fb1ca;
  }
  html[data-theme-resolved="dark"] .summary-empty{
    background:rgba(15,23,42,.74);
    color:#9fb1ca;
  }
  html[data-theme-resolved="dark"] .summary-block-card{
    border-color:color-mix(in srgb,var(--summary-accent) 42%,#2a3852);
    background:linear-gradient(180deg,color-mix(in srgb,var(--summary-accent) 12%,#111827) 0%,#111827 100%);
    box-shadow:0 18px 38px rgba(7,10,20,.42), 0 0 0 1px color-mix(in srgb,var(--summary-accent) 12%,transparent) inset;
  }
  html[data-theme-resolved="dark"] .summary-block-card::before{
    background:linear-gradient(90deg,var(--summary-accent) 0%,color-mix(in srgb,var(--summary-accent) 42%,#fff) 52%,var(--summary-accent) 100%);
  }
  html[data-theme-resolved="dark"] .summary-block-card > header{
    background:linear-gradient(180deg,color-mix(in srgb,var(--summary-accent) 16%,#111827) 0%,rgba(15,23,42,.96) 100%);
    border-bottom-color:color-mix(in srgb,var(--summary-accent) 28%,#2a3852);
  }
  html[data-theme-resolved="dark"] .summary-block-title{
    background:linear-gradient(135deg,#b794ff 0%,#d6c4ff 30%,#e0b648 72%,#f7d97d 100%);
    -webkit-background-clip:text;
    background-clip:text;
    color:transparent;
  }
  html[data-theme-resolved="dark"] .summary-block-card--ut .summary-block-title,
  html[data-theme-resolved="dark"] .summary-block-card--peatones .summary-block-title,
  html[data-theme-resolved="dark"] .summary-block-card--policial .summary-block-title,
  html[data-theme-resolved="dark"] .summary-block-card--familiar .summary-block-title,
  html[data-theme-resolved="dark"] .summary-block-card--propietario .summary-block-title,
  html[data-theme-resolved="dark"] .summary-block-card--abogados .summary-block-title,
  html[data-theme-resolved="dark"] .summary-block-card--otros .summary-block-title,
  html[data-theme-resolved="dark"] .summary-block-card--oficios .summary-block-title{
    background:none;
    -webkit-background-clip:initial;
    background-clip:initial;
    color:color-mix(in srgb,var(--summary-accent) 68%,#ffffff);
  }
  html[data-theme-resolved="dark"] .intervention-main-title,
  html[data-theme-resolved="dark"] .intervention-subtitle,
  html[data-theme-resolved="dark"] .intervention-index,
  html[data-theme-resolved="dark"] .intervention-label,
  html[data-theme-resolved="dark"] .intervention-sep,
  html[data-theme-resolved="dark"] .intervention-value,
  html[data-theme-resolved="dark"] .intervention-unit-title,
  html[data-theme-resolved="dark"] .intervention-unit-role,
  html[data-theme-resolved="dark"] .intervention-unit-person{
    color:#f3f4f6 !important;
  }
  html[data-theme-resolved="dark"] .summary-person-name,
  html[data-theme-resolved="dark"] .summary-person-card .summary-person-name,
  html[data-theme-resolved="dark"] .summary-subcard .summary-person-name{
    color:#d9879e !important;
  }
  html[data-theme-resolved="dark"] .summary-oficio-inline{color:#b8c6d8}
  html[data-theme-resolved="dark"] .summary-oficio-inline strong{color:#5eead4}
  html[data-theme-resolved="dark"] .general-checkbox{
    background:#0f172a;
  }
  html[data-theme-resolved="dark"] .edit-control:focus,
  html[data-theme-resolved="dark"] .quick-status-select:focus,
  html[data-theme-resolved="dark"] .module-status-select:focus{
    box-shadow:0 0 0 3px rgba(240,198,84,.18);
  }
  @media (max-width:1200px){
    .page{max-width:1200px}
    .accident-case-header{grid-template-columns:1fr 1fr;min-height:0}
    .accident-case-block{min-height:180px}
    .accident-case-block:nth-child(3){border-left:0;border-top:1px solid #dbe4ef}
    .accident-case-block:nth-child(4){border-top:1px solid #dbe4ef}
    html[data-theme-resolved="dark"] .accident-case-block:nth-child(3),html[data-theme-resolved="dark"] .accident-case-block:nth-child(4){border-top-color:#2b3b55}
    .field-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
  }
  @media (max-width:980px){
    .topbar{grid-template-columns:1fr;align-items:stretch;gap:10px}
    .top-actions{width:100%;max-width:none;justify-content:flex-start;margin-left:0;padding:10px 0 0;border-left:0;border-top:1px solid rgba(188,198,216,.62)}
    .top-actions-label{text-align:left}
    html[data-theme-resolved="dark"] .top-actions{border-top-color:#334155}
    .g-3,.g-4,.g-6{grid-column:span 6}
    .ident-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
    [data-edit-view="general-accidente"] > .summary-stack{grid-column:1 / -1}
    [data-edit-view="general-accidente"] > .summary-stack,
    [data-edit-view="general-accidente"] > .section-block{grid-row:auto}
    [data-edit-view="general-accidente"] > .section-block{grid-column:1 / -1 !important}
    [data-edit-view="general-accidente"] > .general-block-fechas .line-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
    .general-edit-card.g-3,.general-edit-card.g-4,.general-edit-card.g-6,.general-edit-card.g-9{grid-column:span 6}
    .line-grid{grid-template-columns:1fr}
    .field-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
    .person-primary-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}
    .vehicle-summary-block-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
    .general-grid{gap:5px}
    .diligencia-list-body{grid-template-columns:minmax(110px,160px) minmax(0,1fr)}
    .diligencia-list-date{grid-column:1/-1}
    .diligencia-card{grid-template-columns:1fr}
    .diligencia-head{grid-template-columns:1fr}
    .diligencia-side{justify-items:start}
    .diligencia-inline-row{grid-template-columns:1fr}
  }
  @media (max-width:720px){
    .accident-case-header{grid-template-columns:1fr;min-height:0}.accident-case-block{min-height:0;padding:14px}.accident-case-block+.accident-case-block{border-left:0;border-top:1px solid #dbe4ef}.accident-case-sidpol{font-size:30px}html[data-theme-resolved="dark"] .accident-case-block+.accident-case-block{border-top-color:#2b3b55}
    .page{padding:0 8px 16px}
    .topbar{margin-bottom:8px}
    .title-wrap{grid-template-columns:1fr}
    .case-identity-row{align-items:flex-start;flex-wrap:wrap}
    .sidpol-summary-trigger{margin-left:43px}
    .case-command-label{margin-top:4px}
    .top-actions{gap:6px}
    .btn-shell{padding:6px 8px;font-size:11px}
    .panel,.tab-panel{padding:8px}
    .analysis-compare-modal{padding:8px}.analysis-compare-dialog{max-height:calc(100vh - 16px);border-radius:14px}.analysis-compare-grid{grid-template-columns:1fr}.analysis-compare-side + .analysis-compare-side{border-left:0;border-top:1px solid #dfe6f0}
    .diligencia-list-row{grid-template-columns:1fr}
    .diligencia-list-body{grid-template-columns:1fr;gap:4px}
    .diligencia-list-date{grid-column:auto}
    .diligencia-status-select{grid-column:1;justify-self:start}
    .diligencia-list-actions{grid-column:1;justify-self:start}
    .summary-pill{grid-template-columns:118px 10px minmax(0,1fr);padding:8px 9px;font-size:12px}
    .summary-pill strong{margin-bottom:0}
    .g-3,.g-4,.g-6,.g-12{grid-column:span 12}
    .ident-grid{grid-template-columns:1fr}
    [data-edit-view="general-accidente"]{gap:7px}
    [data-edit-view="general-accidente"] > .section-block{padding:7px}
    [data-edit-view="general-accidente"] > .general-block-fechas .line-grid{grid-template-columns:1fr}
    .general-edit-card.g-3,.general-edit-card.g-4,.general-edit-card.g-6,.general-edit-card.g-9,.general-edit-card.g-12{grid-column:span 12}
    .field-grid{grid-template-columns:1fr}
    .person-primary-grid{grid-template-columns:1fr!important}
    .participation-detail-grid{grid-template-columns:1fr}
    .vehicle-summary-block-grid,.vehicle-summary-grid,.vehicle-combined-grid{grid-template-columns:1fr}
    .participant-registry-record .dosage-detail{grid-template-columns:118px 10px minmax(0,1fr)}
    .dosage-detail{grid-template-columns:118px 10px minmax(0,1fr)}
    .analysis-two-cols{grid-template-columns:1fr}
    .analysis-preview{grid-template-columns:1fr}
    .analysis-inline-stage{height:280px}
    .general-checkbox-grid{grid-template-columns:1fr}
    .field-card.span-2{grid-column:span 1}
    .editable-toolbar{align-items:flex-start}
    .persona-edit-modal:not([hidden]){padding:8px}
    .persona-edit-dialog{max-height:calc(100vh - 16px);border-radius:13px}
    .persona-edit-head{align-items:flex-start;flex-direction:column;padding:11px 12px}
    .persona-edit-body{padding:10px}
    .person-title h2{font-size:16px}
    .tabs-header .nav-link{padding:6px 8px;font-size:11px}
    .tabs-header .tab-sub{font-size:9px}
    .main-tabs{gap:8px;padding:6px 2px 10px}
    .main-tabs .nav-link{min-width:128px;padding:11px 14px 14px;border-radius:14px}
    .main-tabs .main-tab-title{font-size:14px}
    .main-tabs .tab-sub{font-size:10px}
    .participant-tabs .nav-link{padding:7px 9px 13px;font-size:11px}
    .participant-tabs .tab-sub{font-size:9px}
    .inner-tabs .nav-link{padding:5px 7px;font-size:10px}
    .inline-frame{height:460px}
    .data-card{min-height:auto}
    .diligencia-content-row{flex-direction:column;align-items:stretch}
    .diligencia-actions{justify-content:flex-start}
    .diligencia-side{justify-items:start}
    .persona-story-block{padding:12px}
    .persona-story-block h3.persona-story-title{font-size:14px !important}
    .persona-story-block p.persona-story-text{font-size:14px !important}
    .vehicle-story-block{padding:12px}
    .vehicle-story-title{font-size:14px}
    .vehicle-story-subtitle{font-size:14px}
    .intervention-main-title{font-size:16px}
    .intervention-subtitle{font-size:15px}
    .intervention-row{grid-template-columns:40px minmax(140px,1fr) 16px minmax(0,1.2fr);gap:6px}
    .intervention-index,.intervention-label,.intervention-sep,.intervention-value,.intervention-unit-title,.intervention-unit-role,.intervention-unit-person{font-size:13px}
    .vehicle-story-row{grid-template-columns:minmax(110px,1fr) 14px minmax(0,1fr);gap:6px}
    .vehicle-story-key,.vehicle-story-sep,.vehicle-story-value{font-size:14px}
    .vehicle-docs-story-title,.vehicle-docs-story-text{font-size:14px}
  }
  @media (max-width:440px){
    .accident-case-ident{grid-template-columns:46px minmax(0,1fr);gap:10px}
    .accident-case-icon--record{width:46px;height:46px}.accident-case-icon--record svg{width:27px;height:27px}
    .accident-case-item{grid-template-columns:36px minmax(0,1fr);gap:9px}.accident-case-icon{width:36px;height:36px}.accident-case-icon svg{width:22px;height:22px}
    .accident-case-sidpol{font-size:26px}
    .accident-case-meta,.accident-case-authority{grid-template-columns:minmax(92px,.72fr) 7px minmax(0,1.28fr);padding:8px;font-size:10px}
  }
  @media (prefers-reduced-motion: reduce){
    .tab-panel.driver-panel::before{animation:none}
  }
.received-table-scroll{width:100%;max-height:70vh;overflow:auto;border:1px solid var(--border,#cdd9eb);border-radius:8px;background:var(--panel,#fff)}
.received-table{width:100%;min-width:800px;table-layout:fixed;border-collapse:separate;border-spacing:0;font-size:11px;line-height:1.3;font-weight:400;color:inherit}
.received-table-caption{text-align:left;padding:7px 8px;font-size:11px;font-weight:650}
.received-table th,.received-table td{padding:6px 7px;text-align:left;vertical-align:top;border-right:1px solid var(--border,#d8e2ee);border-bottom:1px solid var(--border,#d8e2ee);overflow-wrap:anywhere}
.received-table th{position:sticky;top:0;z-index:1;background:var(--panel,#f0f5fc);font-size:10px;font-weight:700;box-shadow:0 1px 0 var(--border,#d8e2ee)}
.received-table tbody tr:nth-child(even){background:rgba(120,150,190,.06)}
.received-table tbody tr:hover{background:rgba(15,159,145,.08)}
.received-table tr[hidden]{display:none}
.received-table th:nth-child(1){width:8%}.received-table th:nth-child(2){width:16%}.received-table th:nth-child(3){width:10%}.received-table th:nth-child(4){width:17%}.received-table th:nth-child(5){width:26%}.received-table th:nth-child(6){width:6%}.received-table th:nth-child(7){width:4%}.received-table th:nth-child(8){width:13%}
.received-annex-trigger{border:1px solid #b9cfe4;border-radius:9px;padding:5px 8px;background:#edf6ff;color:#285783;font:inherit;cursor:pointer;white-space:nowrap}
.received-annex-trigger:focus-visible{outline:2px solid #438ac6;outline-offset:3px}
.received-annex-popover{position:fixed;inset:auto;margin:0;width:min(340px,calc(100vw - 24px));max-height:300px;overflow:auto;box-sizing:border-box;padding:15px;border:1px solid #c4d5e5;border-radius:16px;background:#f9fcfff5;color:#263e58;box-shadow:0 14px 40px #173c6233;backdrop-filter:blur(18px);font:13px/1.5 system-ui}
.received-annex-popover ol{padding-left:20px;margin:8px 0 0}.received-annex-popover li+li{margin-top:8px}.received-annex-popover li{overflow-wrap:anywhere}
.received-table .received-document{font-weight:600;overflow-wrap:anywhere}
.received-table .received-content-toggle{display:block;width:100%;min-height:0;margin:0;padding:0;border:0;border-radius:4px;background:transparent;box-shadow:none;color:inherit;font:inherit;line-height:inherit;letter-spacing:normal;text-transform:none;text-align:left;cursor:pointer;white-space:normal}
.received-table .received-content-text{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:4;overflow:hidden}
.received-table .received-content-toggle[aria-expanded="true"] .received-content-text{display:block;overflow:visible;-webkit-line-clamp:unset}
.received-table .received-content-toggle:hover{background:rgba(70,120,170,.06);transform:none;color:inherit}
.received-table .received-content-toggle:focus-visible{outline:2px solid #438ac6;outline-offset:3px}

.received-table .received-date{white-space:nowrap;font-size:10px}
.received-table .chip-simple{padding:2px 5px;font-size:10px;line-height:1.2;font-weight:600;white-space:normal}
.received-table .received-actions{display:flex;flex-wrap:wrap;gap:4px;margin:0}
.received-table .received-actions .btn-shell{min-height:0;padding:4px 5px;border-radius:5px;font-size:10px;line-height:1.2;font-weight:600;white-space:normal;box-shadow:none}
.received-table th:last-child,.received-table td:last-child{border-right:0}
.received-table .received-status-cell{text-align:center;vertical-align:middle}
.received-table .received-status-dot{display:inline-block;width:10px;height:10px;border-radius:50%;background:#eab308;border:1px solid rgba(0,0,0,.15)}
.received-table .received-status-dot.chip-status-ok{background:#22c55e}
.received-table .received-status-dot.chip-testigo{background:#f97316}
.received-table .received-status-dot:focus-visible{outline:2px solid currentColor;outline-offset:3px}
.diligencia-table{min-width:760px}
.diligencia-table th:nth-child(1){width:6%}.diligencia-table th:nth-child(2){width:9%}.diligencia-table th:nth-child(3){width:12%}.diligencia-table th:nth-child(4){width:11%}.diligencia-table th:nth-child(5){width:15%}.diligencia-table th:nth-child(6){width:33%}.diligencia-table th:nth-child(7){width:14%}
.diligencia-table-status{max-width:100%;border:1px solid transparent;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;padding:3px 6px;border-radius:999px;font-size:10px;font-weight:600;line-height:1.2}.diligencia-table-status.is-done{background:#e8faf0;color:#137347}.diligencia-table-status.is-progress{background:#fff4d6;color:#8a5b00}.diligencia-table-status.is-pending{background:#fee2e2;color:#b91c1c}
.diligencia-table .diligencia-list-row{display:table-row;position:static;isolation:auto;padding:0;border:0;border-radius:0;background:transparent;box-shadow:none;overflow:visible;transition:none}
.diligencia-table .diligencia-list-row::before,.diligencia-table .diligencia-list-title::before{display:none}
.diligencia-table .diligencia-list-row:hover{transform:none;box-shadow:none;background:rgba(15,159,145,.08)}
.diligencia-table .diligencia-list-title,.diligencia-table .diligencia-list-summary{position:static;color:inherit;font-size:11px;line-height:1.4;font-weight:400}
.diligencia-table .diligencia-check-cell{text-align:center;vertical-align:middle}.diligencia-table .diligencia-completed{display:inline-flex;margin:0;padding:0}.diligencia-table .diligencia-completed input{width:14px;height:14px;margin:0;accent-color:#16a34a;cursor:pointer}
.diligencia-table .diligencia-created{font-size:10px}
.diligencia-table .diligencia-list-actions{display:flex;flex-wrap:wrap;gap:4px;white-space:normal}
.diligencia-table .diligencia-list-actions .btn-shell{min-height:0;padding:4px 6px;border-radius:5px;font-size:10px;line-height:1.2;box-shadow:none}
.diligencia-completar-modal{width:min(480px,94vw);padding:20px;border:1px solid var(--line,#d8e2ee);border-radius:14px;background:var(--card,#fff);color:var(--ink,#172033);box-shadow:0 24px 70px rgba(15,23,42,.2)}.diligencia-completar-modal::backdrop{background:rgba(15,23,42,.4);backdrop-filter:blur(3px)}.completion-head{display:flex;align-items:center;justify-content:space-between;gap:12px}.completion-head h3{margin:0;font-size:17px}.diligencia-completar-modal p{font-size:12px;line-height:1.5;color:var(--muted,#66758a);margin:10px 0 16px}.diligencia-completar-modal label{display:block;font-size:12px;font-weight:700;margin-bottom:6px}.diligencia-completar-modal input{width:100%;padding:10px;border:1px solid var(--line,#d8e2ee);border-radius:8px;background:var(--card,#fff);color:inherit;font:inherit;font-size:13px}.completion-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}
</style>
<link rel="stylesheet" href="assets/css/accidente-header-participantes.css?v=<?= filemtime(__DIR__ . '/assets/css/accidente-header-participantes.css') ?>">
<link rel="stylesheet" href="assets/css/expediente_estado.css">
<link rel="stylesheet" href="assets/css/user_topbar.css">
<link rel="stylesheet" href="assets/css/sidebar-glass.css?v=<?= filemtime(__DIR__ . '/assets/css/sidebar-glass.css') ?>">
<link rel="stylesheet" href="assets/css/expediente-compacto.css?v=<?= filemtime(__DIR__.'/assets/css/expediente-compacto.css') ?>">
<link rel="stylesheet" href="assets/css/itp-glass.css?v=<?= filemtime(__DIR__.'/assets/css/itp-glass.css') ?>">
<script src="assets/js/itp-sections.js?v=<?= filemtime(__DIR__ . '/assets/js/itp-sections.js') ?>" defer></script>
<script src="assets/js/horas-24.js?v=<?= filemtime(__DIR__.'/assets/js/horas-24.js') ?>" defer></script>
<style>.editable-shell [data-edit-view][hidden],.editable-shell .editable-form[hidden]{display:none!important}</style>
</head>
<body class="uiat-case-view">
<?php $uiatSidebarCssPreloaded = true; include __DIR__ . '/sidebar.php'; ?>
<?php $userTopbarSection='Vista del expediente'; include __DIR__ . '/app/Views/user_topbar.php'; ?>
<div class="page case-overview-layout">
  <?php if (!empty($_GET['msg']) && is_string($_GET['msg'])): ?>
    <div role="status" style="grid-column:1/-1;padding:12px;border:1px solid var(--line);border-radius:12px"><?= h($_GET['msg']) ?></div>
  <?php endif; ?>
  <section class="case-mobile-overview" aria-label="Accidente">
    <div class="case-mobile-overview-heading"><h1><?= h($modsConcat ?: 'Accidente de tránsito') ?></h1><span><?= h(fecha_hora_corta_esp($A['fecha_accidente'] ?? null)) ?></span></div>
    <p class="case-mobile-overview-place"><?= fmt(\App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0))) ?></p>
    <dl><div><dt>Distrito</dt><dd><?= h($caseSummaryDistrict ?: '—') ?></dd></div><div><dt>Jurisdicción policial</dt><dd><?= fmt($A['comisaria_nom'] ?? '') ?></dd></div></dl>
  </section>
  <?php if ($caseStatePanel['error'] !== null): ?>
    <div role="alert" style="grid-column:1/-1;padding:14px;border:1px solid #e4b76a;border-radius:12px;background:#fff7e6;color:#704400">
      <strong>No se pudo cargar Estado y colaboración.</strong>
      El resto del expediente puede consultarse. Las acciones de Estado no están disponibles hasta corregir este error.
      <?php if (\App\Support\Access::admin()): ?>
        <details><summary>Detalle del error para el administrador</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?= h($caseStatePanel['error']) ?></pre></details>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  <div class="case-sticky-header">
  <section class="accident-case-header" aria-label="Resumen del accidente">
    <div class="case-header-facts case-header-facts-list">
      <section class="case-registration-block" aria-label="Registro del expediente">
      <dl class="case-facts-topline">
        <div class="case-facts-top-item case-facts-sidpol"><dt><span class="case-fact-icon" aria-hidden="true">🗂️</span><span>SIDPOL</span></dt><dd><button type="button" class="sidpol-summary-trigger js-case-summary-open" aria-controls="case-summary-modal" aria-expanded="false" title="Abrir resumen SIDPOL (Ctrl + Alt + S)"><?= h($caseSummarySidpol !== '' ? $caseSummarySidpol : '—') ?></button></dd></div>
        <div class="case-facts-top-item"><dt><span class="case-fact-icon" aria-hidden="true">📝</span><span>Tipo de registro</span></dt><dd><?= (string) ($A['tipo_registro'] ?? '') === 'Intervencion' ? 'Intervención' : fmt($A['tipo_registro'] ?? '') ?></dd></div>
        <div class="case-facts-top-item"><dt><span class="case-fact-icon" aria-hidden="true">📄</span><span>N° informe policial</span></dt><dd><?= fmt($A['nro_informe_policial'] ?? '') ?></dd></div>
        <div class="case-facts-top-item"><dt><span class="case-fact-icon" aria-hidden="true">📁</span><span>N° folder</span></dt><dd><?= fmt($A['folder'] ?? '') ?></dd></div>
        <div class="case-facts-top-item case-facts-status"><dt><span class="case-fact-icon" aria-hidden="true">🚦</span><span>Estado</span></dt><dd>
        <div class="case-status-switch" role="group" aria-label="Cambiar estado del accidente">
<select hidden tabindex="-1" class="quick-status-select <?= h($caseHeaderStatusClass) ?> js-quick-status" aria-label="Estado del accidente" data-accidente-id="<?= (int) $accidente_id ?>" data-prev="<?= h((string) ($A['estado'] ?? 'Pendiente')) ?>"><?php foreach (['Pendiente', 'Resuelto', 'Con diligencias'] as $estadoOpt): ?><option value="<?= h($estadoOpt) ?>" <?= (string) ($A['estado'] ?? 'Pendiente') === $estadoOpt ? 'selected' : '' ?>><?= h($estadoOpt) ?></option><?php endforeach; ?></select>
          <button type="button" class="case-status-current" data-state="<?= h((string) ($A['estado'] ?? 'Pendiente')) ?>" aria-expanded="false" aria-controls="case-status-options" title="Cambiar estado del accidente"><?= h((string) ($A['estado'] ?? 'Pendiente')) ?></button>
          <div class="case-status-menu" id="case-status-options" hidden>
          <?php foreach (['Pendiente', 'Con diligencias', 'Resuelto'] as $headerStatusOption): ?>
            <button type="button" class="case-status-option" data-case-status="<?= h($headerStatusOption) ?>" aria-pressed="<?= (string) ($A['estado'] ?? 'Pendiente') === $headerStatusOption ? 'true' : 'false' ?>"><?= h($headerStatusOption) ?></button>
          <?php endforeach; ?>
          </div>
        </div>
        <span class="case-status-feedback" role="status" aria-live="polite"></span>
        </dd></div>
      </dl>
      <div class="case-facts-titlebar">
        <button type="button" class="case-facts-edit-chip js-header-view-general"><span aria-hidden="true">👁</span> Ver</button>
        <button type="button" class="case-facts-edit-chip js-header-edit-general" title="Editar datos generales del accidente"><span aria-hidden="true">✎</span> Editar</button>
      </div>
      </section>
      <div class="case-facts-scroll" role="region" aria-label="Lista de datos generales del accidente">
      <section class="case-facts-card case-facts-card--combined">
        <div class="case-facts-combined-grid">
          <div class="case-facts-combined-col case-facts-combined-col--event">
            <h3 class="case-facts-card-title"><span aria-hidden="true">🚘</span>Datos del accidente</h3>
            <dl class="case-facts-rows case-facts-section">
              <div class="case-facts-row case-facts-row--featured"><dt><span class="case-fact-icon" aria-hidden="true">🚗</span><span>Modalidad</span></dt><dd><?= h($modsConcat !== '' ? $modsConcat : '—') ?></dd></div>
              <div class="case-facts-row case-facts-row--featured"><dt><span class="case-fact-icon" aria-hidden="true">📋</span><span>Consecuencias</span></dt><dd><?= h($consConcat !== '' ? $consConcat : '—') ?></dd></div>
            </dl>
          </div>
          <div class="case-facts-combined-col case-facts-combined-col--dates">
            <h3 class="case-facts-card-title"><span aria-hidden="true">📅</span>Fechas y actuaciones</h3>
            <dl class="case-facts-rows case-facts-section">
              <div class="case-facts-row case-facts-row--featured"><dt><span class="case-fact-icon" aria-hidden="true">📅</span><span>Fecha y hora del accidente</span></dt><dd><?= h(fecha_hora_corta_esp($A['fecha_accidente'] ?? null)) ?></dd></div>
              <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">📞</span><span>Fecha de comunicación</span></dt><dd><?= h(fecha_hora_corta_esp($A['fecha_comunicacion'] ?? null)) ?></dd></div>
              <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">🚓</span><span>Fecha de intervención</span></dt><dd><?= h(fecha_hora_corta_esp($A['fecha_intervencion'] ?? null)) ?></dd></div>
            </dl>
          </div>
        </div>
      </section>
      <section class="case-facts-card case-facts-card--location">
        <h3 class="case-facts-card-title"><span aria-hidden="true">📍</span>Lugar y jurisdicción</h3>
        <dl class="case-facts-rows case-facts-section case-facts-section--location">
        <?php
          $mapsTargetUrl = $googleMapsUrl !== '' ? $googleMapsUrl : (!empty($A['lugar']) ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim((string) ($A['lugar'] ?? '') . ' ' . $ubicacion)) : '');
        ?>
        <div class="case-facts-row case-facts-row--featured case-facts-row--place"><dt><span class="case-fact-icon" aria-hidden="true">📍</span><span>Lugar</span><?php if ($mapsTargetUrl !== ''): ?><a href="<?= h($mapsTargetUrl) ?>" target="_blank" rel="noopener" class="case-maps-pill" title="Ver en Google Maps"><span>Ver en Maps</span> <span aria-hidden="true">↗</span></a><?php endif; ?></dt><dd><?= fmt(\App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['id'] ?? 0))) ?></dd></div>
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">🗺️</span><span>Ubicación</span></dt><dd><?= $ubicacion !== '' ? h($ubicacion) : '—' ?></dd></div>
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">🏢</span><span>Jurisdicción</span></dt><dd><?= fmt($A['comisaria_nom'] ?? '') ?></dd></div>
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">📌</span><span>Referencia</span></dt><dd><?= fmt($A['referencia'] ?? '') ?></dd></div>
        <div class="case-facts-row case-facts-row--featured"><dt><span class="case-fact-icon" aria-hidden="true">🧭</span><span>Sentido / dirección</span></dt><dd><?= fmt($A['sentido'] ?? '') ?></dd></div>
      </dl>
      </section>
      <section class="case-facts-card case-facts-card--authority">
        <h3 class="case-facts-card-title"><span aria-hidden="true">⚖️</span>Información fiscal</h3>
        <dl class="case-facts-rows case-facts-section case-facts-section--authority">
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">⚖️</span><span>Fiscalía</span></dt><dd><?= fmt($A['fiscalia_nom'] ?? '') ?></dd></div>
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">👨‍⚖️</span><span>Fiscal a cargo</span></dt><dd><?= fmt($A['fiscal_nom'] ?? '') ?></dd></div>
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">📜</span><span>Decreto</span></dt><dd><?= fmt($A['comunicacion_decreto'] ?? '') ?></dd></div>
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">✉️</span><span>Oficio</span></dt><dd><?= fmt($A['comunicacion_oficio'] ?? '') ?></dd></div>
        <div class="case-facts-row case-facts-row--detail"><dt><span class="case-fact-icon" aria-hidden="true">🗂️</span><span>Carpeta fiscal N°</span></dt><dd><?= fmt($A['comunicacion_carpeta_nro'] ?? '') ?></dd></div>
      </dl>
      </section>
      </div>
    </div>
    <?php include __DIR__ . '/partials/accidente_header_participantes.php'; ?>
  </section>
  </div>

  <dialog class="case-summary-modal" id="case-summary-modal" aria-labelledby="case-summary-title" hidden>
    <div class="case-summary-dialog">
      <div class="case-summary-head">
        <div>
          <h2 id="case-summary-title">Resumen SIDPOL <?= h($caseSummarySidpol !== '' ? $caseSummarySidpol : '—') ?></h2>
          <p>Accidente #<?= (int) $accidente_id ?> · <?= count($caseSummaryParticipantRows) ?> persona(s)</p>
        </div>
        <button type="button" class="case-summary-close js-case-summary-close">Cerrar</button>
      </div>
      <div class="case-summary-body">
        <dl class="case-summary-fields">
          <dt>Modalidad</dt><dd><?= h(join_con_y_text($modalidades) ?: '—') ?></dd>
          <dt>Consecuencia</dt><dd><?= h(join_con_y_text($consecuencias) ?: '—') ?></dd>
          <dt>F. accidente</dt><dd><?= h($caseSummaryDate) ?></dd>
          <dt>H. accidente</dt><dd><?= h($caseSummaryTime) ?></dd>
          <dt>Lugar</dt><dd><?= h(compact_text((string) (\App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0)))) ?: '—') ?></dd>
          <dt>Distrito</dt><dd><?= h($caseSummaryDistrict !== '' ? $caseSummaryDistrict : '—') ?></dd>
          <dt>Jurisdicción</dt><dd><?= h($caseSummaryJurisdiction !== '' ? $caseSummaryJurisdiction : '—') ?></dd>
        </dl>
        <div class="case-summary-people" aria-label="Personas involucradas">
          <?php if ($caseSummaryParticipantRows === []): ?>
            <div class="case-summary-person">
              <span class="case-summary-person-role">Personas</span>
              <span><span class="case-summary-person-name">Sin involucrados registrados</span></span>
            </div>
          <?php else: ?>
            <?php foreach ($caseSummaryParticipantRows as $summaryPerson): ?>
              <div class="case-summary-person">
                <span class="case-summary-person-role"><?= h((string) $summaryPerson['label']) ?></span>
                <span>
                  <span class="case-summary-person-name"><?= h((string) $summaryPerson['name']) ?></span>
                  <?php if ((string) $summaryPerson['meta'] !== ''): ?>
                    <span class="case-summary-person-meta"><?= h((string) $summaryPerson['meta']) ?></span>
                  <?php endif; ?>
                  <?php if ((string) ($summaryPerson['doc_value'] ?? '') !== '' || ($summaryPerson['plates'] ?? []) !== []): ?>
                    <span class="case-summary-copyline">
                      <?php if ((string) ($summaryPerson['doc_value'] ?? '') !== ''): ?>
                        <button type="button" class="case-summary-copychip js-copy-name" data-copy-text="<?= h((string) $summaryPerson['doc_value']) ?>" title="Copiar <?= h((string) $summaryPerson['doc_label']) ?>">
                          <?= h((string) $summaryPerson['doc_label']) ?> <?= h((string) $summaryPerson['doc_value']) ?>
                        </button>
                      <?php endif; ?>
                      <?php foreach (($summaryPerson['plates'] ?? []) as $summaryPlate): ?>
                        <button type="button" class="case-summary-copychip js-copy-name" data-copy-text="<?= h((string) $summaryPlate) ?>" title="Copiar placa">
                          Placa <?= h((string) $summaryPlate) ?>
                        </button>
                      <?php endforeach; ?>
                    </span>
                  <?php endif; ?>
                </span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </dialog>

  <dialog class="general-details-modal" id="general-details-modal" aria-labelledby="general-details-title">
    <header class="general-details-modal-head"><h2 id="general-details-title">Datos generales del accidente</h2><button type="button" class="btn-shell js-general-modal-close" aria-label="Cerrar datos generales">Cerrar ✕</button></header>
    <div class="general-modal-content">
      <div id="datos-generales">
        <div class="panel main-module-panel main-panel-datos">
          <div class="general-edit-shell" data-edit-shell="general-accidente">
      <div class="editable-toolbar">
        <div class="general-inline-note">Dato general del accidente</div>
        <div class="editable-actions">
          <button type="button" class="btn-shell js-edit-start" data-shell="general-accidente">Editar</button>
          <div class="editable-actions" data-edit-actions="general-accidente" hidden>
            <button type="button" class="btn-shell js-edit-cancel" data-shell="general-accidente">Cancelar</button>
            <button type="submit" class="btn-shell btn-primary" form="accidente-inline-form">Guardar</button>
          </div>
        </div>
      </div>

      <div class="inline-edit-error" id="accidente-inline-error"></div>

      <div class="editable-view" data-edit-view="general-accidente">
        <div class="summary-stack" style="grid-column:1 / span 6;grid-row:2">
          <div class="summary-pill"><strong>Modalidades</strong><span class="summary-sep">:</span><span><?= $modsConcat ?></span></div>
          <div class="summary-pill"><strong>Consecuencias</strong><span class="summary-sep">:</span><span><?= $consConcat ?></span></div>
        </div>

        <div class="section-block general-block-fechas" style="grid-column:1 / span 6;grid-row:3">
          <h2 class="section-title">Fechas</h2>
          <div class="line-grid">
            <div class="line-card"><strong>Accidente</strong><span class="date-sep">:</span><span><?= h(fecha_hora_corta_esp($A['fecha_accidente'] ?? null)) ?></span></div>
            <div class="line-card"><strong>Comunicación</strong><span class="date-sep">:</span><span><?= h(fecha_hora_corta_esp($A['fecha_comunicacion'] ?? null)) ?></span></div>
            <div class="line-card"><strong>Intervención</strong><span class="date-sep">:</span><span><?= h(fecha_hora_corta_esp($A['fecha_intervencion'] ?? null)) ?></span></div>
          </div>
        </div>

        <div class="section-block general-block-ident">
          <h2 class="section-title">Identificación</h2>
          <div class="ident-grid">
            <div class="data-card highlight centered">
              <div class="label">Registro SIDPOL</div>
              <div class="value"><?= fmt($A['registro_sidpol'] ?? '') ?></div>
            </div>
            <div class="data-card centered">
              <div class="label">Comisaría</div>
              <div class="value"><?= fmt($A['comisaria_nom'] ?? '') ?></div>
            </div>
            <div class="data-card centered">
              <div class="label">N° informe policial</div>
              <div class="value"><?= fmt($A['nro_informe_policial'] ?? '') ?></div>
            </div>
            <div class="data-card centered">
              <div class="label">Tipo de registro</div>
              <div class="value"><?= (string) ($A['tipo_registro'] ?? '') === 'Intervencion' ? 'Intervención' : fmt($A['tipo_registro'] ?? '') ?></div>
            </div>
            <div class="data-card centered">
              <div class="label">N° folder</div>
              <div class="value"><?= fmt($A['folder'] ?? '') ?></div>
            </div>
            <?php
              $estadoKey = mb_strtolower(trim((string) ($A['estado'] ?? '')), 'UTF-8');
              $estadoClass = $estadoKey === 'pendiente'
                ? 'status-pendiente'
                : ($estadoKey === 'resuelto'
                    ? 'status-resuelto'
                    : ($estadoKey === 'con diligencias' ? 'status-diligencias' : ''));
            ?>
            <div class="data-card centered">
              <div class="label">Estado</div>
              <select class="quick-status-select value <?= h($estadoClass) ?> js-quick-status" data-accidente-id="<?= (int) $accidente_id ?>" data-prev="<?= h((string) ($A['estado'] ?? 'Pendiente')) ?>">
                <?php foreach (['Pendiente', 'Resuelto', 'Con diligencias'] as $estadoOpt): ?>
                  <option value="<?= h($estadoOpt) ?>" <?= (string) ($A['estado'] ?? 'Pendiente') === $estadoOpt ? 'selected' : '' ?>><?= h($estadoOpt) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>

        <div class="section-block general-block-ubicacion" style="grid-column:7 / span 6;grid-row:2 / span 2;align-self:stretch">
          <h2 class="section-title">Ubicación</h2>
          <div class="general-grid">
            <div class="data-card g-4">
              <div class="label">Lugar</div>
              <div class="value"><?= fmt(\App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0))) ?></div>
            </div>
            <div class="data-card g-4">
              <div class="label">Ubicación</div>
              <div class="value"><?= $ubicacion !== '' ? h($ubicacion) : '—' ?></div>
            </div>
            <div class="data-card g-4">
              <div class="label">Referencia</div>
              <div class="value"><?= fmt($A['referencia'] ?? '') ?></div>
            </div>
            <div class="data-card g-4">
              <div class="label">Google Maps</div>
              <div class="value">
                <?php if ($googleMapsUrl !== ''): ?>
                  <div style="display:grid;gap:6px;justify-items:start">
                    <span><?= h($googleMapsCoords) ?></span>
                    <div class="summary-chipline">
                      <span class="chip-simple"><?= h($mapPointLabel) ?></span>
                      <a class="chip-simple" href="<?= h($googleMapsUrl) ?>" target="_blank" rel="noopener">Ver en Google Maps</a>
                    </div>
                  </div>
                <?php else: ?>
                  —
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="section-block general-block-autoridades">
          <h2 class="section-title">Autoridades</h2>
          <div class="general-grid">
            <div class="data-card g-6">
              <div class="label">Fiscalía</div>
              <div class="value"><?= fmt($A['fiscalia_nom'] ?? '') ?></div>
            </div>
            <div class="data-card g-6">
              <div class="label">Fiscal a cargo</div>
              <div class="value"><?= fmt($A['fiscal_nom'] ?? '') ?></div>
            </div>
          </div>
        </div>

        <div class="section-block general-block-comunicacion">
          <h2 class="section-title">Comunicación</h2>
          <div class="general-grid">
            <div class="data-card g-6">
              <div class="label">Comunicante</div>
              <div class="value"><?= fmt($A['comunicante_nombre'] ?? '') ?></div>
            </div>
            <div class="data-card g-6">
              <div class="label">Tel. comunicante</div>
              <div class="value"><?= fmt($A['comunicante_telefono'] ?? '') ?></div>
            </div>
          </div>
        </div>

        <div class="section-block general-block-carpeta">
          <h2 class="section-title">Carpeta Fiscal</h2>
          <div class="general-grid">
            <div class="data-card g-4">
              <div class="label">Decreto</div>
              <div class="value"><?= fmt($A['comunicacion_decreto'] ?? '') ?></div>
            </div>
            <div class="data-card g-4">
              <div class="label">Oficio</div>
              <div class="value"><?= fmt($A['comunicacion_oficio'] ?? '') ?></div>
            </div>
            <div class="data-card g-4">
              <div class="label">Carpeta N°</div>
              <div class="value"><?= fmt($A['comunicacion_carpeta_nro'] ?? '') ?></div>
            </div>
          </div>
        </div>

        <div class="section-block general-block-descripcion">
          <h2 class="section-title">Descripción</h2>
          <div class="general-grid">
            <div class="data-card g-6">
              <div class="label">Sentido / dirección</div>
              <div class="value"><?= fmt($A['sentido'] ?? '') ?></div>
            </div>
            <div class="data-card g-6">
              <div class="label">Secuencia de eventos</div>
              <div class="value"><?= fmt($A['secuencia'] ?? '') ?></div>
            </div>
          </div>
        </div>
      </div>

      <form class="editable-form js-inline-ajax-form js-accidente-inline-form" id="accidente-inline-form" data-shell="general-accidente" data-error="accidente-inline-error" method="post" hidden>
        <input type="hidden" name="action" value="save_accidente_inline">
        <input type="hidden" name="accidente_id" value="<?= (int) $accidente_id ?>">

        <div class="section-block" style="margin-top:0">
          <h2 class="section-title">Clasificación del evento</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-6">
              <label>Modalidades</label><button type="button" class="btn-shell" data-acc-catalog="modalidad">+ Agregar</button>
              <div class="general-checkbox-grid">
                <?php foreach ($modalidadesCatalog as $item): ?>
                  <label class="general-checkbox">
                    <input type="checkbox" name="modalidad_ids[]" value="<?= (int) $item['id'] ?>" <?= in_array((int) $item['id'], $modSel, true) ? 'checked' : '' ?>>
                    <span><?= h((string) $item['nombre']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="general-edit-card g-6">
              <label>Consecuencias</label><button type="button" class="btn-shell" data-acc-catalog="consecuencia">+ Agregar</button>
              <div class="general-checkbox-grid">
                <?php foreach ($consecuenciasCatalog as $item): ?>
                  <label class="general-checkbox">
                    <input type="checkbox" name="consecuencia_ids[]" value="<?= (int) $item['id'] ?>" <?= in_array((int) $item['id'], $conSel, true) ? 'checked' : '' ?>>
                    <span><?= h((string) $item['nombre']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="section-block">
          <h2 class="section-title">Identificación</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-3">
              <label for="acc-registro-sidpol">Registro SIDPOL</label>
              <input class="edit-control" id="acc-registro-sidpol" type="text" name="registro_sidpol" maxlength="50" value="<?= h((string) ($accidenteBase['registro_sidpol'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-comisaria">Comisaría</label>
              <select class="edit-control" id="acc-comisaria" name="comisaria_id" data-current="<?= h((string) ($accidenteBase['comisaria_id'] ?? '')) ?>" <?= empty($comis) ? 'disabled' : '' ?>>
                <option value="">-- Selecciona --</option>
                <?php foreach ($comis as $item): ?>
                  <?php $label = $item['nombre'] . (!empty($item['_fuera']) ? ' (fuera del distrito)' : ''); ?>
                  <option value="<?= (int) $item['id'] ?>" <?= (int) ($accidenteBase['comisaria_id'] ?? 0) === (int) $item['id'] ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="btn-shell" data-acc-catalog="comisaria" aria-label="Nueva comisaría">+ Nueva comisaría</button>
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-nro-informe">N° informe policial</label>
              <input class="edit-control" id="acc-nro-informe" type="text" name="nro_informe_policial" maxlength="40" value="<?= h((string) ($accidenteBase['nro_informe_policial'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-tipo-registro">Tipo de registro</label>
              <?php $tipoRegistroActual = (string) ($accidenteBase['tipo_registro'] ?? ''); ?>
              <select class="edit-control" id="acc-tipo-registro" name="tipo_registro">
                <option value="" <?= $tipoRegistroActual === '' ? 'selected' : '' ?>>-- Selecciona --</option>
                <option value="Carpeta" <?= $tipoRegistroActual === 'Carpeta' ? 'selected' : '' ?>>Carpeta</option>
                <option value="Intervencion" <?= $tipoRegistroActual === 'Intervencion' ? 'selected' : '' ?>>Intervención</option>
              </select>
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-estado">Estado</label>
              <select class="edit-control" id="acc-estado" name="estado">
                <?php foreach (['Pendiente', 'Resuelto', 'Con diligencias'] as $estadoOpt): ?>
                  <option value="<?= h($estadoOpt) ?>" <?= (string) ($accidenteBase['estado'] ?? 'Pendiente') === $estadoOpt ? 'selected' : '' ?>><?= h($estadoOpt) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>

        <div class="section-block">
          <h2 class="section-title">Ubicación</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-6">
              <label for="acc-lugar">Lugar</label>
              <input class="edit-control" id="acc-lugar" type="text" name="lugar" maxlength="200" value="<?= h((string) ($accidenteBase['lugar'] ?? '')) ?>" required>
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-dep">Departamento</label>
              <select class="edit-control" id="acc-dep" name="cod_dep" required>
                <option value="">-- Selecciona --</option>
                <?php foreach ($deps as $item): ?>
                  <option value="<?= h((string) $item['cod_dep']) ?>" <?= (string) ($accidenteBase['cod_dep'] ?? '') === (string) $item['cod_dep'] ? 'selected' : '' ?>><?= h((string) $item['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-prov">Provincia</label>
              <select class="edit-control" id="acc-prov" name="cod_prov" data-current="<?= h((string) ($accidenteBase['cod_prov'] ?? '')) ?>" required>
                <option value="">-- Selecciona --</option>
                <?php foreach ($provs as $item): ?>
                  <option value="<?= h((string) $item['cod_prov']) ?>" <?= (string) ($accidenteBase['cod_prov'] ?? '') === (string) $item['cod_prov'] ? 'selected' : '' ?>><?= h((string) $item['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-dist">Distrito</label>
              <select class="edit-control" id="acc-dist" name="cod_dist" data-current="<?= h((string) ($accidenteBase['cod_dist'] ?? '')) ?>" required>
                <option value="">-- Selecciona --</option>
                <?php foreach ($dists as $item): ?>
                  <option value="<?= h((string) $item['cod_dist']) ?>" <?= (string) ($accidenteBase['cod_dist'] ?? '') === (string) $item['cod_dist'] ? 'selected' : '' ?>><?= h((string) $item['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="general-edit-card g-9">
              <label for="acc-referencia">Referencia</label>
              <input class="edit-control" id="acc-referencia" type="text" name="referencia" maxlength="200" value="<?= h((string) ($accidenteBase['referencia'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-latitud">Latitud</label>
              <input class="edit-control" id="acc-latitud" type="text" name="latitud" value="<?= h((string) ($accidenteBase['latitud'] ?? '')) ?>" placeholder="Ingresa o marca desde el mapa" inputmode="decimal">
            </div>
            <div class="general-edit-card g-3">
              <label for="acc-longitud">Longitud</label>
              <input class="edit-control" id="acc-longitud" type="text" name="longitud" value="<?= h((string) ($accidenteBase['longitud'] ?? '')) ?>" placeholder="Ingresa o marca desde el mapa" inputmode="decimal">
            </div>
            <div class="general-edit-card g-6">
              <label>Georreferencia</label>
              <div class="geo-inline-actions">
                <button type="button" class="btn-shell js-acc-geo-open">Marcar en mapa</button>
                <button type="button" class="btn-shell js-acc-geo-clear">Limpiar punto</button>
                <a class="btn-shell js-acc-geo-external" href="#" target="_blank" rel="noopener">Ver en Google Maps</a>
              </div>
            </div>
            <div class="general-edit-card g-12">
              <label>Estado GPS</label>
              <div class="geo-inline-status js-acc-geo-status">Todavía no hay un punto georreferenciado para este accidente.</div>
            </div>
          </div>
        </div>

        <div class="section-block">
          <h2 class="section-title">Fechas</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-4">
              <label for="acc-fecha-accidente">Fecha y hora del accidente</label>
              <input class="edit-control" id="acc-fecha-accidente" type="datetime-local" name="fecha_accidente" value="<?= h((string) ($accidenteBase['fecha_accidente'] ?? '')) ?>" required>
            </div>
            <div class="general-edit-card g-4">
              <label for="acc-fecha-comunicacion">Comunicación</label>
              <input class="edit-control" id="acc-fecha-comunicacion" type="datetime-local" name="fecha_comunicacion" value="<?= h((string) ($accidenteBase['fecha_comunicacion'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-4">
              <label for="acc-fecha-intervencion">Intervención</label>
              <input class="edit-control" id="acc-fecha-intervencion" type="datetime-local" name="fecha_intervencion" value="<?= h((string) ($accidenteBase['fecha_intervencion'] ?? '')) ?>">
            </div>
          </div>
        </div>

        <div class="section-block">
          <h2 class="section-title">Autoridades</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-4">
              <label for="acc-fiscalia">Fiscalía</label>
              <select class="edit-control" id="acc-fiscalia" name="fiscalia_id">
                <option value="">-- Selecciona --</option>
                <?php foreach ($fiscaliasCatalog as $item): ?>
                  <option value="<?= (int) $item['id'] ?>" <?= (int) ($accidenteBase['fiscalia_id'] ?? 0) === (int) $item['id'] ? 'selected' : '' ?>><?= h((string) $item['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="btn-shell" data-acc-catalog="fiscalia" aria-label="Nueva fiscalía">+ Nueva fiscalía</button>
            </div>
            <div class="general-edit-card g-4">
              <label for="acc-fiscal">Fiscal a cargo</label>
              <select class="edit-control" id="acc-fiscal" name="fiscal_id" data-current="<?= h((string) ($accidenteBase['fiscal_id'] ?? '')) ?>">
                <option value="">-- Selecciona --</option>
                <?php foreach ($fiscalesDeFiscalia as $item): ?>
                  <option value="<?= (int) $item['id'] ?>" <?= (int) ($accidenteBase['fiscal_id'] ?? 0) === (int) $item['id'] ? 'selected' : '' ?>><?= h((string) $item['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="button" class="btn-shell" data-acc-catalog="fiscal" aria-label="Nuevo fiscal">+ Nuevo fiscal</button>
            </div>
            <div class="general-edit-card g-4">
              <label for="acc-fiscal-tel">Tel. fiscal</label>
              <input class="edit-control" id="acc-fiscal-tel" type="text" value="<?= h((string) ($fiscalTelData['telefono'] ?? '')) ?>" readonly>
            </div>
          </div>
        </div>

        <div class="section-block">
          <h2 class="section-title">Comunicación</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-6">
              <label for="acc-comunicante">Comunicante</label>
              <input class="edit-control" id="acc-comunicante" type="text" name="comunicante_nombre" maxlength="120" value="<?= h((string) ($accidenteBase['comunicante_nombre'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-6">
              <label for="acc-comunicante-tel">Tel. comunicante</label>
              <input class="edit-control" id="acc-comunicante-tel" type="text" name="comunicante_telefono" maxlength="20" value="<?= h((string) ($accidenteBase['comunicante_telefono'] ?? '')) ?>">
            </div>
          </div>
        </div>

        <div class="section-block">
          <h2 class="section-title">Carpeta Fiscal</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-4">
              <label for="acc-comunicacion-decreto">Decreto</label>
              <input class="edit-control" id="acc-comunicacion-decreto" type="text" name="comunicacion_decreto" maxlength="120" value="<?= h((string) ($accidenteBase['comunicacion_decreto'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-6">
              <label for="acc-comunicacion-oficio">Oficio</label>
              <input class="edit-control" id="acc-comunicacion-oficio" type="text" name="comunicacion_oficio" maxlength="120" value="<?= h((string) ($accidenteBase['comunicacion_oficio'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-6">
              <label for="acc-comunicacion-carpeta">Carpeta N°</label>
              <input class="edit-control" id="acc-comunicacion-carpeta" type="text" name="comunicacion_carpeta_nro" maxlength="120" value="<?= h((string) ($accidenteBase['comunicacion_carpeta_nro'] ?? '')) ?>">
            </div>
          </div>
        </div>

        <div class="section-block">
          <h2 class="section-title">Descripción</h2>
          <div class="general-edit-grid">
            <div class="general-edit-card g-6">
              <label for="acc-sentido">Sentido / dirección</label>
              <input class="edit-control" id="acc-sentido" type="text" name="sentido" maxlength="100" value="<?= h((string) ($accidenteBase['sentido'] ?? '')) ?>">
            </div>
            <div class="general-edit-card g-6">
              <label for="acc-secuencia">Secuencia de eventos</label>
              <textarea class="edit-control" id="acc-secuencia" name="secuencia" rows="5"><?= h((string) ($accidenteBase['secuencia'] ?? '')) ?></textarea>
            </div>
          </div>
        </div>
      </form>

      <div class="geo-inline-modal" id="accidente-inline-geo-modal" aria-hidden="true">
        <div class="geo-inline-modal-card">
          <div class="geo-inline-modal-head">
            <div>
              <h3 style="margin:0">Ubicación del accidente</h3>
              <div class="geo-inline-modal-sub">Haz clic en el mapa o busca una dirección para fijar las coordenadas del accidente.</div>
            </div>
            <button type="button" class="btn-shell js-acc-geo-close">Cerrar</button>
          </div>
          <div class="geo-inline-toolbar">
            <input class="edit-control js-acc-geo-search" type="text" placeholder="Buscar dirección, avenida, cruce o referencia">
            <select class="edit-control js-acc-geo-map-type">
              <option value="roadmap" selected>Mapa</option>
              <option value="hybrid">Híbrido</option>
              <option value="satellite">Satélite</option>
              <option value="terrain">Relieve</option>
            </select>
          </div>
          <div class="geo-inline-map js-acc-geo-map"></div>
          <div class="geo-inline-coords js-acc-geo-coords">Sin coordenadas seleccionadas.</div>
          <div class="geo-inline-modal-actions">
            <button type="button" class="btn-shell js-acc-geo-cancel">Cancelar</button>
            <button type="button" class="btn-shell btn-primary js-acc-geo-use">Usar estas coordenadas</button>
          </div>
        </div>
      </div>
          </div>
        </div>
      </div>
    </div>

  </dialog>
          <div class="inline-workbench modal-workbench" id="documento-recibido-modal" role="dialog" aria-modal="true" aria-labelledby="documento-recibido-modal-title" hidden>
            <div class="modal-workbench-dialog">
              <div class="inline-head">
                <strong id="documento-recibido-modal-title">Nuevo documento recibido</strong>
                <button type="button" class="btn-shell js-inline-close" data-workbench="documento-recibido-modal" data-frame="documento-recibido-modal-frame" aria-label="Cerrar formulario">Cerrar</button>
              </div>
              <iframe class="inline-frame" id="documento-recibido-modal-frame" src="about:blank" loading="lazy" title="Formulario de documento recibido"></iframe>
            </div>
          </div>

          <div class="inline-workbench modal-workbench" id="itp-modal" role="dialog" aria-modal="true" aria-labelledby="itp-modal-title" hidden>
            <div class="modal-workbench-dialog">
              <div class="inline-head">
                <strong id="itp-modal-title">Nueva ITP</strong>
                <button type="button" class="btn-shell js-inline-close" data-workbench="itp-modal" data-frame="itp-modal-frame" aria-label="Cerrar formulario de ITP">Cerrar</button>
              </div>
              <iframe class="inline-frame" id="itp-modal-frame" src="about:blank" loading="lazy" title="Formulario de inspección técnico policial"></iframe>
            </div>
          </div>

          <div class="inline-workbench modal-workbench" id="oficio-modal" role="dialog" aria-modal="true" aria-labelledby="oficio-modal-title" hidden>
            <div class="modal-workbench-dialog">
              <div class="inline-head">
                <strong id="oficio-modal-title">Oficio</strong>
                <button type="button" class="btn-shell js-inline-close" data-workbench="oficio-modal" data-frame="oficio-modal-frame" aria-label="Cerrar oficio">Cerrar</button>
              </div>
              <iframe class="inline-frame" id="oficio-modal-frame" src="about:blank" loading="lazy" title="Detalle y edición de oficio"></iframe>
            </div>
          </div>

          <div class="inline-workbench modal-workbench" role="dialog" aria-modal="true" aria-labelledby="documentos-workbench-title" id="documentos-workbench" hidden>
            <div class="modal-workbench-dialog">
            <div class="inline-head">
              <strong id="documentos-workbench-title">Formulario</strong>
              <button type="button" class="btn-shell js-inline-close" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame">Cerrar</button>
            </div>
            <iframe class="inline-frame" id="documentos-workbench-frame" src="about:blank" loading="lazy"></iframe>
            </div>
          </div>

  <div class="tabs-shell tabs-shell-main">
    <div class="tabs-header main-tabs nav nav-tabs flex-nowrap" id="accTabs" role="tablist">
      <?php
        $mainTabs = [
            ['id' => 'participantes', 'label' => 'Participantes', 'count' => count($personas) + count($policias) + count($propietarios) + count($familiares) + count($abogados)],
            ['id' => 'itp', 'label' => 'ITP', 'count' => count($itps)],
            ['id' => 'oficios', 'label' => 'Oficios', 'count' => count($oficios)],
            ['id' => 'documentos-recibidos', 'label' => 'Documentos recibidos', 'count' => count($documentosRecibidos)],
            ['id' => 'documentos-actas', 'label' => 'Actas', 'count' => count($actas) + count($actasVisualizacion) + count($actasRecepcionVideo)],
            ['id' => 'diligencias-pendientes', 'label' => 'Diligencias pendientes', 'count' => count($diligencias)],
            ['id' => 'informe-policial', 'label' => 'Informe Policial', 'sub' => 'Secciones'],
            ['id' => 'componentes-informe', 'label' => 'Componentes Informe', 'sub' => 'Descargos Word'],
            ['id' => 'estado', 'label' => 'ESTADO', 'sub' => 'Gestión del expediente'],
            ['id' => 'resumen-integral', 'label' => 'Resumen', 'count' => $summaryBlocksCount],
        ];

        $tabIcons = [
            'estado' => 'M9 5h11 M9 12h11 M9 19h11 M3 5l1 1 2-3 M3 12l1 1 2-3',
            'itp' => 'M9 3h6v4H9z M9 5H6v16h12V5h-3 M9 12h6 M9 16h4',
            'oficios' => 'M14 2H6v20h12V6z M14 2v5h5 M9 12h6 M9 16h6',
            'documentos-recibidos' => 'M3 12v8h18v-8 M12 3v11 M8 10l4 4 4-4 M3 12h4l2 4h6l2-4h4',
            'documentos-actas' => 'M3 7h7l2 2h9v11H3z M3 7V4h7l2 3',
            'diligencias-pendientes' => 'M9 5h11 M9 12h11 M9 19h11 M3 5l1 1 2-3 M3 12l1 1 2-3 M3 19l1 1 2-3',
            'informe-policial' => 'M5 3h14v18H5z M9 7h6 M9 11h6 M9 15h4',
            'unidades-informe' => 'M3 16V9l2-5h14l2 5v7 M3 9h18 M5 16v4 M19 16v4 M6 12h2 M16 12h2',
            'analisis' => 'M4 3v18h17 M8 16v-5 M13 16V7 M18 16v-8',
            'componentes-informe' => 'M5 3h14v18H5z M9 7h6 M9 11h6 M9 15h4',
            'resumen-integral' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
            'participantes' => 'M4 21v-3a8 8 0 0 1 16 0v3 M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8',
        ];
      ?>
      <?php foreach ($mainTabs as $index => $tab): ?>
        <button class="nav-link tab-<?= h((string) $tab['id']) ?> <?= $index === 0 ? 'active' : '' ?>" id="<?= h($tab['id']) ?>-tab" <?= $tab['id'] === 'informe-policial' ? 'aria-expanded="false" aria-controls="informe-policial-tabs"' : '' ?> data-bs-toggle="tab" data-bs-target="#<?= h($tab['id']) ?>" type="button" role="tab">
          <span class="main-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="<?= h($tabIcons[$tab['id']]) ?>"/></svg></span>
          <span class="main-tab-title"><?= h($tab['label']) ?></span>
          <span class="tab-sub" <?= isset($tab['count']) ? 'aria-label="' . (int) $tab['count'] . ' registros"' : '' ?>><?= h((string) ($tab['sub'] ?? (string) $tab['count'])) ?></span>
        </button>
        <?php if ($tab['id'] === 'informe-policial'): ?>
          <div class="report-sidebar-subtabs" id="informe-policial-tabs" role="tablist" aria-label="Secciones del Informe Policial">
            <button class="report-sidebar-subtab active" id="datos-generales-informe-tab" data-bs-target="#datos-generales-informe" type="button" role="tab" aria-controls="datos-generales-informe" aria-selected="true">Datos generales del informe</button>
            <button class="report-sidebar-subtab" id="unidades-informe-tab" data-bs-target="#unidades-informe" type="button" role="tab" aria-controls="unidades-informe" aria-selected="false">Unidades participantes</button>
            <button class="report-sidebar-subtab" id="analisis-tab" data-bs-target="#analisis" type="button" role="tab" aria-controls="analisis" aria-selected="false">Análisis <span class="tab-sub"><?= (int) $analysisTabCount ?></span></button>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <div class="tab-content mt-2">
      <div class="tab-pane fade" id="informe-policial" role="tabpanel" aria-labelledby="informe-policial-tab">
        <div class="tab-panel" data-report-review data-case-id="<?= (int)$accidente_id ?>" data-csrf="<?= h(\App\Support\Access::csrf()) ?>">
          <link rel="stylesheet" href="assets/css/informe-revision.css?v=<?= filemtime(__DIR__.'/assets/css/informe-revision.css') ?>">
          <script src="assets/js/informe-revision.js?v=<?= filemtime(__DIR__.'/assets/js/informe-revision.js') ?>" defer></script>
          <p data-review-message role="status" aria-live="polite"></p>
          <div class="module-actions report-complete-actions" style="justify-content:space-between;gap:16px;align-items:center;margin-bottom:16px">
            <div><strong>Informe Policial completo</strong><p class="small" style="margin:4px 0 0">Datos generales, unidades participantes y análisis, en un solo Word. Guarda los cambios antes de descargar.</p></div>
            <div class="report-complete-buttons" style="display:flex;gap:8px;flex-wrap:wrap">
              <a class="btn-shell" data-full-report-preview aria-haspopup="dialog" href="informe_completo_preview.php?accidente_id=<?= (int)$accidente_id ?>" target="_blank" rel="noopener">Vista previa completa</a>
              <a class="btn-shell btn-primary" data-full-report-download href="word_informe_completo.php?accidente_id=<?= (int)$accidente_id ?>">Descargar informe completo (.docx)</a>
            </div>
          </div>
          <div class="tab-content mt-2">
      <div class="tab-pane fade show active" id="datos-generales-informe" role="tabpanel" aria-labelledby="datos-generales-informe-tab">
        <?php require __DIR__ . '/partials/accidente_datos_generales_informe.php'; ?>
      </div>
      <div class="tab-pane fade" id="unidades-informe" role="tabpanel" aria-labelledby="unidades-informe-tab">
        <?php require __DIR__ . '/partials/accidente_unidades_informe.php'; ?>
      </div>
      <div class="tab-pane fade" id="analisis" role="tabpanel" aria-labelledby="analisis-tab">
        <div class="tab-panel main-module-panel main-panel-analisis">
          <div class="module-actions" style="margin-bottom:8px;">
            <button type="button" class="btn-shell analysis-compare-btn js-analysis-compare-open">Ver cuadro comparativo</button>
          </div>

          <div class="analysis-compare-modal" id="analysis-compare-modal" role="dialog" aria-modal="true" aria-labelledby="analysis-compare-title" hidden>
            <div class="analysis-compare-dialog">
              <div class="analysis-compare-head">
                <div>
                  <h3 id="analysis-compare-title">Cuadro comparativo de daños y lesiones</h3>
                  <p>Accidente #<?= (int) $accidente_id ?> · información registrada en peritajes y documentos del fallecido.</p>
                </div>
                <button type="button" class="btn-shell js-analysis-compare-close">Cerrar</button>
              </div>
              <div class="analysis-compare-grid">
                <section class="analysis-compare-side damage">
                  <div class="analysis-compare-side-head">
                    <span class="analysis-compare-icon">V</span>
                    <div><h4>Daños del peritaje</h4><span><?= count($analysisComparisonDamageRows) ?> peritaje(s) registrado(s)</span></div>
                  </div>
                  <?php if (!$analysisComparisonDamageRows): ?>
                    <div class="summary-empty">No hay peritajes vehiculares registrados para este accidente.</div>
                  <?php else: ?>
                    <div class="analysis-compare-records">
                      <?php foreach ($analysisComparisonDamageRows as $driver): ?>
                        <article class="analysis-compare-record">
                          <h5><?= h((string) ($driver['nombre'] ?? 'Conductor sin nombre')) ?></h5>
                          <div class="analysis-compare-meta">
                            <span><?= h((string) ($driver['vehiculo'] ?? 'Sin vehículo')) ?></span>
                            <span><?= h((string) (($driver['peritaje']['numero_peritaje'] ?? '') !== '' ? ('Peritaje N° ' . $driver['peritaje']['numero_peritaje']) : 'Peritaje sin número')) ?></span>
                          </div>
                          <div class="section-block"><?= render_analysis_peritaje_story((array) ($driver['peritaje'] ?? [])) ?></div>
                        </article>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </section>

                <section class="analysis-compare-side injury">
                  <div class="analysis-compare-side-head">
                    <span class="analysis-compare-icon">P</span>
                    <div><h4>Lesiones de la persona fallecida</h4><span><?= count($analysisFallecidoRows) ?> persona(s) fallecida(s)</span></div>
                  </div>
                  <?php if (!$analysisFallecidoRows): ?>
                    <div class="summary-empty">No hay personas fallecidas registradas para este accidente.</div>
                  <?php else: ?>
                    <div class="analysis-compare-records">
                      <?php foreach ($analysisFallecidoRows as $fallecido): ?>
                        <article class="analysis-compare-record">
                          <h5><?= h((string) ($fallecido['nombre'] ?? 'Persona fallecida sin nombre')) ?></h5>
                          <div class="section-block">
                            <div class="field-label">Lesiones registradas</div>
                            <div class="field-value"><?= ($fallecido['lesiones'] ?? '') !== '' ? render_hyphen_list_html((string) $fallecido['lesiones']) : 'Sin lesiones registradas' ?></div>
                          </div>
                        </article>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </section>
              </div>
            </div>
          </div>

          <div class="inner-tabs nav nav-tabs flex-nowrap" id="analisis-tabs" role="tablist">
            <?php foreach (['descripcion' => '1. Descripción analítica', 'velocidad' => '2. Determinación de velocidad', 'danos-lesiones' => '3. Análisis de daños y lesiones', 'evidencias' => '4. Análisis de evidencias', 'integral' => '5. Análisis integral', 'causalidad' => '6. Causalidad del accidente', 'infracciones' => '7. Infracciones administrativas'] as $analysisKey => $analysisLabel): ?>
            <button class="nav-link <?= $analysisKey === 'velocidad' ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#analisis-<?= h($analysisKey) ?>" type="button" role="tab"><?= h($analysisLabel) ?></button>
            <?php endforeach; ?>
          </div>

          <div class="tab-content mt-2">
            <?php require __DIR__ . '/partials/accidente_analisis_informe.php'; ?>
            <div class="tab-pane fade" id="analisis-danos-lesiones" role="tabpanel">
              <?php
              $section = 'danos-lesiones';
              $title = 'Análisis de daños y lesiones';
              require __DIR__ . '/partials/accidente_analisis_formulario.php';
              ?>
            </div>
          </div>
        </div>
      </div>
          </div>
        </div>
      </div>
      <div class="tab-pane fade" id="estado" role="tabpanel">
        <div class="expediente-state">
          <?php if (isset($_GET['gestion_ok'])) echo '<p role="status">Cambio guardado.</p>'; ?>
          <?= $caseStatePanel['html'] ?>
        </div>
      </div>

      <div class="tab-pane fade" id="resumen-integral" role="tabpanel">
        <div class="tab-panel main-module-panel main-panel-resumen">
          <div class="module-actions" style="margin:0 0 12px;">
            <a class="btn-shell btn-docx" href="exportar_accidente_ia.php?accidente_id=<?= (int) $accidente_id ?>">Paquete IA</a>
            <a class="btn-shell btn-docx" href="exportar_accidente_ia.php?accidente_id=<?= (int) $accidente_id ?>&format=word">Resumen Word IA</a>
          </div>
          <div class="summary-sheet">
            <article class="module-card summary-block-card summary-block-card--intervention">
              <header>
                <div>
                  <h4 class="summary-block-title intervention-main-title">II. DATOS DE LA INTERVENCIÓN</h4>
                  <p class="intervention-subtitle">A. SITUACIÓN</p>
                </div>
              </header>
              <div class="intervention-sheet">
                <?php foreach ($resumenInterventionRows as $row): ?>
                  <div class="intervention-row">
                    <div class="intervention-index"><?= h((string) $row['index']) ?></div>
                    <div class="intervention-label"><?= h((string) $row['label']) ?></div>
                    <div class="intervention-sep">:</div>
                    <div class="intervention-value">
                      <span class="intervention-value-wrap">
                        <span class="intervention-value-main"><?= $row['value_html'] ?? h((string) ($row['value'] ?? '—')) ?></span>
                        <button type="button" class="copy-name-btn copy-inline-btn js-copy-name" data-copy-text="<?= h((string) ($row['copy_text'] ?? ($row['value'] ?? '—'))) ?>" aria-label="Copiar valor" title="Copiar valor">⧉</button>
                      </span>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </article>

            <?php foreach ($summaryUnits as $summaryUnit): ?>
              <?php
                $unitPeople = $summaryUnit['personas'];
                $unitDrivers = array_values(array_filter($unitPeople, static fn(array $row): bool => is_conductor($row)));
                $unitCompanions = array_values(array_filter($unitPeople, static fn(array $row): bool => !is_conductor($row)));
                $unitHeaderSubtitle = summary_unit_card_subtitle($summaryUnit, $unitDrivers, $unitCompanions);
              ?>
              <article class="module-card summary-block-card summary-block-card--ut">
                <header>
                  <div>
                    <h4 class="summary-block-title"><?= h((string) $summaryUnit['ut']) ?></h4>
                    <p><?= h($unitHeaderSubtitle !== '' ? $unitHeaderSubtitle : (count($summaryUnit['vehiculos']) . ' vehículo(s) · ' . count($unitPeople) . ' participante(s)')) ?></p>
                  </div>
                  <div class="module-card-controls">
                    <span class="chip-simple"><?= h((string) $summaryUnit['ut']) ?></span>
                  </div>
                </header>

                <?php foreach ($summaryUnit['vehiculos'] as $vehIndex => $summaryVehicle): ?>
                  <?php
                    $vehTitle = count($summaryUnit['vehiculos']) > 1 ? 'Vehículo ' . summary_letter($vehIndex) : 'Vehículo';
                    $vehDocs = $docVehiculoTodosPorInvolucrado[(int) ($summaryVehicle['inv_vehiculo_id'] ?? 0)] ?? [];
                  ?>
                  <?= render_summary_vehicle_block($summaryVehicle, $vehDocs, $vehTitle, $summaryVehiculoFields, $summaryDocVehiculoSections) ?>
                <?php endforeach; ?>

                <?php if ($unitDrivers !== []): ?>
                  <div class="section-block">
                    <h3>Conductores</h3>
                    <div class="summary-doc-stack">
                      <?php foreach ($unitDrivers as $driverIndex => $summaryPerson): ?>
                        <?php $summaryExtras = $personaExtras[(int) ($summaryPerson['involucrado_id'] ?? 0)] ?? ['lc'=>[],'rml'=>[],'dos'=>[],'man'=>[],'occ'=>[]]; ?>
                        <?= render_summary_person_block(
                            $summaryPerson,
                            $summaryExtras,
                            count($unitDrivers) > 1 ? 'Conductor ' . summary_letter($driverIndex) : 'Conductor',
                            $summaryPersonSections,
                            $summaryLcFields,
                            $summaryRmlFields,
                            $summaryDosajeFields,
                            $summaryManifestacionFields,
                            $summaryOccLevantamientoFields,
                            $summaryOccPericialFields,
                            $summaryOccProtocoloFields,
                            $summaryOccEpicrisisFields
                        ) ?>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endif; ?>

                <?php if ($unitCompanions !== []): ?>
                  <div class="section-block">
                    <h3>Ocupantes / pasajeros</h3>
                    <div class="summary-doc-stack">
                      <?php foreach ($unitCompanions as $companionIndex => $summaryPerson): ?>
                        <?php
                          $summaryExtras = $personaExtras[(int) ($summaryPerson['involucrado_id'] ?? 0)] ?? ['lc'=>[],'rml'=>[],'dos'=>[],'man'=>[],'occ'=>[]];
                          $companionRole = trim((string) ($summaryPerson['rol_nombre'] ?? 'Participante'));
                          $companionTitle = ($companionRole !== '' ? $companionRole : 'Participante') . ' ' . summary_letter($companionIndex);
                        ?>
                        <?= render_summary_person_block(
                            $summaryPerson,
                            $summaryExtras,
                            $companionTitle,
                            $summaryPersonSections,
                            $summaryLcFields,
                            $summaryRmlFields,
                            $summaryDosajeFields,
                            $summaryManifestacionFields,
                            $summaryOccLevantamientoFields,
                            $summaryOccPericialFields,
                            $summaryOccProtocoloFields,
                            $summaryOccEpicrisisFields
                        ) ?>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>

            <?php if ($summaryPeatones !== []): ?>
              <article class="module-card summary-block-card summary-block-card--peatones">
                <header>
                  <div>
                    <h4 class="summary-block-title">Peatones</h4>
                    <p><?= h(count($summaryPeatones)) ?> registro(s) vinculados al accidente.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($summaryPeatones as $peatonIndex => $summaryPerson): ?>
                    <?php $summaryExtras = $personaExtras[(int) ($summaryPerson['involucrado_id'] ?? 0)] ?? ['lc'=>[],'rml'=>[],'dos'=>[],'man'=>[],'occ'=>[]]; ?>
                    <?= render_summary_person_block(
                        $summaryPerson,
                        $summaryExtras,
                        'Peatón ' . summary_letter($peatonIndex),
                        $summaryPersonSections,
                        $summaryLcFields,
                        $summaryRmlFields,
                        $summaryDosajeFields,
                        $summaryManifestacionFields,
                        $summaryOccLevantamientoFields,
                        $summaryOccPericialFields,
                        $summaryOccProtocoloFields,
                        $summaryOccEpicrisisFields
                    ) ?>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>

            <?php if ($summaryPasajerosOcupantesSinUnidad !== []): ?>
              <article class="module-card summary-block-card summary-block-card--otros">
                <header>
                  <div>
                    <h4 class="summary-block-title">Pasajeros / ocupantes sin unidad</h4>
                    <p><?= h(count($summaryPasajerosOcupantesSinUnidad)) ?> registro(s) ilesos, heridos o fallecidos sin UT vinculada.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($summaryPasajerosOcupantesSinUnidad as $passengerIndex => $summaryPerson): ?>
                    <?php
                      $summaryExtras = $personaExtras[(int) ($summaryPerson['involucrado_id'] ?? 0)] ?? ['lc'=>[],'rml'=>[],'dos'=>[],'man'=>[],'occ'=>[]];
                      $passengerRole = trim((string) ($summaryPerson['rol_nombre'] ?? 'Participante'));
                      $passengerTitle = ($passengerRole !== '' ? $passengerRole : 'Pasajero / ocupante') . ' ' . summary_letter($passengerIndex);
                    ?>
                    <?= render_summary_person_block(
                        $summaryPerson,
                        $summaryExtras,
                        $passengerTitle,
                        $summaryPersonSections,
                        $summaryLcFields,
                        $summaryRmlFields,
                        $summaryDosajeFields,
                        $summaryManifestacionFields,
                        $summaryOccLevantamientoFields,
                        $summaryOccPericialFields,
                        $summaryOccProtocoloFields,
                        $summaryOccEpicrisisFields
                    ) ?>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>

            <?php if ($summaryOtrosSinUnidad !== []): ?>
              <article class="module-card summary-block-card summary-block-card--otros">
                <header>
                  <div>
                    <h4 class="summary-block-title">Otros involucrados sin unidad</h4>
                    <p>Personas vinculadas al accidente que no están asociadas a una UT o al bloque de peatones.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($summaryOtrosSinUnidad as $otherIndex => $summaryPerson): ?>
                    <?php $summaryExtras = $personaExtras[(int) ($summaryPerson['involucrado_id'] ?? 0)] ?? ['lc'=>[],'rml'=>[],'dos'=>[],'man'=>[],'occ'=>[]]; ?>
                    <?= render_summary_person_block(
                        $summaryPerson,
                        $summaryExtras,
                        'Involucrado ' . summary_letter($otherIndex),
                        $summaryPersonSections,
                        $summaryLcFields,
                        $summaryRmlFields,
                        $summaryDosajeFields,
                        $summaryManifestacionFields,
                        $summaryOccLevantamientoFields,
                        $summaryOccPericialFields,
                        $summaryOccProtocoloFields,
                        $summaryOccEpicrisisFields
                    ) ?>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>

            <?php if ($policias !== []): ?>
              <article class="module-card summary-block-card summary-block-card--policial">
                <header>
                  <div>
                    <h4 class="summary-block-title">Efectivos policiales</h4>
                    <p><?= h(count($policias)) ?> registro(s) vinculados al accidente.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($policias as $row): ?>
                    <?php
                      $summaryPoliciaPersonaId = (int) ($row['persona_id'] ?? 0);
                      $summaryPoliciaAbogados = summary_records_for_person_ids($abogadosPorPersona, [$summaryPoliciaPersonaId]);
                      $summaryPoliciaManifestaciones = summary_records_for_person_ids($manifestacionesPorPersona, [$summaryPoliciaPersonaId]);
                    ?>
                    <div class="summary-subcard" data-collapsible-card>
                      <div class="summary-header">
                        <div>
                          <h4 class="summary-person-name"><?= h(person_label($row)) ?></h4>
                          <p><?= h(trim((string) (($row['grado_policial'] ?? '-') . ' · CIP ' . ($row['cip'] ?? '-')))) ?></p>
                        </div>
                        <div class="summary-chipline">
                          <span class="chip-simple"><?= h((string) (($row['rol_funcion'] ?? '') !== '' ? $row['rol_funcion'] : 'Sin rol / función')) ?></span>
                          <button type="button" class="module-toggle-btn js-card-toggle" aria-expanded="false" aria-label="Mostrar detalle" title="Mostrar detalle">+</button>
                        </div>
                      </div>
                      <div class="module-card-panel js-card-panel" hidden>
                        <div class="section-block">
                          <?= render_persona_story_block($row, 'Generales de ley') ?>
                        </div>
                        <div class="section-block">
                          <h3>Registro policial</h3>
                          <div class="field-grid"><?= render_field_cards($row, ['grado_policial', 'cip', ['key' => 'dependencia_policial', 'class' => 'span-2'], 'rol_funcion', ['key' => 'observaciones', 'class' => 'span-2']]) ?></div>
                        </div>
                        <?= render_summary_abogado_block($summaryPoliciaAbogados) ?>
                        <?= render_summary_manifestacion_block($summaryPoliciaManifestaciones, $summaryPoliciaAbogados, $summaryManifestacionContext) ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>

            <?php if ($familiares !== []): ?>
              <article class="module-card summary-block-card summary-block-card--familiar">
                <header>
                  <div>
                    <h4 class="summary-block-title">Familiares de fallecidos</h4>
                    <p>Bloque de familiares vinculados a personas fallecidas dentro del accidente.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($familiares as $row): ?>
                    <?php
                      $famRecord = project_prefixed_record($row, 'fam_');
                      $fallRecord = project_prefixed_record($row, 'fall_');
                      $summaryFamiliarPersonaId = (int) ($row['familiar_persona_id'] ?? 0);
                      $summaryFamiliarAbogados = summary_records_for_person_ids($abogadosPorPersona, [$summaryFamiliarPersonaId]);
                      $summaryFamiliarManifestaciones = summary_records_for_person_ids($manifestacionesPorPersona, [$summaryFamiliarPersonaId]);
                    ?>
                    <div class="summary-subcard" data-collapsible-card>
                      <div class="summary-header">
                        <div>
                          <h4 class="summary-person-name"><?= h(person_label($famRecord)) ?></h4>
                          <p>Familiar de <?= h(person_label($fallRecord)) ?></p>
                        </div>
                        <div class="summary-chipline">
                          <span class="chip-simple"><?= h((string) (($row['parentesco'] ?? '') !== '' ? $row['parentesco'] : 'Sin parentesco')) ?></span>
                          <button type="button" class="module-toggle-btn js-card-toggle" aria-expanded="false" aria-label="Mostrar detalle" title="Mostrar detalle">+</button>
                        </div>
                      </div>
                      <div class="module-card-panel js-card-panel" hidden>
                        <div class="section-block">
                          <?= render_persona_story_block($famRecord, 'Generales de ley del familiar') ?>
                        </div>
                        <div class="section-block">
                          <h3>Registro familiar</h3>
                          <div class="field-grid"><?= render_field_cards($row, $summaryFamiliarRecordFields) ?></div>
                        </div>
                        <?= render_summary_abogado_block($summaryFamiliarAbogados) ?>
                        <?= render_summary_manifestacion_block($summaryFamiliarManifestaciones, $summaryFamiliarAbogados, $summaryManifestacionContext) ?>
                        <div class="section-block">
                          <?= render_persona_story_block($fallRecord, 'Generales de ley del fallecido') ?>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>

            <?php if ($propietarios !== []): ?>
              <article class="module-card summary-block-card summary-block-card--propietario">
                <header>
                  <div>
                    <h4 class="summary-block-title">Propietarios de vehículos</h4>
                    <p>Información del propietario natural o jurídico y su representante, según corresponda.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($propietarios as $row): ?>
                    <?php
                      $ownerRecord = project_prefixed_record($row, 'owner_');
                      $repRecord = project_prefixed_record($row, 'rep_');
                      $principalName = (string) ($row['tipo_propietario'] ?? '') === 'NATURAL'
                        ? person_label($ownerRecord)
                        : ((string) ($row['razon_social'] ?? '') !== '' ? (string) $row['razon_social'] : 'Sin razón social');
                      $summaryPropietarioPersonaIds = (string) ($row['tipo_propietario'] ?? '') === 'JURIDICA'
                        ? [(int) ($row['representante_persona_id'] ?? 0), (int) ($row['propietario_persona_id'] ?? 0)]
                        : [(int) ($row['propietario_persona_id'] ?? 0), (int) ($row['representante_persona_id'] ?? 0)];
                      $summaryPropietarioAbogados = summary_records_for_person_ids($abogadosPorPersona, $summaryPropietarioPersonaIds);
                      $summaryPropietarioManifestaciones = summary_records_for_person_ids($manifestacionesPorPersona, $summaryPropietarioPersonaIds);
                    ?>
                    <div class="summary-subcard" data-collapsible-card>
                      <div class="summary-header">
                        <div>
                          <h4 class="summary-person-name"><?= h($principalName) ?></h4>
                          <p><?= h(trim((string) (($row['orden_participacion'] ?? '') . ' · Placa ' . vehiculo_placa_visible((string) ($row['placa'] ?? ''))))) ?></p>
                        </div>
                        <div class="summary-chipline">
                          <span class="chip-simple"><?= h((string) (($row['tipo_propietario'] ?? '') !== '' ? $row['tipo_propietario'] : 'Sin tipo')) ?></span>
                          <button type="button" class="module-toggle-btn js-card-toggle" aria-expanded="false" aria-label="Mostrar detalle" title="Mostrar detalle">+</button>
                        </div>
                      </div>
                      <div class="module-card-panel js-card-panel" hidden>
                      <?php if ((string) ($row['tipo_propietario'] ?? '') === 'NATURAL'): ?>
                        <div class="section-block">
                          <?= render_persona_story_block($ownerRecord, 'Generales de ley del propietario') ?>
                        </div>
                      <?php endif; ?>
                      <?php if (trim((string) ($repRecord['nombres'] ?? '')) !== ''): ?>
                        <div class="section-block">
                          <?= render_persona_story_block($repRecord, 'Generales de ley del representante') ?>
                        </div>
                      <?php endif; ?>
                      <div class="section-block">
                        <h3>Registro propietario</h3>
                        <div class="field-grid"><?= render_field_cards($row, $summaryOwnerRecordFields) ?></div>
                      </div>
                      <?= render_summary_abogado_block($summaryPropietarioAbogados) ?>
                      <?= render_summary_manifestacion_block($summaryPropietarioManifestaciones, $summaryPropietarioAbogados, $summaryManifestacionContext) ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>

            <?php if ($abogados !== []): ?>
              <article class="module-card summary-block-card summary-block-card--abogados">
                <header>
                  <div>
                    <h4 class="summary-block-title">Abogados</h4>
                    <p>Abogados vinculados al accidente y a las personas representadas.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($abogados as $row): ?>
                    <div class="summary-subcard" data-collapsible-card>
                      <div class="summary-header">
                        <div>
                          <h4 class="summary-person-name"><?= h(trim((string) (($row['apellido_paterno'] ?? '') . ' ' . ($row['apellido_materno'] ?? '') . ', ' . ($row['nombres'] ?? '')))) ?></h4>
                          <p><?= h((string) (($row['persona_rep_nom'] ?? '') !== '' ? $row['persona_rep_nom'] : 'Sin persona representada')) ?></p>
                        </div>
                        <div class="summary-chipline">
                          <span class="chip-simple"><?= !empty($row['es_actual']) ? '✅' : 'Anterior' ?></span>
                          <span class="chip-simple"><?= h((string) (($row['colegiatura'] ?? '') !== '' ? $row['colegiatura'] : 'Sin colegiatura')) ?></span>
                          <span class="chip-simple"><?= h((string) (($row['registro'] ?? '') !== '' ? $row['registro'] : 'Sin registro')) ?></span>
                          <button type="button" class="module-toggle-btn js-card-toggle" aria-expanded="false" aria-label="Mostrar detalle" title="Mostrar detalle">+</button>
                        </div>
                      </div>
                      <div class="module-card-panel js-card-panel" hidden>
                      <?= render_summary_field_sections($row, $abogadoSections) ?>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>

            <?php if ($oficios !== []): ?>
              <article class="module-card summary-block-card summary-block-card--oficios">
                <header>
                  <div>
                    <h4 class="summary-block-title">Oficios realizados</h4>
                    <p>Relación de oficios emitidos y su vínculo con unidades, personas o asuntos del accidente.</p>
                  </div>
                </header>
                <div class="summary-doc-stack">
                  <?php foreach ($oficios as $row): ?>
                    <?php
                      $summaryOficioAsunto = trim((string) (($row['asunto_nombre'] ?? '') !== '' ? $row['asunto_nombre'] : ($row['asunto_detalle'] ?? '')));
                      $summaryOficioMotivo = trim((string) ($row['motivo'] ?? ''));
                      $summaryOficioText = mb_strtolower((string) (($row['asunto_nombre'] ?? '') . ' ' . ($row['asunto_detalle'] ?? '') . ' ' . ($row['motivo'] ?? '')), 'UTF-8');
                      $summaryOficioTipo = strtoupper(trim((string) ($row['asunto_tipo'] ?? '')));
                      $summaryEsCamara = (str_contains($summaryOficioText, 'camara') || str_contains($summaryOficioText, 'cámara') || str_contains($summaryOficioText, 'camaras') || str_contains($summaryOficioText, 'cámaras')) && (str_contains($summaryOficioText, 'video') || str_contains($summaryOficioText, 'vigilancia'));
                      $summaryEsRemitir = $summaryOficioTipo === 'REMITIR' || str_contains($summaryOficioText, 'remitir diligencia');
                      $summaryEsDosaje = str_contains($summaryOficioText, 'dosaje et') || str_contains($summaryOficioText, 'resultado dosaje') || preg_match('/resultado.*dosaje/u', $summaryOficioText);
                      $summaryEsPeritaje = str_contains($summaryOficioText, 'peritaje de constat');
                      $summaryEsNecropsia = str_contains($summaryOficioText, 'protocolo de necropsia') || str_contains($summaryOficioText, 'necropsia') || str_contains($summaryOficioText, 'autopsia');
                      $summaryEsSunarpHistorial = str_contains($summaryOficioText, 'sunarp') || (str_contains($summaryOficioText, 'historial') && str_contains($summaryOficioText, 'transferenc'));
                      $summaryEsInformacionCertificadoUper = (str_contains($summaryOficioText, 'informacion') || str_contains($summaryOficioText, 'información')) && str_contains($summaryOficioText, 'certificado');
                      $summaryEsInformacionDiligencias = (str_contains($summaryOficioText, 'informacion') || str_contains($summaryOficioText, 'información')) && str_contains($summaryOficioText, 'diligenc');
                      $summaryEsInformeMedico = str_contains($summaryOficioText, 'informe') && (str_contains($summaryOficioText, 'medico') || str_contains($summaryOficioText, 'médico'));
                    ?>
                    <div class="summary-subcard" data-collapsible-card>
                      <div class="summary-header">
                        <div>
                          <h4><?= h('Oficio N° ' . ($row['numero'] ?? '—') . '/' . ($row['anio'] ?? '—')) ?></h4>
                          <p><?= h(fecha_simple($row['fecha_emision'] ?? null)) ?></p>
                          <div class="summary-oficio-inline">
                            <span><strong>Asunto:</strong> <?= h($summaryOficioAsunto !== '' ? $summaryOficioAsunto : 'Sin asunto') ?></span>
                            <span><strong>Motivo:</strong> <?= h($summaryOficioMotivo !== '' ? $summaryOficioMotivo : 'Sin motivo') ?></span>
                          </div>
                        </div>
                        <div class="summary-chipline">
                          <span class="chip-simple"><?= h((string) (($row['estado'] ?? '') !== '' ? $row['estado'] : 'Sin estado')) ?></span>
                          <?php if ($summaryEsCamara): ?><a class="btn-shell btn-docx" href="word_oficio_camaras.php?oficio_id=<?= (int) $row['id'] ?>">Cámara</a><?php endif; ?>
                          <?php if ($summaryEsRemitir): ?><a class="btn-shell btn-docx" href="oficio_remitir_diligencia.php?oficio_id=<?= (int) $row['id'] ?><?= !empty($row['accid']) ? '&accidente_id=' . urlencode((string) $row['accid']) : '' ?>">Remitir</a><?php endif; ?>
                          <?php if ($summaryEsDosaje): ?><a class="btn-shell btn-docx" href="oficio_resultado_dosaje.php?oficio_id=<?= (int) $row['id'] ?>">Dosaje</a><?php endif; ?>
                          <?php if ($summaryEsPeritaje): ?><a class="btn-shell btn-peritaje" href="oficio_peritaje.php?oficio_id=<?= (int) $row['id'] ?>">Peritaje</a><?php endif; ?>
                          <?php if ($summaryEsNecropsia): ?><a class="btn-shell btn-necropsia" href="oficio_protocolo.php?oficio_id=<?= (int) $row['id'] ?><?= !empty($row['inv_per_id']) ? '&inv_id=' . urlencode((string) $row['inv_per_id']) : '' ?>">Necropsia</a><?php endif; ?>
                          <?php if ($summaryEsSunarpHistorial): ?><a class="btn-shell btn-docx" href="word_oficio_sunarp_historial_transferencias.php?oficio_id=<?= (int) $row['id'] ?>">SUNARP</a><?php endif; ?>
                          <?php if ($summaryEsInformacionCertificadoUper): ?><a class="btn-shell btn-docx" href="word_oficio_informacion_certificado_uper.php?oficio_id=<?= (int) $row['id'] ?>">UPER</a><?php endif; ?>
                          <?php if ($summaryEsInformacionDiligencias): ?><a class="btn-shell btn-docx" href="word_oficio_informacion_diligencias_comisaria.php?oficio_id=<?= (int) $row['id'] ?>">Diligencias</a><?php endif; ?>
                          <?php if ($summaryEsInformeMedico): ?><a class="btn-shell btn-docx" href="word_oficio_informe_medico.php?oficio_id=<?= (int) $row['id'] ?>">Informe medico</a><?php endif; ?>
                          <button type="button" class="module-toggle-btn js-card-toggle" aria-expanded="false" aria-label="Mostrar detalle" title="Mostrar detalle">+</button>
                        </div>
                      </div>
                      <div class="module-card-panel js-card-panel" hidden>
                      <div class="field-grid"><?= render_field_cards($row, $summaryOficioFields) ?></div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </article>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="tab-pane fade" id="itp" role="tabpanel">
        <div class="tab-panel main-module-panel main-panel-itp">
          <?php
            $itpGeneralFields = ['fecha_itp', 'hora_itp', 'forma_via', ['key' => 'punto_referencia', 'class' => 'span-2'], ['key' => 'ubicacion_gps', 'class' => 'span-2']];
            $itpViaSimpleFields = ['configuracion_via1', 'material_via1', 'senializacion_via1', 'ordenamiento_via1', 'iluminacion_via1', 'visibilidad_via1', 'intensidad_via1', 'fluidez_via1'];
            $itpVia2SimpleFields = ['configuracion_via2', 'material_via2', 'senializacion_via2', 'ordenamiento_via2', 'iluminacion_via2', 'visibilidad_via2', 'intensidad_via2', 'fluidez_via2'];
            $itpEditGeneralFields = [
                ['name' => 'fecha_itp', 'type' => 'date'],
                ['name' => 'hora_itp', 'type' => 'time'],
                ['name' => 'forma_via'],
                ['name' => 'punto_referencia', 'class' => 'span-2'],
                ['name' => 'ubicacion_gps', 'class' => 'span-2'],
            ];
            $itpEditVia1Fields = [
                ['name' => 'descripcion_via1', 'type' => 'textarea', 'rows' => 4, 'class' => 'span-2'],
                ['name' => 'configuracion_via1'],
                ['name' => 'material_via1'],
                ['name' => 'senializacion_via1'],
                ['name' => 'ordenamiento_via1'],
                ['name' => 'iluminacion_via1'],
                ['name' => 'visibilidad_via1'],
                ['name' => 'intensidad_via1'],
                ['name' => 'fluidez_via1'],
            ];
            $itpEditVia2Fields = [
                ['name' => 'descripcion_via2', 'type' => 'textarea', 'rows' => 4, 'class' => 'span-2'],
                ['name' => 'configuracion_via2'],
                ['name' => 'material_via2'],
                ['name' => 'senializacion_via2'],
                ['name' => 'ordenamiento_via2'],
                ['name' => 'iluminacion_via2'],
                ['name' => 'visibilidad_via2'],
                ['name' => 'intensidad_via2'],
                ['name' => 'fluidez_via2'],
            ];
            $itpEditEvidenceFields = [
                ['name' => 'evidencia_biologica', 'type' => 'textarea', 'rows' => 4, 'class' => 'span-2'],
                ['name' => 'evidencia_fisica', 'type' => 'textarea', 'rows' => 4, 'class' => 'span-2'],
                ['name' => 'evidencia_material', 'type' => 'textarea', 'rows' => 4, 'class' => 'span-2'],
            ];
          ?>
          <div class="module-actions" style="margin-bottom:8px;">
            <a class="btn-shell js-inline-open" href="itp_nuevo.php?accidente_id=<?= (int) $accidente_id ?>&amp;embed=1" data-workbench="itp-modal" data-frame="itp-modal-frame" data-presentation="modal" data-title="Nueva ITP">Nuevo ITP</a>
          </div>
          <?php if (!$itps): ?>
            <div class="empty-state">No hay registros ITP para este accidente.</div>
          <?php else: ?>
            <div class="module-grid itp-card-list">
              <?php foreach ($itps as $row): ?>
                <?php
                  $hasVia2 = false;
                  foreach ([
                    'descripcion_via2', 'configuracion_via2', 'material_via2', 'senializacion_via2', 'ordenamiento_via2',
                    'iluminacion_via2', 'visibilidad_via2', 'intensidad_via2', 'fluidez_via2', 'medidas_via2', 'observaciones_via2'
                  ] as $field) {
                    if (!empty($row[$field])) {
                        $hasVia2 = true;
                        break;
                    }
                  }
                  $itpShell = 'itp-' . (int) $row['id'];
                ?>
                <div class="itp-list-row">
                <button type="button" class="itp-list-card" data-detail-target="itp-detail-<?= (int) $row['id'] ?>" data-detail-title="Inspección técnico policial · ITP #<?= (int) $row['id'] ?>" aria-label="Abrir ITP #<?= (int) $row['id'] ?>">
                  <span class="itp-list-icon" aria-hidden="true">📋</span>
                  <span class="itp-list-summary"><strong>ITP #<?= (int) $row['id'] ?></strong><span><?= h(trim((string) ($row['fecha_itp'] ?? '')) ?: 'Fecha no registrada') ?><?= !empty($row['hora_itp']) ? ' · '.h(substr((string) $row['hora_itp'], 0, 5)) : '' ?></span><span class="itp-list-reference"><?= h(trim((string) ($row['punto_referencia'] ?? '')) ?: 'Sin punto de referencia') ?></span></span>
                  <span class="itp-list-type"><?= $hasVia2 ? 'Intersección' : 'Vía simple' ?></span>
                  <span class="itp-list-arrow" aria-hidden="true">›</span>
                </button>
                  <a class="itp-list-delete btn-shell" href="itp_eliminar.php?id=<?= (int) $row['id'] ?>&amp;return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" aria-label="Eliminar ITP #<?= (int) $row['id'] ?>">Eliminar</a>
                </div>
                <div class="itp-detail-store" hidden>
                <article class="module-card main-panel-itp" id="itp-detail-<?= (int) $row['id'] ?>">
                  <div class="editable-shell" data-edit-shell="<?= h($itpShell) ?>">
                    <div class="editable-toolbar">
                      <div class="editable-actions">
                        <a class="btn-shell js-inline-open" href="itp_editar.php?id=<?= (int) $row['id'] ?>&amp;embed=1" data-workbench="itp-modal" data-frame="itp-modal-frame" data-presentation="modal" data-title="Editar ITP">Editar</a>
                        <div class="editable-actions" data-edit-actions="<?= h($itpShell) ?>" hidden>
                          <button type="button" class="btn-shell js-edit-cancel" data-shell="<?= h($itpShell) ?>">Cancelar</button>
                          <button type="submit" class="btn-shell btn-primary" form="itp-inline-form-<?= (int) $row['id'] ?>">Guardar</button>
                        </div>
                      </div>
                    </div>

                    <div class="inline-edit-error" id="itp-inline-error-<?= (int) $row['id'] ?>"></div>

                    <div class="editable-view itp-organized-view" data-edit-view="<?= h($itpShell) ?>">
                      <div class="section-block itp-section itp-section-general">
                        <h3>Inspección</h3>
                        <div class="field-grid"><?= render_field_cards($row, $itpGeneralFields) ?></div>
                        <div class="field-grid" style="margin-top:6px;">
                          <div class="field-card span-4">
                            <div class="field-label">Ocurrencia policial</div>
                            <div class="field-value"><?= nl2br(h((string) (($row['ocurrencia_policial'] ?? '') !== '' ? $row['ocurrencia_policial'] : '—'))) ?></div>
                          </div>
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Localización de unidades</div>
                            <div class="field-value"><?= nl2br(h((string) ($row['localizacion_unidades'] ?? ''))) ?></div>
                          </div>
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Llegada al lugar</div>
                            <div class="field-value"><?= nl2br(h((string) (($row['llegada_lugar'] ?? '') !== '' ? $row['llegada_lugar'] : '—'))) ?></div>
                          </div>
                        </div>
                      </div>
                      <div class="section-block itp-section itp-section-via">
                        <h3>Vía 1</h3>
                        <div class="field-grid">
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Descripción</div>
                            <div class="field-value"><?= nl2br(h((string) (($row['descripcion_via1'] ?? '') !== '' ? $row['descripcion_via1'] : '—'))) ?></div>
                          </div>
                          <?= render_field_cards($row, $itpViaSimpleFields) ?>
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Medidas</div>
                            <div class="field-value"><?= render_csv_list_html((string) ($row['medidas_via1'] ?? '')) ?></div>
                          </div>
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Observaciones</div>
                            <div class="field-value"><?= render_csv_list_html((string) ($row['observaciones_via1'] ?? '')) ?></div>
                          </div>
                        </div>
                      </div>
                      <?php if ($hasVia2): ?>
                        <div class="section-block itp-section itp-section-via">
                          <h3>Vía 2</h3>
                          <div class="field-grid">
                            <div class="field-card span-2 itp-long-field">
                              <div class="field-label">Descripción</div>
                              <div class="field-value"><?= nl2br(h((string) (($row['descripcion_via2'] ?? '') !== '' ? $row['descripcion_via2'] : '—'))) ?></div>
                            </div>
                            <?= render_field_cards($row, $itpVia2SimpleFields) ?>
                            <div class="field-card span-2 itp-long-field">
                              <div class="field-label">Medidas</div>
                              <div class="field-value"><?= render_csv_list_html((string) ($row['medidas_via2'] ?? '')) ?></div>
                            </div>
                            <div class="field-card span-2 itp-long-field">
                              <div class="field-label">Observaciones</div>
                              <div class="field-value"><?= render_csv_list_html((string) ($row['observaciones_via2'] ?? '')) ?></div>
                            </div>
                          </div>
                        </div>
                      <?php endif; ?>
                      <div class="section-block itp-section itp-section-evidence">
                        <h3>Evidencias</h3>
                        <div class="field-grid">
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Evidencia biológica</div>
                            <div class="field-value"><?= nl2br(h((string) (($row['evidencia_biologica'] ?? '') !== '' ? $row['evidencia_biologica'] : '—'))) ?></div>
                          </div>
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Evidencia física</div>
                            <div class="field-value"><?= nl2br(h((string) (($row['evidencia_fisica'] ?? '') !== '' ? $row['evidencia_fisica'] : '—'))) ?></div>
                          </div>
                          <div class="field-card span-2 itp-long-field">
                            <div class="field-label">Evidencia material</div>
                            <div class="field-value"><?= nl2br(h((string) (($row['evidencia_material'] ?? '') !== '' ? $row['evidencia_material'] : '—'))) ?></div>
                          </div>
                        </div>
                      </div>
                    </div>

                    <form class="editable-form js-inline-ajax-form" id="itp-inline-form-<?= (int) $row['id'] ?>" data-shell="<?= h($itpShell) ?>" data-error="itp-inline-error-<?= (int) $row['id'] ?>" method="post" hidden>
                      <input type="hidden" name="action" value="save_itp_inline">
                      <input type="hidden" name="itp_id" value="<?= (int) $row['id'] ?>">
                      <div class="section-block itp-section itp-section-general">
                        <h3>Datos generales</h3>
                        <div class="field-grid"><?= render_editable_fields($row, $itpEditGeneralFields, 'itp-general-' . (int) $row['id']) ?></div>
                        <div class="field-grid" style="margin-top:6px;">
                          <div class="field-card edit-field span-4">
                            <label class="edit-label" for="itp-general-ocurrencia-<?= (int) $row['id'] ?>">Ocurrencia policial</label>
                            <textarea class="edit-control" id="itp-general-ocurrencia-<?= (int) $row['id'] ?>" name="ocurrencia_policial" rows="6"><?= h((string) ($row['ocurrencia_policial'] ?? '')) ?></textarea>
                          </div>
                          <div class="field-card edit-field span-2">
                            <label class="edit-label" for="itp-general-localizacion-<?= (int) $row['id'] ?>">Localización de unidades</label>
                            <textarea class="edit-control" id="itp-general-localizacion-<?= (int) $row['id'] ?>" name="localizacion_unidades" rows="5"><?= h((string) ($row['localizacion_unidades'] ?? '')) ?></textarea>
                          </div>
                          <div class="field-card edit-field span-2">
                            <label class="edit-label" for="itp-general-llegada-<?= (int) $row['id'] ?>">Llegada al lugar</label>
                            <textarea class="edit-control" id="itp-general-llegada-<?= (int) $row['id'] ?>" name="llegada_lugar" rows="5"><?= h((string) ($row['llegada_lugar'] ?? '')) ?></textarea>
                          </div>
                        </div>
                      </div>
                      <div class="section-block itp-section itp-section-via">
                        <h3>Vía 1</h3>
                        <div class="field-grid"><?= render_editable_fields($row, $itpEditVia1Fields, 'itp-via1-' . (int) $row['id']) ?></div>
                        <div class="section-block">
                          <h3>Medidas</h3>
                          <div class="itp-builder measurebox js-itp-measurebox" data-values="<?= h((string) ($row['medidas_via1'] ?? '')) ?>">
                            <div class="itp-builder-row">
                              <input class="edit-control m-name" type="text" placeholder="Que mides">
                              <input class="edit-control m-value" type="text" placeholder="Valor">
                              <button type="button" class="btn-shell m-add">Agregar</button>
                            </div>
                            <div class="itp-builder-list measure-list"></div>
                            <input type="hidden" name="medidas_via1" value="<?= h((string) ($row['medidas_via1'] ?? '')) ?>">
                          </div>
                        </div>
                        <div class="section-block">
                          <h3>Observaciones</h3>
                          <div class="itp-builder tagbox js-itp-tagbox" data-values="<?= h((string) ($row['observaciones_via1'] ?? '')) ?>">
                            <div class="itp-builder-list tag-items"></div>
                            <div class="itp-builder-row">
                              <input class="edit-control" type="text" placeholder="Agregar observación">
                              <button type="button" class="btn-shell">Agregar</button>
                            </div>
                            <input type="hidden" name="observaciones_via1" value="<?= h((string) ($row['observaciones_via1'] ?? '')) ?>">
                          </div>
                        </div>
                      </div>
                      <input type="hidden" name="via2_flag" value="<?= $hasVia2 ? '1' : '0' ?>" class="js-itp-via2-flag">
                      <div class="record-actions" style="margin-top:0;margin-bottom:6px;">
                        <button type="button" class="btn-shell js-itp-via2-add" <?= $hasVia2 ? 'hidden' : '' ?>>+ Añadir vía 2</button>
                        <button type="button" class="btn-shell js-itp-via2-remove" <?= $hasVia2 ? '' : 'hidden' ?>>Quitar vía 2</button>
                      </div>
                      <div class="js-itp-via2-section" <?= $hasVia2 ? '' : 'hidden' ?>>
                        <div class="section-block itp-section itp-section-via">
                          <h3>Vía 2</h3>
                          <div class="field-grid"><?= render_editable_fields($row, $itpEditVia2Fields, 'itp-via2-' . (int) $row['id']) ?></div>
                          <div class="section-block">
                            <h3>Medidas</h3>
                            <div class="itp-builder measurebox js-itp-measurebox" data-values="<?= h((string) ($row['medidas_via2'] ?? '')) ?>">
                              <div class="itp-builder-row">
                                <input class="edit-control m-name" type="text" placeholder="Que mides">
                                <input class="edit-control m-value" type="text" placeholder="Valor">
                                <button type="button" class="btn-shell m-add">Agregar</button>
                              </div>
                              <div class="itp-builder-list measure-list"></div>
                              <input type="hidden" name="medidas_via2" value="<?= h((string) ($row['medidas_via2'] ?? '')) ?>">
                            </div>
                          </div>
                          <div class="section-block">
                            <h3>Observaciones</h3>
                            <div class="itp-builder tagbox js-itp-tagbox" data-values="<?= h((string) ($row['observaciones_via2'] ?? '')) ?>">
                              <div class="itp-builder-list tag-items"></div>
                              <div class="itp-builder-row">
                                <input class="edit-control" type="text" placeholder="Agregar observación">
                                <button type="button" class="btn-shell">Agregar</button>
                              </div>
                              <input type="hidden" name="observaciones_via2" value="<?= h((string) ($row['observaciones_via2'] ?? '')) ?>">
                            </div>
                          </div>
                        </div>
                      </div>
                      <div class="section-block itp-section itp-section-evidence">
                        <h3>Evidencias</h3>
                        <div class="field-grid"><?= render_editable_fields($row, $itpEditEvidenceFields, 'itp-evid-' . (int) $row['id']) ?></div>
                      </div>
                    </form>
                  </div>
                </article>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="tab-pane fade show active" id="participantes" role="tabpanel">
        <?php require __DIR__ . '/partials/accidente_participantes_resumen.php'; ?>
        <div class="tab-panel main-module-panel main-panel-participantes">
          <div class="inline-workbench modal-workbench" id="vehiculo-documento-modal" role="dialog" aria-modal="true" aria-labelledby="vehiculo-documento-modal-title" hidden>
            <div class="modal-workbench-dialog">
              <div class="inline-head">
                <strong id="vehiculo-documento-modal-title">Documento de vehículo</strong>
                <button type="button" class="btn-shell js-inline-close" data-workbench="vehiculo-documento-modal" data-frame="vehiculo-documento-modal-frame" aria-label="Cerrar documento de vehículo">Cerrar</button>
              </div>
              <iframe class="inline-frame" id="vehiculo-documento-modal-frame" src="about:blank" loading="lazy" title="Formulario de documento de vehículo"></iframe>
            </div>
          </div>
          <?php
            $participantFixedTabs = [
                ['id' => 'efectivo-policial', 'class' => 'tab-policial', 'label' => '👮 Efectivo policial', 'count' => count($policias)],
                ['id' => 'propietario-vehiculo', 'class' => 'tab-propietario', 'label' => '🚗 Propietario vehículo', 'count' => count($propietarios)],
                ['id' => 'familiar-fallecido', 'class' => 'tab-familiar', 'label' => '💀 Familiar fallecido', 'count' => count($familiares)],
                ['id' => 'abogados', 'class' => 'tab-abogados', 'label' => '⚖️ Abogados', 'count' => count($abogados)],
            ];
            $occLevantamientoFields = [
                'fecha_levantamiento', 'hora_levantamiento', ['key' => 'lugar_levantamiento', 'class' => 'span-2'],
                'posicion_cuerpo_levantamiento', ['key' => 'lesiones_levantamiento', 'class' => 'span-2'],
                'presuntivo_levantamiento', 'legista_levantamiento', 'cmp_legista',
                ['key' => 'observaciones_levantamiento', 'class' => 'span-4'],
            ];
            $occPericialFields = [
                'numero_pericial', 'fecha_pericial', 'hora_pericial',
                ['key' => 'observaciones_pericial', 'class' => 'span-4'],
            ];
            $occProtocoloFields = [
                'numero_protocolo', 'fecha_protocolo', 'hora_protocolo',
                ['key' => 'lesiones_protocolo', 'class' => 'span-2'],
                'presuntivo_protocolo', 'dosaje_protocolo', 'toxicologico_protocolo',
            ];
            $occEpicrisisFields = [
                ['key' => 'nosocomio_epicrisis', 'class' => 'span-2'],
                'numero_historia_epicrisis', 'fecha_fallecimiento_epicrisis', 'hora_alta_epicrisis',
                ['key' => 'tratamiento_epicrisis', 'class' => 'span-4'],
            ];
          ?>
          <div class="tabs-header participant-tabs nav nav-tabs flex-nowrap" id="participantes-tabs" role="tablist">
            <?php foreach ($summaryUnits as $vehicleUnit): foreach ($vehicleUnit['vehiculos'] as $caseVehicle): ?>
              <button class="nav-link" hidden data-bs-toggle="tab" data-bs-target="#expediente-vehiculo-<?= (int) $caseVehicle['inv_vehiculo_id'] ?>" type="button" role="tab"><?= h($caseVehicle['veh_placa']) ?></button>
            <?php endforeach; endforeach; ?>
            <?php $participantTabIndex = 0; ?>
            <?php foreach ($personas as $persona): ?>
              <?php $tabId = 'persona-' . (int) $persona['involucrado_id']; ?>
              <button class="nav-link <?= h(person_tab_tone_class($persona)) ?> <?= $participantTabIndex === 0 ? 'active' : '' ?>" id="<?= h($tabId) ?>-tab" data-bs-toggle="tab" data-bs-target="#<?= h($tabId) ?>" type="button" role="tab">
                <?= h(tab_person_short_name($persona)) ?>
                <span class="tab-sub"><?= h(tab_person_label($persona)) ?></span>
              </button>
              <?php $participantTabIndex++; ?>
            <?php endforeach; ?>
            <?php foreach ($participantFixedTabs as $tab): ?>
              <button class="nav-link <?= h((string) ($tab['class'] ?? '')) ?> <?= $participantTabIndex === 0 ? 'active' : '' ?>" id="<?= h($tab['id']) ?>-tab" data-bs-toggle="tab" data-bs-target="#<?= h($tab['id']) ?>" type="button" role="tab">
                <?= h($tab['label']) ?>
                <span class="tab-sub"><?= h((string) $tab['count']) ?> registro(s)</span>
              </button>
              <?php $participantTabIndex++; ?>
            <?php endforeach; ?>
          </div>

          <div class="tab-content mt-2">
            <?php foreach ($summaryUnits as $vehicleUnit): foreach ($vehicleUnit['vehiculos'] as $caseVehicle):
              $caseVehicleId = (int) $caseVehicle['inv_vehiculo_id'];
              $caseVehiclePrefix = 'expediente-vehiculo-' . $caseVehicleId;
              $caseVehicleReturn = 'accidente_vista_tabs.php?accidente_id=' . (int) $accidente_id . '&tab=participantes';
              $caseVehicle['accidente_id'] = (int) $accidente_id;
            ?>
              <div class="tab-pane fade" id="<?= h($caseVehiclePrefix) ?>" role="tabpanel">
                <div class="inner-panel">
                  <h3>Vehículo <?= h(vehiculo_placa_visible($caseVehicle['veh_placa'] ?? '')) ?></h3>
                  <?= $renderVehiculoSubtabs(
                      $caseVehicle,
                      $docVehiculoPorInvolucrado[$caseVehicleId] ?? null,
                      (int) ($docVehiculoCantidadPorInvolucrado[$caseVehicleId] ?? 0),
                      $caseVehiclePrefix,
                      'vehiculo-documento-modal',
                      'vehiculo-documento-modal-frame',
                      $caseVehicleReturn,
                      $vehiculoFields,
                      $docVehiculoSections
                  ) ?>
                </div>
              </div>
            <?php endforeach; endforeach; ?>
            <?php $participantPaneIndex = 0; ?>
      <?php foreach ($personas as $persona): ?>
        <?php
          $tabId = 'persona-' . (int) $persona['involucrado_id'];
          $isDriver = is_conductor($persona);
          $comboVehiculos = [];
          if ($isDriver && es_participacion_combinada($persona['veh_participacion'] ?? null) && !empty($persona['orden_participacion'])) {
              $comboVehiculos = $comboVehiculosPorUnidad[trim((string) $persona['orden_participacion'])] ?? [];
          }
          $hasComboVehiculos = count($comboVehiculos) > 1;
          $singleDocVehiculo = null;
          $singleDocVehiculoCount = 0;
          if (!$hasComboVehiculos && !empty($persona['inv_vehiculo_id'])) {
              $singleInvVehiculoId = (int) $persona['inv_vehiculo_id'];
              $singleDocVehiculo = $docVehiculoPorInvolucrado[$singleInvVehiculoId] ?? null;
              $singleDocVehiculoCount = (int) ($docVehiculoCantidadPorInvolucrado[$singleInvVehiculoId] ?? 0);
          }
          $extras = $personaExtras[(int) $persona['involucrado_id']] ?? ['lc'=>[],'rml'=>[],'dos'=>[],'man'=>[],'occ'=>[],'show_lc'=>false,'show_rml'=>false,'show_dos'=>false,'show_man'=>false,'show_occ'=>false];
          $wa = preg_replace('/\D+/', '', (string) ($persona['celular'] ?? ''));
          $whatsAppMessages = whatsapp_message_pack($modalidades, $A['fecha_accidente'] ?? null, \App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0)) ?? null, $A['registro_sidpol'] ?? null);
          $manifestDownloadUrl = '';
          if (!empty($extras['show_man']) && (int) $persona['involucrado_id'] > 0 && (int) $accidente_id > 0) {
              $manifestDownloadUrl = 'marcador_manifestacion_investigado.php?involucrado_id=' . (int) $persona['involucrado_id'] . '&accidente_id=' . (int) $accidente_id . '&download=1';
          }
          $personPaneId = 'person-pane-' . (int) $persona['involucrado_id'];
          $returnToTabs = $_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id);
        ?>
        <div class="tab-pane fade <?= $participantPaneIndex === 0 ? 'show active' : '' ?>" id="<?= h($tabId) ?>" role="tabpanel">
          <div class="tab-panel <?= h(person_panel_tone_class($persona)) ?>">
            <div class="inner-tabs nav nav-tabs flex-nowrap" id="<?= h($personPaneId) ?>" role="tablist">
              <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-persona" type="button" role="tab">
                Persona
                <span class="tab-mini">Datos del expediente</span>
              </button>
              <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-participacion" type="button" role="tab">
                Participación
                <span class="tab-mini">Accidente</span>
              </button>
              <?php if ($hasComboVehiculos): ?>
                <?php foreach ($comboVehiculos as $comboVehiculo): ?>
                  <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-vehiculo-<?= h((string) ($comboVehiculo['veh_numero'] ?? '')) ?>" type="button" role="tab">
                    Vehículo <?= h((string) ($comboVehiculo['veh_numero'] ?? '')) ?>
                    <span class="tab-mini">Solo conductor</span>
                  </button>
                <?php endforeach; ?>
              <?php elseif ($isDriver && !empty($persona['veh_id'])): ?>
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-vehiculo" type="button" role="tab">
                  Vehículo
                  <span class="tab-mini">Solo conductor</span>
                </button>
              <?php endif; ?>
              <?php if ($extras['show_lc']): ?>
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-lc" type="button" role="tab">
                  Licencia
                  <span class="tab-mini"><?= count($extras['lc']) ?> registro(s)</span>
                </button>
              <?php endif; ?>
              <?php if ($extras['show_rml']): ?>
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-rml" type="button" role="tab">
                  RML
                  <span class="tab-mini"><?= count($extras['rml']) ?> registro(s)</span>
                </button>
              <?php endif; ?>
              <?php if ($extras['show_dos']): ?>
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-dos" type="button" role="tab">
                  Dosaje
                  <span class="tab-mini"><?= count($extras['dos']) ?> registro(s)</span>
                </button>
              <?php endif; ?>
              <?php if ($extras['show_man']): ?>
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-man" type="button" role="tab">
                  Manifestación
                  <span class="tab-mini"><?= count($extras['man']) ?> registro(s)</span>
                </button>
              <?php endif; ?>
              <?php if ($extras['show_occ']): ?>
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($personPaneId) ?>-occ" type="button" role="tab">
                  Occiso
                  <span class="tab-mini"><?= count($extras['occ']) ?> registro(s)</span>
                </button>
              <?php endif; ?>
            </div>

            <div class="person-hero">
              <div class="person-title">
                <h2>
                  <span class="person-name-copy">
                    <span><?= h(person_label($persona)) ?></span>
                    <button type="button" class="copy-name-btn js-copy-name" data-copy-text="<?= h(person_label($persona)) ?>" aria-label="Copiar nombre" title="Copiar nombre">Copiar</button>
                    <span class="person-quick-actions">
                      <?= render_whatsapp_message_actions($wa, $whatsAppMessages) ?>

                    </span>
                  </span>
                </h2>
                <p><?php if (person_heading_meta($persona) !== ''): ?><?= h(person_heading_meta($persona)) ?> · <?php endif; ?><?= h(tab_person_label($persona)) ?><?php if (!empty($persona['orden_participacion'])): ?> · <?= h((string) $persona['orden_participacion']) ?><?php endif; ?></p>
              </div>
              <div class="chip-row">
                <?php if (!empty($persona['rol_nombre'])): ?><span class="<?= h(role_chip_class((string) $persona['rol_nombre'])) ?>"><?= h((string) $persona['rol_nombre']) ?></span><?php endif; ?>
                <?php if (!empty($persona['lesion'])): ?><span class="<?= h(lesion_chip_class((string) $persona['lesion'])) ?>"><?= h((string) $persona['lesion']) ?></span><?php endif; ?>
                <span class="chip-simple"><?= !empty($persona['vehiculo_id']) ? 'Con vehículo' : 'Sin vehículo' ?></span>
                <?php if (!empty($persona['veh_chip_text'])): ?><span class="chip-simple">Vehículo <?= h((string) $persona['veh_chip_text']) ?></span><?php endif; ?>
              </div>
            </div>

            <div class="inline-workbench" id="workbench-<?= (int) $persona['involucrado_id'] ?>" hidden>
              <div class="inline-head">
                <strong id="workbench-title-<?= (int) $persona['involucrado_id'] ?>">Formulario</strong>
                <button type="button" class="btn-shell js-inline-close" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>">Cerrar</button>
              </div>
              <iframe class="inline-frame" id="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" src="about:blank" loading="lazy"></iframe>
            </div>

            <div class="tab-content mt-2">
              <div class="tab-pane fade show active" id="<?= h($personPaneId) ?>-persona" role="tabpanel">
                <div class="inner-panel">
                  <div class="editable-shell persona-primary-shell" data-edit-shell="persona-<?= (int) $persona['involucrado_id'] ?>">
                    <div class="editable-toolbar">
                      <div></div>
                      <div class="editable-actions">
                        <?php if (!empty($persona['es_nn'])): ?>
                          <a class="btn-shell" data-participant-document data-document-title="Identificar persona NN" href="persona_identificar_nn.php?id=<?= (int)$persona['persona_id'] ?>&amp;return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id='.$accidente_id)) ?>">Identificar persona NN</a>
                        <?php else: ?>
                        <button type="button" class="btn-shell js-edit-start" data-shell="persona-<?= (int) $persona['involucrado_id'] ?>">Editar persona</button>
                        <?php endif; ?>
                      </div>
                    </div>

                    <?php
                      $personaPrincipal = (new PersonaRepository($pdo))->find((int)$persona['persona_id']) ?? $persona;
                      foreach (\App\Services\PersonaCaseService::SNAPSHOT_FIELDS as $field) if(array_key_exists($field,$persona)) $personaPrincipal[$field]=$persona[$field];
                    ?>
                    <div class="editable-view person-primary-grid" data-edit-view="persona-<?= (int) $persona['involucrado_id'] ?>">
                      <?php foreach ($personaSections as $sectionTitle => $sectionFields): ?>
                        <article class="record-card dosage-record person-primary-record">
                          <header class="dosage-record-head"><h5><?= h($sectionTitle) ?></h5></header>
                          <dl class="dosage-detail-grid"><?= render_record_field_lines($personaPrincipal, $sectionFields) ?></dl>
                        </article>
                      <?php endforeach; ?>
                    </div>

                    <form class="editable-form persona-edit-modal js-inline-ajax-form js-persona-inline-form" id="persona-inline-form-<?= (int) $persona['involucrado_id'] ?>" data-shell="persona-<?= (int) $persona['involucrado_id'] ?>" data-error="persona-inline-error-<?= (int) $persona['involucrado_id'] ?>" method="post" hidden>
                      <div class="persona-edit-dialog" role="dialog" aria-modal="true" aria-labelledby="persona-edit-title-<?= (int) $persona['involucrado_id'] ?>">
                        <header class="persona-edit-head">
                          <div><span>Datos de este expediente</span><h3 id="persona-edit-title-<?= (int) $persona['involucrado_id'] ?>">Editar <?= h(person_label($persona)) ?></h3></div>
                          <div class="editable-actions" data-edit-actions="persona-<?= (int) $persona['involucrado_id'] ?>" hidden>
                            <button type="button" class="btn-shell js-edit-cancel" data-shell="persona-<?= (int) $persona['involucrado_id'] ?>">Cancelar</button>
                            <button type="submit" class="btn-shell btn-primary">Guardar cambios</button>
                          </div>
                        </header>
                        <div class="persona-edit-body">
                          <div class="inline-edit-error" id="persona-inline-error-<?= (int) $persona['involucrado_id'] ?>"></div>
                          <input type="hidden" name="action" value="save_persona_inline">
                          <input type="hidden" name="persona_id" value="<?= (int) $persona['persona_id'] ?>">
                          <input type="hidden" name="foto_path" value="<?= h((string) ($persona['foto_path'] ?? '')) ?>">
                          <input type="hidden" name="api_fuente" value="<?= h((string) ($persona['api_fuente'] ?? '')) ?>">
                          <input type="hidden" name="api_ref" value="<?= h((string) ($persona['api_ref'] ?? '')) ?>">

                          <p class="small">Los cambios de domicilio y contacto se guardan en este expediente y como últimos datos de la persona para futuros registros. Los expedientes anteriores conservan su copia. Los datos de identidad registrados son fijos.</p>
                          <?php foreach ($personaEditSections as $sectionTitle => $sectionFields): ?>
                            <div class="section-block">
                              <h3><?= h($sectionTitle) ?></h3>
                              <div class="field-grid"><?= render_editable_fields($personaPrincipal, $sectionFields, 'persona-' . (int) $persona['involucrado_id']) ?></div>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      </div>
                    </form>

                  </div>
                </div>
              </div>

              <div class="tab-pane fade" id="<?= h($personPaneId) ?>-participacion" role="tabpanel">
                <div class="inner-panel">
                  <div class="editable-shell participation-primary-shell" data-edit-shell="participacion-<?= (int) $persona['involucrado_id'] ?>">
                    <div class="editable-toolbar">
                      <div></div>
                      <div class="editable-actions">
                        <button type="button" class="btn-shell js-edit-start" data-shell="participacion-<?= (int) $persona['involucrado_id'] ?>">Editar participación</button>
                      </div>
                    </div>

                    <div class="editable-view" data-edit-view="participacion-<?= (int) $persona['involucrado_id'] ?>">
                      <article class="record-card dosage-record participation-primary-record">
                        <header class="dosage-record-head"><h5>Registro de participación en el accidente</h5></header>
                        <dl class="dosage-detail-grid participation-detail-grid"><?= render_record_field_lines($persona, $involucradoFields) ?></dl>
                      </article>
                    </div>

                    <form class="editable-form persona-edit-modal js-inline-ajax-form" id="participacion-inline-form-<?= (int) $persona['involucrado_id'] ?>" data-shell="participacion-<?= (int) $persona['involucrado_id'] ?>" data-error="participacion-inline-error-<?= (int) $persona['involucrado_id'] ?>" method="post" hidden>
                      <div class="persona-edit-dialog" role="dialog" aria-modal="true" aria-labelledby="participacion-edit-title-<?= (int) $persona['involucrado_id'] ?>">
                        <header class="persona-edit-head">
                          <div><span>Participación</span><h3 id="participacion-edit-title-<?= (int) $persona['involucrado_id'] ?>">Editar participación en el accidente</h3></div>
                          <div class="editable-actions" data-edit-actions="participacion-<?= (int) $persona['involucrado_id'] ?>" hidden>
                            <button type="button" class="btn-shell js-edit-cancel" data-shell="participacion-<?= (int) $persona['involucrado_id'] ?>">Cancelar</button>
                            <button type="submit" class="btn-shell btn-primary">Guardar cambios</button>
                          </div>
                        </header>
                        <div class="persona-edit-body">
                          <div class="inline-edit-error" id="participacion-inline-error-<?= (int) $persona['involucrado_id'] ?>"></div>
                          <input type="hidden" name="action" value="save_participacion_inline">
                          <input type="hidden" name="involucrado_id" value="<?= (int) $persona['involucrado_id'] ?>">
                          <div class="section-block">
                            <h3>Participación en el accidente</h3>
                            <div class="field-grid"><?= render_editable_fields($persona, $participacionEditFields, 'participacion-' . (int) $persona['involucrado_id']) ?></div>
                          </div>
                        </div>
                      </div>
                    </form>
                  </div>
                </div>
              </div>

              <?php if ($hasComboVehiculos): ?>
                <?php foreach ($comboVehiculos as $comboVehiculo): ?>
                  <?php
                    $comboInvVehiculoId = (int) ($comboVehiculo['inv_vehiculo_id'] ?? 0);
                    $comboDocumentoVehiculo = $docVehiculoPorInvolucrado[$comboInvVehiculoId] ?? null;
                    $comboDocumentoVehiculoCount = (int) ($docVehiculoCantidadPorInvolucrado[$comboInvVehiculoId] ?? 0);
                  ?>
                  <div class="tab-pane fade" id="<?= h($personPaneId) ?>-vehiculo-<?= h((string) ($comboVehiculo['veh_numero'] ?? '')) ?>" role="tabpanel">
                    <div class="inner-panel">
                      <div class="editable-shell">
                        <div class="editable-toolbar">
                          <div class="record-actions" style="margin-top:0">
                            <?php if (!empty($comboVehiculo['accidente_id']) && !empty($comboVehiculo['inv_vehiculo_id'])): ?>
                              <a class="btn-shell btn-peritaje" href="oficio_peritaje_express.php?accidente_id=<?= (int) $comboVehiculo['accidente_id'] ?>&invol_id=<?= (int) $comboVehiculo['inv_vehiculo_id'] ?>&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>">Generar oficio peritaje</a>
                            <?php endif; ?>
                          </div>
                        </div>

                        <div class="editable-view">
                          <?= $renderVehiculoSubtabs(
                              $comboVehiculo,
                              $comboDocumentoVehiculo,
                              $comboDocumentoVehiculoCount,
                              $personPaneId . '-vehiculo-' . (string) ($comboVehiculo['veh_numero'] ?? ''),
                              'workbench-' . (int) $persona['involucrado_id'],
                              'workbench-frame-' . (int) $persona['involucrado_id'],
                              $returnToTabs,
                              $vehiculoFields,
                              $docVehiculoSections,
                              $persona
                          ) ?>
                        </div>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php elseif ($isDriver && !empty($persona['veh_id'])): ?>
                <div class="tab-pane fade" id="<?= h($personPaneId) ?>-vehiculo" role="tabpanel">
                  <div class="inner-panel">
                    <div class="editable-shell" data-edit-shell="vehiculo-<?= (int) $persona['involucrado_id'] ?>">
                        <div class="editable-toolbar">
                          <div class="record-actions" style="margin-top:0">
                            <?php if (!empty($persona['accidente_id']) && !empty($persona['inv_vehiculo_id'])): ?>
                              <a class="btn-shell btn-peritaje" href="oficio_peritaje_express.php?accidente_id=<?= (int) $persona['accidente_id'] ?>&invol_id=<?= (int) $persona['inv_vehiculo_id'] ?>&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>">Generar oficio peritaje</a>
                            <?php endif; ?>
                          </div>
                        <?php if (!$hasComboVehiculos): ?>
                          <div class="editable-actions">
                            <a class="btn-shell" data-participant-document data-document-title="Editar vehículo" href="vehiculo_editar.php?id=<?= (int) $persona['veh_id'] ?>&amp;accidente_id=<?= (int)$accidente_id ?>">Editar vehículo</a>
                            <div class="editable-actions" data-edit-actions="vehiculo-<?= (int) $persona['involucrado_id'] ?>" hidden>
                              <button type="button" class="btn-shell js-edit-cancel" data-shell="vehiculo-<?= (int) $persona['involucrado_id'] ?>">Cancelar</button>
                              <button type="submit" class="btn-shell btn-primary" form="vehiculo-inline-form-<?= (int) $persona['involucrado_id'] ?>">Guardar</button>
                            </div>
                          </div>
                        <?php endif; ?>
                      </div>

                      <div class="inline-edit-error" id="vehiculo-inline-error-<?= (int) $persona['involucrado_id'] ?>"></div>

                      <div class="editable-view" data-edit-view="vehiculo-<?= (int) $persona['involucrado_id'] ?>">
                        <?= $renderVehiculoSubtabs(
                            $persona,
                            $singleDocVehiculo,
                            $singleDocVehiculoCount,
                            $personPaneId . '-vehiculo',
                            'workbench-' . (int) $persona['involucrado_id'],
                            'workbench-frame-' . (int) $persona['involucrado_id'],
                            $returnToTabs,
                            $vehiculoFields,
                            $docVehiculoSections
                        ) ?>
                      </div>

                      <form class="editable-form js-inline-ajax-form js-veh-inline-form" id="vehiculo-inline-form-<?= (int) $persona['involucrado_id'] ?>" data-shell="vehiculo-<?= (int) $persona['involucrado_id'] ?>" data-error="vehiculo-inline-error-<?= (int) $persona['involucrado_id'] ?>" method="post" hidden>
                        <input type="hidden" name="action" value="save_vehiculo_inline">
                        <input type="hidden" name="vehiculo_id" value="<?= (int) $persona['veh_id'] ?>">

                        <div class="section-block" style="margin-top:0">
                          <h3>Vehículo vinculado al conductor</h3>
                          <div class="field-grid">
                            <?= render_editable_fields($persona, [
                                ['name' => 'placa', 'value_key' => 'veh_placa', 'label' => 'Placa', 'required' => true, 'maxlength' => 12],
                                ['name' => 'serie_vin', 'value_key' => 'veh_serie_vin', 'label' => 'Serie / VIN', 'class' => 'span-2'],
                                ['name' => 'nro_motor', 'value_key' => 'veh_nro_motor', 'label' => 'Nro. motor', 'class' => 'span-2'],
                                ['name' => 'anio', 'value_key' => 'veh_anio', 'label' => 'Año', 'maxlength' => 4, 'inputmode' => 'numeric'],
                                ['name' => 'categoria_id', 'value_key' => 'veh_categoria_id', 'label' => 'Categoría', 'type' => 'select', 'required' => true, 'options' => $vehiculoCategoriasOptions],
                            ], 'vehiculo-' . (int) $persona['involucrado_id']) ?>
                            <div class="field-card edit-field">
                              <label class="field-label" for="tipo_id_<?= (int) $persona['involucrado_id'] ?>">Tipo</label>
                              <select class="edit-control js-veh-tipo" id="tipo_id_<?= (int) $persona['involucrado_id'] ?>" name="tipo_id" data-current="<?= h((string) ($persona['veh_tipo_id'] ?? '')) ?>">
                                <option value="">(Selecciona una categoría primero)</option>
                              </select>
                            </div>
                            <div class="field-card edit-field">
                              <label class="field-label" for="carroceria_id_<?= (int) $persona['involucrado_id'] ?>">Carrocería</label>
                              <select class="edit-control js-veh-carroceria" id="carroceria_id_<?= (int) $persona['involucrado_id'] ?>" name="carroceria_id" data-current="<?= h((string) ($persona['veh_carroceria_id'] ?? '')) ?>">
                                <option value="">(Selecciona un tipo primero)</option>
                              </select>
                            </div>
                            <?= render_editable_fields($persona, [
                                ['name' => 'marca_id', 'value_key' => 'veh_marca_id', 'label' => 'Marca', 'type' => 'select', 'required' => true, 'options' => $vehiculoMarcasOptions],
                            ], 'vehiculo-' . (int) $persona['involucrado_id']) ?>
                            <div class="field-card edit-field">
                              <label class="field-label" for="modelo_id_<?= (int) $persona['involucrado_id'] ?>">Modelo</label>
                              <select class="edit-control js-veh-modelo" id="modelo_id_<?= (int) $persona['involucrado_id'] ?>" name="modelo_id" data-current="<?= h((string) ($persona['veh_modelo_id'] ?? '')) ?>">
                                <option value="">(Selecciona una marca primero)</option>
                              </select>
                            </div>
                            <?= render_editable_fields($persona, [
                                ['name' => 'color', 'value_key' => 'veh_color', 'label' => 'Color'],
                                ['name' => 'largo_mm', 'value_key' => 'veh_largo_mm', 'label' => 'Largo', 'inputmode' => 'decimal', 'step' => '0.01'],
                                ['name' => 'ancho_mm', 'value_key' => 'veh_ancho_mm', 'label' => 'Ancho', 'inputmode' => 'decimal', 'step' => '0.01'],
                                ['name' => 'alto_mm', 'value_key' => 'veh_alto_mm', 'label' => 'Alto', 'inputmode' => 'decimal', 'step' => '0.01'],
                                ['name' => 'notas', 'value_key' => 'veh_notas', 'label' => 'Notas', 'type' => 'textarea', 'rows' => 3, 'class' => 'span-2'],
                            ], 'vehiculo-' . (int) $persona['involucrado_id']) ?>
                          </div>
                        </div>
                      </form>
                    </div>
                  </div>
                </div>
              <?php endif; ?>

              <?php if ($extras['show_lc']): ?>
                <div class="tab-pane fade" id="<?= h($personPaneId) ?>-lc" role="tabpanel">
                  <div class="inner-panel">
                    <div class="record-actions" style="margin-top:0">
                      <a class="btn-shell js-inline-open" href="doc_lc_nuevo.php?persona_id=<?= (int) $persona['persona_id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" data-title="Licencia de conducir">+ Nueva licencia</a>
                      <a class="btn-shell btn-mtc-license" href="https://licencias.mtc.gob.pe/#/index" target="_blank" rel="noopener noreferrer" title="Consultar licencia de conducir en el MTC"><span aria-hidden="true">↗</span> Consultar MTC</a>
                    </div>
                    <?php if (!$extras['lc']): ?>
                      <div class="empty-state">No hay licencias registradas para esta persona.</div>
                    <?php else: ?>
                      <div class="record-stack">
                        <?php foreach ($extras['lc'] as $lc): ?>
                          <article class="record-card dosage-record">
                            <header class="dosage-record-head"><h5>Registro de licencia de conducir</h5></header>
                            <dl class="dosage-detail-grid">
                              <?= render_record_detail_line('Número', (string) ($lc['numero'] ?? '')) ?>
                              <?= render_record_detail_line('Clase', (string) ($lc['clase'] ?? '')) ?>
                              <?= render_record_detail_line('Categoría', (string) ($lc['categoria'] ?? '')) ?>
                              <?= render_record_detail_line('Expedida por', (string) ($lc['expedido_por'] ?? '')) ?>
                              <?= render_record_detail_line('Vigente desde', fecha_simple($lc['vigente_desde'] ?? null)) ?>
                              <?= render_record_detail_line('Vigente hasta', fecha_simple($lc['vigente_hasta'] ?? null)) ?>
                              <?php if (trim((string) ($lc['restricciones'] ?? '')) !== ''): ?><?= render_record_detail_line('Restricciones', (string) $lc['restricciones'], true) ?><?php endif; ?>
                            </dl>
                            <div class="record-actions">
                              <a class="btn-shell js-inline-open" href="doc_lc_editar.php?id=<?= (int) $lc['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" data-title="Licencia de conducir">Ver / Editar</a>
                            </div>
                          </article>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <?php if ($extras['show_rml']): ?>
                <div class="tab-pane fade" id="<?= h($personPaneId) ?>-rml" role="tabpanel">
                  <div class="inner-panel">
                    <div class="record-actions" style="margin-top:0">
                      <a class="btn-shell js-inline-open" href="documento_rml_nuevo.php?persona_id=<?= (int) $persona['persona_id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" data-title="RML">+ Nuevo RML</a>
                    </div>
                    <?php if (!$extras['rml']): ?>
                      <div class="empty-state">No hay RML registrados para esta persona.</div>
                    <?php else: ?>
                      <div class="record-stack">
                        <?php foreach ($extras['rml'] as $rml): ?>
                          <article class="record-card dosage-record">
                            <header class="dosage-record-head"><h5>Registro de reconocimiento médico legal</h5></header>
                            <dl class="dosage-detail-grid">
                              <?= render_record_detail_line('Número', (string) ($rml['numero'] ?? '')) ?>
                              <?= render_record_detail_line('Fecha', fecha_simple($rml['fecha'] ?? null)) ?>
                              <?= render_record_detail_line('Incapacidad médico legal', (string) ($rml['incapacidad_medico'] ?? '')) ?>
                              <?= render_record_detail_line('Atención facultativa', (string) ($rml['atencion_facultativo'] ?? '')) ?>
                              <?php if (trim((string) ($rml['observaciones'] ?? '')) !== ''): ?><?= render_record_detail_line('Observaciones', (string) $rml['observaciones'], true) ?><?php endif; ?>
                            </dl>
                            <div class="record-actions">
                              <a class="btn-shell js-inline-open" href="documento_rml_editar.php?id=<?= (int) $rml['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" data-title="RML">Ver / Editar</a>
                            </div>
                          </article>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <?php if ($extras['show_dos']): ?>
                <div class="tab-pane fade" id="<?= h($personPaneId) ?>-dos" role="tabpanel">
                  <div class="inner-panel">
                    <div class="record-actions" style="margin-top:0">
                      <a class="btn-shell js-inline-open" href="documento_dosaje_nuevo.php?persona_id=<?= (int) $persona['persona_id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" data-title="Dosaje etílico">+ Nuevo dosaje</a>
                    </div>
                    <?php if (!$extras['dos']): ?>
                      <div class="empty-state">No hay dosajes registrados para esta persona.</div>
                    <?php else: ?>
                      <div class="record-stack">
                        <?php foreach ($extras['dos'] as $dos): ?>
                          <?php
                            $dosajeFechaRaw = (string) ($dos['fecha_extraccion'] ?? '');
                            $dosajeTimestamp = $dosajeFechaRaw !== '' ? strtotime($dosajeFechaRaw) : false;
                            $dosajeCualitativo = trim((string) ($dos['resultado_cualitativo'] ?? ''));
                            $dosajeCuantitativo = trim((string) ($dos['resultado_cuantitativo'] ?? ''));
                            $dosajeLecturaCuantitativa = dosaje_cuantitativo_text($dosajeCuantitativo);
                            $dosajeObservaciones = trim((string) ($dos['observaciones'] ?? ''));
                          ?>
                          <article class="record-card dosage-record">
                            <header class="dosage-record-head">
                              <h5>Registro de dosaje etílico</h5>
                            </header>
                            <dl class="dosage-detail-grid">
                              <?= render_record_detail_line('Número', (string) ($dos['numero'] ?? '')) ?>
                              <?= render_record_detail_line('Registro', (string) ($dos['numero_registro'] ?? '')) ?>
                              <?= render_record_detail_line('Fecha', $dosajeTimestamp !== false ? date('d/m/Y', $dosajeTimestamp) : '—') ?>
                              <?= render_record_detail_line('Hora extracción', $dosajeTimestamp !== false ? date('H:i', $dosajeTimestamp) : '—') ?>
                              <?= render_record_detail_line('Resultado cualitativo', $dosajeCualitativo !== '' ? $dosajeCualitativo : 'Sin resultado') ?>
                              <?= render_record_detail_line('Resultado cuantitativo', $dosajeCuantitativo !== '' ? $dosajeCuantitativo . ' g/L' : 'Sin resultado') ?>
                              <?= render_record_detail_line('Lectura cuantitativa', $dosajeLecturaCuantitativa !== '' ? $dosajeLecturaCuantitativa : 'Sin lectura') ?>
                              <?php if ($dosajeObservaciones !== ''): ?><?= render_record_detail_line('Observaciones', $dosajeObservaciones, true) ?><?php endif; ?>
                            </dl>
                            <div class="record-actions">
                              <a class="btn-shell js-inline-open" href="documento_dosaje_editar.php?id=<?= (int) $dos['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" data-title="Dosaje etílico">Ver / Editar</a>
                            </div>
                          </article>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <?php if ($extras['show_man']): ?>
                <div class="tab-pane fade" id="<?= h($personPaneId) ?>-man" role="tabpanel">
                  <div class="inner-panel">
                    <?php if(\App\Support\Access::canEdit((int)$accidente_id)): ?>
                    <div class="record-actions" style="margin-top:0"><a class="btn-shell" data-participant-document data-document-title="Nueva manifestación" href="documento_manifestacion_nuevo.php?persona_id=<?= (int)$persona['persona_id'] ?>&amp;accidente_id=<?= (int)$accidente_id ?>">+ Nueva manifestación</a></div>
                    <?php endif; ?>
                    <?php if ($manifestDownloadUrl !== ''): ?>
                      <div class="record-actions" style="margin-top:0">
                        <a class="btn-shell btn-docx" href="<?= h($manifestDownloadUrl) ?>">DOCX</a>
                      </div>
                    <?php endif; ?>
                    <?php if (!$extras['man']): ?>
                      <div class="empty-state">No hay manifestaciones registradas para esta persona en este accidente.</div>
                    <?php else: ?>
                      <div class="record-stack">
                        <?php foreach ($extras['man'] as $man): ?>
                          <article class="record-card dosage-record">
                            <header class="dosage-record-head"><h5>Registro de manifestación</h5></header>
                            <dl class="dosage-detail-grid">
                              <?= render_record_detail_line('Modalidad', (string) (($man['modalidad'] ?? '') !== '' ? $man['modalidad'] : 'Sin modalidad')) ?>
                              <?= render_record_detail_line('Fecha', fecha_simple($man['fecha'] ?? null)) ?>
                              <?= render_record_detail_line('Hora de inicio', (string) (($man['horario_inicio'] ?? '') !== '' ? substr((string) $man['horario_inicio'], 0, 5) : '--:--')) ?>
                              <?= render_record_detail_line('Hora de término', (string) (($man['hora_termino'] ?? '') !== '' ? substr((string) $man['hora_termino'], 0, 5) : '--:--')) ?>
                              <?php if (trim((string) ($man['observaciones'] ?? '')) !== ''): ?><?= render_record_detail_line('Observaciones', (string) $man['observaciones'], true) ?><?php endif; ?>
                            </dl>
                            <div class="record-actions">
                              <a class="btn-shell js-inline-open" href="documento_manifestacion_editar.php?id=<?= (int) $man['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="workbench-<?= (int) $persona['involucrado_id'] ?>" data-frame="workbench-frame-<?= (int) $persona['involucrado_id'] ?>" data-title="Manifestación">Ver / Editar</a>
                            </div>
                          </article>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <?php if ($extras['show_occ']): ?>
                <div class="tab-pane fade" id="<?= h($personPaneId) ?>-occ" role="tabpanel">
                  <div class="inner-panel">
                    <?php
                      $occSectionTabsId = $personPaneId . '-occ-sections';
                      $occReturnTo = urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id));
                      $occSectionTabs = [
                          [
                              'id' => 'levantamiento',
                              'label' => 'Levantamiento',
                              'mini' => 'Acta',
                              'fields' => $occLevantamientoFields,
                              'empty' => 'No hay datos de levantamiento registrados.',
                              'always' => true,
                          ],
                          [
                              'id' => 'protocolo',
                              'label' => 'Protocolo de necropsia',
                              'mini' => 'Documento',
                              'fields' => $occProtocoloFields,
                              'empty' => 'No hay datos de protocolo de necropsia registrados.',
                              'always' => false,
                          ],
                          [
                              'id' => 'epicrisis',
                              'label' => 'Epicrisis',
                              'mini' => 'Clínico',
                              'fields' => $occEpicrisisFields,
                              'empty' => 'No hay datos de epicrisis registrados.',
                              'always' => false,
                          ],
                          [
                              'id' => 'pericial',
                              'label' => 'Pericial',
                              'mini' => 'Informe',
                              'fields' => $occPericialFields,
                              'empty' => 'No hay datos periciales registrados.',
                              'always' => false,
                          ],
                      ];
                    ?>
                    <p class="occiso-guide">Registra cada sección a medida que recibas la información. Puedes guardar los datos disponibles y completarlos después.</p>
                    <div class="inner-tabs nav nav-tabs flex-nowrap" id="<?= h($occSectionTabsId) ?>-tabs" role="tablist">
                      <?php foreach ($occSectionTabs as $occSectionIndex => $occSection): ?>
                        <?php $occSectionCount = count(array_filter($extras['occ'], static fn($row) => \App\Support\OccisoSections::hasData($row, $occSection['id']))); ?>
                        <button class="nav-link <?= $occSectionIndex === 0 ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#<?= h($occSectionTabsId . '-' . $occSection['id']) ?>" type="button" role="tab">
                          <?= h((string) $occSection['label']) ?>
                          <span class="tab-mini"><?= $occSectionCount ? (count($extras['occ']) > 1 ? $occSectionCount.' con datos' : 'Con datos') : 'Sin registrar' ?></span>
                        </button>
                      <?php endforeach; ?>
                    </div>
                    <div class="tab-content mt-2">
                      <?php foreach ($occSectionTabs as $occSectionIndex => $occSection): ?>
                        <?php
                          $occSectionId = (string) $occSection['id'];
                          $occSectionFields = $occSection['fields'];
                          $occSingle = count($extras['occ']) === 1 ? reset($extras['occ']) : null;
                          $occAction = $occSingle ? \App\Support\OccisoSections::action($occSingle, $occSectionId) : 'Registrar '.mb_strtolower(\App\Support\OccisoSections::LABELS[$occSectionId]);
                          $occWorkbenchId = 'occiso-workbench-' . (int) $persona['involucrado_id'] . '-' . $occSectionId;
                          $occFrameId = 'occiso-frame-' . (int) $persona['involucrado_id'] . '-' . $occSectionId;
                        ?>
                        <div class="tab-pane fade <?= $occSectionIndex === 0 ? 'show active' : '' ?>" id="<?= h($occSectionTabsId . '-' . $occSectionId) ?>" role="tabpanel">
                          <div class="record-actions occiso-section-actions" style="margin-top:0">
                            <?php if (!$extras['occ'] || $occSingle): ?>
                              <?php $occActionUrl = $occSingle
                                ? 'documento_occiso_editar.php?id='.(int)$occSingle['id']
                                : 'documento_occiso_nuevo.php?persona_id='.(int)$persona['persona_id'].'&accidente_id='.(int)$accidente_id; ?>
                              <a class="btn-shell" data-participant-document href="<?= h($occActionUrl) ?>&amp;section=<?= h($occSectionId) ?>&amp;return_to=<?= $occReturnTo ?>" data-document-title="<?= h($occAction) ?>"><?= h($occAction) ?></a>
                            <?php endif; ?>
                            <?php if ($occSectionId === 'protocolo'): ?>
                              <a class="btn-shell btn-necropsia" href="oficio_protocolo_express.php?accidente_id=<?= (int)$accidente_id ?>&amp;invol_id=<?= (int)$persona['involucrado_id'] ?>&amp;return_to=<?= $occReturnTo ?>">Generar oficio de necropsia</a>
                            <?php endif; ?>
                          </div>
                          <div class="inline-workbench" id="<?= h($occWorkbenchId) ?>" hidden>
                            <div class="inline-head">
                              <strong><?= h((string) $occSection['label']) ?></strong>
                              <button type="button" class="btn-shell js-inline-close" data-workbench="<?= h($occWorkbenchId) ?>" data-frame="<?= h($occFrameId) ?>">Cerrar</button>
                            </div>
                            <iframe class="inline-frame" id="<?= h($occFrameId) ?>" src="about:blank" loading="lazy"></iframe>
                          </div>
                          <?php if (!$extras['occ']): ?>
                            <p class="occiso-pending-note">Esta sección aún no tiene datos. Usa «<?= h($occAction) ?>» para empezar.</p>
                          <?php else: ?>
                            <div class="record-stack">
                              <?php foreach ($extras['occ'] as $occ): ?>
                                <?php
                                  $occHasSectionContent = \App\Support\OccisoSections::hasData($occ, $occSectionId);
                                  $occCardTitle = match ($occSectionId) {
                                    'levantamiento' => trim((string)($occ['lugar_levantamiento'] ?? '')) ?: 'Levantamiento',
                                    'protocolo' => !empty($occ['numero_protocolo']) ? 'Protocolo N.º '.$occ['numero_protocolo'] : 'Protocolo de necropsia',
                                    'epicrisis' => trim((string)($occ['nosocomio_epicrisis'] ?? '')) ?: 'Epicrisis',
                                    'pericial' => !empty($occ['numero_pericial']) ? 'Informe N.º '.$occ['numero_pericial'] : 'Informe pericial',
                                  };
                                ?>
                                <article class="record-card">
                                  <h5><?= h($occCardTitle) ?></h5>
                                  <div class="record-chipline"><span class="chip-simple"><?= $occHasSectionContent ? 'Con datos registrados' : 'Sin registrar' ?></span><?php if (count($extras['occ']) > 1): ?><span class="chip-simple">Registro #<?= (int)$occ['id'] ?></span><?php endif; ?></div>
                                  <?php if ($occHasSectionContent): ?>
                                    <div class="section-block">
                                      <h3><?= h((string) $occSection['label']) ?></h3>
                                      <div class="field-grid"><?= render_field_cards($occ, $occSectionFields) ?></div>
                                    </div>
                                  <?php else: ?>
                                    <p class="occiso-pending-note">Aún no se registró esta sección. Usa «<?= h(\App\Support\OccisoSections::action($occ, $occSectionId)) ?>» para añadir sus datos al registro existente.</p>
                                  <?php endif; ?>
                                  <div class="record-actions">
                                    <?php if (!$occSingle): ?>
                                      <a class="btn-shell" data-participant-document href="documento_occiso_editar.php?id=<?= (int)$occ['id'] ?>&amp;section=<?= h($occSectionId) ?>&amp;return_to=<?= $occReturnTo ?>" data-document-title="<?= h(\App\Support\OccisoSections::action($occ, $occSectionId)) ?>"><?= h(\App\Support\OccisoSections::action($occ, $occSectionId)) ?></a>
                                    <?php endif; ?>
                                    <?php if ($occHasSectionContent): ?><a class="btn-shell" href="documento_occiso_ver.php?id=<?= (int)$occ['id'] ?>&amp;return_to=<?= $occReturnTo ?>">Ver registro completo</a><?php endif; ?>
                                    <?php if ($occSectionId === 'levantamiento'): ?>
                                      <a class="btn-shell danger" href="documento_occiso_eliminar.php?id=<?= (int)$occ['id'] ?>&amp;return_to=<?= $occReturnTo ?>">Eliminar registro completo</a>
                                    <?php endif; ?>
                                  </div>
                                </article>
                              <?php endforeach; ?>
                            </div>
                          <?php endif; ?>
                          <?php if ($occSectionId === 'levantamiento' && $extras['occ']): ?>
                            <details class="occiso-extra-record"><summary>Otros registros de levantamiento</summary><p>Crea otro registro solo si corresponde a un levantamiento distinto. Para completar protocolo, epicrisis o pericial, usa su pestaña.</p><a class="btn-shell" data-participant-document data-document-title="Registrar otro levantamiento" href="documento_occiso_nuevo.php?persona_id=<?= (int)$persona['persona_id'] ?>&amp;accidente_id=<?= (int)$accidente_id ?>&amp;section=levantamiento&amp;return_to=<?= $occReturnTo ?>">Registrar otro levantamiento</a></details>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php $participantPaneIndex++; ?>
      <?php endforeach; ?>

      <div class="tab-pane fade <?= $participantPaneIndex === 0 ? 'show active' : '' ?>" id="efectivo-policial" role="tabpanel">
        <div class="tab-panel policial-panel">
          <?php if (!$policias): ?>
            <div class="empty-state">No hay efectivos policiales registrados para este accidente.</div>
          <?php else: ?>
            <div class="inner-tabs nav nav-tabs flex-nowrap" id="efectivo-policial-personas-tabs" role="tablist">
              <?php foreach ($policias as $policiaIndex => $row): ?>
                <?php
                  $policiaTabId = 'policia-registro-' . (int) $row['id'];
                  $policiaGrado = trim((string) ($row['grado_policial'] ?? ''));
                ?>
                <button class="nav-link <?= $policiaIndex === 0 ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#<?= h($policiaTabId) ?>" type="button" role="tab">
                  <?= h(person_label($row)) ?>
                  <span class="tab-mini"><?= h($policiaGrado !== '' ? $policiaGrado : 'Sin grado') ?></span>
                </button>
              <?php endforeach; ?>
            </div>

            <div class="tab-content mt-2">
              <?php foreach ($policias as $policiaIndex => $row): ?>
                <?php
                  $policiaTabId = 'policia-registro-' . (int) $row['id'];
                  $policiaPaneId = 'policia-detalle-' . (int) $row['id'];
                  $policiaWa = preg_replace('/\D+/', '', (string) ($row['celular'] ?? ''));
                  $policiaWhatsAppMessages = whatsapp_message_pack($modalidades, $A['fecha_accidente'] ?? null, \App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0)) ?? null, $A['registro_sidpol'] ?? null);
                  $policiaManifestUrl = 'marcador_manifestacion_policia.php?policia_id=' . (int) $row['id'] . '&accidente_id=' . (int) $accidente_id . '&download=1';
                  $policiaPersonaId = (int) ($row['persona_id'] ?? 0);
                  $policiaManifestaciones = $manifestacionesPorPersona[$policiaPersonaId] ?? [];
                  $returnToParticipantes = $_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id);
                  $policiaGrado = trim((string) ($row['grado_policial'] ?? ''));
                ?>
                <div class="tab-pane fade <?= $policiaIndex === 0 ? 'show active' : '' ?>" id="<?= h($policiaTabId) ?>" role="tabpanel">
                  <div class="inner-panel">
                    <div class="person-hero">
                      <div class="person-title">
                        <h2>
                          <span class="person-name-copy">
                            <span><?= h(person_label($row)) ?></span>
                            <button type="button" class="copy-name-btn js-copy-name" data-copy-text="<?= h(person_label($row)) ?>" aria-label="Copiar nombre" title="Copiar nombre">Copiar</button>
                            <span class="person-quick-actions">
                              <?php if ($policiaWa !== ''): ?>
                                <?= render_whatsapp_message_actions($policiaWa, $policiaWhatsAppMessages) ?>
                              <?php endif; ?>
                            </span>
                          </span>
                        </h2>
                        <p><?= h(trim((string) (($policiaGrado !== '' ? $policiaGrado : 'Sin grado') . ' · CIP ' . (($row['cip'] ?? '') !== '' ? $row['cip'] : '—')))) ?></p>
                      </div>
                      <div class="chip-row">
                        <span class="chip-simple">Registro #<?= (int) $row['id'] ?></span>
                        <span class="chip-simple"><?= h((string) (($row['dependencia_policial'] ?? '') !== '' ? $row['dependencia_policial'] : 'Sin dependencia')) ?></span>
                        <span class="chip-simple"><?= h((string) (($row['rol_funcion'] ?? '') !== '' ? $row['rol_funcion'] : 'Sin rol / función')) ?></span>
                      </div>
                    </div>


                    <div class="inner-tabs nav nav-tabs flex-nowrap" id="<?= h($policiaPaneId) ?>-tabs" role="tablist">
                      <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#<?= h($policiaPaneId) ?>-persona" type="button" role="tab">
                        Datos personales
                        <span class="tab-mini">Persona</span>
                      </button>
                      <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($policiaPaneId) ?>-registro" type="button" role="tab">
                        Registro policial
                        <span class="tab-mini">Efectivo</span>
                      </button>
                      <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($policiaPaneId) ?>-manifestacion" type="button" role="tab">
                        Manifestación
                        <span class="tab-mini"><?= count($policiaManifestaciones) ?> registro(s)</span>
                      </button>
                    </div>

                    <div class="tab-content mt-2">
                      <div class="tab-pane fade show active" id="<?= h($policiaPaneId) ?>-persona" role="tabpanel">
                        <div class="editable-shell" data-edit-shell="policia-persona-<?= (int) $row['id'] ?>">
                          <div class="editable-toolbar">
                            <div></div>
                            <div class="editable-actions">
                              <button type="button" class="btn-shell js-edit-start" data-shell="policia-persona-<?= (int) $row['id'] ?>">Editar datos personales</button>
                              <div class="editable-actions" data-edit-actions="policia-persona-<?= (int) $row['id'] ?>" hidden>
                                <button type="button" class="btn-shell js-edit-cancel" data-shell="policia-persona-<?= (int) $row['id'] ?>">Cancelar</button>
                                <button type="submit" class="btn-shell btn-primary" form="policia-persona-inline-form-<?= (int) $row['id'] ?>">Guardar</button>
                              </div>
                            </div>
                          </div>

                          <div class="inline-edit-error" id="policia-persona-inline-error-<?= (int) $row['id'] ?>"></div>

                          <div class="editable-view person-primary-grid" data-edit-view="policia-persona-<?= (int) $row['id'] ?>">
                            <?php foreach ($policiaPersonaSections as $sectionTitle => $sectionFields): ?>
                              <article class="record-card dosage-record person-primary-record">
                                <header class="dosage-record-head"><h5><?= h($sectionTitle) ?></h5></header>
                                <dl class="dosage-detail-grid"><?= render_record_field_lines($row, $sectionFields) ?></dl>
                              </article>
                            <?php endforeach; ?>
                          </div>

                          <form class="editable-form js-inline-ajax-form js-persona-inline-form" id="policia-persona-inline-form-<?= (int) $row['id'] ?>" data-shell="policia-persona-<?= (int) $row['id'] ?>" data-error="policia-persona-inline-error-<?= (int) $row['id'] ?>" method="post" hidden>
                            <input type="hidden" name="action" value="save_persona_inline">
                            <input type="hidden" name="persona_id" value="<?= (int) ($row['persona_id'] ?? 0) ?>">
                            <input type="hidden" name="foto_path" value="<?= h((string) ($row['foto_path'] ?? '')) ?>">
                            <input type="hidden" name="api_fuente" value="<?= h((string) ($row['api_fuente'] ?? '')) ?>">
                            <input type="hidden" name="api_ref" value="<?= h((string) ($row['api_ref'] ?? '')) ?>">

                            <?php foreach ($policiaPersonaEditSections as $sectionTitle => $sectionFields): ?>
                              <div class="section-block">
                                <h3><?= h($sectionTitle) ?></h3>
                                <div class="field-grid"><?= render_editable_fields($row, $sectionFields, 'policia-persona-' . (int) $row['id']) ?></div>
                              </div>
                            <?php endforeach; ?>
                          </form>
                        </div>
                      </div>

                      <div class="tab-pane fade" id="<?= h($policiaPaneId) ?>-registro" role="tabpanel">
                        <div class="editable-shell" data-edit-shell="policia-registro-<?= (int) $row['id'] ?>">
                          <div class="editable-toolbar">
                            <div></div>
                            <div class="editable-actions">
                              <button type="button" class="btn-shell js-edit-start" data-shell="policia-registro-<?= (int) $row['id'] ?>">Editar registro policial</button>
                              <div class="editable-actions" data-edit-actions="policia-registro-<?= (int) $row['id'] ?>" hidden>
                                <button type="button" class="btn-shell js-edit-cancel" data-shell="policia-registro-<?= (int) $row['id'] ?>">Cancelar</button>
                                <button type="submit" class="btn-shell btn-primary" form="policia-registro-inline-form-<?= (int) $row['id'] ?>">Guardar</button>
                              </div>
                            </div>
                          </div>

                          <div class="inline-edit-error" id="policia-registro-inline-error-<?= (int) $row['id'] ?>"></div>

                          <div class="editable-view" data-edit-view="policia-registro-<?= (int) $row['id'] ?>">
                            <article class="record-card dosage-record participant-registry-record police-registry-record">
                              <header class="dosage-record-head"><h5>Registro policial</h5></header>
                              <dl class="dosage-detail-grid"><?= render_record_field_lines($row, ['grado_policial', 'cip', 'dependencia_policial', 'rol_funcion', 'observaciones']) ?></dl>
                            </article>
                          </div>

                          <form class="editable-form js-inline-ajax-form" id="policia-registro-inline-form-<?= (int) $row['id'] ?>" data-shell="policia-registro-<?= (int) $row['id'] ?>" data-error="policia-registro-inline-error-<?= (int) $row['id'] ?>" method="post" hidden>
                            <input type="hidden" name="action" value="save_policial_record_inline">
                            <input type="hidden" name="policial_id" value="<?= (int) $row['id'] ?>">
                            <div class="section-block">
                              <h3>Registro policial</h3>
                              <div class="field-grid"><?= render_editable_fields($row, $policialRecordEditFields, 'policia-reg-' . (int) $row['id']) ?></div>
                            </div>
                          </form>
                        </div>
                      </div>

                      <div class="tab-pane fade" id="<?= h($policiaPaneId) ?>-manifestacion" role="tabpanel">
                        <?= render_participant_manifestation_section($policiaManifestaciones, $policiaPersonaId, (int) $accidente_id, 'policia-manifestacion-workbench-' . (int) $row['id'], 'policia-manifestacion-frame-' . (int) $row['id'], $returnToParticipantes, 'No hay manifestaciones registradas para esta persona en este accidente.', true, $policiaManifestUrl) ?>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php $participantPaneIndex++; ?>

      <div class="tab-pane fade <?= $participantPaneIndex === 0 ? 'show active' : '' ?>" id="propietario-vehiculo" role="tabpanel">
        <div class="tab-panel propietario-panel">
          <?php if (!$propietarios): ?>
            <div class="empty-state">No hay propietarios de vehículo registrados para este accidente.</div>
          <?php else: ?>
            <div class="inner-tabs nav nav-tabs flex-nowrap" id="propietario-vehiculo-personas-tabs" role="tablist">
              <?php foreach ($propietarios as $propietarioIndex => $row): ?>
                <?php
                  $ownerRecord = project_prefixed_record($row, 'owner_');
                  $repRecord = project_prefixed_record($row, 'rep_');
                  $propietarioTipo = mb_strtoupper(trim((string) ($row['tipo_propietario'] ?? '')), 'UTF-8');
                  $principal = $propietarioTipo === 'NATURAL'
                    ? trim((string) (($ownerRecord['nombres'] ?? '') . ' ' . ($ownerRecord['apellido_paterno'] ?? '') . ' ' . ($ownerRecord['apellido_materno'] ?? '')))
                    : (string) ($row['razon_social'] ?? 'Sin razón social');
                  $propietarioPlaca = vehiculo_placa_visible((string) ($row['placa'] ?? ''));
                  if ($propietarioPlaca === '') {
                      $propietarioPlaca = 'SIN PLACA';
                  }
                  $propietarioTabId = 'propietario-registro-' . (int) $row['id'];
                ?>
                <button class="nav-link <?= $propietarioIndex === 0 ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#<?= h($propietarioTabId) ?>" type="button" role="tab">
                  <?= h($principal !== '' ? $principal : 'Sin propietario') ?>
                  <span class="tab-mini">Placa <?= h($propietarioPlaca) ?></span>
                </button>
              <?php endforeach; ?>
            </div>

            <div class="tab-content mt-2">
              <?php foreach ($propietarios as $propietarioIndex => $row): ?>
                <?php
                  $ownerRecord = project_prefixed_record($row, 'owner_');
                  $repRecord = project_prefixed_record($row, 'rep_');
                  $propietarioTipo = mb_strtoupper(trim((string) ($row['tipo_propietario'] ?? '')), 'UTF-8');
                  $principal = $propietarioTipo === 'NATURAL'
                    ? trim((string) (($ownerRecord['nombres'] ?? '') . ' ' . ($ownerRecord['apellido_paterno'] ?? '') . ' ' . ($ownerRecord['apellido_materno'] ?? '')))
                    : (string) ($row['razon_social'] ?? 'Sin razón social');
                  $principalDoc = $propietarioTipo === 'NATURAL'
                    ? trim((string) (((string) ($ownerRecord['tipo_doc'] ?? '') !== '' ? person_doc_label((string) ($ownerRecord['tipo_doc'] ?? '')) . ' ' : '') . ($ownerRecord['num_doc'] ?? '')))
                    : ((string) ($row['ruc'] ?? '') !== '' ? trim((string) ('RUC ' . ($row['ruc'] ?? ''))) : '');
                  $representante = trim((string) (($repRecord['nombres'] ?? '') . ' ' . ($repRecord['apellido_paterno'] ?? '') . ' ' . ($repRecord['apellido_materno'] ?? '')));
                  $propietarioCelular = (string) ($propietarioTipo === 'JURIDICA'
                    ? ($repRecord['celular'] ?? '')
                    : ($ownerRecord['celular'] ?? ''));
	                  $propietarioWa = preg_replace('/\D+/', '', $propietarioCelular);
	                  $propietarioWhatsAppMessages = whatsapp_message_pack($modalidades, $A['fecha_accidente'] ?? null, \App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0)) ?? null, $A['registro_sidpol'] ?? null);
	                  $propietarioManifestUrl = 'marcador_manifestacion_propietario.php?propietario_id=' . (int) $row['id'] . '&accidente_id=' . (int) $accidente_id . '&download=1';
	                  $propietarioPersonaId = $propietarioTipo === 'JURIDICA'
	                    ? (int) ($row['representante_persona_id'] ?? 0)
	                    : (int) ($row['propietario_persona_id'] ?? 0);
	                  if ($propietarioPersonaId <= 0) {
	                      $propietarioPersonaId = (int) ($row['propietario_persona_id'] ?? 0);
	                  }
	                  $propietarioManifestaciones = $manifestacionesPorPersona[$propietarioPersonaId] ?? [];
	                  $returnToParticipantes = $_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id);
	                  $propietarioPlaca = vehiculo_placa_visible((string) ($row['placa'] ?? ''));
	                  if ($propietarioPlaca === '') {
	                      $propietarioPlaca = 'SIN PLACA';
	                  }
	                  $propietarioRegistroRecord = $row;
	                  $propietarioRegistroRecord['placa'] = $propietarioPlaca;
	                  $propietarioPersonaEsRepresentante = (int) ($row['representante_persona_id'] ?? 0) > 0 && $propietarioPersonaId === (int) ($row['representante_persona_id'] ?? 0);
	                  $propietarioPersonaRecord = $propietarioPersonaEsRepresentante
	                    ? $repRecord
	                    : $ownerRecord;
	                  $propietarioPersonaRol = $propietarioPersonaEsRepresentante
	                    ? 'Representante'
	                    : 'Propietario';
	                  $propietarioRegistroEditFields = $propietarioTipo === 'JURIDICA'
	                    ? $propietarioJuridicaEditFields
	                    : $propietarioNaturalEditFields;
	                  $propietarioTabId = 'propietario-registro-' . (int) $row['id'];
	                  $propietarioPaneId = 'propietario-detalle-' . (int) $row['id'];
	                ?>
                <div class="tab-pane fade <?= $propietarioIndex === 0 ? 'show active' : '' ?>" id="<?= h($propietarioTabId) ?>" role="tabpanel">
                  <div class="inner-panel">
                    <div class="person-hero">
                      <div class="person-title">
                        <h2>
                          <span class="person-name-copy">
                            <span><?= h($principal !== '' ? $principal : 'Sin propietario') ?></span>
                            <?php if ($principal !== ''): ?><button type="button" class="copy-name-btn js-copy-name" data-copy-text="<?= h($principal) ?>" aria-label="Copiar nombre" title="Copiar nombre">Copiar</button><?php endif; ?>
                            <span class="person-quick-actions">
                              <?php if ($propietarioWa !== ''): ?>
                                <?= render_whatsapp_message_actions($propietarioWa, $propietarioWhatsAppMessages) ?>
                              <?php endif; ?>
                            </span>
                          </span>
                        </h2>
                        <p><?= h(trim((string) (($row['orden_participacion'] ?? '') . ' · Placa ' . $propietarioPlaca))) ?></p>
                      </div>
                      <div class="chip-row">
                        <span class="chip-simple"><?= h($propietarioTipo !== '' ? $propietarioTipo : 'Sin tipo') ?></span>
                        <span class="chip-simple"><?= h($principalDoc !== '' ? $principalDoc : 'Sin documento') ?></span>
                        <?php if ($representante !== ''): ?><span class="chip-simple">Representante: <?= h($representante) ?></span><?php endif; ?>
                      </div>
                    </div>


                    <div class="inner-tabs nav nav-tabs flex-nowrap" id="<?= h($propietarioPaneId) ?>-tabs" role="tablist">
                      <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#<?= h($propietarioPaneId) ?>-persona" type="button" role="tab">
                        Persona
                        <span class="tab-mini"><?= h($propietarioPersonaRol) ?></span>
                      </button>
                      <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($propietarioPaneId) ?>-registro" type="button" role="tab">
                        Registro propietario
                        <span class="tab-mini">Vehículo</span>
                      </button>
                      <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($propietarioPaneId) ?>-manifestacion" type="button" role="tab">
                        Manifestación
                        <span class="tab-mini"><?= count($propietarioManifestaciones) ?> registro(s)</span>
                      </button>
                    </div>

                    <div class="tab-content mt-2">
                      <div class="tab-pane fade show active" id="<?= h($propietarioPaneId) ?>-persona" role="tabpanel">
                        <?php if ($propietarioPersonaId <= 0): ?>
                          <div class="empty-state">No hay persona vinculada para este propietario.</div>
                        <?php else: ?>
                          <div class="editable-shell" data-edit-shell="propietario-persona-<?= (int) $row['id'] ?>">
                            <div class="editable-toolbar">
                              <div></div>
                              <div class="editable-actions">
                                <button type="button" class="btn-shell js-edit-start" data-shell="propietario-persona-<?= (int) $row['id'] ?>">Editar persona</button>
                                <div class="editable-actions" data-edit-actions="propietario-persona-<?= (int) $row['id'] ?>" hidden>
                                  <button type="button" class="btn-shell js-edit-cancel" data-shell="propietario-persona-<?= (int) $row['id'] ?>">Cancelar</button>
                                  <button type="submit" class="btn-shell btn-primary" form="propietario-persona-inline-form-<?= (int) $row['id'] ?>">Guardar</button>
                                </div>
                              </div>
                            </div>

                            <div class="inline-edit-error" id="propietario-persona-inline-error-<?= (int) $row['id'] ?>"></div>

                            <div class="editable-view person-primary-grid" data-edit-view="propietario-persona-<?= (int) $row['id'] ?>">
                              <?php foreach ($policiaPersonaSections as $sectionTitle => $sectionFields): ?>
                                <article class="record-card dosage-record person-primary-record">
                                  <header class="dosage-record-head"><h5><?= h($sectionTitle) ?></h5></header>
                                  <dl class="dosage-detail-grid"><?= render_record_field_lines($propietarioPersonaRecord, $sectionFields) ?></dl>
                                </article>
                              <?php endforeach; ?>
                            </div>

                            <form class="editable-form js-inline-ajax-form js-persona-inline-form" id="propietario-persona-inline-form-<?= (int) $row['id'] ?>" data-shell="propietario-persona-<?= (int) $row['id'] ?>" data-error="propietario-persona-inline-error-<?= (int) $row['id'] ?>" method="post" hidden>
                              <input type="hidden" name="action" value="save_persona_inline">
                              <input type="hidden" name="persona_id" value="<?= (int) $propietarioPersonaId ?>">
                              <input type="hidden" name="foto_path" value="<?= h((string) ($propietarioPersonaRecord['foto_path'] ?? '')) ?>">
                              <input type="hidden" name="api_fuente" value="<?= h((string) ($propietarioPersonaRecord['api_fuente'] ?? '')) ?>">
                              <input type="hidden" name="api_ref" value="<?= h((string) ($propietarioPersonaRecord['api_ref'] ?? '')) ?>">

                              <?php foreach ($policiaPersonaEditSections as $sectionTitle => $sectionFields): ?>
                                <div class="section-block">
                                  <h3><?= h($propietarioPersonaRol . ' · ' . $sectionTitle) ?></h3>
                                  <div class="field-grid"><?= render_editable_fields($propietarioPersonaRecord, $sectionFields, 'propietario-persona-' . (int) $row['id']) ?></div>
                                </div>
                              <?php endforeach; ?>
                            </form>
                          </div>
                        <?php endif; ?>
                      </div>

                      <div class="tab-pane fade" id="<?= h($propietarioPaneId) ?>-registro" role="tabpanel">
                        <div class="editable-shell" data-edit-shell="propietario-registro-<?= (int) $row['id'] ?>">
                          <div class="editable-toolbar">
                            <div></div>
                            <div class="editable-actions">
                              <button type="button" class="btn-shell js-edit-start" data-shell="propietario-registro-<?= (int) $row['id'] ?>">Editar registro propietario</button>
                              <div class="editable-actions" data-edit-actions="propietario-registro-<?= (int) $row['id'] ?>" hidden>
                                <button type="button" class="btn-shell js-edit-cancel" data-shell="propietario-registro-<?= (int) $row['id'] ?>">Cancelar</button>
                                <button type="submit" class="btn-shell btn-primary" form="propietario-registro-inline-form-<?= (int) $row['id'] ?>">Guardar</button>
                              </div>
                            </div>
                          </div>

                          <div class="inline-edit-error" id="propietario-registro-inline-error-<?= (int) $row['id'] ?>"></div>

                          <div class="editable-view" data-edit-view="propietario-registro-<?= (int) $row['id'] ?>">
                            <article class="record-card dosage-record participant-registry-record owner-registry-record">
                              <header class="dosage-record-head"><h5>Registro propietario</h5></header>
                              <dl class="dosage-detail-grid"><?= render_record_field_lines($propietarioRegistroRecord, $propietarioRecordViewFields) ?></dl>
                            </article>
                          </div>

                          <form class="editable-form js-inline-ajax-form" id="propietario-registro-inline-form-<?= (int) $row['id'] ?>" data-shell="propietario-registro-<?= (int) $row['id'] ?>" data-error="propietario-registro-inline-error-<?= (int) $row['id'] ?>" method="post" hidden>
                            <input type="hidden" name="action" value="save_propietario_record_inline">
                            <input type="hidden" name="propietario_id" value="<?= (int) $row['id'] ?>">
                            <div class="section-block">
                              <h3>Registro propietario</h3>
                              <div class="field-grid"><?= render_editable_fields($row, $propietarioRegistroEditFields, 'propietario-reg-' . (int) $row['id']) ?></div>
                            </div>
                          </form>
                        </div>
                      </div>

                      <div class="tab-pane fade" id="<?= h($propietarioPaneId) ?>-manifestacion" role="tabpanel">
                        <?php if ($propietarioPersonaId <= 0): ?>
                          <div class="empty-state">No hay persona vinculada para registrar manifestaciones.</div>
                        <?php else: ?>
                          <?= render_participant_manifestation_section($propietarioManifestaciones, $propietarioPersonaId, (int) $accidente_id, 'propietario-manifestacion-workbench-' . (int) $row['id'], 'propietario-manifestacion-frame-' . (int) $row['id'], $returnToParticipantes, 'No hay manifestaciones registradas para esta persona en este accidente.', true, $propietarioManifestUrl) ?>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php $participantPaneIndex++; ?>

      <div class="tab-pane fade <?= $participantPaneIndex === 0 ? 'show active' : '' ?>" id="familiar-fallecido" role="tabpanel">
        <div class="tab-panel familiar-panel">
          <?php if (!$familiares): ?>
            <div class="empty-state">No hay familiares de fallecidos registrados para este accidente.</div>
          <?php else: ?>
            <div class="inner-tabs nav nav-tabs flex-nowrap" id="familiar-fallecido-personas-tabs" role="tablist">
              <?php foreach ($familiares as $familiarIndex => $row): ?>
                <?php
                  $famRecord = project_prefixed_record($row, 'fam_');
                  $fallRecord = project_prefixed_record($row, 'fall_');
                  $nombreFamiliar = trim((string) (($famRecord['nombres'] ?? '') . ' ' . ($famRecord['apellido_paterno'] ?? '') . ' ' . ($famRecord['apellido_materno'] ?? '')));
                  $nombreFallecido = trim((string) (($fallRecord['nombres'] ?? '') . ' ' . ($fallRecord['apellido_paterno'] ?? '') . ' ' . ($fallRecord['apellido_materno'] ?? '')));
                  $familiarTabId = 'familiar-registro-' . (int) $row['id'];
                ?>
                <button class="nav-link <?= $familiarIndex === 0 ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#<?= h($familiarTabId) ?>" type="button" role="tab">
                  <?= h($nombreFamiliar !== '' ? $nombreFamiliar : 'Sin familiar asociado') ?>
                  <span class="tab-mini"><?= h((string) (($row['parentesco'] ?? '') !== '' ? $row['parentesco'] : 'Sin parentesco')) ?></span>
                </button>
              <?php endforeach; ?>
            </div>

            <div class="tab-content mt-2">
              <?php foreach ($familiares as $familiarIndex => $row): ?>
                <?php
                  $famRecord = project_prefixed_record($row, 'fam_');
                  $fallRecord = project_prefixed_record($row, 'fall_');
                  $nombreFamiliar = trim((string) (($famRecord['nombres'] ?? '') . ' ' . ($famRecord['apellido_paterno'] ?? '') . ' ' . ($famRecord['apellido_materno'] ?? '')));
                  $nombreFallecido = trim((string) (($fallRecord['nombres'] ?? '') . ' ' . ($fallRecord['apellido_paterno'] ?? '') . ' ' . ($fallRecord['apellido_materno'] ?? '')));
	                  $familiarWa = preg_replace('/\D+/', '', (string) ($famRecord['celular'] ?? ''));
	                  $familiarWhatsAppMessages = whatsapp_message_pack($modalidades, $A['fecha_accidente'] ?? null, \App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0)) ?? null, $A['registro_sidpol'] ?? null);
	                  $familiarManifestUrl = 'marcador_manifestacion_familiar.php?fam_id=' . (int) $row['id'];
	                  $familiarPersonaId = (int) ($row['familiar_persona_id'] ?? 0);
	                  $familiarManifestaciones = $manifestacionesPorPersona[$familiarPersonaId] ?? [];
	                  $returnToParticipantes = $_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id);
	                  $familiarTabId = 'familiar-registro-' . (int) $row['id'];
	                  $familiarPaneId = 'familiar-detalle-' . (int) $row['id'];
	                ?>
                <div class="tab-pane fade <?= $familiarIndex === 0 ? 'show active' : '' ?>" id="<?= h($familiarTabId) ?>" role="tabpanel">
                  <div class="inner-panel">
                    <div class="person-hero">
                      <div class="person-title">
                        <h2>
                          <span class="person-name-copy">
                            <span><?= h($nombreFamiliar !== '' ? $nombreFamiliar : 'Sin familiar asociado') ?></span>
                            <?php if ($nombreFamiliar !== ''): ?><button type="button" class="copy-name-btn js-copy-name" data-copy-text="<?= h($nombreFamiliar) ?>" aria-label="Copiar nombre" title="Copiar nombre">Copiar</button><?php endif; ?>
                            <span class="person-quick-actions">
                              <?php if ($familiarWa !== ''): ?>
                                <?= render_whatsapp_message_actions($familiarWa, $familiarWhatsAppMessages) ?>
                              <?php endif; ?>
                            </span>
                          </span>
                        </h2>
                        <p>Familiar de <?= h($nombreFallecido !== '' ? $nombreFallecido : 'Sin fallecido asociado') ?></p>
                      </div>
                      <div class="chip-row">
                        <span class="chip-simple"><?= h((string) (($row['parentesco'] ?? '') !== '' ? $row['parentesco'] : 'Sin parentesco')) ?></span>
                        <span class="chip-simple"><?= h(trim((string) (((string) ($famRecord['tipo_doc'] ?? '') !== '' ? person_doc_label((string) ($famRecord['tipo_doc'] ?? '')) . ' ' : '') . ($famRecord['num_doc'] ?? '')))) ?></span>
                        <span class="chip-simple">Fallecido: <?= h(trim((string) (((string) ($fallRecord['tipo_doc'] ?? '') !== '' ? person_doc_label((string) ($fallRecord['tipo_doc'] ?? '')) . ' ' : '') . ($fallRecord['num_doc'] ?? '')))) ?></span>
                      </div>
                    </div>


                    <div class="inner-tabs nav nav-tabs flex-nowrap" id="<?= h($familiarPaneId) ?>-tabs" role="tablist">
                      <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#<?= h($familiarPaneId) ?>-persona" type="button" role="tab">
                        Persona
                        <span class="tab-mini">Familiar</span>
                      </button>
                      <button class="nav-link" data-bs-toggle="tab" data-bs-target="#<?= h($familiarPaneId) ?>-manifestacion" type="button" role="tab">
                        Manifestación
                        <span class="tab-mini"><?= count($familiarManifestaciones) ?> registro(s)</span>
                      </button>
                    </div>

                    <div class="tab-content mt-2">
                      <div class="tab-pane fade show active" id="<?= h($familiarPaneId) ?>-persona" role="tabpanel">
                        <?php if ($familiarPersonaId <= 0): ?>
                          <div class="empty-state">No hay persona vinculada para este familiar.</div>
                        <?php else: ?>
                          <div class="editable-shell" data-edit-shell="familiar-persona-<?= (int) $row['id'] ?>">
                            <div class="editable-toolbar">
                              <div></div>
                              <div class="editable-actions">
                                <button type="button" class="btn-shell js-edit-start" data-shell="familiar-persona-<?= (int) $row['id'] ?>">Editar persona</button>
                                <div class="editable-actions" data-edit-actions="familiar-persona-<?= (int) $row['id'] ?>" hidden>
                                  <button type="button" class="btn-shell js-edit-cancel" data-shell="familiar-persona-<?= (int) $row['id'] ?>">Cancelar</button>
                                  <button type="submit" class="btn-shell btn-primary" form="familiar-inline-form-<?= (int) $row['id'] ?>">Guardar</button>
                                </div>
                              </div>
                            </div>

                            <div class="inline-edit-error" id="familiar-inline-error-<?= (int) $row['id'] ?>"></div>

                            <div class="editable-view person-primary-grid" data-edit-view="familiar-persona-<?= (int) $row['id'] ?>">
                              <?php foreach ($policiaPersonaSections as $sectionTitle => $sectionFields): ?>
                                <article class="record-card dosage-record person-primary-record">
                                  <header class="dosage-record-head"><h5><?= h($sectionTitle) ?></h5></header>
                                  <dl class="dosage-detail-grid"><?= render_record_field_lines($famRecord, $sectionFields) ?></dl>
                                </article>
                              <?php endforeach; ?>
                            </div>

                            <form class="editable-form js-inline-ajax-form js-persona-inline-form" id="familiar-inline-form-<?= (int) $row['id'] ?>" data-shell="familiar-persona-<?= (int) $row['id'] ?>" data-error="familiar-inline-error-<?= (int) $row['id'] ?>" method="post" hidden>
                              <input type="hidden" name="action" value="save_persona_inline">
                              <input type="hidden" name="persona_id" value="<?= (int) ($row['familiar_persona_id'] ?? 0) ?>">
                              <input type="hidden" name="foto_path" value="<?= h((string) ($famRecord['foto_path'] ?? '')) ?>">
                              <input type="hidden" name="api_fuente" value="<?= h((string) ($famRecord['api_fuente'] ?? '')) ?>">
                              <input type="hidden" name="api_ref" value="<?= h((string) ($famRecord['api_ref'] ?? '')) ?>">

                              <?php foreach ($policiaPersonaEditSections as $sectionTitle => $sectionFields): ?>
                                <div class="section-block">
                                  <h3><?= h('Familiar · ' . $sectionTitle) ?></h3>
                                  <div class="field-grid"><?= render_editable_fields($famRecord, $sectionFields, 'familiar-' . (int) $row['id']) ?></div>
                                </div>
                              <?php endforeach; ?>
                            </form>
                          </div>
                        <?php endif; ?>
                      </div>

                      <div class="tab-pane fade" id="<?= h($familiarPaneId) ?>-manifestacion" role="tabpanel">
                        <?php if ($familiarPersonaId <= 0): ?>
                          <div class="empty-state">No hay persona vinculada para registrar manifestaciones.</div>
                        <?php else: ?>
                          <?= render_participant_manifestation_section($familiarManifestaciones, $familiarPersonaId, (int) $accidente_id, 'familiar-manifestacion-workbench-' . (int) $row['id'], 'familiar-manifestacion-frame-' . (int) $row['id'], $returnToParticipantes, 'No hay manifestaciones registradas para esta persona en este accidente.', true, $familiarManifestUrl) ?>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php $participantPaneIndex++; ?>

      <div class="tab-pane fade <?= $participantPaneIndex === 0 ? 'show active' : '' ?>" id="abogados" role="tabpanel">
        <div class="tab-panel abogados-panel">
          <?php if (!$abogados): ?>
            <div class="empty-state">No hay abogados registrados para este accidente.</div>
          <?php else: ?>
            <div class="module-grid">
              <?php foreach ($abogados as $row): ?>
                <?php
                  $nombreAbogado = trim((string) (($row['apellido_paterno'] ?? '') . ' ' . ($row['apellido_materno'] ?? '') . ', ' . ($row['nombres'] ?? '')));
                  $abogadoCelular = (string) ($row['celular'] ?? '');
                  $abogadoWa = preg_replace('/\D+/', '', $abogadoCelular);
                  $abogadoWhatsAppMessages = whatsapp_message_pack($modalidades, $A['fecha_accidente'] ?? null, \App\Support\AccidentPlace::fromRecord($A, 'lugar', (int) ($A['accidente_id'] ?? $A['id'] ?? 0)) ?? null, $A['registro_sidpol'] ?? null);
                  $contactoAbogado = trim((string) ($row['celular'] ?? ''));
                  if (($row['email'] ?? '') !== '') {
                      $contactoAbogado .= $contactoAbogado !== '' ? ' · ' . $row['email'] : $row['email'];
                  }
                ?>
                <article class="module-card lawyer-record-card" id="sidebar-abogado-<?= (int) $row['id'] ?>">
                  <header>
                    <div>
                      <h4>
                        <span class="module-title-copy">
                          <span><?= h($nombreAbogado !== '' ? $nombreAbogado : 'Sin nombre') ?></span>
                          <span class="chip-simple"><?= !empty($row['es_actual']) ? '✅' : 'Anterior' ?></span>
                          <?php if ($nombreAbogado !== ''): ?><button type="button" class="copy-name-btn js-copy-name" data-copy-text="<?= h($nombreAbogado) ?>" aria-label="Copiar nombre" title="Copiar nombre">Copiar</button><?php endif; ?>
                          <?php if ($abogadoWa !== ''): ?>
                            <span class="person-quick-actions">
                              <?= render_whatsapp_message_actions($abogadoWa, $abogadoWhatsAppMessages) ?>
                            </span>
                          <?php endif; ?>
                        </span>
                      </h4>
                      <p><?= h((string) (($row['persona_rep_nom'] ?? '') !== '' ? $row['persona_rep_nom'] : 'Sin persona asociada')) ?></p>
                    </div>
                  </header>
                  <div class="editable-shell" data-edit-shell="abogado-<?= (int) $row['id'] ?>">
                    <div class="editable-toolbar">
                      <div class="record-actions" style="margin-top:0">
                        <a class="btn-shell btn-citacion" href="marcador_abogado.php?abogado_id=<?= (int) $row['id'] ?>&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>">Notificaci&oacute;n</a>

                        <a class="btn-shell" href="abogado_eliminar.php?id=<?= (int) $row['id'] ?>&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>">Eliminar</a>
                      </div>
                      <div class="editable-actions">
                        <button type="button" class="btn-shell js-edit-start" data-shell="abogado-<?= (int) $row['id'] ?>">Editar</button>
                        <div class="editable-actions" data-edit-actions="abogado-<?= (int) $row['id'] ?>" hidden>
                          <button type="button" class="btn-shell js-edit-cancel" data-shell="abogado-<?= (int) $row['id'] ?>">Cancelar</button>
                          <button type="submit" class="btn-shell btn-primary" form="abogado-inline-form-<?= (int) $row['id'] ?>">Guardar</button>
                        </div>
                      </div>
                    </div>

                    <div class="module-card-panel">
                    <div class="inline-edit-error" id="abogado-inline-error-<?= (int) $row['id'] ?>"></div>

                    <div class="editable-view person-primary-grid lawyer-primary-grid" data-edit-view="abogado-<?= (int) $row['id'] ?>">
                      <?php foreach ($abogadoSections as $sectionTitle => $sectionFields): ?>
                        <article class="record-card dosage-record person-primary-record lawyer-detail-record">
                          <header class="dosage-record-head"><h5><?= h($sectionTitle) ?></h5></header>
                          <dl class="dosage-detail-grid"><?= render_record_field_lines($row, $sectionFields) ?></dl>
                        </article>
                      <?php endforeach; ?>
                    </div>

                    <form class="editable-form js-inline-ajax-form" id="abogado-inline-form-<?= (int) $row['id'] ?>" data-shell="abogado-<?= (int) $row['id'] ?>" data-error="abogado-inline-error-<?= (int) $row['id'] ?>" method="post" hidden>
                      <input type="hidden" name="action" value="save_abogado_inline">
                      <input type="hidden" name="abogado_id" value="<?= (int) $row['id'] ?>">
                      <?php foreach ($abogadoEditSections as $sectionTitle => $sectionFields): ?>
                        <div class="section-block">
                          <h3><?= h($sectionTitle) ?></h3>
                          <div class="field-grid"><?= render_editable_fields($row, $sectionFields, 'abogado-' . (int) $row['id']) ?></div>
                        </div>
                      <?php endforeach; ?>
                    </form>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php $participantPaneIndex++; ?>

          </div>
        </div>
      </div>

            <div class="tab-pane fade" id="oficios" aria-labelledby="oficios-tab" role="tabpanel">
              <div class="inner-panel tab-panel main-module-panel main-panel-oficios">
                <div class="module-actions" style="margin-bottom:8px;">
                  <a class="btn-shell document-new-button js-inline-open" data-workbench="oficio-modal" data-frame="oficio-modal-frame" data-title="Nuevo oficio" data-presentation="modal" aria-label="Nuevo oficio" href="oficios_nuevo.php?embed=1&accidente_id=<?= (int) $accidente_id ?>&return_to=<?= urlencode('accidente_vista_tabs.php?accidente_id=' . (int) $accidente_id . '&tab=oficios') ?>">Nuevo <span aria-hidden="true">+</span></a>
	                  <label class="module-category-filter">Categoría
	                    <select class="js-document-category-filter" data-list="oficios">
	                      <option value="">Todas</option>
	                      <option value="__sin_categoria__">Sin categoría</option>
	                      <?php foreach ($categoriasDocumentales as $categoriaFiltro): ?><option value="<?= h((string) $categoriaFiltro) ?>"><?= h((string) $categoriaFiltro) ?></option><?php endforeach; ?>
	                    </select>
	                  </label>
	                  <label class="module-category-filter">Tipo de asunto
	                    <select class="js-document-type-filter" data-list="oficios">
	                      <option value="">Todos</option>
	                      <option value="SOLICITAR">Solicita</option>
	                      <option value="REMITIR">Remite</option>
	                    </select>
	                  </label>
	                </div>

                <?php if (!$oficios): ?>
                  <div class="empty-state">No hay oficios registrados para este accidente.</div>
                <?php else: ?>
                  <div class="module-grid">
                    <?php foreach ($oficios as $row): ?>
                      <?php
                        $oficioIcon = oficio_icon($row);
                        $oficioEstadoClass = oficio_status_class((string) ($row['estado'] ?? ''));
                        $oficioCategoria = trim((string) ($row['categoria'] ?? '')) ?: 'Sin categoría';
                        $oficioEntidad = trim((string) ($row['entidad'] ?? ''));
                        if ($oficioEntidad === '') {
                            $oficioEntidad = trim((string) ($row['persona_destino_manual'] ?? '')) ?: 'Sin entidad destino';
                        }
                        $oficioNumeroCompleto = 'Oficio N° ' . trim((string) ($row['numero'] ?? ''))
                          . '-' . trim((string) ($row['anio'] ?? ''))
                          . '-DIRNOS-DIRTTSV/DIVPIAT-UIAT-NORTE';
                        $oficioDownloadText = mb_strtolower((string) (($row['asunto_nombre'] ?? '') . ' ' . ($row['asunto_detalle'] ?? '') . ' ' . ($row['motivo'] ?? '')), 'UTF-8');
                        $oficioTipo = strtoupper(trim((string) ($row['asunto_tipo'] ?? '')));
                        $oficioEsDefuncionReniec = \App\Support\DefuncionReniec::matches($oficioDownloadText);
                        $oficioEsCamara = (str_contains($oficioDownloadText, 'camara') || str_contains($oficioDownloadText, 'cámara') || str_contains($oficioDownloadText, 'camaras') || str_contains($oficioDownloadText, 'cámaras')) && (str_contains($oficioDownloadText, 'video') || str_contains($oficioDownloadText, 'vigilancia'));
                        $oficioEsRemitir = $oficioTipo === 'REMITIR' || str_contains($oficioDownloadText, 'remitir diligencia');
                        $oficioEsDosaje = str_contains($oficioDownloadText, 'dosaje et') || str_contains($oficioDownloadText, 'resultado dosaje') || preg_match('/resultado.*dosaje/u', $oficioDownloadText);
                        $oficioEsPeritaje = str_contains($oficioDownloadText, 'peritaje de constat');
                        $oficioEsNecropsia = str_contains($oficioDownloadText, 'protocolo de necropsia') || str_contains($oficioDownloadText, 'necropsia') || str_contains($oficioDownloadText, 'autopsia');
                        $oficioEsSunarpHistorial = str_contains($oficioDownloadText, 'sunarp') || (str_contains($oficioDownloadText, 'historial') && str_contains($oficioDownloadText, 'transferenc'));
                        $oficioEsInformacionCertificadoUper = (str_contains($oficioDownloadText, 'informacion') || str_contains($oficioDownloadText, 'información')) && str_contains($oficioDownloadText, 'certificado');
                        $oficioEsInformacionDiligencias = (str_contains($oficioDownloadText, 'informacion') || str_contains($oficioDownloadText, 'información')) && str_contains($oficioDownloadText, 'diligenc');
                        $oficioEsIdentificacionCadaver = $oficioTipo==='SOLICITAR' && \App\Support\IdentificacionCadaver::matches($oficioDownloadText);
                        if($oficioEsIdentificacionCadaver)$oficioEsNecropsia=false;
                        $oficioEsInformeMedico = str_contains($oficioDownloadText, 'informe') && (str_contains($oficioDownloadText, 'medico') || str_contains($oficioDownloadText, 'médico'));
                      ?>
                      <article class="module-card oficio-compact-card" data-document-list="oficios" data-category="<?= h(trim((string) ($row['categoria'] ?? ''))) ?>" data-type="<?= h($oficioTipo) ?>">
                        <header>
                          <div>
                            <h4 title="<?= h($oficioCategoria . ' — ' . $oficioEntidad) ?>">
                              <?= h($oficioIcon) ?> <?= h($oficioCategoria) ?> — <?= h($oficioEntidad) ?>
                              <?php if (!empty($row['tiene_documento_recibido'])): ?><span class="document-link-check" role="img" aria-label="Documento recibido registrado" title="Documento recibido registrado">✅</span><?php endif; ?>
                            </h4>

                          </div>

                        </header>
                        <div class="module-meta" title="<?= h(trim((string) ($row['referencia_texto'] ?? '') . ' · ' . (string) ($row['motivo'] ?? ''), ' ·')) ?>">
                          <span class="oficio-number"><?= h($oficioNumeroCompleto) ?></span>
                          <span class="chip-simple"><?= h((string) (($row['asunto_nombre'] ?? '') !== '' ? $row['asunto_nombre'] : 'Sin asunto')) ?></span>
                          <span class="chip-simple">Fecha: <?= h(fecha_simple($row['fecha_emision'] ?? null)) ?></span>
                          <?php if (!empty($row['veh_placa'])): ?><span class="chip-simple"><?= h(trim((string) (($row['veh_ut'] ?? '') . ' · ' . ($row['veh_placa'] ?? '')))) ?></span><?php endif; ?>
                          <?php if (!empty(trim((string) ($row['persona_nombre'] ?? '')))): ?><span class="chip-simple"><?= h(trim((string) $row['persona_nombre'])) ?></span><?php endif; ?>
                        </div>


                        <div class="module-actions">
                          <select aria-label="Estado del oficio" class="module-status-select <?= h($oficioEstadoClass) ?> js-quick-oficio-status" data-oficio-id="<?= (int) $row['id'] ?>" data-prev="<?= h((string) ($row['estado'] ?? 'BORRADOR')) ?>">
                            <?php foreach ($oficioEstados as $estadoOpt): ?>
                              <option value="<?= h((string) $estadoOpt) ?>" <?= (string) ($row['estado'] ?? 'BORRADOR') === (string) $estadoOpt ? 'selected' : '' ?>><?= h((string) $estadoOpt) ?></option>
                            <?php endforeach; ?>
                          </select>
                          <?php if ($oficioEsDefuncionReniec): ?><a class="btn-shell btn-docx" href="word_oficio_defuncion_reniec.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar defunción" aria-label="Descargar defunción">📄</a><?php endif; ?>
                          <?php if ($oficioEsCamara): ?><a class="btn-shell btn-docx" href="word_oficio_camaras.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar cámara" aria-label="Descargar cámara">📄</a><?php endif; ?>
                          <?php if ($oficioEsRemitir): ?><a class="btn-shell btn-docx" href="oficio_remitir_diligencia.php?oficio_id=<?= (int) $row['id'] ?><?= !empty($row['accid']) ? '&accidente_id=' . urlencode((string) $row['accid']) : '' ?>" title="Descargar remitir" aria-label="Descargar remitir">📄</a><?php endif; ?>
                          <?php if ($oficioEsDosaje): ?><a class="btn-shell btn-docx" href="oficio_resultado_dosaje.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar dosaje" aria-label="Descargar dosaje">📄</a><?php endif; ?>
                          <?php if ($oficioEsPeritaje): ?><a class="btn-shell btn-peritaje" href="oficio_peritaje.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar oficio de peritaje" aria-label="Descargar oficio de peritaje">📄</a><?php endif; ?>
                          <?php if ($oficioEsNecropsia): ?><a class="btn-shell btn-necropsia" href="oficio_protocolo.php?oficio_id=<?= (int) $row['id'] ?><?= !empty($row['inv_per_id']) ? '&inv_id=' . urlencode((string) $row['inv_per_id']) : '' ?>" title="Descargar oficio de protocolo de necropsia" aria-label="Descargar oficio de protocolo de necropsia">📄</a><?php endif; ?>
                          <?php if ($oficioEsSunarpHistorial): ?><a class="btn-shell btn-docx" href="word_oficio_sunarp_historial_transferencias.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar SUNARP" aria-label="Descargar SUNARP">📄</a><?php endif; ?>
                          <?php if ($oficioEsInformacionCertificadoUper): ?><a class="btn-shell btn-docx" href="word_oficio_informacion_certificado_uper.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar UPER" aria-label="Descargar UPER">📄</a><?php endif; ?>
                          <?php if ($oficioEsInformacionDiligencias): ?><a class="btn-shell btn-docx" href="word_oficio_informacion_diligencias_comisaria.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar diligencias" aria-label="Descargar diligencias">📄</a><?php endif; ?>
                          <?php if ($oficioEsIdentificacionCadaver): ?><a class="btn-shell btn-docx" href="word_oficio_identificacion_cadaver.php?oficio_id=<?= (int)$row['id'] ?>" title="Descargar oficio de identificación de cadáver" aria-label="Descargar oficio de identificación de cadáver">📄</a><?php endif; ?>
                          <?php if ($oficioEsInformeMedico): ?><a class="btn-shell btn-docx" href="word_oficio_informe_medico.php?oficio_id=<?= (int) $row['id'] ?>" title="Descargar informe medico" aria-label="Descargar informe medico">📄</a><?php endif; ?>
                          <a class="btn-shell btn-documento-recibido js-inline-open" href="documento_recibido_nuevo.php?accidente_id=<?= (int) $accidente_id ?>&referencia_oficio_id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id . '&tab=documentos')) ?>" data-workbench="documento-recibido-modal" data-frame="documento-recibido-modal-frame" data-title="Nuevo documento recibido" data-presentation="modal" title="Registrar documento recibido en respuesta a este oficio" aria-label="Registrar documento recibido en respuesta a este oficio">📥</a>
                          <a class="btn-shell js-inline-open" href="oficios_leer.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="oficio-modal" data-frame="oficio-modal-frame" data-title="Ver oficio" data-presentation="modal" title="Ver oficio" aria-label="Ver oficio">👁️</a>
                          <a class="btn-shell js-inline-open" href="oficios_editar.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="oficio-modal" data-frame="oficio-modal-frame" data-title="Editar oficio" title="Editar oficio" aria-label="Editar oficio">✏️</a>
                          <?php if (\App\Support\Access::canDeleteCaseRecord($accidente_id)): ?><a class="btn-shell js-inline-open" href="oficios_eliminar.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="oficio-modal" data-frame="oficio-modal-frame" data-title="Eliminar oficio" title="Eliminar oficio" aria-label="Eliminar oficio">X</a><?php endif; ?>
                        </div>
                      </article>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>


            <div class="tab-pane fade" id="documentos-recibidos" role="tabpanel" aria-labelledby="documentos-recibidos-tab">
              <div class="inner-panel tab-panel main-module-panel">
                <div class="module-actions" style="margin-bottom:8px;">
                  <a class="btn-shell document-new-button js-inline-open" data-workbench="documento-recibido-modal" data-frame="documento-recibido-modal-frame" data-title="Nuevo documento recibido" aria-label="Nuevo documento recibido" href="documento_recibido_nuevo.php?embed=1&accidente_id=<?= (int) $accidente_id ?>&return_to=<?= urlencode('accidente_vista_tabs.php?accidente_id=' . (int) $accidente_id . '&tab=documentos-recibidos') ?>">Nuevo <span aria-hidden="true">+</span></a>
                  <label class="module-category-filter">Categoría
                    <select class="js-document-category-filter" data-list="recibidos">
                      <option value="">Todas</option>
                      <option value="__sin_categoria__">Sin categoría</option>
                      <?php foreach ($categoriasDocumentales as $categoriaFiltro): ?><option value="<?= h((string) $categoriaFiltro) ?>"><?= h((string) $categoriaFiltro) ?></option><?php endforeach; ?>
                    </select>
                  </label>
                </div>
                <?php if (!$documentosRecibidos): ?>
                  <div class="empty-state">No hay documentos recibidos registrados para este accidente.</div>
                <?php else: ?>
                  <div class="received-table-scroll" role="region" aria-label="Documentos recibidos por columnas" tabindex="0">
                    <table class="received-table">
                      <caption class="received-table-caption">Documentos recibidos del expediente</caption>
                      <thead><tr><th scope="col">Fecha del documento</th><th scope="col">Documento</th><th scope="col">Categoría</th><th scope="col">Entidad / remitente</th><th scope="col">Contenido</th><th scope="col">Anexos</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
                      <tbody>
                    <?php foreach ($documentosRecibidos as $row): ?>
                      <?php
                        $documentoIcon = documento_recibido_icon($row);
                        $docEstado = trim((string) ($row['estado'] ?? ''));
                        $docEstadoClass = mb_strtolower($docEstado, 'UTF-8') === 'revisado'
                          ? 'chip-status-ok'
                          : (mb_strtolower($docEstado, 'UTF-8') === 'archivado' ? 'chip-testigo' : 'chip-status-warn');
                      ?>
                      <tr data-document-list="recibidos" data-category="<?= h(trim((string) ($row['categoria'] ?? ''))) ?>">
                        <td class="received-date"><?= h(fecha_simple($row['fecha_documento_resuelta'] ?? $row['fecha_documento'] ?? $row['fecha'] ?? null)) ?></td>
                        <td class="received-document"><?= h(trim(implode(' ', array_filter([
                          trim((string) ($row['tipo_documento'] ?? '')),
                          trim((string) ($row['numero_documento'] ?? '')),
                          trim((string) ($row['siglas_documento'] ?? '')),
                        ], static fn($part) => $part !== ''))) ?: 'Sin identificación de documento') ?></td>
                        <td><?= h($documentoIcon) ?> <?= h(trim((string) ($row['categoria'] ?? '')) ?: 'Sin categoría') ?></td>
                        <td><?= h(trim((string) ($row['entidad_persona'] ?? '')) ?: 'Sin entidad / persona') ?></td>
                        <td class="received-content"><button type="button" class="received-content-toggle" aria-expanded="false" title="Haz clic para leer el contenido completo"><span class="received-content-text"><?= nl2br(h(trim((string) ($row['contenido'] ?? '')) ?: '—')) ?></span></button></td>
                        <td class="received-annex-cell">
                          <?php $annexes = $receivedAnnexes[(int)$row['id']] ?? []; ?>
                          <?php if ($annexes): ?>
                            <button type="button" class="received-annex-trigger" popovertarget="received-annexes-<?= (int)$row['id'] ?>" aria-label="Ver <?= count($annexes) ?> anexos">📎 <?= count($annexes) ?></button>
                            <div class="received-annex-popover" id="received-annexes-<?= (int)$row['id'] ?>" popover>
                              <strong>Anexos del documento</strong>
                              <ol><?php foreach ($annexes as $description): ?><li><?= nl2br(h($description)) ?></li><?php endforeach; ?></ol>
                            </div>
                          <?php else: ?><span class="received-no-annex">—</span><?php endif; ?>
                        </td>
                        <td class="received-status-cell"><span class="received-status-dot <?= h($docEstadoClass) ?>" role="img" title="<?= h($docEstado !== '' ? $docEstado : 'Sin estado') ?>" aria-label="<?= h($docEstado !== '' ? $docEstado : 'Sin estado') ?>" tabindex="0"></span></td>
                        <?php
                          $docDerivarUrl = 'diligenciapendiente_nuevo.php?accidente_id=' . (int) $accidente_id
                            . '&documento_recibido_id=' . (int) $row['id']
                            . '&return_to=' . urlencode('accidente_vista_tabs.php?accidente_id=' . (int) $accidente_id . '&tab=documentos');
                        ?>
                        <td><div class="module-actions received-actions">
                          <a class="btn-shell btn-primary" href="<?= h($docDerivarUrl) ?>">Derivar</a>
                          <a class="btn-shell js-inline-open" href="documento_recibido_ver.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="documento-recibido-modal" data-frame="documento-recibido-modal-frame" data-title="Ver documento recibido" data-presentation="modal" title="Ver" aria-label="Ver documento recibido"><span aria-hidden="true">👁️</span></a>
                          <a class="btn-shell js-inline-open" href="documento_recibido_editar.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="documento-recibido-modal" data-frame="documento-recibido-modal-frame" data-title="Editar documento recibido" data-presentation="modal" title="Editar" aria-label="Editar documento recibido"><span aria-hidden="true">✏️</span></a>
                          <a class="btn-shell js-inline-open" href="documento_recibido_eliminar.php?id=<?= (int) $row['id'] ?>&embed=1&return_to=<?= urlencode($_SERVER['REQUEST_URI'] ?? ('accidente_vista_tabs.php?accidente_id=' . $accidente_id)) ?>" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-title="Eliminar documento recibido" title="Eliminar" aria-label="Eliminar documento recibido"><span aria-hidden="true">X</span></a>
                        </div></td>
                      </tr>
                    <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <div class="tab-pane fade" id="documentos-actas" role="tabpanel" aria-labelledby="documentos-actas-tab">
              <div class="inner-panel tab-panel main-module-panel">
                <div class="actas-list-toolbar">
                  <details class="actas-new-selector">
                    <summary><span aria-hidden="true">＋</span> Nuevo <span aria-hidden="true">⌄</span></summary>
                    <div class="actas-new-options" aria-label="Tipo de acta">
                      <span class="actas-new-label">Selecciona el acta que deseas realizar</span>
                      <a class="js-inline-open" href="acta_entrega_vehiculo_form.php?accidente_id=<?= (int) $accidente_id ?>&amp;embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-title="Nueva acta de entrega de vehículo">Acta de entrega de vehículo</a>
                      <a class="js-inline-open" href="acta_visualizacion_form.php?accidente_id=<?= (int) $accidente_id ?>&amp;embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-presentation="modal" data-title="Nueva acta de visualización">Acta de visualización</a>
                      <?php if (safe_table_exists($pdo, 'actas_recepcion_video')): ?><a class="js-inline-open" href="acta_recepcion_video_form.php?accidente_id=<?= (int) $accidente_id ?>&amp;embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-title="Nueva acta de recepción de video">Acta de recepción de video</a><?php endif; ?>
                    </div>
                  </details>
                  <span class="actas-list-count"><?= count($actas) + count($actasVisualizacion) + count($actasRecepcionVideo) ?> acta(s) registrada(s)</span>
                </div>
                <h2 class="actas-list-title">Actas del expediente</h2>
                <?php if (!$actaEntregaTemplateAvailable): ?>
                  <div class="empty-state" style="margin-bottom:10px;">Para habilitar la descarga, sube la plantilla como <strong>acta_entrega_vehiculo.docx</strong> en la raiz o dentro de <strong>plantillas/</strong>.</div>
                <?php endif; ?>
                <?php if (!$actas && !$actasVisualizacion && !$actasRecepcionVideo): ?>
                  <div class="empty-state">No hay actas registradas para este accidente.</div>
                <?php else: ?>
                  <div class="module-grid actas-record-list" aria-label="Listado de actas registradas">
                    <?php foreach ($actasRecepcionVideo as $row): $videoData = $row['datos']; ?>
                      <article class="module-card">
                        <header><div><h4>Acta de recepción de video #<?= (int) $row['id'] ?></h4><p>Recepción, transferencia a PC, grabación y lacrado</p></div></header>
                        <div class="module-meta">
                          <span class="chip-simple">Fecha: <?= h(fecha_simple($videoData['fecha_acta'] ?? null)) ?></span>
                          <span class="chip-simple">Archivo: <?= h((string) ($videoData['nombre_archivo'] ?? '')) ?></span>
                          <span class="chip-simple">Medio: <?= h((string) ($videoData['medio_grabacion'] ?? '')) ?></span>
                        </div>
                        <div class="module-actions">
                          <a class="btn-shell btn-docx" href="acta_recepcion_video_descargar.php?id=<?= (int) $row['id'] ?>">Descargar Word</a>
                          <a class="btn-shell js-inline-open" href="acta_recepcion_video_form.php?id=<?= (int) $row['id'] ?>&embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-title="Editar acta de recepción de video">Editar</a>
                        </div>
                      </article>
                    <?php endforeach; ?>
                    <?php foreach ($actasVisualizacion as $row): ?>
                      <?php $actaVisualEstado=(string)($row['estado']??'Pendiente'); $actaVisualClass=$actaVisualEstado==='Realizada'?'chip-status-ok':($actaVisualEstado==='Anulada'?'chip-testigo':'chip-status-warn'); ?>
                      <article class="module-card">
                        <header><div><h4>Acta de visualizacion #<?= (int)$row['id'] ?></h4><p>Registro de visualizacion de archivos de videovigilancia</p></div><span class="chip-simple <?=h($actaVisualClass)?>"><?=h($actaVisualEstado)?></span></header>
                        <div class="module-meta">
                          <span class="chip-simple">Fecha: <?=h(fecha_simple($row['fecha_visualizacion']??null))?></span>
                          <span class="chip-simple">Inicio: <?=h(substr((string)($row['hora_inicio']??''),0,5))?></span>
                          <span class="chip-simple"><?= (int)$row['participantes_total'] ?> participante(s)</span>
                          <span class="chip-simple"><?= (int)$row['documentos_total'] ?> oficio(s) / respuesta(s)</span>
                          <span class="chip-simple"><?= (int)$row['discos_total'] ?> disco(s)</span>
                        </div>
                        <?php if(!empty($row['observaciones'])):?><p style="margin-top:10px"><?=nl2br(h((string)$row['observaciones']))?></p><?php endif?>
                        <div class="module-actions">
                          <a class="btn-shell js-inline-open" href="acta_visualizacion_form.php?id=<?=(int)$row['id']?>&amp;embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-presentation="modal" data-title="Editar acta de visualización">Editar</a>
                          <?php if ($actaVisualizacionTemplateAvailable): ?><a class="btn-shell btn-docx" href="acta_visualizacion_descargar.php?id=<?=(int)$row['id']?>">Descargar Word</a><?php endif; ?>
                          <a class="btn-shell js-inline-open" href="acta_visualizacion_eliminar.php?id=<?=(int)$row['id']?>&embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-title="Eliminar acta de visualizacion">Eliminar</a>
                        </div>
                      </article>
                    <?php endforeach; ?>
                    <?php foreach ($actas as $row): ?>
                      <?php
                        $actaEstado = trim((string) ($row['estado'] ?? 'Pendiente'));
                        $actaEstadoClass = $actaEstado === 'Realizada' ? 'chip-status-ok' : ($actaEstado === 'Anulada' ? 'chip-testigo' : 'chip-status-warn');
                        $conductorNombre = trim((string) (($row['conductor_nombres'] ?? '') . ' ' . ($row['conductor_apellido_paterno'] ?? '') . ' ' . ($row['conductor_apellido_materno'] ?? '')));
                        $usaConductorComoPropietario = empty($row['propietario_vehiculo_id']) && empty($row['receptor']);
                        $propietarioNombre = $usaConductorComoPropietario
                          ? $conductorNombre
                          : ((($row['tipo_propietario'] ?? '') === 'JURIDICA')
                            ? trim((string) ($row['razon_social'] ?? ''))
                            : trim((string) (($row['propietario_nombres'] ?? '') . ' ' . ($row['propietario_apellido_paterno'] ?? '') . ' ' . ($row['propietario_apellido_materno'] ?? ''))));
                        $representanteNombre = ($row['tipo_propietario'] ?? '') === 'JURIDICA'
                          ? trim((string) (($row['representante_nombres'] ?? '') . ' ' . ($row['representante_apellido_paterno'] ?? '') . ' ' . ($row['representante_apellido_materno'] ?? '')))
                          : '';
                      ?>
                      <article class="module-card">
                        <header>
                          <div><h4><?= h((string) ($row['tipo'] ?? 'Acta')) ?> #<?= (int) $row['id'] ?></h4><p><?= h((string) (($row['orden_participacion'] ?? '') . ' · Placa ' . ($row['placa'] ?? ''))) ?></p></div>
                          <span class="chip-simple <?= h($actaEstadoClass) ?>"><?= h($actaEstado) ?></span>
                        </header>
                        <div class="module-meta">
                          <span class="chip-simple">Entrega: <?= h(fecha_simple($row['fecha_entrega'] ?? null)) ?></span>
                          <span class="chip-simple"><?= h(substr((string) ($row['hora_inicio'] ?? ''), 0, 5)) ?> a <?= h(substr((string) ($row['hora_culminacion'] ?? ''), 0, 5)) ?></span>
                          <span class="chip-simple">Conductor: <?= h($conductorNombre !== '' ? $conductorNombre : 'Sin conductor') ?></span>
                          <span class="chip-simple">Propietario: <?= h($propietarioNombre !== '' ? $propietarioNombre : 'Sin propietario') ?><?= $usaConductorComoPropietario ? ' (conductor)' : '' ?></span>
                          <?php if (($row['tipo_propietario'] ?? '') === 'JURIDICA'): ?><span class="chip-simple">Representante: <?= h($representanteNombre !== '' ? $representanteNombre : 'Sin representante') ?></span><?php endif; ?>
                        </div>
                        <?php if (!empty($row['observaciones'])): ?><p style="margin-top:10px;"><?= nl2br(h((string) $row['observaciones'])) ?></p><?php endif; ?>
                        <?php if (!empty($row['receptor'])): ?><p><strong>Recibe:</strong> <?= h($row['receptor']['nombre']) ?> · <?= h($row['receptor']['tipo_documento'].' '.$row['receptor']['numero_documento']) ?> · <?= h($row['receptor']['calidad']) ?></p><?php endif; ?>
                        <div class="module-actions">
                          <?php if ($actaEntregaTemplateAvailable): ?><a class="btn-shell btn-docx" href="acta_entrega_vehiculo_descargar.php?id=<?= (int) $row['id'] ?>">Descargar Word</a><?php endif; ?>
                          <a class="btn-shell js-inline-open" href="acta_entrega_vehiculo_form.php?id=<?= (int) $row['id'] ?>&embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-title="Editar acta de entrega de vehiculo">Editar</a>
                          <a class="btn-shell js-inline-open" href="acta_entrega_vehiculo_eliminar.php?id=<?= (int) $row['id'] ?>&embed=1" data-workbench="documentos-workbench" data-frame="documentos-workbench-frame" data-title="Eliminar acta">Eliminar</a>
                        </div>
                      </article>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>
      <div class="tab-pane fade" id="diligencias-pendientes" role="tabpanel">
        <div class="tab-panel main-module-panel main-panel-diligencias">
          <div class="inline-workbench modal-workbench" id="diligencia-modal" role="dialog" aria-modal="true" aria-labelledby="diligencia-modal-title" hidden>
            <div class="modal-workbench-dialog">
              <div class="inline-head">
                <strong id="diligencia-modal-title">Diligencia</strong>
                <button type="button" class="btn-shell js-inline-close" data-workbench="diligencia-modal" data-frame="diligencia-modal-frame" aria-label="Cerrar diligencia">Cerrar</button>
              </div>
              <iframe class="inline-frame" id="diligencia-modal-frame" src="about:blank" loading="lazy" title="Detalle y edición de diligencia"></iframe>
            </div>
          </div>
          <dialog id="diligencia-completar-modal" class="diligencia-completar-modal" aria-labelledby="diligencia-completar-title">
            <form id="diligencia-completar-form">
              <div class="completion-head"><h3 id="diligencia-completar-title">Completar diligencia</h3><button type="button" class="btn-shell js-completion-cancel" aria-label="Cerrar">×</button></div>
              <p>Registra el documento elaborado para marcar la diligencia como realizada.</p>
              <label for="diligencia-completar-documento">Documento realizado</label>
              <input id="diligencia-completar-documento" name="documento_realizado" type="text" maxlength="255" required placeholder="Ej.: Acta de visualización de video" autocomplete="off">
              <div class="completion-actions"><button type="button" class="btn-shell js-completion-cancel">Cancelar</button><button type="submit" class="btn-shell btn-primary">Guardar como realizado</button></div>
            </form>
          </dialog>
          <div class="module-actions" style="margin-bottom:8px;">
            <button type="button" class="btn-shell btn-primary js-diligencias-ocr-open" data-accidente-id="<?= (int) $accidente_id ?>">Subir lista por imagen</button>
            <a class="btn-shell js-inline-open" href="diligenciapendiente_nuevo.php?accidente_id=<?= (int) $accidente_id ?>&amp;embed=1" data-workbench="diligencia-modal" data-frame="diligencia-modal-frame" data-title="Nueva diligencia pendiente" data-presentation="modal">Nueva diligencia</a>
          </div>
          <div class="diligencias-ocr-panel" id="diligencias-ocr-panel" hidden>
            <div class="diligencias-ocr-card">
              <div class="diligencias-ocr-head">
                <div>
                  <strong>Cargar diligencias desde imagen</strong>
                  <p>Sube o pega una lista numerada. Se creara una diligencia pendiente por cada item detectado.</p>
                </div>
                <button type="button" class="btn-shell js-diligencias-ocr-close">Cerrar</button>
              </div>
              <input type="file" class="js-diligencias-ocr-file" accept="image/png,image/jpeg,image/jpg,image/webp">
              <div class="diligencias-ocr-paste js-diligencias-ocr-paste" tabindex="0">Pega aqui una imagen con Ctrl+V o Cmd+V</div>
              <div class="diligencias-ocr-preview" hidden><img class="js-diligencias-ocr-preview" alt="Vista previa OCR"></div>
              <div class="diligencias-ocr-status js-diligencias-ocr-status">Sube o pega la imagen para crear las diligencias.</div>
              <textarea class="diligencias-ocr-text js-diligencias-ocr-text" readonly hidden></textarea>
            </div>
          </div>
          <div class="inner-tabs nav nav-tabs flex-nowrap" id="diligencias-tabs" role="tablist">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#diligencias-todos" type="button" role="tab">
              Todos
              <span class="tab-mini"><?= count($diligencias) ?> registro(s)</span>
            </button>
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#diligencias-pendientes-lista" type="button" role="tab">
              Pendientes
              <span class="tab-mini"><?= count($diligenciasPendientesSolo) ?> registro(s)</span>
            </button>
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#diligencias-realizados" type="button" role="tab">
              Realizados
              <span class="tab-mini"><?= count($diligenciasRealizadas) ?> registro(s)</span>
            </button>
          </div>

          <div class="tab-content mt-2">
            <div class="tab-pane fade show active" id="diligencias-todos" role="tabpanel">
              <?= $renderDiligenciaCards($diligencias) ?>
            </div>
            <div class="tab-pane fade" id="diligencias-pendientes-lista" role="tabpanel">
              <?= $renderDiligenciaCards($diligenciasPendientesSolo) ?>
            </div>
            <div class="tab-pane fade" id="diligencias-realizados" role="tabpanel">
              <?= $renderDiligenciaCards($diligenciasRealizadas) ?>
            </div>
          </div>
        </div>
      </div>
      <div class="tab-pane fade" id="componentes-informe" role="tabpanel">
        <div class="tab-panel main-module-panel main-panel-componentes">
          <iframe class="inline-frame componentes-informe-frame" id="componentes-informe-frame" src="word_informe_selector_vehiculo.php?accidente_id=<?= (int) $accidente_id ?>&embed=1" loading="lazy"></iframe>
        </div>
      </div>
</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/heic2any@0.0.4/dist/heic2any.min.js"></script>
<script src="assets/vendor/leaflet/leaflet.js"></script>
<?php if ($googleMapsApiKey !== ''): ?>
<script src="https://maps.googleapis.com/maps/api/js?key=<?= h($googleMapsApiKey) ?>&libraries=places" async defer></script>
<?php endif; ?>
<script src="assets/js/case-summary-modal.js?v=<?= filemtime(__DIR__.'/assets/js/case-summary-modal.js') ?>" defer></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/case-workspace-state.js?v=<?= filemtime(__DIR__.'/assets/js/case-workspace-state.js') ?>"></script>
<script>
  (function () {
    const accId = <?= (int) $accidente_id ?>;
    document.querySelectorAll('.case-summary-modal, .analysis-compare-modal, .modal-workbench').forEach((modal) => {
      if (modal.parentElement !== document.body) document.body.appendChild(modal);
    });
    document.querySelector('.js-history-back')?.addEventListener('click', () => {
      if (window.history.length > 1 && document.referrer !== '') {
        window.history.back();
        return;
      }
      window.location.href = <?= json_encode($listReturnUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    });
    const caseNewTrigger = document.querySelector('.js-case-new-trigger');
    const caseNewMenu = document.getElementById('case-new-menu');
    const caseDocTrigger = document.querySelector('.js-case-doc-trigger');
    const caseDocMenu = document.getElementById('case-doc-menu');
    const caseManifestTrigger = document.querySelector('.js-case-manifest-trigger');
    const caseManifestMenu = document.getElementById('case-manifest-menu');
    const closeCaseNewMenu = (restoreFocus = false) => {
      if (!caseNewMenu || !caseNewTrigger) return;
      caseNewMenu.hidden = true;
      caseNewTrigger.setAttribute('aria-expanded', 'false');
      if (restoreFocus) caseNewTrigger.focus();
    };
    const closeCaseDocMenu = (restoreFocus = false) => {
      if (!caseDocMenu || !caseDocTrigger) return;
      caseDocMenu.hidden = true;
      caseDocTrigger.setAttribute('aria-expanded', 'false');
      if (restoreFocus) caseDocTrigger.focus();
    };
    const closeCaseManifestMenu = (restoreFocus = false) => {
      if (!caseManifestMenu || !caseManifestTrigger) return;
      caseManifestMenu.hidden = true;
      caseManifestTrigger.setAttribute('aria-expanded', 'false');
      if (restoreFocus) caseManifestTrigger.focus();
    };
    caseNewTrigger?.addEventListener('click', (event) => {
      event.stopPropagation();
      if (!caseNewMenu) return;
      const shouldOpen = caseNewMenu.hidden;
      closeCaseDocMenu();
      closeCaseManifestMenu();
      caseNewMenu.hidden = !shouldOpen;
      caseNewTrigger.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    });
    caseDocTrigger?.addEventListener('click', (event) => {
      event.stopPropagation();
      if (!caseDocMenu) return;
      const shouldOpen = caseDocMenu.hidden;
      closeCaseNewMenu();
      closeCaseManifestMenu();
      caseDocMenu.hidden = !shouldOpen;
      caseDocTrigger.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
    });
    caseManifestTrigger?.addEventListener('click', (event) => {
      event.stopPropagation();
      if (!caseManifestMenu) return;
      const shouldOpen = caseManifestMenu.hidden;
      closeCaseNewMenu();
      closeCaseDocMenu();
      caseManifestMenu.hidden = !shouldOpen;
      caseManifestTrigger.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
      if (shouldOpen) caseManifestMenu.querySelector('select')?.focus();
    });
    caseNewMenu?.addEventListener('click', (event) => event.stopPropagation());
    caseDocMenu?.addEventListener('click', (event) => event.stopPropagation());
    caseManifestMenu?.addEventListener('click', (event) => event.stopPropagation());
    const caseManifestPerson = document.getElementById('case-manifest-persona');
    const caseManifestRole = document.querySelector('.js-case-manifest-role');
    const caseManifestForm = document.querySelector('.js-case-manifest-form');
    caseManifestPerson?.addEventListener('change', () => {
      const selected = caseManifestPerson.options[caseManifestPerson.selectedIndex];
      if (caseManifestRole) caseManifestRole.value = selected?.dataset.rolId || '';
      if (!caseManifestPerson.value || !caseManifestForm) return;
      caseManifestForm.requestSubmit();
    });
    document.addEventListener('click', () => {
      closeCaseNewMenu();
      closeCaseDocMenu();
      closeCaseManifestMenu();
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && caseNewMenu && !caseNewMenu.hidden) {
        event.preventDefault();
        closeCaseNewMenu(true);
        return;
      }
      if (event.key === 'Escape' && caseDocMenu && !caseDocMenu.hidden) {
        event.preventDefault();
        closeCaseDocMenu(true);
        return;
      }
      if (event.key === 'Escape' && caseManifestMenu && !caseManifestMenu.hidden) {
        event.preventDefault();
        closeCaseManifestMenu(true);
      }
    });
    const workbenchStates = new Map();
    const editStates = new Map();
    const VEH_CATALOGS = <?= json_encode($vehiculoCatalogos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    function serializeForm(form) {
      if (!form) return '';
      const entries = [];
      const data = new FormData(form);
      for (const [key, value] of data.entries()) {
        entries.push([key, value instanceof File ? value.name : String(value)]);
      }
      return JSON.stringify(entries);
    }

    function getWorkbenchState(frame) {
      return workbenchStates.get(frame.id) || null;
    }

    function closeWorkbenchImmediate(workbench, frame) {
      const refreshOnClose = workbench.dataset.refreshOnClose === '1';
      delete workbench.dataset.refreshOnClose;
      frame.src = 'about:blank';
      workbench.hidden = true;
      if (workbench.classList.contains('case-inline-editor')) {
        workbench.parentElement?.classList.remove('has-case-editor');
        workbench.caseOpener?.focus({preventScroll:true});
      }
      if (workbench.classList.contains('modal-workbench') && workbench.caseOriginTab) window.UIATCaseWorkspace.restore(workbench.caseOriginTab);
      workbenchStates.delete(frame.id);
      if (workbench.classList.contains('modal-workbench')) {
        document.body.classList.remove('modal-workbench-open');
        workbench.caseOpener?.focus({preventScroll:true});
      }
      if (refreshOnClose) window.UIATCaseWorkspace.reload();
    }

    function requestCloseWorkbench(workbench, frame) {
      const state = getWorkbenchState(frame);
      if (!state || !state.form || !state.dirty) {
        closeWorkbenchImmediate(workbench, frame);
        return;
      }

      const shouldSave = window.confirm('Hay cambios sin guardar. ¿Desea guardar los cambios?');
      if (shouldSave) {
        try {
          if (typeof state.form.requestSubmit === 'function') {
            state.form.requestSubmit();
          } else {
            state.form.submit();
          }
        } catch (error) {
          console.error(error);
        }
        return;
      }

      closeWorkbenchImmediate(workbench, frame);
    }

    function registerWorkbenchFrame(frame) {
      frame.addEventListener('load', () => {
        try {
          const doc = frame.contentDocument;
          const form = doc ? doc.querySelector('form') : null;
          const state = {
            frame,
            form,
            initial: form ? serializeForm(form) : '',
            dirty: false,
          };

          if (form) {
            const markDirty = () => {
              state.dirty = serializeForm(form) !== state.initial;
            };
            form.addEventListener('input', markDirty, true);
            form.addEventListener('change', markDirty, true);
            doc.addEventListener('keydown', (event) => {
              if (event.key !== 'Escape') return;
              event.preventDefault();
              event.stopPropagation();
              const workbench = frame.closest('.inline-workbench');
              if (!workbench) return;
              requestCloseWorkbench(workbench, frame);
            }, true);
          }

          workbenchStates.set(frame.id, state);
        } catch (error) {
          workbenchStates.delete(frame.id);
        }
      });
    }

    function visibleWorkbench() {
      const items = Array.from(document.querySelectorAll('.inline-workbench')).filter((item) => !item.hidden);
      return items.length ? items[items.length - 1] : null;
    }

    function activeEditShell() {
      const items = Array.from(document.querySelectorAll('.editable-form')).filter((item) => !item.hidden);
      return items.length ? items[items.length - 1] : null;
    }

    function optionNode(value, label, selected = false) {
      const option = document.createElement('option');
      option.value = value;
      option.textContent = label;
      if (selected) option.selected = true;
      return option;
    }

    function fillSelect(select, items, placeholder, selectedValue, labelResolver) {
      select.innerHTML = '';
      select.appendChild(optionNode('', placeholder, selectedValue === ''));
      items.forEach((item) => {
        const value = String(item.id ?? '');
        select.appendChild(optionNode(value, labelResolver(item), value === selectedValue));
      });
      select.disabled = false;
    }

    function clearSelect(select, placeholder) {
      select.innerHTML = '';
      select.appendChild(optionNode('', placeholder, true));
      select.disabled = true;
    }

    function syncVehicleForm(form, preserveCurrent) {
      const category = form.querySelector('[name="categoria_id"]');
      const type = form.querySelector('.js-veh-tipo');
      const body = form.querySelector('.js-veh-carroceria');
      const brand = form.querySelector('[name="marca_id"]');
      const model = form.querySelector('.js-veh-modelo');
      if (!category || !type || !body || !brand || !model) return;

      const selectedType = preserveCurrent ? String(type.dataset.current || '') : String(type.value || '');
      const selectedBody = preserveCurrent ? String(body.dataset.current || '') : String(body.value || '');
      const selectedModel = preserveCurrent ? String(model.dataset.current || '') : String(model.value || '');
      const categoryId = String(category.value || '');
      const brandId = String(brand.value || '');

      if (categoryId === '') {
        clearSelect(type, '(Selecciona una categoría primero)');
        clearSelect(body, '(Selecciona un tipo primero)');
      } else {
        const types = VEH_CATALOGS.tipos.filter((item) => String(item.categoria_id) === categoryId);
        fillSelect(type, types, '(Selecciona)', selectedType, (item) => {
          return String(item.codigo || '') + (item.nombre ? ' - ' + item.nombre : '');
        });
        const typeId = String(type.value || '');
        if (typeId === '') {
          clearSelect(body, '(Selecciona un tipo primero)');
        } else {
          const bodies = VEH_CATALOGS.carrocerias.filter((item) => String(item.tipo_id) === typeId);
          fillSelect(body, bodies, '(Selecciona)', selectedBody, (item) => String(item.nombre || ''));
        }
      }

      if (brandId === '') {
        clearSelect(model, '(Selecciona una marca primero)');
      } else {
        const models = VEH_CATALOGS.modelos.filter((item) => String(item.marca_id) === brandId);
        fillSelect(model, models, '(Selecciona)', selectedModel, (item) => String(item.nombre || ''));
      }
    }

    function initVehicleInlineForm(form) {
      if (!form || form.dataset.vehicleBound === '1') return;
      form.dataset.vehicleBound = '1';

      const category = form.querySelector('[name="categoria_id"]');
      const type = form.querySelector('.js-veh-tipo');
      const brand = form.querySelector('[name="marca_id"]');

      if (category) {
        category.addEventListener('change', () => {
          const body = form.querySelector('.js-veh-carroceria');
          if (type) type.dataset.current = '';
          if (body) body.dataset.current = '';
          syncVehicleForm(form, false);
        });
      }

      if (type) {
        type.addEventListener('change', () => {
          const body = form.querySelector('.js-veh-carroceria');
          if (body) body.dataset.current = '';
          syncVehicleForm(form, false);
        });
      }

      if (brand) {
        brand.addEventListener('change', () => {
          const model = form.querySelector('.js-veh-modelo');
          if (model) model.dataset.current = '';
          syncVehicleForm(form, false);
        });
      }
    }

    async function fetchAccidenteJson(params) {
      const url = new URL(window.location.href);
      Object.entries(params).forEach(([key, value]) => {
        url.searchParams.set(key, value);
      });
      const response = await fetch(url.toString(), {
        headers: {
          'X-Requested-With': 'XMLHttpRequest'
        }
      });
      return response.json();
    }

    function fillAccSelect(select, rows, valueKey, labelKey, placeholder, selectedValue, labelBuilder) {
      if (!select) return;
      select.innerHTML = '';
      select.appendChild(optionNode('', placeholder, selectedValue === ''));
      rows.forEach((row) => {
        const value = String(row[valueKey] ?? '');
        const label = typeof labelBuilder === 'function' ? labelBuilder(row) : String(row[labelKey] ?? '');
        select.appendChild(optionNode(value, label, value === selectedValue));
      });
      select.disabled = false;
    }

    function clearAccSelect(select, placeholder) {
      if (!select) return;
      select.innerHTML = '';
      select.appendChild(optionNode('', placeholder, true));
      select.disabled = true;
    }

    function initAccidenteInlineGeo(form) {
      if (!form || form.dataset.accidenteGeoBound === '1') return;
      form.dataset.accidenteGeoBound = '1';

      const modal = document.getElementById('accidente-inline-geo-modal');
      const mapEl = modal ? modal.querySelector('.js-acc-geo-map') : null;
      const searchInput = modal ? modal.querySelector('.js-acc-geo-search') : null;
      const mapType = modal ? modal.querySelector('.js-acc-geo-map-type') : null;
      const coordsText = modal ? modal.querySelector('.js-acc-geo-coords') : null;
      const latInput = form.querySelector('[name="latitud"]');
      const lngInput = form.querySelector('[name="longitud"]');
      const openBtn = form.querySelector('.js-acc-geo-open');
      const clearBtn = form.querySelector('.js-acc-geo-clear');
      const externalLink = form.querySelector('.js-acc-geo-external');
      const statusBox = form.querySelector('.js-acc-geo-status');
      const closeBtn = modal ? modal.querySelector('.js-acc-geo-close') : null;
      const cancelBtn = modal ? modal.querySelector('.js-acc-geo-cancel') : null;
      const useBtn = modal ? modal.querySelector('.js-acc-geo-use') : null;

      if (!modal || !mapEl || !latInput || !lngInput || !window.L) {
        return;
      }

      const defaultCenter = { lat: -9.189967, lng: -75.015152 };
      let map = null;
      let marker = null;
      let draftPoint = null;
      let activeLayer = null;
      let googleAutocompleteService = null;
      let googleGeocoder = null;
      let suggestItems = [];
      let suggestIndex = -1;
      let searchDebounce = null;
      let searchAbort = null;

      const limaBounds = {
        west: -77.25,
        north: -11.75,
        east: -76.75,
        south: -12.35,
      };

      const accidentMarkerIcon = L.divIcon({
        className: 'geo-marker-pin',
        html: '<span></span>',
        iconSize: [30, 42],
        iconAnchor: [15, 38],
        popupAnchor: [0, -34],
      });

      const tileLayers = {
        hybrid: () => L.layerGroup([
          L.tileLayer('https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: '&copy; Esri, Maxar, Earthstar Geographics',
            maxZoom: 19,
          }),
          L.tileLayer('https://{s}.basemaps.cartocdn.com/light_only_labels/{z}/{x}/{y}{r}.png', {
            attribution: '&copy; OpenStreetMap &copy; CARTO',
            maxZoom: 20,
          })
        ]),
        satellite: () => L.tileLayer('https://services.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
          attribution: '&copy; Esri, Maxar, Earthstar Geographics',
          maxZoom: 19,
        }),
        roadmap: () => L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; OpenStreetMap',
          maxZoom: 19,
        }),
        terrain: () => L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; OpenTopoMap, OpenStreetMap',
          maxZoom: 17,
        }),
      };

      function parseInputPoint() {
        const lat = parseFloat(String(latInput.value || '').replace(',', '.'));
        const lng = parseFloat(String(lngInput.value || '').replace(',', '.'));
        if (Number.isFinite(lat) && Number.isFinite(lng)) {
          return { lat, lng };
        }
        return null;
      }

      function formatPoint(point) {
        return point.lat.toFixed(6) + ', ' + point.lng.toFixed(6);
      }

      function setDraft(point) {
        draftPoint = point ? { lat: point.lat, lng: point.lng } : null;
        if (draftPoint) {
          if (marker && map) {
            marker.setLatLng([draftPoint.lat, draftPoint.lng]);
            if (!map.hasLayer(marker)) {
              marker.addTo(map);
            }
          }
          if (coordsText) {
            coordsText.textContent = 'Coordenadas seleccionadas: ' + formatPoint(draftPoint);
          }
        } else {
          if (marker && map && map.hasLayer(marker)) {
            map.removeLayer(marker);
          }
          if (coordsText) {
            coordsText.textContent = 'Sin coordenadas seleccionadas.';
          }
        }
      }

      function updateExternalLink() {
        const point = parseInputPoint() || draftPoint;
        if (externalLink) {
          externalLink.href = point ? ('https://www.google.com/maps?q=' + encodeURIComponent(point.lat + ',' + point.lng)) : '#';
        }
      }

      function refreshStatus() {
        const point = parseInputPoint();
        if (point) {
          if (statusBox) {
            statusBox.textContent = 'Punto guardado: ' + formatPoint(point) + '. Puedes actualizarlo o abrirlo en Google Maps.';
            statusBox.classList.add('is-ready');
          }
        } else {
          if (statusBox) {
            statusBox.textContent = 'Todavía no hay un punto georreferenciado para este accidente.';
            statusBox.classList.remove('is-ready');
          }
        }
        updateExternalLink();
      }

      function syncBaseLayer() {
        if (!map) return;
        if (activeLayer) {
          map.removeLayer(activeLayer);
        }
        const key = mapType && tileLayers[mapType.value] ? mapType.value : 'roadmap';
        activeLayer = tileLayers[key]();
        activeLayer.addTo(map);
      }

      function hasGooglePlaces() {
        return !!(window.google && google.maps && google.maps.places && google.maps.places.AutocompleteService);
      }

      function ensureGooglePlaces() {
        if (!hasGooglePlaces()) {
          return false;
        }
        if (!googleAutocompleteService) {
          googleAutocompleteService = new google.maps.places.AutocompleteService();
        }
        if (!googleGeocoder) {
          googleGeocoder = new google.maps.Geocoder();
        }
        return true;
      }

      function ensureSuggestUi() {
        if (!searchInput) return null;
        let wrap = searchInput.parentElement;
        if (!wrap || !wrap.classList.contains('geo-search-wrap')) {
          wrap = document.createElement('div');
          wrap.className = 'geo-search-wrap';
          searchInput.parentNode.insertBefore(wrap, searchInput);
          wrap.appendChild(searchInput);
        }
        let list = wrap.querySelector('.geo-suggest-list');
        if (!list) {
          list = document.createElement('ul');
          list.className = 'geo-suggest-list';
          list.hidden = true;
          wrap.appendChild(list);
        }
        return list;
      }

      function hideSuggestions() {
        const list = ensureSuggestUi();
        suggestItems = [];
        suggestIndex = -1;
        if (list) {
          list.hidden = true;
          list.innerHTML = '';
        }
      }

      function normalizeQuery(query) {
        const trimmed = String(query || '').trim();
        if (!trimmed) return '';
        if (/lima|per[uú]/i.test(trimmed)) {
          return trimmed;
        }
        const district = selectedOptionText(form.querySelector('[name="cod_dist"]'));
        const province = selectedOptionText(form.querySelector('[name="cod_prov"]'));
        const context = [district, province].filter(Boolean).join(', ');
        return [trimmed, context, 'Lima, Perú'].filter(Boolean).join(', ');
      }

      function selectedOptionText(select) {
        if (!select || !select.options || select.selectedIndex < 0) return '';
        const option = select.options[select.selectedIndex];
        const text = option ? String(option.textContent || '').trim() : '';
        if (!text || /^--|selecciona/i.test(text)) return '';
        return text;
      }

      function localContextQuery(query) {
        const parts = [
          query,
          selectedOptionText(form.querySelector('[name="cod_dist"]')),
          selectedOptionText(form.querySelector('[name="cod_prov"]')),
          selectedOptionText(form.querySelector('[name="cod_dep"]')),
        ].filter(Boolean);
        return parts.length > 1 ? parts.join(', ') : query;
      }

      function buildLocalSearchRequest(query, limit = 6) {
        const formData = new FormData();
        formData.append('action', 'geo_search');
        formData.append('q', localContextQuery(query));
        formData.append('limit', String(limit));
        return formData;
      }

      function buildSearchUrl(query, limit = 6) {
        const url = new URL('https://nominatim.openstreetmap.org/search');
        url.searchParams.set('format', 'jsonv2');
        url.searchParams.set('addressdetails', '1');
        url.searchParams.set('limit', String(limit));
        url.searchParams.set('countrycodes', 'pe');
        url.searchParams.set('accept-language', 'es');
        url.searchParams.set('bounded', '1');
        url.searchParams.set('viewbox', `${limaBounds.west},${limaBounds.north},${limaBounds.east},${limaBounds.south}`);
        url.searchParams.set('q', normalizeQuery(query));
        return url.toString();
      }

      function labelFromSuggestion(item) {
        if (item && item.provider === 'google') {
          return {
            primary: item.primary || item.description || 'Ubicación sugerida',
            secondary: item.secondary || '',
          };
        }
        if (item && (item.provider === 'photon' || item.provider === 'nominatim') && (item.primary || item.secondary)) {
          return {
            primary: item.primary || 'Ubicación sugerida',
            secondary: item.secondary || '',
          };
        }
        const address = item.address || {};
        const primary = address.road || address.pedestrian || address.footway || address.cycleway || address.path || address.neighbourhood || address.suburb || address.industrial || item.name || item.display_name || 'Ubicación sugerida';
        const secondaryParts = [
          address.suburb,
          address.city_district,
          address.city || address.town || address.village,
          address.state,
        ].filter(Boolean);

        return {
          primary,
          secondary: secondaryParts.join(' · ') || item.display_name || '',
        };
      }

      function renderSuggestions(items) {
        const list = ensureSuggestUi();
        if (!list) return;

        suggestItems = items;
        suggestIndex = -1;
        list.innerHTML = '';

        if (!items.length) {
          const empty = document.createElement('li');
          empty.className = 'geo-suggest-empty';
          empty.textContent = 'No se encontraron coincidencias cercanas en Lima.';
          list.appendChild(empty);
          list.hidden = false;
          return;
        }

        items.forEach((item, index) => {
          const li = document.createElement('li');
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'geo-suggest-item';
          const labels = labelFromSuggestion(item);
          button.innerHTML = '<span class="geo-suggest-primary"></span><span class="geo-suggest-secondary"></span>';
          button.querySelector('.geo-suggest-primary').textContent = labels.primary;
          button.querySelector('.geo-suggest-secondary').textContent = labels.secondary;
          button.addEventListener('click', () => {
            selectSuggestion(index);
          });
          li.appendChild(button);
          list.appendChild(li);
        });

        list.hidden = false;
      }

      function updateSuggestionActive() {
        const list = ensureSuggestUi();
        if (!list) return;
        list.querySelectorAll('.geo-suggest-item').forEach((button, index) => {
          button.classList.toggle('is-active', index === suggestIndex);
        });
      }

      async function resolveSuggestionPoint(item) {
        if (item && item.provider === 'google') {
          if (!ensureGooglePlaces() || !item.placeId) {
            return null;
          }
          const result = await new Promise((resolve, reject) => {
            googleGeocoder.geocode({ placeId: item.placeId }, (responses, status) => {
              if (status !== 'OK' || !Array.isArray(responses) || !responses.length) {
                reject(new Error('Google Maps no devolvió coordenadas para esa búsqueda.'));
                return;
              }
              resolve(responses[0]);
            });
          });
          const location = result && result.geometry ? result.geometry.location : null;
          if (!location) {
            return null;
          }
          return {
            lat: location.lat(),
            lng: location.lng(),
            label: result.formatted_address || item.primary || '',
          };
        }

        const point = {
          lat: parseFloat(item.lat),
          lng: parseFloat(item.lng ?? item.lon),
          label: labelFromSuggestion(item).primary || '',
        };
        if (!Number.isFinite(point.lat) || !Number.isFinite(point.lng)) {
          return null;
        }
        return point;
      }

      async function applySuggestion(item) {
        const point = await resolveSuggestionPoint(item);
        if (!point) {
          return false;
        }
        setDraft(point);
        if (map) {
          map.setView([point.lat, point.lng], 17);
        }
        if (searchInput) {
          searchInput.value = point.label || labelFromSuggestion(item).primary;
        }
        hideSuggestions();
        if (coordsText && point.label) {
          coordsText.textContent = (item && item.provider === 'google' ? 'Ubicación sugerida por Google Maps: ' : 'Ubicación sugerida: ') + point.label;
        }
        return true;
      }

      async function selectSuggestion(index) {
        if (index < 0 || index >= suggestItems.length) {
          return false;
        }
        return applySuggestion(suggestItems[index]);
      }

      async function fetchSuggestions(query, limit = 6) {
        try {
          const response = await fetch(window.location.href, {
            method: 'POST',
            body: buildLocalSearchRequest(query, limit),
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });
          const json = await response.json();
          if (response.ok && json && json.ok && Array.isArray(json.data) && json.data.length) {
            return json.data;
          }
        } catch (error) {
          console.warn('Geo local search fallback:', error);
        }

        const fetchOpenStreetSuggestions = async () => {
          if (searchAbort) {
            searchAbort.abort();
          }
          searchAbort = new AbortController();
          const response = await fetch(buildSearchUrl(query, limit), {
            signal: searchAbort.signal,
            headers: {
              'Accept': 'application/json'
            }
          });
          const results = await response.json();
          if (!Array.isArray(results)) {
            return [];
          }
          const unique = [];
          const seen = new Set();
          results.forEach((item) => {
            const key = `${item.lat},${item.lon},${item.display_name}`;
            if (seen.has(key)) return;
            seen.add(key);
            unique.push(item);
          });
          return unique;
        };

        if (ensureGooglePlaces()) {
          try {
            const predictions = await Promise.race([
              new Promise((resolve, reject) => {
                googleAutocompleteService.getPlacePredictions({
                  input: normalizeQuery(query),
                  componentRestrictions: { country: 'pe' },
                }, (items, status) => {
                  if (status === google.maps.places.PlacesServiceStatus.ZERO_RESULTS) {
                    resolve([]);
                    return;
                  }
                  if (status !== google.maps.places.PlacesServiceStatus.OK) {
                    reject(new Error('Google Maps no devolvió sugerencias en este momento.'));
                    return;
                  }
                  resolve(Array.isArray(items) ? items : []);
                });
              }),
              new Promise((_, reject) => {
                window.setTimeout(() => reject(new Error('Google Maps tardó demasiado en responder.')), 1400);
              })
            ]);

            const mapped = predictions.slice(0, limit).map((item) => ({
              provider: 'google',
              placeId: item.place_id || '',
              description: item.description || '',
              primary: item.structured_formatting?.main_text || item.description || '',
              secondary: item.structured_formatting?.secondary_text || '',
            }));

            if (mapped.length) {
              return mapped;
            }
          } catch (error) {
            console.warn('Google Places fallback:', error);
          }
        }

        if (coordsText) {
          coordsText.textContent = 'Google Maps no respondió. Probando búsqueda alternativa...';
        }

        return fetchOpenStreetSuggestions();
      }

      async function runSuggestionSearch(query, autoSelectFirst = false) {
        const trimmed = String(query || '').trim();
        if (trimmed.length < 2) {
          hideSuggestions();
          return;
        }

        if (coordsText) {
          coordsText.textContent = 'Buscando coincidencias en Lima...';
        }

        try {
          const items = await fetchSuggestions(trimmed, autoSelectFirst ? 1 : 6);
          if (autoSelectFirst) {
            if (items.length) {
              await applySuggestion(items[0]);
            } else if (coordsText) {
              coordsText.textContent = 'No se encontró una ubicación con ese texto dentro de Lima.';
            }
            return;
          }
          renderSuggestions(items);
          if (!items.length && coordsText) {
            coordsText.textContent = 'No se encontraron coincidencias cercanas en Lima.';
          }
        } catch (error) {
          if (error && error.name === 'AbortError') {
            return;
          }
          hideSuggestions();
          if (coordsText) {
            coordsText.textContent = 'No se pudo completar la búsqueda en este momento.';
          }
        }
      }

      function ensureMap() {
        if (map) return;

        map = L.map(mapEl, {
          center: [defaultCenter.lat, defaultCenter.lng],
          zoom: 6,
          zoomControl: true,
        });

        syncBaseLayer();

        marker = L.marker([defaultCenter.lat, defaultCenter.lng], {
          icon: accidentMarkerIcon,
          draggable: true,
        });

        map.on('click', (event) => {
          setDraft({ lat: event.latlng.lat, lng: event.latlng.lng });
        });

        marker.on('dragend', (event) => {
          const point = event.target.getLatLng();
          setDraft({ lat: point.lat, lng: point.lng });
        });

        if (searchInput) {
          ensureSuggestUi();

          searchInput.addEventListener('input', () => {
            const query = String(searchInput.value || '').trim();
            if (searchDebounce) {
              clearTimeout(searchDebounce);
            }
            if (query.length < 2) {
              hideSuggestions();
              return;
            }
            searchDebounce = window.setTimeout(() => {
              runSuggestionSearch(query, false);
            }, 260);
          });

          searchInput.addEventListener('keydown', (event) => {
            const list = ensureSuggestUi();
            const listVisible = !!(list && !list.hidden && suggestItems.length > 0);

            if (event.key === 'ArrowDown' && listVisible) {
              event.preventDefault();
              suggestIndex = Math.min(suggestIndex + 1, suggestItems.length - 1);
              updateSuggestionActive();
              return;
            }
            if (event.key === 'ArrowUp' && listVisible) {
              event.preventDefault();
              suggestIndex = Math.max(suggestIndex - 1, 0);
              updateSuggestionActive();
              return;
            }
            if (event.key !== 'Enter') return;

            event.preventDefault();
            const query = String(searchInput.value || '').trim();
            if (!query) {
              hideSuggestions();
              return;
            }
            if (listVisible) {
              if (suggestIndex >= 0) {
                void selectSuggestion(suggestIndex);
              } else {
                void selectSuggestion(0);
              }
              return;
            }
            void runSuggestionSearch(query, true);
          });

          searchInput.addEventListener('blur', () => {
            window.setTimeout(() => {
              hideSuggestions();
            }, 180);
          });
        }

        if (mapType) {
          mapType.addEventListener('change', () => {
            syncBaseLayer();
          });
        }
      }

      function openModal() {
        ensureMap();
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        const point = parseInputPoint() || draftPoint;
        setDraft(point);
        window.setTimeout(() => {
          map.invalidateSize();
          if (point) {
            map.setView([point.lat, point.lng], Math.max(map.getZoom(), 16));
          } else {
            map.setView([defaultCenter.lat, defaultCenter.lng], 6);
          }
        }, 80);
      }

      function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
      }

      openBtn?.addEventListener('click', () => {
        openModal();
      });

      clearBtn?.addEventListener('click', () => {
        latInput.value = '';
        lngInput.value = '';
        setDraft(null);
        refreshStatus();
        latInput.dispatchEvent(new Event('input', { bubbles: true }));
        lngInput.dispatchEvent(new Event('input', { bubbles: true }));
      });

      externalLink?.addEventListener('click', (event) => {
        const point = parseInputPoint() || draftPoint;
        if (!point) {
          event.preventDefault();
          window.alert('Primero ingresa las coordenadas o marca un punto en el mapa.');
        }
      });

      [closeBtn, cancelBtn].forEach((button) => {
        button?.addEventListener('click', () => {
          closeModal();
        });
      });

      modal.addEventListener('click', (event) => {
        if (event.target === modal) {
          closeModal();
        }
      });

      useBtn?.addEventListener('click', () => {
        if (!draftPoint) {
          window.alert('Selecciona un punto en el mapa.');
          return;
        }
        latInput.value = draftPoint.lat.toFixed(6);
        lngInput.value = draftPoint.lng.toFixed(6);
        refreshStatus();
        latInput.dispatchEvent(new Event('input', { bubbles: true }));
        lngInput.dispatchEvent(new Event('input', { bubbles: true }));
        closeModal();
      });

      function syncManualPoint() {
        setDraft(parseInputPoint());
        refreshStatus();
      }

      latInput.addEventListener('input', syncManualPoint);
      lngInput.addEventListener('input', syncManualPoint);

      form.__accidenteGeo = {
        refresh() {
          setDraft(parseInputPoint());
          refreshStatus();
        }
      };

      form.__accidenteGeo.refresh();
    }

    function initAccidenteInlineForm(form) {
      if (!form || form.dataset.accidenteBound === '1') return;
      form.dataset.accidenteBound = '1';

      const dep = form.querySelector('[name="cod_dep"]');
      const prov = form.querySelector('[name="cod_prov"]');
      const dist = form.querySelector('[name="cod_dist"]');
      const comisaria = form.querySelector('[name="comisaria_id"]');
      const fiscalia = form.querySelector('[name="fiscalia_id"]');
      const fiscal = form.querySelector('[name="fiscal_id"]');
      const fiscalTel = form.querySelector('#acc-fiscal-tel');

      const loadProvincias = async (preserveCurrent = false) => {
        const depValue = String(dep?.value || '');
        const selected = preserveCurrent ? String(prov?.dataset.current || prov?.value || '') : '';
        if (!depValue) {
          clearAccSelect(prov, '-- Selecciona --');
          clearAccSelect(dist, '-- Selecciona --');
          clearAccSelect(comisaria, '-- Selecciona --');
          return;
        }

        const json = await fetchAccidenteJson({ ajax: 'prov', dep: depValue });
        fillAccSelect(prov, json.data || [], 'cod_prov', 'nombre', '-- Selecciona --', selected);
        if (!preserveCurrent) {
          prov.dataset.current = '';
        }
      };

      const loadDistritos = async (preserveCurrent = false) => {
        const depValue = String(dep?.value || '');
        const provValue = String(prov?.value || '');
        const selected = preserveCurrent ? String(dist?.dataset.current || dist?.value || '') : '';
        if (!depValue || !provValue) {
          clearAccSelect(dist, '-- Selecciona --');
          clearAccSelect(comisaria, '-- Selecciona --');
          return;
        }

        const json = await fetchAccidenteJson({ ajax: 'dist', dep: depValue, prov: provValue });
        fillAccSelect(dist, json.data || [], 'cod_dist', 'nombre', '-- Selecciona --', selected);
        if (!preserveCurrent) {
          dist.dataset.current = '';
        }
      };

      const loadComisarias = async (preserveCurrent = false) => {
        const depValue = String(dep?.value || '');
        const provValue = String(prov?.value || '');
        const distValue = String(dist?.value || '');
        const selected = preserveCurrent ? String(comisaria?.dataset.current || comisaria?.value || '') : '';
        if (!depValue || !provValue || !distValue) {
          clearAccSelect(comisaria, '-- Selecciona --');
          return;
        }

        const json = await fetchAccidenteJson({ ajax: 'comisarias_dist', dep: depValue, prov: provValue, dist: distValue });
        fillAccSelect(comisaria, json.data || [], 'id', 'nombre', '-- Selecciona --', selected, (row) => {
          return String(row.nombre || '') + (row._fuera ? ' (fuera del distrito)' : '');
        });
        if (!preserveCurrent) {
          comisaria.dataset.current = '';
        }
      };

      const loadFiscales = async (preserveCurrent = false) => {
        const fiscaliaValue = String(fiscalia?.value || '');
        const selected = preserveCurrent ? String(fiscal?.dataset.current || fiscal?.value || '') : '';
        if (!fiscaliaValue) {
          clearAccSelect(fiscal, '-- Selecciona --');
          if (fiscalTel) fiscalTel.value = '';
          return;
        }

        const json = await fetchAccidenteJson({ ajax: 'fiscales', fiscalia_id: fiscaliaValue });
        fillAccSelect(fiscal, json.data || [], 'id', 'nombre', '-- Selecciona --', selected);
        if (!preserveCurrent) {
          fiscal.dataset.current = '';
        }
      };

      const loadFiscalInfo = async () => {
        const fiscalValue = String(fiscal?.value || '');
        if (!fiscalValue) {
          if (fiscalTel) fiscalTel.value = '';
          return;
        }

        const json = await fetchAccidenteJson({ ajax: 'fiscal_info', fiscal_id: fiscalValue });
        if (fiscalTel) {
          fiscalTel.value = String((json.data && json.data.telefono) || '');
        }
      };

      dep?.addEventListener('change', async () => {
        if (prov) prov.dataset.current = '';
        if (dist) dist.dataset.current = '';
        if (comisaria) comisaria.dataset.current = '';
        await loadProvincias(false);
        await loadDistritos(false);
        await loadComisarias(false);
      });

      prov?.addEventListener('change', async () => {
        if (dist) dist.dataset.current = '';
        if (comisaria) comisaria.dataset.current = '';
        await loadDistritos(false);
        await loadComisarias(false);
      });

      dist?.addEventListener('change', async () => {
        if (comisaria) comisaria.dataset.current = '';
        await loadComisarias(false);
      });

      fiscalia?.addEventListener('change', async () => {
        if (fiscal) fiscal.dataset.current = '';
        await loadFiscales(false);
        await loadFiscalInfo();
      });

      fiscal?.addEventListener('change', loadFiscalInfo);

      initAccidenteInlineGeo(form);
      form.__accidenteLoaders = { loadProvincias, loadDistritos, loadComisarias, loadFiscales, loadFiscalInfo };
    }

    function initPersonaInlineForm(form) {
      if (!form || form.dataset.personaBound === '1') return;
      form.dataset.personaBound = '1';
      form.__personaOriginalValues = new Map([...form.querySelectorAll('[name]')].map(field => [field.name, field.value]));

      const birth = form.querySelector('[name="fecha_nacimiento"]');
      const age = form.querySelector('[name="edad_preview"]');
      if (!birth || !age) return;

      const updateAge = () => {
        if (!birth.value) {
          age.value = '';
          return;
        }
        const born = new Date(birth.value + 'T00:00:00');
        const today = new Date();
        let years = today.getFullYear() - born.getFullYear();
        const monthDiff = today.getMonth() - born.getMonth();
        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < born.getDate())) {
          years -= 1;
        }
        age.value = years >= 0 ? String(years) : '';
      };

      birth.addEventListener('change', updateAge);
      birth.addEventListener('input', updateAge);
      updateAge();
    }

    function triggerHiddenSync(hidden) {
      if (!hidden) return;
      hidden.dispatchEvent(new Event('input', { bubbles: true }));
      hidden.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function initItpTagBox(root) {
      if (!root || root.dataset.bound === '1') return;
      root.dataset.bound = '1';

      const items = root.querySelector('.tag-items');
      const input = root.querySelector('input[type="text"]');
      const button = root.querySelector('button');
      const hidden = root.querySelector('input[type="hidden"]');
      if (!items || !input || !button || !hidden) return;

      function arr() {
        return (hidden.value || '').split(',').map((item) => item.trim()).filter(Boolean);
      }

      function render() {
        items.innerHTML = '';
        arr().forEach((text, index) => {
          const chip = document.createElement('div');
          chip.className = 'itp-builder-item';
          const label = document.createElement('span');
          label.textContent = text;
          const del = document.createElement('button');
          del.type = 'button';
          del.className = 'btn-shell';
          del.textContent = 'Quitar';
          del.addEventListener('click', () => {
            const next = arr();
            next.splice(index, 1);
            hidden.value = next.join(', ');
            render();
            triggerHiddenSync(hidden);
          });
          chip.appendChild(label);
          chip.appendChild(del);
          items.appendChild(chip);
        });
      }

      function add() {
        let value = (input.value || '').trim();
        if (!value) return;
        value = value.replace(/,/g, ' ');
        const next = arr();
        next.push(value);
        hidden.value = next.join(', ');
        input.value = '';
        render();
        triggerHiddenSync(hidden);
      }

      button.addEventListener('click', add);
      input.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        add();
      });

      render();
    }

    function initItpMeasureBox(root) {
      if (!root || root.dataset.bound === '1') return;
      root.dataset.bound = '1';

      const name = root.querySelector('.m-name');
      const value = root.querySelector('.m-value');
      const button = root.querySelector('.m-add');
      const list = root.querySelector('.measure-list');
      const hidden = root.querySelector('input[type="hidden"]');
      if (!name || !value || !button || !list || !hidden) return;

      function arr() {
        return (hidden.value || '').split(',').map((item) => item.trim()).filter(Boolean);
      }

      function formatMeters(raw) {
        const clean = String(raw || '').replace(',', '.').replace(/[^\d.]/g, '');
        if (!clean) return '';
        const num = parseFloat(clean);
        if (Number.isNaN(num)) return '';
        let parts = num.toFixed(2).split('.');
        if (parts[0].length === 1) parts[0] = '0' + parts[0];
        return parts[0] + '.' + parts[1] + ' m';
      }

      function render() {
        list.innerHTML = '';
        arr().forEach((text, index) => {
          const row = document.createElement('div');
          row.className = 'itp-builder-item';
          const label = document.createElement('span');
          label.textContent = text;
          const del = document.createElement('button');
          del.type = 'button';
          del.className = 'btn-shell';
          del.textContent = 'Quitar';
          del.addEventListener('click', () => {
            const next = arr();
            next.splice(index, 1);
            hidden.value = next.join(', ');
            render();
            triggerHiddenSync(hidden);
          });
          row.appendChild(label);
          row.appendChild(del);
          list.appendChild(row);
        });
      }

      function add() {
        const left = (name.value || '').trim().replace(/,/g, ' ');
        const right = formatMeters(value.value || '');
        if (!left || !right) return;
        const next = arr();
        next.push('- ' + left + ' : ' + right);
        hidden.value = next.join(', ');
        name.value = '';
        value.value = '';
        render();
        triggerHiddenSync(hidden);
      }

      button.addEventListener('click', add);
      [name, value].forEach((input) => {
        input.addEventListener('keydown', (event) => {
          if (event.key !== 'Enter') return;
          event.preventDefault();
          add();
        });
      });

      render();
    }

    function initItpInlineForm(form) {
      if (!form || form.dataset.itpBound === '1') return;
      form.dataset.itpBound = '1';

      form.querySelectorAll('.js-itp-tagbox').forEach((root) => initItpTagBox(root));
      form.querySelectorAll('.js-itp-measurebox').forEach((root) => initItpMeasureBox(root));

      const via2Section = form.querySelector('.js-itp-via2-section');
      const via2Add = form.querySelector('.js-itp-via2-add');
      const via2Remove = form.querySelector('.js-itp-via2-remove');
      const via2Flag = form.querySelector('.js-itp-via2-flag');

      function syncVia2(enabled) {
        if (!via2Section || !via2Flag) return;
        via2Section.hidden = !enabled;
        via2Flag.value = enabled ? '1' : '0';
        if (via2Add) via2Add.hidden = enabled;
        if (via2Remove) via2Remove.hidden = !enabled;

        const controls = Array.from(via2Section.querySelectorAll('input, textarea, select, button'));
        controls.forEach((control) => {
          if (control === via2Flag) return;
          if (control.name === 'medidas_via2' || control.name === 'observaciones_via2') return;
          if (control.type === 'hidden') return;
          control.disabled = !enabled;
        });

        const hiddenMeasures = via2Section.querySelector('input[name="medidas_via2"]');
        const hiddenObs = via2Section.querySelector('input[name="observaciones_via2"]');
        if (hiddenMeasures) hiddenMeasures.disabled = !enabled;
        if (hiddenObs) hiddenObs.disabled = !enabled;
      }

      function clearVia2() {
        if (!via2Section) return;
        via2Section.querySelectorAll('input, textarea, select').forEach((control) => {
          if (control.classList.contains('m-name') || control.classList.contains('m-value')) {
            control.value = '';
            return;
          }
          if (control.type === 'hidden') {
            if (control.name === 'medidas_via2' || control.name === 'observaciones_via2') {
              control.value = '';
            }
            return;
          }
          control.value = '';
        });
        via2Section.querySelectorAll('.measure-list, .tag-items').forEach((node) => {
          node.innerHTML = '';
        });
      }

      via2Add?.addEventListener('click', () => {
        syncVia2(true);
        triggerHiddenSync(via2Flag);
      });

      via2Remove?.addEventListener('click', () => {
        clearVia2();
        syncVia2(false);
        triggerHiddenSync(via2Flag);
      });

      syncVia2(String(via2Flag?.value || '0') === '1');
    }

    function showInlineError(form, message) {
      const targetId = form.dataset.error;
      const node = targetId ? document.getElementById(targetId) : null;
      if (!node) return;
      if (!message) {
        node.textContent = '';
        node.classList.remove('is-visible');
        return;
      }
      node.textContent = message;
      node.classList.add('is-visible');
    }

    function getEditState(shellName) {
      return editStates.get(shellName) || null;
    }

    function normalizeInlineLabel(text) {
      return String(text || '')
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();
    }

    function labelFromViewField(field) {
      if (!field) return '';
      const label = field.querySelector('.label, .field-label');
      if (label) return label.textContent || '';
      const strong = field.querySelector('strong');
      if (strong) return (strong.textContent || '').replace(/:$/, '');
      return '';
    }

    function focusEditControl(form, preferredLabel) {
      if (!form) return;
      let control = null;
      const wanted = normalizeInlineLabel(preferredLabel);

      if (wanted) {
        const labels = Array.from(form.querySelectorAll('.edit-label, .general-edit-card label'));
        const match = labels.find((item) => normalizeInlineLabel(item.textContent) === wanted)
          || labels.find((item) => normalizeInlineLabel(item.textContent).includes(wanted) || wanted.includes(normalizeInlineLabel(item.textContent)));
        if (match) {
          const wrap = match.closest('.edit-field, .general-edit-card') || match.parentElement;
          control = wrap ? wrap.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])') : null;
        }
      }

      control = control || form.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
      if (!control) return;

      form.dispatchEvent(new CustomEvent('general:reveal', {detail:{control}}));
      control.focus();
      if (typeof control.select === 'function' && !['date', 'datetime-local', 'time', 'number'].includes(control.type || '')) {
        control.select();
      }
    }

    function submitInlineForm(form) {
      if (!form) return;
      const saveButton = form.id ? document.querySelector('[form="' + form.id + '"][type="submit"]') : null;
      if (saveButton) {
        saveButton.click();
      } else if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    }

    function openEditShell(shellName, preferredLabel) {
      const shell = document.querySelector('[data-edit-shell="' + shellName + '"]');
      if (!shell) return;

      const form = shell.querySelector('.editable-form[data-shell="' + shellName + '"]');
      const view = shell.querySelector('[data-edit-view="' + shellName + '"]');
      const actions = shell.querySelector('[data-edit-actions="' + shellName + '"]');
      const opener = shell.querySelector('.js-edit-start[data-shell="' + shellName + '"]');
      if (!form || !view || !actions || !opener) return;

      let preparePromise = Promise.resolve();

      if (form.classList.contains('js-veh-inline-form')) {
        initVehicleInlineForm(form);
        syncVehicleForm(form, true);
      }
      if (form.classList.contains('js-accidente-inline-form')) {
        initAccidenteInlineForm(form);
        const loaders = form.__accidenteLoaders || null;
        if (loaders) {
          preparePromise = Promise.resolve()
            .then(() => loaders.loadProvincias(true))
            .then(() => loaders.loadDistritos(true))
            .then(() => loaders.loadComisarias(true))
            .then(() => loaders.loadFiscales(true))
            .then(() => loaders.loadFiscalInfo());
        }
      }
      if (form.classList.contains('js-persona-inline-form')) {
        initPersonaInlineForm(form);
      }
      if (form.id.startsWith('itp-inline-form-')) {
        initItpInlineForm(form);
      }

      const formParent = form.parentNode;
      const formNextSibling = form.nextSibling;
      if (form.classList.contains('persona-edit-modal')) {
        // Keep the editor inside the native modal's top layer; body is inert behind it.
        const modalHost = shell.closest('dialog[open]') || document.body;
        modalHost.appendChild(form);
      }

      view.hidden = true;
      form.hidden = false;
      if (form.classList.contains('persona-edit-modal')) {
        document.body.classList.add('has-persona-edit-modal');
      }
      actions.hidden = false;
      opener.hidden = true;
      showInlineError(form, '');

      const state = {
        shellName,
        shell,
        form,
        view,
        actions,
        opener,
        formParent,
        formNextSibling,
        initial: '',
        dirty: false,
      };
      editStates.set(shellName, state);

      preparePromise.finally(() => {
        const latest = getEditState(shellName);
        if (!latest) return;
        latest.initial = serializeForm(form);
        latest.dirty = false;
        focusEditControl(form, preferredLabel);
      });

      focusEditControl(form, preferredLabel);
    }

    function closeEditShellImmediate(shellName) {
      const state = getEditState(shellName);
      if (!state) return;

      state.form.reset();
      if (state.form.classList.contains('js-veh-inline-form')) {
        syncVehicleForm(state.form, true);
      }
      if (state.form.classList.contains('js-accidente-inline-form')) {
        const loaders = state.form.__accidenteLoaders || null;
        if (loaders) {
          Promise.resolve()
            .then(() => loaders.loadProvincias(true))
            .then(() => loaders.loadDistritos(true))
            .then(() => loaders.loadComisarias(true))
            .then(() => loaders.loadFiscales(true))
            .then(() => loaders.loadFiscalInfo());
        }
        if (state.form.__accidenteGeo) {
          state.form.__accidenteGeo.refresh();
        }
      }
      if (state.form.classList.contains('js-persona-inline-form')) {
        initPersonaInlineForm(state.form);
        const birth = state.form.querySelector('[name="fecha_nacimiento"]');
        if (birth) {
          birth.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }

      state.view.hidden = false;
      state.form.hidden = true;
      if (state.form.classList.contains('persona-edit-modal') && !document.querySelector('.persona-edit-modal:not([hidden])')) {
        document.body.classList.remove('has-persona-edit-modal');
      }
      if (state.formParent) {
        if (state.formNextSibling && state.formNextSibling.parentNode === state.formParent) {
          state.formParent.insertBefore(state.form, state.formNextSibling);
        } else {
          state.formParent.appendChild(state.form);
        }
      }
      state.actions.hidden = true;
      state.opener.hidden = false;
      showInlineError(state.form, '');
      editStates.delete(shellName);
    }

    function requestCloseEditShell(shellName) {
      const state = getEditState(shellName);
      if (!state || !state.form || !state.dirty) {
        closeEditShellImmediate(shellName);
        return;
      }

      const shouldSave = window.confirm('Hay cambios sin guardar. ¿Desea guardar los cambios?');
      if (shouldSave) {
        submitInlineForm(state.form);
        return;
      }

      closeEditShellImmediate(shellName);
    }

    document.querySelectorAll('#accTabs, .participant-tabs, .inner-tabs').forEach((nav) => {
      if (!nav.id) return;
      const storageKey = 'uiat_tab_' + accId + '_' + nav.id;
      nav.querySelectorAll('[data-bs-toggle="tab"]').forEach((button) => {
        button.addEventListener('shown.bs.tab', (event) => {
          resetCollapsibleCards(document);
          const target = event.target.getAttribute('data-bs-target');
          if (target) {
            localStorage.setItem(storageKey, target);
          }
          if (nav.id === 'accTabs' && target !== '#participantes') {
            document.querySelectorAll('.sidebar-vehicle-only, .sidebar-multiple-vehicles').forEach((panel) => {
              panel.classList.remove('sidebar-vehicle-only', 'sidebar-multiple-vehicles');
            });
          }
        });
      });
      const params = new URLSearchParams(window.location.search);
      let requestedTab = nav.id === 'accTabs' ? params.get('tab') : '';
      if (requestedTab === 'documentos') {
        const legacySubtab = params.get('subtab');
        requestedTab = legacySubtab === 'oficios' ? 'oficios'
          : (legacySubtab === 'actas' ? 'documentos-actas' : 'documentos-recibidos');
      }
      const requestedTarget = requestedTab ? '#' + requestedTab : '';
      let saved = requestedTarget || (nav.id === 'accTabs' ? '#participantes' : localStorage.getItem(storageKey));
      if (nav.id === 'accTabs' && saved === '#documentos') {
        const legacySaved = localStorage.getItem('uiat_tab_' + accId + '_documentos-tabs');
        saved = legacySaved === '#documentos-oficios' ? '#oficios'
          : (legacySaved === '#documentos-actas' ? '#documentos-actas' : '#documentos-recibidos');
      }
      if (saved && nav.id.startsWith('person-pane-') && saved.includes('-vehiculo')) {
        saved = '#' + nav.id + '-persona';
      }
      if (saved) {
        const trigger = nav.querySelector('[data-bs-target="' + saved + '"]');
        if (trigger) {
          new bootstrap.Tab(trigger).show();
        }
      }
    });

    document.querySelectorAll('.inline-frame').forEach((frame) => {
      registerWorkbenchFrame(frame);
    });

    document.querySelectorAll('.js-inline-open').forEach((link) => {
      link.addEventListener('click', (event) => {
        event.preventDefault();
        const workbench = document.getElementById(link.dataset.workbench);
        const frame = document.getElementById(link.dataset.frame);
        const title = workbench ? workbench.querySelector('strong') : null;
        if (!workbench || !frame) return;
        const useModal = link.dataset.presentation === 'modal';
        if (useModal) {
          if (!workbench.hidden) {
            workbench.querySelector('.js-inline-close')?.focus();
            return;
          }
          workbench.parentElement?.classList.remove('has-case-editor');
          workbench.classList.remove('case-inline-editor');
          workbench.classList.add('modal-workbench');
          workbench.setAttribute('role', 'dialog');
          workbench.setAttribute('aria-modal', 'true');
          workbench.caseOpener = link;
          document.body.appendChild(workbench);
        }
        if (!useModal && ['documento-recibido-modal', 'oficio-modal'].includes(workbench.id)) {
          if (!workbench.hidden) {
            workbench.querySelector('.js-inline-close')?.focus();
            return;
          }
          const panel = link.closest('.main-module-panel');
          if (!panel) return;
          workbench.classList.remove('modal-workbench');
          workbench.classList.add('case-inline-editor');
          workbench.setAttribute('role', 'region');
          workbench.removeAttribute('aria-modal');
          workbench.caseOpener = link;
          panel.prepend(workbench);
          panel.classList.add('has-case-editor');
        }
        if (title) {
          title.textContent = link.dataset.title || 'Formulario';
        }
        frame.src = link.href;
        workbench.hidden = false;
        if (workbench.classList.contains('modal-workbench')) {
          document.body.classList.add('modal-workbench-open');
          workbench.querySelector('.js-inline-close')?.focus({preventScroll:true});
        } else {
          workbench.scrollIntoView({behavior: 'auto', block: 'start'});
          workbench.querySelector('.js-inline-close')?.focus({preventScroll:true});
        }
      });
    });

    document.querySelectorAll('.modal-workbench').forEach((workbench) => {
      workbench.addEventListener('click', (event) => {
        if (event.target !== workbench) return;
        const frame = workbench.querySelector('.inline-frame');
        if (!frame) return;
        requestCloseWorkbench(workbench, frame);
      });
    });

    document.querySelectorAll('.js-inline-close').forEach((button) => {
      button.addEventListener('click', () => {
        const workbench = document.getElementById(button.dataset.workbench);
        const frame = document.getElementById(button.dataset.frame);
        if (!workbench || !frame) return;
        requestCloseWorkbench(workbench, frame);
      });
    });

    document.querySelectorAll('.js-manifestacion-delete').forEach((button) => {
      button.addEventListener('click', async () => {
        const manifestacionId = String(button.dataset.manifestacionId || '');
        if (!manifestacionId) return;
        if (!window.confirm('¿Eliminar esta manifestación?')) return;

        button.disabled = true;
        try {
          const formData = new FormData();
          formData.append('action', 'delete_manifestacion_inline');
          formData.append('manifestacion_id', manifestacionId);

          const response = await fetch(window.location.href, {
            method: 'POST',
            body: formData,
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          let data = null;
          try {
            data = await response.json();
          } catch (error) {
            data = null;
          }

          if (!response.ok || !data || !data.ok) {
            throw new Error((data && data.message) ? data.message : 'No se pudo eliminar la manifestación.');
          }

          window.UIATCaseWorkspace.reload();
        } catch (error) {
          window.alert(error instanceof Error ? error.message : 'No se pudo eliminar la manifestación.');
        } finally {
          button.disabled = false;
        }
      });
    });

    window.addEventListener('message', (event) => {
      const payload = event.data || {};
      if (payload.type === 'docveh:created' || payload.type === 'docveh:updated') {
        window.UIATCaseWorkspace.reload();
      }
    });

    document.querySelectorAll('.js-quick-status').forEach((select) => {
      const paintStatus = () => {
        const value = String(select.value || '').toLowerCase();
        select.classList.remove('status-pendiente', 'status-resuelto', 'status-diligencias');
        if (value === 'pendiente') {
          select.classList.add('status-pendiente');
        } else if (value === 'resuelto') {
          select.classList.add('status-resuelto');
        } else if (value === 'con diligencias') {
          select.classList.add('status-diligencias');
        }
      };

      paintStatus();

      select.addEventListener('change', async () => {
        const previous = String(select.dataset.prev || '');
        const nextValue = String(select.value || '');
        paintStatus();
        select.disabled = true;

        try {
          const formData = new FormData();
          formData.append('action', 'save_accidente_estado_inline');
          formData.append('accidente_id', String(select.dataset.accidenteId || '0'));
          formData.append('estado', nextValue);

          const response = await fetch(window.location.href, {
            method: 'POST',
            body: formData,
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          let data = null;
          try {
            data = await response.json();
          } catch (error) {
            data = null;
          }

          if (!response.ok || !data || !data.ok) {
            throw new Error((data && data.message) ? data.message : 'No se pudo actualizar el estado.');
          }

          select.dataset.prev = nextValue;
          document.querySelectorAll('.js-quick-status').forEach((peer) => {
            if (peer === select) return;
            peer.value = nextValue;
            peer.dataset.prev = nextValue;
            peer.classList.remove('status-pendiente', 'status-resuelto', 'status-diligencias');
            if (nextValue.toLowerCase() === 'pendiente') peer.classList.add('status-pendiente');
            else if (nextValue.toLowerCase() === 'resuelto') peer.classList.add('status-resuelto');
            else if (nextValue.toLowerCase() === 'con diligencias') peer.classList.add('status-diligencias');
          });
        } catch (error) {
          select.value = previous;
          paintStatus();
          window.alert(error instanceof Error ? error.message : 'No se pudo actualizar el estado.');
        } finally {
          select.disabled = false;
        }
      });
    });

    const headerStatusSelect = document.querySelector('.case-status-switch .js-quick-status');
    const headerStatusButtons = document.querySelectorAll('[data-case-status]');
    const statusFeedback = document.querySelector('.case-status-feedback');
    if (headerStatusSelect) {
      const statusSelects = Array.from(document.querySelectorAll('.js-quick-status'));
      const statusTrigger = document.querySelector('.case-status-current');
      const statusMenu = document.getElementById('case-status-options');
      const closeStatusMenu = () => {
        statusMenu.hidden = true;
        statusTrigger.setAttribute('aria-expanded', 'false');
      };
      statusTrigger.addEventListener('click', () => {
        statusMenu.hidden = !statusMenu.hidden;
        statusTrigger.setAttribute('aria-expanded', String(!statusMenu.hidden));
        if (!statusMenu.hidden) statusMenu.querySelector('[aria-pressed="true"]')?.focus();
      });
      document.addEventListener('click', (event) => {
        if (!statusTrigger.closest('.case-status-switch').contains(event.target)) closeStatusMenu();
      });
      statusTrigger.closest('.case-status-switch').addEventListener('keydown', (event) => {
        if (event.key === 'Escape') { closeStatusMenu(); statusTrigger.focus(); }
      });
      let wasSavingStatus = false;
      const syncHeaderStatus = () => {
        const saving = statusSelects.some((select) => select.disabled);
        statusTrigger.disabled = saving;
        statusTrigger.textContent = saving ? 'Guardando…' : headerStatusSelect.dataset.prev;
        statusTrigger.dataset.state = headerStatusSelect.dataset.prev;
        headerStatusButtons.forEach((button) => {
          button.disabled = saving;
          button.setAttribute('aria-pressed', String(button.dataset.caseStatus === headerStatusSelect.dataset.prev));
        });
        if (statusFeedback) {
          statusFeedback.textContent = wasSavingStatus && !saving ? 'Estado actual: ' + headerStatusSelect.dataset.prev : '';
        }
        wasSavingStatus = saving;
      };
      headerStatusButtons.forEach((button) => button.addEventListener('click', () => {
        closeStatusMenu();
        statusTrigger.focus();
        if (statusSelects.some((select) => select.disabled) || button.dataset.caseStatus === headerStatusSelect.dataset.prev) return;
        headerStatusSelect.value = button.dataset.caseStatus;
        headerStatusSelect.dispatchEvent(new Event('change', {bubbles: true}));
        syncHeaderStatus();
      }));
      const statusObserver = new MutationObserver(syncHeaderStatus);
      statusSelects.forEach((select) => statusObserver.observe(select, {attributes: true, attributeFilter: ['disabled', 'data-prev']}));
      syncHeaderStatus();
    }

    document.querySelectorAll('.js-quick-oficio-status').forEach((select) => {
      const paintStatus = () => {
        const value = String(select.value || '').toLowerCase();
        select.classList.remove('status-borrador', 'status-firmado', 'status-enviado', 'status-anulado', 'status-archivado');
        if (value === 'borrador') {
          select.classList.add('status-borrador');
        } else if (value === 'firmado') {
          select.classList.add('status-firmado');
        } else if (value === 'enviado') {
          select.classList.add('status-enviado');
        } else if (value === 'anulado') {
          select.classList.add('status-anulado');
        } else if (value === 'archivado') {
          select.classList.add('status-archivado');
        }
      };

      paintStatus();

      select.addEventListener('change', async () => {
        const previous = String(select.dataset.prev || '');
        const nextValue = String(select.value || '');
        paintStatus();
        select.disabled = true;

        try {
          const formData = new FormData();
          formData.append('action', 'save_oficio_estado_inline');
          formData.append('oficio_id', String(select.dataset.oficioId || '0'));
          formData.append('estado', nextValue);

          const response = await fetch(window.location.href, {
            method: 'POST',
            body: formData,
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          let data = null;
          try {
            data = await response.json();
          } catch (error) {
            data = null;
          }

          if (!response.ok || !data || !data.ok) {
            throw new Error((data && data.message) ? data.message : 'No se pudo actualizar el estado del oficio.');
          }

          select.dataset.prev = nextValue;
        } catch (error) {
          select.value = previous;
          paintStatus();
          window.alert(error instanceof Error ? error.message : 'No se pudo actualizar el estado del oficio.');
        } finally {
          select.disabled = false;
        }
      });
    });

    document.querySelectorAll('.js-diligencias-ocr-open').forEach((button) => {
      const panel = document.getElementById('diligencias-ocr-panel');
      if (!panel) return;

      const accidenteId = String(button.dataset.accidenteId || '0');
      const closeBtn = panel.querySelector('.js-diligencias-ocr-close');
      const fileInput = panel.querySelector('.js-diligencias-ocr-file');
      const pasteZone = panel.querySelector('.js-diligencias-ocr-paste');
      const statusBox = panel.querySelector('.js-diligencias-ocr-status');
      const preview = panel.querySelector('.js-diligencias-ocr-preview');
      const previewWrap = preview ? preview.closest('.diligencias-ocr-preview') : null;
      const textBox = panel.querySelector('.js-diligencias-ocr-text');
      let busy = false;

      const setStatus = (message, ok = null) => {
        if (!statusBox) return;
        statusBox.textContent = message || '';
        statusBox.style.color = ok === true ? '#157347' : ok === false ? '#b42318' : '';
      };

      const showPreview = (file) => {
        if (!preview || !previewWrap) return;
        if (!file) {
          preview.removeAttribute('src');
          previewWrap.hidden = true;
          return;
        }
        const reader = new FileReader();
        reader.onload = () => {
          preview.src = String(reader.result || '');
          previewWrap.hidden = false;
        };
        reader.readAsDataURL(file);
      };

      const clipboardImage = (event) => {
        const items = event.clipboardData?.items || [];
        for (const item of items) {
          if (item.kind === 'file' && item.type.startsWith('image/')) {
            const file = item.getAsFile();
            if (file) return file;
          }
        }
        return null;
      };

      const ensureTesseractLoaded = async () => {
        if (window.Tesseract) return window.Tesseract;
        await new Promise((resolve, reject) => {
          const script = document.createElement('script');
          script.src = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
          script.async = true;
          script.onload = resolve;
          script.onerror = () => reject(new Error('No se pudo cargar el motor OCR.'));
          document.head.appendChild(script);
        });
        if (!window.Tesseract) throw new Error('El motor OCR no quedo disponible.');
        return window.Tesseract;
      };

      const normalizeOcrText = (text) => String(text || '')
        .replace(/[“”]/g, '"')
        .replace(/[‘’]/g, "'")
        .replace(/\u00a0/g, ' ')
        .replace(/[ \t]+/g, ' ')
        .replace(/\n{3,}/g, '\n\n')
        .trim();

      const splitDiligencias = (text) => {
        const normalized = normalizeOcrText(text)
          .replace(/(?:^|\n)\s*([0-9]{1,3}|[A-Za-z])\s*[\).\:-]\s+/g, '\n@@ITEM@@ ')
          .replace(/\s+([0-9]{1,3})\s*[\).\:-]\s+(?=[A-ZÁÉÍÓÚÑ])/g, '\n@@ITEM@@ ')
          .replace(/\s+([A-Za-z])\s*[\).\:-]\s+(?=[A-ZÁÉÍÓÚÑ])/g, '\n@@ITEM@@ ');
        let items = normalized
          .split(/\n@@ITEM@@\s*/)
          .map((item) => item.replace(/^@@ITEM@@\s*/, '').replace(/\s+/g, ' ').trim())
          .filter(Boolean);
        if (!items.length && normalized !== '') {
          items = normalized.split(/\r?\n+/).map((item) => item.replace(/\s+/g, ' ').trim()).filter(Boolean);
        }
        return items
          .map((item) => item.replace(/^[0-9]{1,3}\s*[\).\:-]\s*/, '').replace(/^[A-Za-z]\s*[\).\:-]\s*/, '').trim())
          .filter(Boolean);
      };

      const saveItems = async (items) => {
        const formData = new FormData();
        formData.append('action', 'bulk_create_diligencias_ocr');
        formData.append('accidente_id', accidenteId);
        items.forEach((item) => formData.append('items[]', item));

        const response = await fetch(window.location.href, {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest'
          }
        });

        let data = null;
        try {
          data = await response.json();
        } catch (error) {
          data = null;
        }

        if (!response.ok || !data || !data.ok) {
          throw new Error((data && data.message) ? data.message : 'No se pudieron crear las diligencias.');
        }

        return data;
      };

      const processFile = async (file, label) => {
        if (!file || busy) return;
        busy = true;
        if (fileInput) fileInput.disabled = true;
        if (textBox) {
          textBox.hidden = true;
          textBox.value = '';
        }
        showPreview(file);

        try {
          setStatus(`${label}. Leyendo imagen...`);
          const Tesseract = await ensureTesseractLoaded();
          const result = await Tesseract.recognize(file, 'spa', {
            logger: (message) => {
              if (!message.status) return;
              const progress = typeof message.progress === 'number' ? ` ${Math.round(message.progress * 100)}%` : '';
              setStatus(`${message.status}${progress}`);
            }
          });
          const items = splitDiligencias(result?.data?.text || '');
          if (!items.length) {
            throw new Error('No se detectaron diligencias separadas por numero o letra.');
          }
          if (textBox) {
            textBox.value = items.map((item, index) => `${index + 1}. ${item}`).join('\n\n');
            textBox.hidden = false;
          }
          setStatus(`Se detectaron ${items.length} diligencias. Guardando...`);
          const saved = await saveItems(items);
          setStatus(saved.message || 'Diligencias creadas correctamente.', true);
          setTimeout(() => window.UIATCaseWorkspace.reload(), 800);
        } catch (error) {
          setStatus(error instanceof Error ? error.message : 'No se pudo procesar la imagen.', false);
          busy = false;
          if (fileInput) fileInput.disabled = false;
        }
      };

      button.addEventListener('click', () => {
        panel.hidden = false;
        if (fileInput) fileInput.value = '';
        if (textBox) {
          textBox.hidden = true;
          textBox.value = '';
        }
        showPreview(null);
        setStatus('Sube o pega la imagen para crear las diligencias.');
        setTimeout(() => pasteZone && pasteZone.focus(), 0);
      });

      if (closeBtn) {
        closeBtn.addEventListener('click', () => {
          if (busy) return;
          panel.hidden = true;
        });
      }
      if (fileInput) {
        fileInput.addEventListener('change', () => {
          const file = fileInput.files && fileInput.files[0];
          if (file) processFile(file, 'Imagen subida');
        });
      }
      if (pasteZone) {
        pasteZone.addEventListener('paste', (event) => {
          const file = clipboardImage(event);
          if (!file) return;
          event.preventDefault();
          if (fileInput) fileInput.value = '';
          processFile(file, 'Imagen pegada');
        });
      }
    });

    const completionModal = document.getElementById('diligencia-completar-modal');
    if (completionModal) document.body.appendChild(completionModal);
    function requestCompletedDocument(initialValue) {
      if (!completionModal || completionModal.open) return Promise.resolve(null);
      const form = completionModal.querySelector('form');
      const input = completionModal.querySelector('input');
      input.value = initialValue || '';
      input.setCustomValidity('');
      return new Promise(resolve => {
        let result = null;
        const submit = event => {
          event.preventDefault();
          if (!input.value.trim()) {
            input.setCustomValidity('Indica el documento realizado.');
            input.reportValidity();
            return;
          }
          result = input.value.trim();
          completionModal.close();
        };
        const cancel = () => completionModal.close();
        const clearValidity = () => input.setCustomValidity('');
        const cancelButtons = completionModal.querySelectorAll('.js-completion-cancel');
        const close = () => {
          form.removeEventListener('submit', submit);
          input.removeEventListener('input', clearValidity);
          cancelButtons.forEach(button => button.removeEventListener('click', cancel));
          resolve(result);
        };
        form.addEventListener('submit', submit);
        input.addEventListener('input', clearValidity);
        cancelButtons.forEach(button => button.addEventListener('click', cancel));
        completionModal.addEventListener('close', close, {once: true});
        completionModal.showModal();
        input.focus();
      });
    }

    document.querySelectorAll('.js-quick-diligencia-status, .js-diligencia-state-select').forEach((checkbox) => {
      checkbox.addEventListener('change', async () => {
        const isSelect = checkbox.matches('select');
        const previous = isSelect ? checkbox.dataset.prev : !checkbox.checked;
        const nextState = isSelect ? checkbox.value : (checkbox.checked ? 'Realizado' : 'Pendiente');
        const row = checkbox.closest('.diligencia-list-row');
        checkbox.disabled = true;
        try {
          let completedDocument = null;
          if (nextState === 'Realizado') {
            completedDocument = await requestCompletedDocument(row?.dataset.documentoRealizado);
            if (completedDocument === null) {
              if (isSelect) checkbox.value = previous;
              else checkbox.checked = previous;
              return;
            }
          }
          row?.classList.toggle('is-completed', nextState === 'Realizado');
          const formData = new FormData();
          formData.append('action', 'save_diligencia_estado_inline');
          formData.append('_csrf', document.querySelector('meta[name="csrf-token"]')?.content || '');
          formData.append('diligencia_id', checkbox.dataset.diligenciaId || '0');
          formData.append('estado', nextState);
          if (completedDocument !== null) formData.append('documento_realizado', completedDocument);
          const response = await fetch(window.location.href, {
            method: 'POST', body: formData,
            headers: {'X-Requested-With': 'XMLHttpRequest'}
          });
          const contentType = response.headers.get('Content-Type') || '';
          if (!contentType.includes('application/json')) {
            if ([401, 419].includes(response.status)) {
              throw new Error('La sesión del formulario venció. Recarga la página e intenta nuevamente.');
            }
            throw new Error('No se pudo actualizar la diligencia. Recarga la página e intenta nuevamente.');
          }
          const data = await response.json();
          if (!response.ok || !data || !data.ok) {
            throw new Error(data?.message || 'No se pudo actualizar el estado de la diligencia.');
          }
          window.UIATCaseWorkspace.reload();
        } catch (error) {
          if (isSelect) checkbox.value = previous;
          else checkbox.checked = previous;
          row?.classList.toggle('is-completed', isSelect ? previous === 'Realizado' : previous);
          window.alert(error instanceof Error ? error.message : 'No se pudo actualizar el estado de la diligencia.');
        } finally {
          checkbox.disabled = false;
        }
      });
    });

    document.querySelectorAll('.js-inline-ajax-form').forEach((form) => {
      const shellName = form.dataset.shell;
      if (!shellName) return;

      if (form.classList.contains('js-veh-inline-form')) {
        initVehicleInlineForm(form);
      }
      if (form.classList.contains('js-accidente-inline-form')) {
        initAccidenteInlineForm(form);
      }
      if (form.classList.contains('js-persona-inline-form')) {
        initPersonaInlineForm(form);
      }

      const markDirty = () => {
        const state = getEditState(shellName);
        if (!state) return;
        state.dirty = serializeForm(form) !== state.initial;
      };

      form.addEventListener('input', markDirty, true);
      form.addEventListener('change', markDirty, true);
      form.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.isComposing || event.shiftKey || event.ctrlKey || event.altKey || event.metaKey) return;
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        if (!target.matches('input, select, textarea')) return;
        if (target.matches('textarea') && target.closest('.police-occurrences')) return;
        if (target.matches('input[type="button"], input[type="submit"], input[type="reset"], input[type="file"]')) return;

        event.preventDefault();
        submitInlineForm(form);
      }, true);

      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        showInlineError(form, '');

        const submitter = event.submitter;
        if (submitter) submitter.disabled = true;

        try {
          const body = new FormData(form);
          if (form.classList.contains('js-persona-inline-form') && form.__personaOriginalValues) {
            body.append('partial_persona', '1');
            for (const field of form.querySelectorAll('[name]')) {
              if (form.__personaOriginalValues.has(field.name) && field.value !== form.__personaOriginalValues.get(field.name)) body.append('changed_fields[]', field.name);
            }
          }
          const response = await fetch(window.location.href, {
            method: 'POST',
            body,
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          let data = null;
          try {
            data = await response.json();
          } catch (error) {
            data = null;
          }

          if (!response.ok || !data || !data.ok) {
            showInlineError(form, (data && data.message) ? data.message : 'No se pudo guardar la información.');
            return;
          }

          window.UIATCaseWorkspace.reload();
        } catch (error) {
          showInlineError(form, 'No se pudo conectar con el servidor.');
        } finally {
          if (submitter) submitter.disabled = false;
        }
      });
    });

    document.querySelectorAll('.js-sidebar-view-person').forEach((button) => {
      button.addEventListener('click', async () => {
        const personTarget = document.getElementById(button.dataset.personTarget);
        if (!personTarget || button.disabled) return;
        const vehicleOnly = button.dataset.vehicleOnly === '1';
        const vehicleTabs = personTarget.querySelectorAll(
          ':scope > .tab-panel > .inner-tabs > [data-bs-target*="-vehiculo"], :scope > .inner-panel > .inner-tabs > [data-bs-target*="-vehiculo"]'
        );
        const vehicleTab = Array.from(vehicleTabs).find((tab) => tab.dataset.bsTarget === button.dataset.vehiclePanel)
          || (vehicleTabs.length > 0 ? vehicleTabs[0] : null);
        const personalTab = !vehicleOnly
          ? personTarget.querySelector(
              ':scope > .tab-panel > .inner-tabs > [data-bs-target$="-persona"], :scope > .inner-panel > .inner-tabs > [data-bs-target$="-persona"]'
            )
          : null;
        const subtabTrigger = vehicleOnly ? vehicleTab : personalTab;
        const target = subtabTrigger
          ? document.querySelector(subtabTrigger.dataset.bsTarget)
          : personTarget;
        if (!target) return;

        document.querySelectorAll('.sidebar-vehicle-only, .sidebar-multiple-vehicles').forEach((panel) => {
          panel.classList.remove('sidebar-vehicle-only', 'sidebar-multiple-vehicles');
        });

        if (vehicleOnly) {
          personTarget.classList.add('sidebar-vehicle-only');
          if (vehicleTabs.length > 1) {
            personTarget.classList.add('sidebar-multiple-vehicles');
          }
        }

        // Asegurar que los paneles no queden con scroll desplazado que oculte el hero o las subpestañas
        personTarget.querySelectorAll('.tab-panel, .inner-panel').forEach((panel) => {
          panel.scrollTop = 0;
        });
        const mainPanel = document.querySelector('.main-panel-participantes');
        if (mainPanel) mainPanel.scrollTop = 0;

        button.disabled = true;
        try {
          const panes = [];
          for (let node = target; node; node = node.parentElement) {
            if (node.classList && node.classList.contains('tab-pane')) panes.unshift(node);
          }
          for (const pane of panes) {
            const trigger = document.querySelector('[data-bs-toggle="tab"][data-bs-target="#' + CSS.escape(pane.id) + '"]');
            if (trigger && !trigger.classList.contains('active')) {
              await new Promise((resolve) => {
                let resolved = false;
                const finish = () => {
                  if (resolved) return;
                  resolved = true;
                  resolve();
                };
                trigger.addEventListener('shown.bs.tab', finish, {once: true});
                setTimeout(finish, 150);
                bootstrap.Tab.getOrCreateInstance(trigger).show();
              });
            }
          }
          if (subtabTrigger && !subtabTrigger.classList.contains('active')) {
            bootstrap.Tab.getOrCreateInstance(subtabTrigger).show();
          }

          if (vehicleOnly && target) {
            const vehicleFirstSubtab = target.querySelector('.inner-tabs > [data-bs-target$="-resumen"]')
              || target.querySelector('.inner-tabs > [data-bs-toggle="tab"]');
            if (vehicleFirstSubtab && !vehicleFirstSubtab.classList.contains('active')) {
              bootstrap.Tab.getOrCreateInstance(vehicleFirstSubtab).show();
            }
          }

          document.querySelectorAll('#abogados .lawyer-record-card').forEach((card) => {
            card.hidden = target.classList.contains('lawyer-record-card') && card !== target;
          });
          document.querySelectorAll('.js-sidebar-view-person').forEach((item) => {
            item.setAttribute('aria-pressed', String(item === button));
          });

          // Desplazar hacia la ficha del participante asegurando que quede en el campo visual
          personTarget.scrollIntoView({behavior: 'smooth', block: 'nearest'});
        } finally {
          button.disabled = false;
        }
      });
    });

    // Permitir hacer clic en toda la fila de la persona en la barra lateral
    document.querySelectorAll('.case-header-person').forEach((item) => {
      item.addEventListener('click', (event) => {
        if (event.target.closest('button, a')) return;
        const viewBtn = item.querySelector('.js-sidebar-view-person');
        if (viewBtn) viewBtn.click();
      });
    });

    const generalModal = document.getElementById('general-details-modal');
    const openGeneralModal = (edit = false) => {
      if (!generalModal) return;
      if (window.matchMedia('(max-width:760px)').matches && document.querySelector('.case-mobile-general-screen #datos-generales')) {
        if (edit && !getEditState('general-accidente')) openEditShell('general-accidente');
        return;
      }
      if (!generalModal.open) generalModal.showModal();
      document.body.classList.add('has-general-details-modal');
      if (edit && !getEditState('general-accidente')) openEditShell('general-accidente');
      generalModal.scrollTop = 0;
    };
    const closeGeneralModal = () => {
      if (getEditState('general-accidente')) requestCloseEditShell('general-accidente');
      if (!getEditState('general-accidente')) generalModal.close();
    };
    document.querySelector('.js-header-view-general')?.addEventListener('click', () => openGeneralModal());
    document.querySelectorAll('.js-header-edit-general').forEach((button) => {
      button.addEventListener('click', () => openGeneralModal(true));
    });
    document.querySelector('.js-general-modal-close')?.addEventListener('click', closeGeneralModal);
    generalModal?.addEventListener('cancel', (event) => {
      event.preventDefault();
      if (!generalModal.querySelector('.geo-inline-modal.is-open')) closeGeneralModal();
    });
    generalModal?.addEventListener('close', () => document.body.classList.remove('has-general-details-modal'));

    document.querySelectorAll('.js-edit-start').forEach((button) => {
      button.addEventListener('click', () => {
        const card = button.closest('[data-collapsible-card]');
        if (card) {
          collapseResumenSiblingCards(card);
          setCollapsibleCardState(card, true);
        }
        openEditShell(button.dataset.shell || '');
      });
    });

    document.querySelectorAll('[data-edit-shell] .editable-view').forEach((view) => {
      view.addEventListener('dblclick', (event) => {
        const interactive = event.target instanceof Element
          ? event.target.closest('a, button, select, input, textarea, label')
          : null;
        if (interactive) return;

        const field = event.target instanceof Element
          ? event.target.closest('.field-card, .data-card, .line-card, .module-card, .summary-pill')
          : null;
        if (!field || !view.contains(field)) return;

        const shell = view.closest('[data-edit-shell]');
        const shellName = shell ? shell.getAttribute('data-edit-shell') : '';
        if (!shellName) return;

        const card = shell.closest('[data-collapsible-card]');
        if (card) {
          collapseResumenSiblingCards(card);
          setCollapsibleCardState(card, true);
        }

        event.preventDefault();
        openEditShell(shellName, labelFromViewField(field));
      });
    });

    document.querySelectorAll('.js-edit-cancel').forEach((button) => {
      button.addEventListener('click', () => {
        requestCloseEditShell(button.dataset.shell || '');
      });
    });

    document.querySelectorAll('.persona-edit-modal').forEach((modal) => {
      modal.addEventListener('click', (event) => {
        if (event.target === modal) {
          requestCloseEditShell(modal.dataset.shell || '');
        }
      });
    });

    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      const modal = document.querySelector('.persona-edit-modal:not([hidden])');
      if (!modal) return;
      event.preventDefault();
      requestCloseEditShell(modal.dataset.shell || '');
    });

    document.querySelectorAll('.js-copy-name').forEach((button) => {
      button.addEventListener('click', async () => {
        const originalText = button.textContent;
        const originalLabel = button.getAttribute('aria-label') || 'Copiar';
        const isRecordDetailCopy = button.classList.contains('record-detail-copy');
        const text = String(button.dataset.copyText || '').trim();
        if (!text) return;

        try {
          if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            await navigator.clipboard.writeText(text);
          } else {
            const temp = document.createElement('textarea');
            temp.value = text;
            temp.setAttribute('readonly', 'readonly');
            temp.style.position = 'absolute';
            temp.style.left = '-9999px';
            document.body.appendChild(temp);
            temp.select();
            document.execCommand('copy');
            document.body.removeChild(temp);
          }

          button.classList.add('is-copied');
          if (isRecordDetailCopy) {
            button.dataset.copyState = 'Copiado';
            button.setAttribute('aria-label', 'Copiado');
          } else {
            button.textContent = 'Copiado';
          }
          window.setTimeout(() => {
            button.classList.remove('is-copied');
            if (isRecordDetailCopy) {
              delete button.dataset.copyState;
              button.setAttribute('aria-label', originalLabel);
            } else {
              button.textContent = originalText || 'Copiar';
            }
          }, 1400);
        } catch (error) {
          if (isRecordDetailCopy) {
            button.dataset.copyState = 'No se pudo copiar';
          } else {
            button.textContent = 'Error';
          }
          window.setTimeout(() => {
            if (isRecordDetailCopy) {
              delete button.dataset.copyState;
            } else {
              button.textContent = originalText || 'Copiar';
            }
          }, 1400);
        }
      });
    });

    document.querySelectorAll('.case-person-wa-toggle').forEach((button) => {
      const panel = document.getElementById(button.getAttribute('aria-controls'));
      if (!panel) return;
      button.addEventListener('click', () => {
        const expanded = button.getAttribute('aria-expanded') !== 'true';
        document.querySelectorAll('.case-person-wa-toggle').forEach((other) => {
          other.setAttribute('aria-expanded', 'false');
          const otherPanel = document.getElementById(other.getAttribute('aria-controls'));
          if (otherPanel) otherPanel.hidden = true;
        });
        button.setAttribute('aria-expanded', String(expanded));
        panel.hidden = !expanded;
      });
      panel.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        panel.hidden = true;
        button.setAttribute('aria-expanded', 'false');
        button.focus();
      });
    });
    document.querySelectorAll('.js-whatsapp-meet').forEach((button) => {
      button.addEventListener('click', () => {
        const phone = String(button.dataset.waPhone || '').replace(/\D+/g, '');
        const template = String(button.dataset.waTemplate || '');
        if (!template) return;

        const meetLink = window.prompt('Pega el enlace de Google Meet para esta manifestación virtual:');
        if (meetLink === null) return;

        const cleanedLink = meetLink.trim();
        if (cleanedLink === '') return;

        const message = window.refreshWhatsAppGreeting(template.replace('{meet_link}', cleanedLink));
        const whatsappUrl = phone
          ? `https://wa.me/${encodeURIComponent(phone)}?text=${encodeURIComponent(message)}`
          : `https://wa.me/?text=${encodeURIComponent(message)}`;
        window.open(whatsappUrl, '_blank', 'noopener');
      });
    });

    function collapseResumenSiblingCards(card) {
      const resumen = card ? card.closest('#resumen-integral') : null;
      if (!resumen) return;

      resumen.querySelectorAll('[data-collapsible-card]').forEach((otherCard) => {
        if (otherCard === card || otherCard.contains(card)) return;
        setCollapsibleCardState(otherCard, false);
      });
    }

    function setCollapsibleCardState(card, expanded) {
      const panel = card.querySelector('.js-card-panel');
      if (!panel) return;

      if (expanded) {
        collapseResumenSiblingCards(card);
      }

      panel.hidden = !expanded;

      card.querySelectorAll('.js-card-toggle').forEach((button) => {
        button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        button.textContent = expanded ? '-' : '+';
        button.title = expanded ? 'Ocultar detalle' : 'Mostrar detalle';
        button.setAttribute('aria-label', expanded ? 'Ocultar detalle' : 'Mostrar detalle');
      });
    }

    function applyNuevoButtonStyles(scope) {
      (scope || document).querySelectorAll('a.btn-shell, button.btn-shell').forEach((button) => {
        const text = (button.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
        if (text.startsWith('nuevo ') || text.startsWith('+ nuevo ') || text.startsWith('nueva ') || text.startsWith('+ nueva ')) {
          if (!button.classList.contains('participant-create-btn')) {
            Array.from(button.childNodes).some((node) => {
              if (node.nodeType !== Node.TEXT_NODE || !/^\s*\+\s*/.test(node.textContent || '')) return false;
              node.textContent = (node.textContent || '').replace(/^\s*\+\s*/, '');
              return true;
            });
          }
          button.classList.add('btn-nuevo');
        }
      });
    }

    function resetCollapsibleCards(scope) {
      (scope || document).querySelectorAll('[data-collapsible-card]').forEach((card) => {
        setCollapsibleCardState(card, false);
      });
    }

    function setSummaryBlockAccordionState(card, expanded) {
      const panel = card.querySelector(':scope > .summary-block-panel');
      const header = card.querySelector(':scope > header');
      const toggle = header ? header.querySelector(':scope > .summary-block-toggle') : null;
      if (!panel || !header) return;

      if (expanded) {
        card.parentElement?.querySelectorAll(':scope > .summary-block-card.is-summary-accordion').forEach((otherCard) => {
          if (otherCard !== card) {
            setSummaryBlockAccordionState(otherCard, false);
          }
        });
      }

      card.classList.toggle('is-open', expanded);
      panel.hidden = !expanded;
      header.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      if (toggle) {
        toggle.textContent = expanded ? '-' : '+';
        toggle.setAttribute('aria-label', expanded ? 'Contraer sección' : 'Expandir sección');
        toggle.title = expanded ? 'Contraer sección' : 'Expandir sección';
      }
    }

    function initSummaryBlockAccordions(scope) {
      const root = scope || document;
      root.querySelectorAll('.summary-sheet > .summary-block-card').forEach((card) => {
        if (card.classList.contains('is-summary-accordion')) return;

        const header = card.querySelector(':scope > header');
        if (!header) return;

        const contentNodes = Array.from(card.childNodes).filter((node) => node !== header);
        if (contentNodes.length === 0) return;

        const panel = document.createElement('div');
        panel.className = 'summary-block-panel';
        contentNodes.forEach((node) => panel.appendChild(node));
        card.appendChild(panel);

        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'summary-block-toggle';
        toggle.textContent = '+';
        toggle.setAttribute('aria-label', 'Expandir sección');
        toggle.title = 'Expandir sección';
        header.appendChild(toggle);

        card.classList.add('is-summary-accordion');
        header.setAttribute('role', 'button');
        header.setAttribute('tabindex', '0');
        header.setAttribute('aria-expanded', 'false');

        const toggleCard = () => setSummaryBlockAccordionState(card, !card.classList.contains('is-open'));
        header.addEventListener('click', (event) => {
          const interactive = event.target instanceof Element
            ? event.target.closest('a, button, select, input, textarea, label')
            : null;
          if (interactive && interactive !== toggle) return;
          toggleCard();
        });
        header.addEventListener('keydown', (event) => {
          if (event.key !== 'Enter' && event.key !== ' ') return;
          event.preventDefault();
          toggleCard();
        });

        setSummaryBlockAccordionState(card, false);
      });
    }

    function initAnalysisImagePreview(input) {
      if (!input || input.dataset.previewBound === '1') return;
      input.dataset.previewBound = '1';

      const previewId = input.dataset.previewTarget || '';
      const preview = previewId ? document.getElementById(previewId) : null;
      if (!preview) return;

      input.addEventListener('change', async () => {
        const files = Array.from(input.files || []);
        const maxFiles = Number(input.dataset.maxFiles || '0');
        preview.innerHTML = '';

        if (!files.length) {
          preview.hidden = true;
          return;
        }

        if (maxFiles > 0 && files.length > maxFiles) {
          window.alert('Solo puedes subir ' + maxFiles + ' imagen(es) adicional(es) en esta sección.');
          input.value = '';
          preview.hidden = true;
          return;
        }

        let imageFiles = files.filter((file) => {
          return file.type.startsWith('image/') || isHeicLikeClientFile(file);
        });
        if (!imageFiles.length) {
          preview.hidden = true;
          return;
        }

        try {
          imageFiles = await convertHeicFilesForClient(imageFiles);
        } catch (error) {
          window.alert(error instanceof Error ? error.message : 'No se pudo preparar la vista previa de las imágenes.');
          input.value = '';
          preview.hidden = true;
          return;
        }

        imageFiles.forEach((file) => {
          const image = document.createElement('img');
          image.alt = 'Vista previa';
          image.src = URL.createObjectURL(file);
          image.addEventListener('load', () => {
            URL.revokeObjectURL(image.src);
          }, { once: true });
          preview.appendChild(image);
        });
        preview.hidden = false;
      });
    }

    function isHeicLikeClientFile(file) {
      const name = String(file && file.name ? file.name : '').toLowerCase();
      const type = String(file && file.type ? file.type : '').toLowerCase();
      return name.endsWith('.heic')
        || name.endsWith('.heif')
        || ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'].includes(type);
    }

    async function convertSingleHeicClientFile(file) {
      if (!isHeicLikeClientFile(file)) {
        return file;
      }
      if (typeof window.heic2any !== 'function') {
        throw new Error('Este navegador no pudo cargar el convertidor HEIC. Intenta nuevamente o usa JPG/PNG.');
      }

      const result = await window.heic2any({
        blob: file,
        toType: 'image/jpeg',
        quality: 0.9,
      });
      const blob = Array.isArray(result) ? result[0] : result;
      const baseName = String(file.name || 'imagen').replace(/\.[^.]+$/u, '');
      return new File([blob], baseName + '.jpg', {
        type: 'image/jpeg',
        lastModified: Date.now(),
      });
    }

    async function convertHeicFilesForClient(files) {
      const converted = [];
      for (const file of files) {
        converted.push(await convertSingleHeicClientFile(file));
      }
      return converted;
    }

    document.querySelectorAll('.js-analysis-upload-form').forEach((form) => {
      const input = form.querySelector('.js-analysis-image-input');
      const message = form.querySelector('[data-upload-message]');
      const submitButton = form.querySelector('button[type="submit"]');
      if (input) {
        initAnalysisImagePreview(input);
      }

      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!input || !input.files || !input.files.length) {
          if (message) message.textContent = 'Selecciona al menos una imagen.';
          return;
        }

        if (message) message.textContent = 'Guardando imágenes...';
        if (submitButton) submitButton.disabled = true;

        try {
          const payload = new FormData();
          Array.from(form.querySelectorAll('input[type="hidden"]')).forEach((hidden) => {
            payload.append(hidden.name, hidden.value);
          });

          const convertedFiles = await convertHeicFilesForClient(Array.from(input.files || []));
          convertedFiles.forEach((file) => {
            payload.append('images[]', file, file.name);
          });

          const response = await fetch(window.location.href, {
            method: 'POST',
            body: payload,
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          let data = null;
          const responseText = await response.text();
          try {
            data = JSON.parse(responseText);
          } catch (error) {
            data = null;
          }

          if (!response.ok || !data || !data.ok) {
            const fallbackMessage = response.status === 413
              ? 'La imagen es demasiado pesada para el servidor. Intenta guardarla como JPG o reducir su tamaño.'
              : 'No se pudieron guardar las imágenes. El servidor no devolvió una respuesta válida.';
            throw new Error((data && data.message) ? data.message : fallbackMessage);
          }

          if (message) message.textContent = data.message || 'Imágenes guardadas.';
          window.UIATCaseWorkspace.reload();
        } catch (error) {
          if (message) {
            message.textContent = error instanceof Error ? error.message : 'No se pudieron guardar las imágenes.';
          }
        } finally {
          if (submitButton) submitButton.disabled = false;
        }
      });
    });

    function initAnalysisInlineSlider(root) {
      if (!root || root.dataset.sliderBound === '1') return;
      root.dataset.sliderBound = '1';

      const items = Array.from(root.querySelectorAll('.js-analysis-inline-item')).map((item) => ({
        id: String(item.dataset.id || ''),
        src: String(item.dataset.src || ''),
        caption: String(item.dataset.caption || ''),
        order: String(item.dataset.order || ''),
      }));
      const image = root.querySelector('.js-analysis-inline-image');
      const caption = root.querySelector('.js-analysis-inline-caption');
      const order = root.querySelector('.js-analysis-inline-order');
      const prev = root.querySelector('.js-analysis-inline-prev');
      const next = root.querySelector('.js-analysis-inline-next');
      const deleteButton = root.querySelector('.js-analysis-delete-image');
      if (!items.length || !image || !caption || !order) return;

      let index = 0;

      const render = () => {
        const total = items.length;
        index = ((index % total) + total) % total;
        const item = items[index];
        image.src = item.src || '';
        caption.textContent = (item.caption || 'Imagen guardada') + ' · ' + (index + 1) + '/' + total;
        order.textContent = 'Orden ' + (item.order || String(index + 1));
        if (prev) prev.hidden = total <= 1;
        if (next) next.hidden = total <= 1;
        if (deleteButton) deleteButton.disabled = !item.id;
      };

      prev?.addEventListener('click', () => {
        index -= 1;
        render();
      });
      next?.addEventListener('click', () => {
        index += 1;
        render();
      });
      deleteButton?.addEventListener('click', async () => {
        const item = items[index];
        if (!item || !item.id) return;
        if (!window.confirm('¿Eliminar esta imagen del análisis?')) return;

        const uploadBlock = root.closest('.analysis-upload');
        const accidenteInput = uploadBlock ? uploadBlock.querySelector('input[name="accidente_id"]') : null;
        const accidenteId = accidenteInput ? String(accidenteInput.value || '') : '';
        if (!accidenteId) {
          window.alert('No se pudo identificar el accidente.');
          return;
        }

        deleteButton.disabled = true;
        const originalText = deleteButton.textContent;
        deleteButton.textContent = 'Eliminando...';
        try {
          const payload = new FormData();
          payload.append('action', 'delete_analysis_image');
          payload.append('accidente_id', accidenteId);
          payload.append('media_id', item.id);

          const response = await fetch(window.location.href, {
            method: 'POST',
            body: payload,
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          });

          let data = null;
          try {
            data = await response.json();
          } catch (error) {
            data = null;
          }

          if (!response.ok || !data || !data.ok) {
            throw new Error((data && data.message) ? data.message : 'No se pudo eliminar la imagen.');
          }

          window.UIATCaseWorkspace.reload();
        } catch (error) {
          window.alert(error instanceof Error ? error.message : 'No se pudo eliminar la imagen.');
          deleteButton.disabled = false;
          deleteButton.textContent = originalText || 'Eliminar imagen';
        }
      });

      render();
    }

    document.querySelectorAll('.js-analysis-inline-slider').forEach((slider) => {
      initAnalysisInlineSlider(slider);
    });

    document.querySelectorAll('.js-card-toggle').forEach((button) => {
      button.addEventListener('click', () => {
        const card = button.closest('[data-collapsible-card]');
        if (!card) return;

        const expanded = button.getAttribute('aria-expanded') === 'true';
        setCollapsibleCardState(card, !expanded);
      });
    });

    initSummaryBlockAccordions(document);
    applyNuevoButtonStyles(document);

    const analysisCompareModal = document.getElementById('analysis-compare-modal');
    const analysisCompareOpen = document.querySelector('.js-analysis-compare-open');
    const analysisCompareClose = document.querySelector('.js-analysis-compare-close');
    const closeAnalysisComparison = () => {
      if (!analysisCompareModal) return;
      analysisCompareModal.hidden = true;
      document.body.classList.remove('modal-workbench-open');
    };
    analysisCompareOpen?.addEventListener('click', () => {
      if (!analysisCompareModal) return;
      analysisCompareModal.hidden = false;
      document.body.classList.add('modal-workbench-open');
      analysisCompareClose?.focus();
    });
    analysisCompareClose?.addEventListener('click', closeAnalysisComparison);
    analysisCompareModal?.addEventListener('click', (event) => {
      if (event.target === analysisCompareModal) closeAnalysisComparison();
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && analysisCompareModal && !analysisCompareModal.hidden) {
        event.preventDefault();
        closeAnalysisComparison();
      }
    });

    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      const workbench = visibleWorkbench();
      if (workbench) {
        const frame = workbench.querySelector('.inline-frame');
        if (!frame) return;
        event.preventDefault();
        requestCloseWorkbench(workbench, frame);
        return;
      }

      const activeEdit = activeEditShell();
      if (!activeEdit) return;
      event.preventDefault();
      requestCloseEditShell(activeEdit.dataset.shell || '');
    });

    window.addEventListener('message', (event) => {
      const data = event.data || {};
      if (event.origin !== window.location.origin) return;
      const sourceFrame = Array.from(document.querySelectorAll('.inline-frame')).find(frame => frame.contentWindow === event.source);
      if (!sourceFrame) return;
      if (data.type === 'documento_recibido.derivar') {
        const accidenteId = Number(data.accidenteId);
        const documentoId = Number(data.documentoId);
        if (!Number.isSafeInteger(accidenteId) || accidenteId <= 0 || !Number.isSafeInteger(documentoId) || documentoId <= 0) return;
        const params = new URLSearchParams({
          accidente_id: String(accidenteId),
          documento_recibido_id: String(documentoId),
          return_to: 'accidente_vista_tabs.php?accidente_id=' + accidenteId + '&tab=documentos'
        });
        window.location.assign('diligenciapendiente_nuevo.php?' + params.toString());
        return;
      }
      if (data.type === 'diligencia.saved' && data.keepOpen === true) {
        const workbench = sourceFrame.closest('.inline-workbench');
        if (workbench) workbench.dataset.refreshOnClose = '1';
        return;
      }
      if (data.type === 'itp.saved' && sourceFrame.id === 'itp-modal-frame') {
        window.UIATCaseWorkspace.reload();
        return;
      }
      if (data.type === 'itp.close' || data.type === 'occiso.close' || data.type === 'oficio.close' || data.type === 'documento_recibido.close' || data.type === 'diligencia.close' || data.type === 'acta.close') {
        const workbench = sourceFrame.closest('.inline-workbench');
        if (!workbench) return;
        requestCloseWorkbench(workbench, sourceFrame);
        return;
      }
      if (['lc.saved', 'rml.saved', 'dosaje.saved', 'manifestacion.saved', 'occiso.saved', 'occiso.updated', 'oficio.saved', 'oficio.deleted', 'documento_recibido.saved', 'documento_recibido.deleted', 'diligencia.saved', 'diligencia.deleted', 'acta.saved', 'acta.deleted'].includes(data.type)) {
        window.UIATCaseWorkspace.reload();
      }
    });

    document.querySelectorAll('.js-inline-close').forEach((button) => {
      button.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        const workbench = document.getElementById(button.dataset.workbench);
        const frame = document.getElementById(button.dataset.frame);
        if (!workbench || !frame) return;
        requestCloseWorkbench(workbench, frame);
      });
    });

    document.querySelectorAll('.js-edit-cancel').forEach((button) => {
      button.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        requestCloseEditShell(button.dataset.shell || '');
      });
    });
  })();
</script>
<script>
function applyDocumentFilters(list) {
  const categorySelect = document.querySelector('.js-document-category-filter[data-list="' + list + '"]');
  const typeSelect = document.querySelector('.js-document-type-filter[data-list="' + list + '"]');
  const selectedCategory = categorySelect ? categorySelect.value : '';
  const selectedType = typeSelect ? typeSelect.value : '';

  document.querySelectorAll('[data-document-list="' + list + '"]').forEach((card) => {
    const category = (card.dataset.category || '').trim();
    const type = (card.dataset.type || '').trim();
    const categoryMatches = selectedCategory === '__sin_categoria__'
      ? category === ''
      : (selectedCategory === '' || category === selectedCategory);
    const typeMatches = selectedType === '' || type === selectedType;
    card.hidden = !categoryMatches || !typeMatches;
  });
}

document.querySelectorAll('.js-document-category-filter, .js-document-type-filter').forEach((select) => {
  select.addEventListener('change', () => applyDocumentFilters(select.dataset.list || ''));
});
</script>
<script src="assets/js/participant-card-modal.js?v=<?= filemtime(__DIR__ . '/assets/js/participant-card-modal.js') ?>"></script>
<script src="assets/js/accidente-vista-tabs-layout.js?v=<?= hash_file('sha256', __DIR__ . '/assets/js/accidente-vista-tabs-layout.js') ?>"></script>
<script>
(() => {
  document.querySelectorAll('.participants-overview .participant-overview-unit, .participants-overview .overview-police-group').forEach((group, index) => {
    const header = group.querySelector(':scope > header, :scope > .overview-role-group');
    if (!header) return;
    const title = header.querySelector('h3') || header;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'overview-group-toggle';
    button.textContent = title.textContent.trim();
    const content = document.createElement('div');
    content.id = 'overview-group-content-' + index;
    content.className = 'overview-group-content';
    content.hidden = true;
    Array.from(group.childNodes).forEach((node) => {
      if (node !== header) content.append(node);
    });
    group.append(content);
    title.replaceChildren(button);
    button.setAttribute('aria-expanded', String(!content.hidden));
    button.setAttribute('aria-controls', content.id);
    const toggle = () => {
      if (content.hidden) {
        group.closest('.participants-overview').querySelectorAll('.overview-group-toggle').forEach((otherButton) => {
          if (otherButton === button) return;
          const otherContent = document.getElementById(otherButton.getAttribute('aria-controls'));
          if (otherContent) otherContent.hidden = true;
          otherButton.setAttribute('aria-expanded', 'false');
          otherButton.closest('.overview-collapsible-heading')?.classList.add('is-collapsed');
        });
      }
      content.hidden = !content.hidden;
      button.setAttribute('aria-expanded', String(!content.hidden));
      header.classList.toggle('is-collapsed', content.hidden);
    };
    button.addEventListener('click', toggle);
    header.classList.add('overview-collapsible-heading');
    header.classList.toggle('is-collapsed', content.hidden);
    header.addEventListener('click', (event) => {
      if (!event.target.closest('a, button')) toggle();
    });
  });
  const overview = document.getElementById('case-participants-content');
  const sizeParticipantBars = () => {
    if (!overview || !overview.clientWidth) return;
    let longest = 0;
    overview.querySelectorAll('.overview-collapsible-heading').forEach((header) => {
      const probe = header.cloneNode(true);
      probe.setAttribute('aria-hidden', 'true');
      probe.style.cssText = 'position:fixed;left:-10000px;top:0;width:max-content!important;max-width:none!important;flex-wrap:nowrap!important;visibility:hidden;pointer-events:none';
      header.parentElement.append(probe);
      longest = Math.max(longest, probe.getBoundingClientRect().width);
      probe.remove();
    });
    overview.style.setProperty('--participant-bar-width', Math.ceil(longest) + 'px');
  };
  if (overview) new ResizeObserver(sizeParticipantBars).observe(overview);
  document.fonts.ready.then(sizeParticipantBars);
  sizeParticipantBars();
  const collapseParticipantGroups = () => {
    document.querySelectorAll('.participants-overview .overview-group-toggle').forEach(button => {
      const content = document.getElementById(button.getAttribute('aria-controls'));
      if (content) content.hidden = true;
      button.setAttribute('aria-expanded', 'false');
      button.closest('.overview-collapsible-heading')?.classList.add('is-collapsed');
    });
  };
  document.getElementById('participantes-tab')?.addEventListener('shown.bs.tab', collapseParticipantGroups);

})();
</script>
<script>
(() => {
  const shell = document.querySelector('.tabs-shell-main');
  const tabs = document.getElementById('accTabs');
  if (!shell || !tabs) return;
  function updateLocation() {
    const active = tabs.querySelector('.nav-link.active');
    if (!active) return;
    const mainId = active.dataset.bsTarget;
    const summary = document.querySelector('.case-participants-disclosure > summary');
    summary?.classList.toggle('is-current-section', mainId === '#participantes');
    if (mainId === '#participantes') summary?.setAttribute('aria-current', 'page');
    else summary?.removeAttribute('aria-current');
  }
  document.addEventListener('shown.bs.tab', updateLocation);
  document.addEventListener('click', (event) => {
    if (event.target.closest('.js-sidebar-view-person, .case-participants-disclosure > summary')) {
      requestAnimationFrame(updateLocation);
    }
  });
  updateLocation();
})();
</script>
<script>
document.querySelectorAll('.person-contact-trigger').forEach(button => {
  button.addEventListener('click', () => {
    const menu = document.getElementById(button.getAttribute('popovertarget'));
    const rect = button.getBoundingClientRect();
    menu.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - 200)) + 'px';
    menu.style.top = (rect.bottom + 6 + 52 < window.innerHeight ? rect.bottom + 6 : Math.max(8, rect.top - 58)) + 'px';
  });
});
window.addEventListener('scroll', () => document.querySelectorAll('.person-contact-options:popover-open').forEach(menu => menu.hidePopover()), true);
</script>
<script src="assets/js/accidente-edit-catalogs.js?v=1" defer></script>
<?php
$officeDownloadToken = (string) ($_GET['download_saved'] ?? '');
$officeDownloadUrl = (string) ($_SESSION['oficio_pending_downloads'][$officeDownloadToken] ?? '');
if ($officeDownloadUrl !== '') {
    unset($_SESSION['oficio_pending_downloads'][$officeDownloadToken]);
    ?>
    <iframe src="<?= h($officeDownloadUrl) ?>" title="Descarga del oficio guardado" hidden></iframe>
    <?php
}
?>
<script src="assets/js/citacion_whatsapp.js"></script>
<dialog id="case-citation-dialog" aria-labelledby="case-citation-dialog-title" style="width:min(1000px,94vw);max-height:92vh;padding:16px;border:1px solid #d7deea;border-radius:16px">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><strong id="case-citation-dialog-title">Nueva citación</strong><button type="button" class="btn-shell" id="case-citation-close">Cerrar</button></div>
  <iframe id="case-citation-create-frame" title="Nueva citación" style="width:100%;height:75vh;border:0"></iframe>
</dialog>
<script src="assets/js/case-citations.js"></script>
<dialog id="case-participant-dialog" aria-labelledby="case-participant-dialog-title" style="width:min(1050px,94vw);max-height:92vh;padding:16px;border:1px solid #d7deea;border-radius:16px">
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px"><strong id="case-participant-dialog-title">Nuevo registro</strong><button type="button" class="btn-shell" id="case-participant-dialog-close">Cerrar</button></div>
<iframe id="case-participant-create-frame" title="Nuevo participante" style="width:100%;height:75vh;border:0"></iframe>
</dialog>
<link rel="stylesheet" href="assets/css/lesion-import.css?v=<?= filemtime(__DIR__.'/assets/css/lesion-import.css') ?>">
<link rel="stylesheet" href="assets/css/participant-document-form.css?v=<?= filemtime(__DIR__.'/assets/css/participant-document-form.css') ?>">
<script src="assets/js/accidente-general-tabs.js?v=<?= filemtime(__DIR__.'/assets/js/accidente-general-tabs.js') ?>"></script>
<script src="assets/js/participant-document-modal.js?v=<?= filemtime(__DIR__.'/assets/js/participant-document-modal.js') ?>"></script>
<script src="assets/js/actas-list.js?v=<?= filemtime(__DIR__.'/assets/js/actas-list.js') ?>"></script>
<script src="assets/js/case-participants.js?v=<?= filemtime(__DIR__ . '/assets/js/case-participants.js') ?>"></script>
<link rel="stylesheet" href="assets/css/police-occurrences.css?v=<?= filemtime(__DIR__.'/assets/css/police-occurrences.css') ?>">
<script src="assets/js/police-occurrences.js?v=<?= filemtime(__DIR__.'/assets/js/police-occurrences.js') ?>"></script>
<link rel="stylesheet" href="assets/css/case-module-menu.css?v=<?= filemtime(__DIR__.'/assets/css/case-module-menu.css') ?>">
<script src="assets/js/received-content-toggle.js?v=<?= filemtime(__DIR__ . '/assets/js/received-content-toggle.js') ?>"></script>
</body>
</html>
