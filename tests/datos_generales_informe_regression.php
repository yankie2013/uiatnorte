<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap/app.php';
require dirname(__DIR__) . '/app/Support/DatosGeneralesInforme.php';

use function App\Support\DatosGeneralesInforme\{load, summary_lines_doc, summary_relato_doc, ordered_unit_people};

function checkDgi(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

// Read-only query fixture: exercises the shared loader without a running MySQL server.
final class DgiStatement extends PDOStatement {
    private int $index = 0;
    public function __construct(private array $rows, private int $case) {}
    public function execute(?array $params = null): bool {
        checkDgi(array_values($params ?? []) === [$this->case], 'Query must stay scoped to the requested case.');
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
        return $this->rows[$this->index++] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {return $this->rows;}
}
final class DgiConnection extends PDO {
    public array $fixtures;
    public function __construct(array $fixtures) {$this->fixtures = $fixtures;}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        preg_match('/\bFROM\s+(\w+)/i', $query, $match);
        $table = $match[1] ?? '';
        checkDgi(array_key_exists($table, $this->fixtures), 'Unexpected query: ' . $table);
        return new DgiStatement($this->fixtures[$table], 50);
    }
}
$person = static fn(int $id, string $role, ?int $vehicle, string $ut, string $lesion = 'Ileso'): array => [
    'involucrado_id'=>$id, 'persona_id'=>$id, 'vehiculo_id'=>$vehicle, 'rol_nombre'=>$role,
    'orden_participacion'=>$ut, 'orden_persona'=>(string) $id, 'lesion'=>$lesion,
    'nombres'=>'Persona ' . $id, 'apellido_paterno'=>'Prueba', 'edad'=>44, 'nacionalidad'=>'Peruana',
];
$fixtures = [
    'accidentes_activos'=>[['id'=>50, 'lugar'=>'Av. Prueba 100', 'distrito_nombre'=>'Los Olivos', 'comisaria_nombre'=>'PRO', 'nro_informe_policial'=>'075-2026', 'fiscalia_nombre'=>'Fiscalía de prueba', 'fecha_accidente'=>'2026-06-15 05:15:00']],
    'accidente_modalidad_activos'=>[['nombre'=>'Atropello'], ['nombre'=>'Fuga']],
    'accidente_consecuencia_activos'=>[['nombre'=>'Muerte']],
    'involucrados_vehiculos_activos'=>[
        ['inv_vehiculo_id'=>20, 'orden_participacion'=>'UT-2', 'vehiculo_id'=>8, 'veh_placa'=>'SPLACA8', 'veh_tipo'=>'Motocicleta'],
        ['inv_vehiculo_id'=>11, 'orden_participacion'=>'UT-1', 'vehiculo_id'=>7, 'veh_placa'=>'TEST-001', 'veh_tipo'=>'Camión'],
        ['inv_vehiculo_id'=>12, 'orden_participacion'=>'UT-1', 'vehiculo_id'=>9, 'veh_placa'=>'TEST-002', 'veh_tipo'=>'Remolque'],
    ],
    'involucrados_personas_activos'=>[
        $person(1, 'Pasajero', 7, 'UT-1', 'Fallecido'),
        $person(2, 'Conductor', 7, 'UT-1'),
        $person(3, 'Peatón', null, '', 'Fallecido'),
        $person(4, 'Testigo presencial', null, ''),
    ],
    'itp_activos'=>[['id'=>9, 'forma_via'=>'Carretera', 'configuracion_via1'=>'Recta y plana', 'ocurrencia_policial'=>"Primera línea\nSegunda línea <script>alert(1)</script>"]],
    'accidente_analisis_informe'=>[['seccion'=>'escena', 'version'=>1, 'contenido'=>json_encode(['referencia'=>'Referencia compartida', 'posiciones'=>[], 'evidencias'=>[]])]],
];
$db = new DgiConnection($fixtures);
$report = load($db, 50);
checkDgi(count($report['generalPairs']) === 12, 'Missing intervention fields.');
checkDgi(array_keys($report['summaryUnits']) === ['UT-1', 'UT-2'], 'Units must follow UT order.');
checkDgi(count($report['summaryUnits']['UT-1']['vehiculos']) === 2, 'Combined vehicle must retain both plates.');
checkDgi(ordered_unit_people($report['summaryUnits']['UT-1'])[0]['rol_nombre'] === 'Conductor', 'Driver must precede passengers.');
checkDgi(count($report['summaryPeatones']) === 1 && count($report['summaryOtrosSinUnidad']) === 1, 'Unlinked participants must be retained.');
checkDgi(str_contains($report['markers']['acc_unidades_participantes'], 'OCCISO'), 'Deceased participant label missing.');
checkDgi(str_contains($report['markers']['acc_unidades_participantes_relato'], 'sin conductor registrado'), 'Missing driver must be explicit.');
checkDgi(str_contains($report['markers']['acc_unidades_participantes'], 'SIN PLACA'), 'Missing plate must follow Word rules.');
checkDgi($report['markers']['itp_punto_referencia'] === 'Referencia compartida', 'Shared scene overlay was lost.');

// Compare participant formatting to the pre-refactor implementation retained in Git.
$legacy = shell_exec('git show HEAD:word_informe_datos_generales.php');
if (is_string($legacy) && str_contains($legacy, 'function fetch_one_doc')) {
    $start = strpos($legacy, 'function fetch_one_doc');
    $end = strpos($legacy, '$accidente = fetch_one_doc');
    eval('namespace DgiLegacy; use \\PDO; use \\Throwable; ' . substr($legacy, $start, $end - $start));
    $args = [$report['summaryUnits'], $report['summaryPeatones'], $report['summaryOtrosSinUnidad']];
    checkDgi(summary_lines_doc(...$args) === \DgiLegacy\summary_lines_doc(...$args), 'Participant list changed from the existing Word.');
    // Subject intentionally excludes witnesses and people without injuries.
    $args[2] = [];
    checkDgi(summary_relato_doc(...$args) === \DgiLegacy\summary_relato_doc(...$args), 'Eligible victim narrative changed.');
}
// Victim classification applies to both the Word marker and the screen subject.
foreach (['Herido', 'Lesionado', 'Lesionada', 'Fallecido', 'Occiso', 'Occisa'] as $condition) {
    $victim = $person(30, 'Peatón', null, '', $condition);
    checkDgi(str_contains(summary_relato_doc([], [$victim], []), 'en agravio'), 'Eligible victim missing: ' . $condition);
    $witness = $person(31, 'Testigo presencial', null, '', $condition);
    checkDgi(summary_relato_doc([], [], [$witness]) === '-', 'Witness must not be named as victim.');
}
foreach (['Ileso', '', null] as $condition) {
    $uninjured = $person(32, 'Peatón', null, '');
    $uninjured['lesion'] = $condition;
    checkDgi(summary_relato_doc([], [$uninjured], []) === '-', 'Person without injury must not be named as victim.');
}
checkDgi(!str_contains($report['markers']['acc_unidades_participantes_relato'], 'Persona 4'), 'Witness leaked into the subject.');
checkDgi(str_contains($report['markers']['acc_unidades_participantes'], 'Persona 4'), 'Witness must remain in the participant list.');
$render = static function (array $report, bool $editable): string {
    $case = 50;
    ob_start();
    require dirname(__DIR__) . '/partials/datos_generales_informe_vista.php';
    return ob_get_clean();
};
$html = $render($report, true);
checkDgi(substr_count($html, 'role="tabpanel"') === 4, 'Expected four report tabs.');
checkDgi(str_contains($html, 'TEST-001/TEST-002'), 'Combined vehicle missing from view.');
checkDgi(!str_contains($html, '<script>alert(1)</script>') && str_contains($html, '&lt;script&gt;'), 'Report content must be escaped.');
checkDgi(str_contains($html, 'Editar ocurrencia') && str_contains($html, 'js-header-edit-general'), 'Existing editing entry points missing.');
$readonly = $render($report, false);
checkDgi(!str_contains($readonly, 'Editar ocurrencia') && !str_contains($readonly, 'js-header-edit-general'), 'Read-only report must not offer editing.');

if (getenv('DGI_QA_HTML')) {
    file_put_contents(getenv('DGI_QA_HTML'), '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font-family:Arial,sans-serif;padding:16px;background:#f5f8fc}.tab-pane{display:none}.tab-pane.active{display:block}.nav{display:flex;gap:8px}button,a.btn-shell{padding:9px 13px;border:1px solid #dce7f4;border-radius:9px;background:white;color:#24568d;text-decoration:none}.nav-link.active{background:#e5f0ff}</style><body>' . str_replace('href="assets/', 'href="../../assets/', $html) . '<script>document.querySelectorAll("[data-bs-toggle=tab]").forEach(b=>b.onclick=()=>{document.querySelectorAll(".tab-pane").forEach(p=>p.classList.remove("active"));document.querySelectorAll(".nav-link").forEach(t=>t.classList.remove("active"));b.classList.add("active");document.querySelector(b.dataset.bsTarget).classList.add("active")})</script></body></html>');
}
foreach (['involucrados_vehiculos_activos', 'involucrados_personas_activos', 'itp_activos'] as $key) $db->fixtures[$key] = [];
$empty = load($db, 50);
checkDgi(str_contains($render($empty, false), 'No hay unidades ni intervinientes'), 'Missing empty participants state.');
checkDgi(str_contains($render($empty, false), 'No hay transcripción'), 'Missing empty occurrence state.');
$db->fixtures['accidentes_activos'] = [];
try {load($db, 50); throw new RuntimeException('Missing case was accepted.');} catch (OutOfBoundsException $e) {}
echo "PASS: shared loader, Word compatibility, participant grouping, ordering, missing data, escaping and editing permissions.\n";
