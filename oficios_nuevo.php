<?php
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/app/Support/CaseSummaryWidget.php';

use App\Repositories\OficioRepository;
use App\Services\OficioService;
use App\Support\OficioContenido;

header('Content-Type: text/html; charset=utf-8');

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$service = new OficioService(new OficioRepository($pdo));
$embed = (int) ($_GET['embed'] ?? $_POST['embed'] ?? 0) === 1;
$returnTo = trim((string) ($_GET['return_to'] ?? $_POST['return_to'] ?? ''));
$diligenciaId = (int) ($_POST['diligencia_id'] ?? $_GET['diligencia_id'] ?? 0);
$returnLabel = str_contains($returnTo, 'diligenciapendiente_ver.php') ? 'Volver a la diligencia pendiente' : 'Volver a Documentos';

$accidenteIdGet = isset($_GET['accidente_id']) ? (int) $_GET['accidente_id'] : 0;
$sidpolGet = trim((string) ($_GET['sidpol'] ?? ''));
$preselectedAccidenteId = $accidenteIdGet > 0 ? $accidenteIdGet : ($sidpolGet !== '' ? ($service->accidenteIdBySidpol($sidpolGet) ?? 0) : 0);
if ($returnTo === '' && $preselectedAccidenteId > 0) {
    $returnTo = 'accidente_vista_tabs.php?accidente_id=' . $preselectedAccidenteId . '&tab=documentos';
}

if ($diligenciaId > 0) {
    try {
        \App\Support\DiligenciaDocumentLink::validate($pdo, $diligenciaId, $preselectedAccidenteId);
    } catch (Throwable $e) {
        http_response_code(400);
        exit(h($e->getMessage()));
    }
}

$editingId = defined('UIAT_GESTION_EDIT_ID') ? (int)UIAT_GESTION_EDIT_ID : 0;
$cameraActa = $embed && $editingId === 0 && ($_GET['origin'] ?? $_POST['origin'] ?? '') === 'acta_visualizacion';
$editingOficio = $editingId > 0 ? $service->oficio($editingId) : null;
$gestion = $editingId > 0 || ($preselectedAccidenteId <= 0 && (!$embed || ($_GET['origin'] ?? '') === 'gestion'));
$caseMode = (string)($_POST['case_mode'] ?? ($editingOficio ? (!empty($editingOficio['accidente_id']) ? 'related' : 'standalone') : ''));
$showCaseChoice = $gestion && $editingId === 0 && !in_array($caseMode, ['related','standalone'], true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') $gestion = $editingId > 0 || !empty($_POST['gestion']);
$oficioOrigin = (string)($_GET['origin'] ?? $_POST['origin'] ?? ($gestion ? 'gestion' : 'expediente'));
$returnGeneralList = $oficioOrigin === 'gestion';
$gestionCtx = $gestion ? $service->gestionContext() : [];
if ($gestion) $returnLabel = 'Volver a Oficios';

if (isset($_GET['ajax'])) {
    $ajax = trim((string) $_GET['ajax']);
    header('Content-Type: application/json; charset=utf-8');

    try {
        switch ($ajax) {
            case 'subentidades':
                echo json_encode(['ok' => true, 'items' => $service->subentidades((int) ($_GET['entidad_id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            case 'personas':
                echo json_encode(['ok' => true, 'items' => $service->personas((int) ($_GET['entidad_id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            case 'asuntos':
                echo json_encode(['ok' => true, 'items' => $service->asuntos((int) ($_GET['entidad_id'] ?? 0), (string) ($_GET['tipo'] ?? 'SOLICITAR'))], JSON_UNESCAPED_UNICODE);
                break;
            case 'asunto_info':
                echo json_encode(['ok' => true, 'item' => $service->asuntoInfo((int) ($_GET['id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            case 'asunto_variantes':
                echo json_encode(['ok' => true, 'items' => $service->asuntoVariantes((int) ($_GET['id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            case 'plantilla_info':
                echo json_encode(['ok' => true, 'item' => $service->plantillaInfo((int) ($_GET['asunto_id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            case 'grado_cargo':
                echo json_encode(['ok' => true, 'items' => $service->gradoCargo()], JSON_UNESCAPED_UNICODE);
                break;
            case 'nextnum':
                $anio = (int) ($_GET['anio'] ?? 0);
                if ($anio <= 0) {
                    throw new InvalidArgumentException('Año inválido.');
                }
                echo json_encode(['ok' => true, 'next' => $service->nextNumero($anio)], JSON_UNESCAPED_UNICODE);
                break;
            case 'vehiculos_accidente':
                echo json_encode(['ok' => true, 'items' => $service->vehiculosAccidente((int) ($_GET['accidente_id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            case 'identificacion_cadaver_referencia':
                echo json_encode(['ok'=>true,'item'=>$service->identificacionCadaverReferencia((int)($_GET['accidente_id']??0),(int)($_GET['inv_id']??0))],JSON_UNESCAPED_UNICODE);
                break;
            case 'fallecidos_accidente':
                echo json_encode(['ok' => true, 'items' => $service->fallecidosAccidente((int) ($_GET['accidente_id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            case 'personas_informe_medico':
                echo json_encode(['ok' => true, 'items' => $service->personasInformeMedicoAccidente((int) ($_GET['accidente_id'] ?? 0))], JSON_UNESCAPED_UNICODE);
                break;
            default:
                throw new InvalidArgumentException('ajax inválido.');
        }
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$ctx = $service->formContext($preselectedAccidenteId > 0 ? $preselectedAccidenteId : null);
$data = $service->defaultData($editingOficio, $preselectedAccidenteId > 0 ? $preselectedAccidenteId : null);
if ($gestion) $data = array_replace($data, $service->gestionAnnualData($editingOficio));
if ($cameraActa) { $data['anio_oficio'] = (int) date('Y'); $data['oficial_ano_id'] = $ctx['oficial_ano_default']; $data['tipo'] = 'SOLICITAR'; }
$error = '';
$success = '';
$asignado = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'gestion' => $gestion ? 1 : 0,
        'comisaria_id' => $_POST['comisaria_id'] ?? '',
        'encargado_id' => $_POST['encargado_id'] ?? '',
        'reniec' => $_POST['reniec'] ?? [],
        'oficio_firmante_id' => $_POST['oficio_firmante_id'] ?? '',
        'identificacion_cadaver' => $_POST['identificacion_cadaver'] ?? [],
        'accidente_id' => $_POST['accidente_id'] ?? '',
        'anio_oficio' => $_POST['anio_oficio'] ?? '',
        'numero_oficio' => $_POST['numero_oficio'] ?? '',
        'fecha_emision' => $_POST['fecha_emision'] ?? '',
        'oficial_ano_id' => $_POST['oficial_ano_id'] ?? '',
        'entidad_id' => $_POST['entidad_id'] ?? '',
        'entidad_nombre' => $_POST['entidad_nombre'] ?? '',
        'grado_cargo_nombre' => $_POST['grado_cargo_nombre'] ?? '',
        'subentidad_id' => $_POST['subentidad_id'] ?? '',
        'grado_cargo_id' => $_POST['grado_cargo_id'] ?? '',
        'persona_id' => $_POST['persona_id'] ?? '',
        'persona_destino_manual' => $_POST['persona_destino_manual'] ?? '',
        'tipo' => $_POST['tipo'] ?? 'SOLICITAR',
        'asunto_id' => $_POST['asunto_id'] ?? '',
        'plantilla_nombre' => $_POST['plantilla_nombre'] ?? '',
        'categoria' => $_POST['categoria'] ?? '',
        'motivo' => $_POST['motivo'] ?? '',
        'asunto_texto' => $_POST['asunto_texto'] ?? '',
        'vehiculo_manual' => $_POST['vehiculo_manual'] ?? '',
        'persona_manual' => $_POST['persona_manual'] ?? '',
        'camara_fecha' => $_POST['camara_fecha'] ?? '',
        'camara_rango_desde' => $_POST['camara_rango_desde'] ?? '',
        'camara_rango_hasta' => $_POST['camara_rango_hasta'] ?? '',
        'diligencias_solicitadas' => $_POST['diligencias_solicitadas'] ?? '',
        'referencia_texto' => $_POST['referencia_texto'] ?? '',
        'involucrado_vehiculo_id' => $_POST['involucrado_vehiculo_id'] ?? '',
        'involucrado_persona_id' => $_POST['involucrado_persona_id'] ?? '',
        'case_mode' => $_POST['case_mode'] ?? '',
        'estado' => 'BORRADOR',
    ];

    if ($gestion) $data = array_replace($data, $service->gestionAnnualData($editingOficio));
if ($cameraActa) { $data['anio_oficio'] = (int) date('Y'); $data['oficial_ano_id'] = $ctx['oficial_ano_default']; $data['tipo'] = 'SOLICITAR'; }
if (!$gestion && !$cameraActa) {
    $dateYear = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($data['fecha_emision'] ?? ''));
    if ($dateYear && $dateYear->format('Y-m-d') === (string)$data['fecha_emision']) $data['anio_oficio'] = (int)$dateYear->format('Y');
}

    try {
        if ($diligenciaId > 0) {
            \App\Support\DiligenciaDocumentLink::validate($pdo, $diligenciaId, (int) $data['accidente_id']);
        }
        if ($editingId > 0) {
            $service->update($editingId, $data);
            $asignado = ['id'=>$editingId, 'numero'=>$data['numero_oficio'], 'anio'=>$data['anio_oficio']];
        } else {
            $asignado = $service->create($data);
        }
        if ($diligenciaId > 0) {
            \App\Support\DiligenciaDocumentLink::attach($pdo, $diligenciaId, (int) $data['accidente_id'], 'oficio', (int) $asignado['id']);
            \App\Support\DiligenciaDocumentLink::finish($diligenciaId, $embed);
        }
        if ($embed && ($_POST['origin'] ?? '') === 'acta_visualizacion') {
            echo '<!doctype html><meta charset="utf-8"><script>window.parent.postMessage({type:"oficio.saved"},location.origin);</script>';
            exit;
        }
        \App\Support\OficioSaveResponse::redirect($service, (int)$asignado['id'], (int)$data['accidente_id'], $returnGeneralList, $embed, (string)($_POST['save_action'] ?? 'save'));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$entidadActual = (int) ($data['entidad_id'] ?: 0);
$tipoActual = (string) ($data['tipo'] ?: 'SOLICITAR');
$subentidadesActuales = $entidadActual > 0 ? $service->subentidades($entidadActual) : [];
$personasActuales = $entidadActual > 0 ? $service->personas($entidadActual) : [];
$vehiculosActuales = !empty($data['accidente_id']) ? $service->vehiculosAccidente((int) $data['accidente_id']) : [];
$fallecidosActuales = !empty($data['accidente_id']) ? $service->fallecidosAccidente((int) $data['accidente_id']) : [];
$plantillasAsunto = $service->asuntosCatalogo(!empty($data['asunto_id']) ? (int) $data['asunto_id'] : null);
if ($cameraActa && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $data['plantilla_nombre'] = 'Camaras de video vigilancia';
    foreach ($plantillasAsunto as $plantilla) {
        $normalized = strtr(mb_strtolower(trim((string)$plantilla['nombre'])), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u']);
        if ($plantilla['tipo'] === 'SOLICITAR' && $normalized === 'camaras de video vigilancia') {
            $data['asunto_id'] = $plantilla['id'];
            $data['plantilla_nombre'] = $plantilla['nombre'];
            break;
        }
    }
}
$asuntoActualInfo = !empty($data['asunto_id']) ? $service->asuntoInfo((int) $data['asunto_id']) : null;
$plantillaNombreActual = trim((string) ($data['plantilla_nombre'] ?? ($asuntoActualInfo['nombre'] ?? '')));
$asuntoTextoActual = trim((string) ($data['asunto_texto'] ?? OficioContenido::asuntoBase((string) ($data['motivo'] ?? ''))));
[$camaraDesdeInicial, $camaraHastaInicial] = OficioContenido::rango((string) ($data['motivo'] ?? ''));
$camaraDesdeInicial = (string) ($data['camara_rango_desde'] ?? $camaraDesdeInicial);
$camaraHastaInicial = (string) ($data['camara_rango_hasta'] ?? $camaraHastaInicial);
if (!isset($data['plantilla_nombre']) && $asuntoActualInfo !== null) {
    foreach ($plantillasAsunto as $plantilla) {
        if (in_array((int) $data['asunto_id'], $plantilla['ids'], true)) {
            $plantillaNombreActual = (string) $plantilla['nombre'];
            break;
        }
    }
}
$asuntoActualMatch = mb_strtolower((string) (($asuntoActualInfo['nombre'] ?? '') . ' ' . ($asuntoActualInfo['detalle'] ?? '')), 'UTF-8');
$asuntoActualMatch = strtr($asuntoActualMatch, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
$showVehiculoInicial = (str_contains($asuntoActualMatch, 'peritaje') && str_contains($asuntoActualMatch, 'constat'))
    || str_contains($asuntoActualMatch, 'sunarp')
    || (str_contains($asuntoActualMatch, 'historial') && str_contains($asuntoActualMatch, 'transferenc'))
    || (str_contains($asuntoActualMatch, 'informacion') && str_contains($asuntoActualMatch, 'certificado'))
    || (str_contains($asuntoActualMatch, 'identificacion') && str_contains($asuntoActualMatch, 'vehiculo'));
$showFallecidoInicial = \App\Support\DefuncionReniec::matches($asuntoActualMatch) || str_contains($asuntoActualMatch, 'necropsia')
    || str_contains($asuntoActualMatch, 'autopsia')
    || (str_contains($asuntoActualMatch, 'identificacion') && str_contains($asuntoActualMatch, 'cadaver'));
$showInformeMedicoInicial = str_contains($asuntoActualMatch, 'informe') && str_contains($asuntoActualMatch, 'medico');
$personasInformeMedicoActuales = !empty($data['accidente_id']) ? $service->personasInformeMedicoAccidente((int) $data['accidente_id']) : [];
$personasCasoActuales = $showInformeMedicoInicial ? $personasInformeMedicoActuales : $fallecidosActuales;
$listarHref = 'oficios_listar.php' . (!empty($data['accidente_id']) ? ('?accidente_id=' . urlencode((string) $data['accidente_id'])) : ($sidpolGet !== '' ? ('?sidpol=' . urlencode($sidpolGet)) : ''));
if ($gestion) $listarHref = 'oficios_listar.php';
$entidadesAutocomplete = [];
$categoriasEntidad = [];
$entidadDestinoTexto = '';
foreach ($ctx['entidades'] as $entidadItem) {
    $nombreEntidad = trim((string) ($entidadItem['nombre'] ?? ''));
    $siglasEntidad = trim((string) ($entidadItem['siglas'] ?? ''));
    $categoriaEntidad = trim((string) ($entidadItem['categoria'] ?? ''));
    $labelEntidad = $nombreEntidad . ($siglasEntidad !== '' ? ' (' . $siglasEntidad . ')' : '');
    $entidadesAutocomplete[] = [
        'id' => $entidadItem['id'] ?? '',
        'nombre' => $nombreEntidad,
        'siglas' => $siglasEntidad,
        'categoria' => $categoriaEntidad,
        'label' => $labelEntidad,
    ];
    if ($categoriaEntidad !== '') {
        $categoriasEntidad[$categoriaEntidad] = $categoriaEntidad;
    }
    if ($entidadDestinoTexto === '' && (string) ($data['entidad_id'] ?? '') === (string) ($entidadItem['id'] ?? '')) {
        $entidadDestinoTexto = $labelEntidad;
    }
}
foreach (($ctx['entidad_categorias'] ?? []) as $categoriaItem) {
    $codigoCategoria = trim((string) ($categoriaItem['codigo'] ?? ''));
    if ($codigoCategoria !== '') {
        $categoriasEntidad[$codigoCategoria] = trim((string) ($categoriaItem['nombre'] ?? '')) ?: str_replace('_', ' ', $codigoCategoria);
    }
}
ksort($categoriasEntidad, SORT_NATURAL | SORT_FLAG_CASE);
$personaDestinoTexto = trim((string) ($data['persona_destino_manual'] ?? ''));
if ($personaDestinoTexto === '' && !empty($data['persona_id'])) {
    foreach ($personasActuales as $personaItem) {
        if ((string) ($personaItem['id'] ?? '') === (string) $data['persona_id']) {
            $personaDestinoTexto = trim((string) ($personaItem['nombre'] ?? ''));
            break;
        }
    }
}
$showOfficeWelcome = $editingId === 0 && !$cameraActa && !$gestion && $_SERVER['REQUEST_METHOD'] !== 'POST';
$welcomeName = preg_split('/\s+/u', trim((string)(current_user()['nombre'] ?? '')))[0] ?? '';
$caseSummaryContext = case_summary_widget_context($pdo, (int) ($data['accidente_id'] ?? 0));

if (!$embed) {
    include __DIR__ . '/sidebar.php';
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Nuevo Oficio</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="style_mushu.css">
<link rel="stylesheet" href="assets/css/creatable_combobox.css">
<style>
:root{color-scheme:light;--page:#f4f7fb;--card:#fff;--panel:#fbfdff;--field:#fff;--button:#fff;--preview:#f8fbff;--actions:rgba(255,255,255,.86);--text:#0f172a;--form-text:#0f172a;--form-muted:#4b6285;--muted:#64748b;--border:#d7deea;--section-title:#17315e;--primary:#1d4ed8;--primary-soft:#e8f0ff;--gold:#c88912;--danger:#b91c1c;--ok:#166534}
html[data-theme-resolved="dark"]{color-scheme:dark;--page:#0b1220;--card:#101a2c;--panel:#0d1728;--field:#111d31;--button:#16243b;--preview:#0d192b;--actions:rgba(15,25,43,.9);--text:#e5edf8;--form-text:#e5edf8;--form-muted:#9fb0c6;--muted:#94a3b8;--border:#30415f;--section-title:#dbeafe;--primary:#60a5fa;--primary-soft:#172554;--gold:#facc15;--danger:#fecaca;--ok:#bbf7d0}
body{margin:0;background:radial-gradient(circle at 20% 0,rgba(29,78,216,.08),transparent 28%),var(--page);color:var(--text)}
.wrap{max-width:1180px;margin:24px auto 34px;padding:16px}
body.is-embed .wrap{margin:0 auto;padding:14px}
.office-page-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:16px}
.office-title h1{margin:0;font-size:26px;letter-spacing:0;color:var(--text)}
.office-title p{margin:5px 0 0;color:var(--muted);font-size:13px;font-weight:650}
.toolbar{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:9px 14px;border-radius:10px;border:1px solid var(--border);background:var(--button);color:var(--form-text);text-decoration:none;font-weight:800;cursor:pointer;box-shadow:0 8px 18px rgba(15,23,42,.06)}
.btn.primary{background:linear-gradient(180deg,#2f68ff 0%,#1d4ed8 100%);color:#fff;border-color:transparent;box-shadow:0 12px 22px rgba(29,78,216,.22)}
.btn.mini{width:40px;min-width:40px;min-height:46px;padding:0;font-size:20px;line-height:1}
.btn:hover{transform:translateY(-1px);border-color:#b9c7dc}
.card{position:relative;background:var(--card);border:1px solid var(--border);border-radius:14px;padding:14px;color:var(--form-text);box-shadow:0 18px 42px rgba(15,23,42,.10);overflow:visible}
.card::before{content:"";position:absolute;inset:0 0 auto;height:4px;background:linear-gradient(90deg,#1d4ed8,#38bdf8,#d6a130)}
.office-section{--section-accent:#2563eb;--section-accent-rgb:37,99,235;position:relative;margin:12px 0;padding:20px 18px 18px;border:2px solid rgba(var(--section-accent-rgb),.64);border-radius:14px;background:linear-gradient(135deg,rgba(var(--section-accent-rgb),.10),transparent 24%),linear-gradient(180deg,var(--card),var(--panel));box-shadow:0 12px 26px rgba(15,23,42,.07),inset 5px 0 0 var(--section-accent);overflow:visible}
.office-section:focus-within{z-index:30}
.office-section::before{content:"";position:absolute;inset:0 0 auto;height:4px;background:linear-gradient(90deg,var(--section-accent),rgba(var(--section-accent-rgb),.18))}
.office-section:first-of-type{--section-accent:#2563eb;--section-accent-rgb:37,99,235}
.office-section:nth-of-type(2){--section-accent:#7c3aed;--section-accent-rgb:124,58,237}
.office-section:nth-of-type(3){--section-accent:#d97706;--section-accent-rgb:217,119,6}
.office-section:nth-of-type(4){--section-accent:#059669;--section-accent-rgb:5,150,105}
.section-head{display:flex;align-items:center;gap:10px;margin-bottom:16px;padding-bottom:11px;border-bottom:1px solid rgba(var(--section-accent-rgb),.34)}
.accordion-section>.section-head{cursor:pointer;user-select:none}
.accordion-section>.section-head:focus-visible{outline:3px solid rgba(var(--section-accent-rgb),.28);outline-offset:5px;border-radius:8px}
.accordion-section.is-collapsed{padding-bottom:10px;box-shadow:0 8px 18px rgba(15,23,42,.05),inset 5px 0 0 var(--section-accent)}
.accordion-section.is-collapsed>.section-head{margin-bottom:0;padding-bottom:0;border-bottom-color:transparent}
.accordion-section>.office-accordion-body{display:grid}
.section-mark{width:8px;height:26px;border-radius:99px;background:var(--section-accent);box-shadow:0 0 16px rgba(var(--section-accent-rgb),.42)}
.section-head h2{margin:0;font-size:15px;color:var(--section-title)}
.section-head span{margin-left:auto;padding:4px 9px;border:1px solid rgba(var(--section-accent-rgb),.34);border-radius:999px;background:rgba(var(--section-accent-rgb),.10);color:var(--form-text);font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.04em}
.section-toggle{display:grid;place-items:center;width:30px;height:30px;margin-left:2px;border:1px solid rgba(var(--section-accent-rgb),.38);border-radius:50%;background:rgba(var(--section-accent-rgb),.12);color:var(--form-text);font-size:18px;font-weight:900;transition:background .18s ease}
.section-toggle{flex-shrink:0;line-height:1}
.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:14px}
.c2{grid-column:span 2}.c3{grid-column:span 3}.c4{grid-column:span 4}.c5{grid-column:span 5}.c6{grid-column:span 6}.c8{grid-column:span 8}.c12{grid-column:span 12}
.office-recipient-row{grid-column:span 12;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
label{display:block;font-weight:900;color:var(--gold);font-size:12px;margin-bottom:7px}
input,select,textarea{width:100%;box-sizing:border-box;padding:12px 14px;border-radius:10px;border:1px solid var(--border);background:var(--field);color:var(--form-text);line-height:1.3;box-shadow:0 1px 0 rgba(15,23,42,.03)}
input::placeholder,textarea::placeholder{color:var(--form-muted);opacity:.8}
select option{background:var(--field);color:var(--form-text)}
select{min-height:46px;appearance:auto;-webkit-appearance:menulist;padding-right:38px}
input{min-height:46px}
textarea{min-height:150px;resize:vertical}
input:focus,select:focus,textarea:focus{outline:0;border-color:#60a5fa;box-shadow:0 0 0 3px rgba(96,165,250,.16),0 1px 0 rgba(15,23,42,.03)}
.field-row{display:flex;gap:8px;align-items:stretch}
.field-row > *:first-child{flex:1 1 auto}
.combo-wrap{display:grid;gap:6px}
.combo-hint,.muted{color:var(--form-muted);font-size:.88rem;line-height:1.35}
.combo-menu{position:relative}
.combo-suggestions{position:absolute;top:calc(100% + 4px);left:0;min-width:100%;width:max-content;max-width:min(760px,calc(100vw - 80px));max-height:240px;overflow:auto;border:1px solid var(--border);border-radius:12px;background:var(--card);box-shadow:0 14px 28px rgba(15,23,42,.28);display:none;z-index:100}
.combo-suggestions.open{display:block}
.combo-suggestion{padding:9px 12px;color:var(--form-text);font-size:.84rem;line-height:1.25;cursor:pointer;white-space:normal;word-break:break-word}
.combo-suggestion:hover,.combo-suggestion.active{background:rgba(29,78,216,.10)}
.combo-empty{padding:9px 12px;font-size:.82rem;color:var(--form-muted)}
.alert{padding:12px 14px;border-radius:12px;margin-bottom:12px}
.alert.ok{background:rgba(22,163,74,.12);color:var(--ok)}
.alert.err{background:rgba(220,38,38,.12);color:var(--danger)}
.preview{border:1px dashed var(--border);border-radius:12px;padding:12px;background:var(--preview);color:var(--form-text)}
.preview h4{margin:.1rem 0 .5rem}
.office-year-banner{width:min(540px,100%);margin:0 0 18px auto;padding:4px 0}.office-year-banner label{font-size:11px;letter-spacing:.04em;text-align:right}.office-year-banner .field-row select{min-width:0;font-size:13px}.office-year-banner .field-row .mini{flex:0 0 40px}
.office-actions{position:sticky;bottom:0;display:flex;justify-content:flex-end;gap:10px;margin:12px -14px -14px;padding:14px 18px;background:var(--actions);border-top:1px solid var(--border);backdrop-filter:blur(10px)}
.modal-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.5);display:none;align-items:center;justify-content:center;z-index:9999;padding:18px}
.modal{width:min(980px,96vw);height:min(680px,90vh);background:var(--card);border-radius:16px;overflow:hidden;border:1px solid var(--border)}
.modal header{display:flex;justify-content:space-between;align-items:center;padding:10px 14px;border-bottom:1px solid var(--border)}
.modal iframe{width:100%;height:calc(100% - 52px);border:0}
@media (max-width:900px){.wrap{padding:10px}.office-page-head{display:grid}.toolbar{justify-content:flex-start}.card{padding:9px}.office-section{margin:9px 0;padding:17px 13px 15px}.c2,.c3,.c4,.c5,.c6,.c8{grid-column:span 12}.office-recipient-row{grid-template-columns:1fr}.office-actions{position:static;flex-wrap:wrap;margin:9px -9px -9px}.combo-suggestions{max-width:calc(100vw - 48px)}}

[hidden]{display:none!important}
.office-mode-choice{max-width:820px;margin:24px auto;padding:24px 12px;text-align:center}
.office-choice-eyebrow{font-size:11px;font-weight:800;letter-spacing:.14em;color:var(--muted)}
.office-mode-choice h1{margin:14px 0 8px;font-size:28px;color:var(--text)}
.office-mode-choice p{color:var(--muted);margin-bottom:26px}
.office-choice-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
.office-choice{display:flex;flex-direction:column;align-items:flex-start;text-align:left;gap:14px;position:relative;min-height:230px;padding:26px;border:1px solid var(--choice-border);border-radius:22px;background:var(--choice-bg);color:var(--choice-ink);box-shadow:0 10px 26px #173c300c;cursor:pointer;transition:transform .15s,box-shadow .15s}
.office-choice.related{--choice-bg:linear-gradient(145deg,#f0faf3,#dcefe2);--choice-border:#a8d7b8;--choice-ink:#205940}
.office-choice.standalone{--choice-bg:linear-gradient(145deg,#fff7ed,#ffead2);--choice-border:#f2c18c;--choice-ink:#985014}
.office-choice:hover{transform:translateY(-3px);box-shadow:0 14px 30px #173c3020}
.office-choice:focus-visible{outline:3px solid var(--choice-ink);outline-offset:4px}
.office-choice strong{font-size:21px}.office-choice>span:not(.office-choice-symbol){font-size:14px;line-height:1.5}.office-choice-symbol{font-size:26px}.office-choice b{align-self:flex-end;font-size:24px}
@media(max-width:600px){.office-choice-grid{grid-template-columns:1fr}.office-mode-choice{margin:0 auto;padding:14px 4px}.office-choice{min-height:170px;padding:20px;gap:10px}}
</style>
<script src="assets/js/horas-24.js?v=<?= filemtime(__DIR__.'/assets/js/horas-24.js') ?>" defer></script>
<?php if ($showOfficeWelcome): ?>
<link rel="preload" href="assets/fonts/instrument-serif/InstrumentSerif-Regular.ttf" as="font" type="font/ttf" crossorigin>
<link rel="preload" href="assets/fonts/inter/Inter-variable.ttf" as="font" type="font/ttf" crossorigin>
<link rel="stylesheet" href="assets/css/oficio-welcome.css?v=<?= filemtime(__DIR__.'/assets/css/oficio-welcome.css') ?>">
<script src="assets/js/oficio-welcome.js?v=<?= filemtime(__DIR__.'/assets/js/oficio-welcome.js') ?>" defer></script>
<?php endif; ?>
<link rel="stylesheet" href="assets/css/oficio-flow.css?v=<?= filemtime(__DIR__.'/assets/css/oficio-flow.css') ?>">
<script src="assets/js/oficio-flow.js?v=<?= filemtime(__DIR__.'/assets/js/oficio-flow.js') ?>" defer></script>
</head>
<body class="office-premium <?= $embed ? 'is-embed' : '' ?> <?= $showOfficeWelcome ? 'office-editorial' : '' ?>">
<div class="wrap">
  <?php if (!$embed): ?>
  <div class="office-page-head">
    <div class="office-title">
      <h1><?= $editingId > 0 ? 'Editar Oficio' : 'Nuevo Oficio' ?></h1>
      <p><?= $gestion ? 'Registro de oficio de Gestión por comisaría y destinatario.' : 'Registro de oficio vinculado al accidente y su destinatario.' ?></p>
      <?= case_summary_widget_render($caseSummaryContext, 'oficio-nuevo') ?>
    </div>
    <div class="toolbar">
      <button class="btn" type="button" onclick="if(window.history.length>1){window.history.back();}else{window.location.href='accidente_vista_tabs.php?accidente_id=<?= (int) $preselectedAccidenteId ?>&tab=documentos';}">← Volver atrás</button>
      <a class="btn" href="index.php">Ir al panel</a>
      <a class="btn primary" id="linkListado" href="<?= h($listarHref) ?>">Ver listado</a>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($error !== ''): ?><div class="alert err"><?= h($error) ?></div><?php endif; ?>
  <?php if ($success !== ''): ?><div class="alert ok"><?= h($success) ?><?php if ($asignado): ?> - ID: <?= (int) $asignado['id'] ?>, N° <?= (int) $asignado['numero'] ?>/<?= (int) $asignado['anio'] ?><?php endif; ?><?php if (!$embed && $returnTo !== ''): ?> - <a class="btn" href="<?= h($returnTo) ?>"><?= h($returnLabel) ?></a><?php endif; ?></div><?php endif; ?>

  <?php if ($showCaseChoice): ?>
  <section class="office-mode-choice" id="office-mode-choice" aria-labelledby="office-choice-title">
    <span class="office-choice-eyebrow">NUEVO OFICIO DE GESTIÓN</span><h1 id="office-choice-title">¿Está relacionado con un caso?</h1><p>Elige cómo registrar el oficio.</p>
    <div class="office-choice-grid">
      <button type="button" class="office-choice related" data-case-mode="related"><span class="office-choice-symbol" aria-hidden="true">▣</span><strong>Con caso relacionado</strong><span>Selecciona distrito, comisaría y expediente; luego confirma el encargado.</span><b aria-hidden="true">→</b></button>
      <button type="button" class="office-choice standalone" data-case-mode="standalone"><span class="office-choice-symbol" aria-hidden="true">✉</span><strong>Sin caso relacionado</strong><span>Registra el oficio y elige el encargado.</span><b aria-hidden="true">→</b></button>
    </div>
  </section>
  <?php endif; ?>
  <?php if ($showOfficeWelcome): ?>
  <section id="office-welcome" class="office-welcome" aria-labelledby="office-welcome-title">
    <p class="office-welcome-eyebrow">NUEVO OFICIO</p>
    <h2 id="office-welcome-title" tabindex="-1"><?= $welcomeName !== '' ? 'Hola, '.h($welcomeName) : 'Hola' ?></h2>
    <p class="office-welcome-intro">Bienvenido a Oficios. ¿Qué deseas hacer hoy?</p>
    <div class="office-welcome-choices">
      <button type="button" class="office-welcome-choice" data-welcome-type="SOLICITAR"><span class="office-welcome-icon" aria-hidden="true">↗</span><strong>Solicitar</strong><span>Pide documentos, información o diligencias.</span></button>
      <button type="button" class="office-welcome-choice" data-welcome-type="REMITIR"><span class="office-welcome-icon" aria-hidden="true">↗</span><strong>Remitir</strong><span>Envía documentos, informes o diligencias.</span></button>
    </div>
  </section>
  <?php endif; ?>
  <form method="post" class="card" id="frmOficio" <?= $showOfficeWelcome ? 'data-welcome-pending' : '' ?> <?= $showCaseChoice ? 'hidden' : '' ?>>
    <?php if ($gestion): ?><input type="hidden" name="case_mode" id="case_mode" value="<?= h($caseMode) ?>"><?php endif; ?>
    <input type="hidden" name="origin" value="<?= h($oficioOrigin) ?>">
    <input type="hidden" name="origin" value="<?= h(($_GET['origin'] ?? $_POST['origin'] ?? '') === 'acta_visualizacion' ? 'acta_visualizacion' : '') ?>">
    <input type="hidden" name="embed" value="<?= $embed ? 1 : 0 ?>">
    <input type="hidden" name="diligencia_id" value="<?= (int) $diligenciaId ?>">
    <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
    <?php if ($gestion): ?>
    <input type="hidden" name="gestion" value="1">
    <section class="office-section">
      <div class="section-head"><h2 id="office-assignment-title">Comisaría y encargado</h2></div>
      <div class="grid">
        <div class="c6" data-related-case><label for="oficio_distrito">Distrito</label><select id="oficio_distrito"><option value="">Seleccionar distrito</option><?php foreach ($gestionCtx['distritos'] as $item): ?><option value="<?= h($item['codigo']) ?>"><?= h($item['nombre']) ?></option><?php endforeach; ?></select></div>
        <div class="c6" data-related-case><label for="comisaria_id">Comisaría (opcional)</label><select name="comisaria_id" id="comisaria_id">
          <option value="">Sin comisaría</option>
          <?php foreach ($gestionCtx['comisarias'] as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (string)$data['comisaria_id']===(string)$item['id']?'selected':'' ?>><?= h($item['nombre']) ?></option><?php endforeach; ?>
        </select></div>
        <div class="c12" data-related-case><label for="accidente_id">Expediente del encargado (opcional)</label><select name="accidente_id" id="accidente_id">
          <option value="">Sin expediente</option>
          <?php foreach ($gestionCtx['expedientes'] as $item): ?><option value="<?= (int)$item['id'] ?>" data-distrito="<?= h($item['distrito']) ?>" data-encargado="<?= (int)$item['responsable_id'] ?>" data-comisaria="<?= (int)$item['comisaria_id'] ?>" <?= (string)$data['accidente_id']===(string)$item['id']?'selected':'' ?>><?= h($item['label']) ?></option><?php endforeach; ?>
        </select><div class="combo-hint">Selecciona distrito y comisaría para ver los expedientes. Al elegir uno se completa su encargado. Cada opción muestra fecha, lugar y tipo de accidente.</div></div>
        <div class="c6"><label for="encargado_id">Encargado (opcional)</label><select name="encargado_id" id="encargado_id">
          <option value="">Sin encargado</option>
          <?php foreach ($gestionCtx['encargados'] as $item): ?><option value="<?= (int)$item['id'] ?>" <?= (string)$data['encargado_id']===(string)$item['id']?'selected':'' ?>><?= h(trim($item['grado'].' '.$item['nombre']) . ' — ' . (\App\Support\Access::ROLES[$item['rol']] ?? $item['rol'])) ?></option><?php endforeach; ?>
        </select><div class="combo-hint">JEFE EMI de tu misma unidad.</div></div>
      </div>
    </section>
    <?php endif; ?>
      <?php if (!$gestion && !$cameraActa): ?>
      <div class="office-year-banner">
        <label for="oficial_ano_id">Nombre oficial del año*</label>
        <div class="field-row">
          <select name="oficial_ano_id" id="oficial_ano_id" required>
            <option value="">Selecciona</option>
            <?php foreach ($ctx['oficial_anos'] as $ano): ?>
              <?php $label = $ano['anio'] . ' - ' . $ano['nombre'] . ((int) ($ano['vigente'] ?? 0) === 1 ? ' (Vigente)' : ''); ?>
              <option value="<?= h($ano['id']) ?>" <?= (string) ($data['oficial_ano_id'] ?: $ctx['oficial_ano_default']) === (string) $ano['id'] ? 'selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn mini" type="button" onclick="openCreate('ano')">+</button>
        </div>
      </div>

      <?php endif; ?>

    <section class="office-section accordion-section is-expanded" data-accordion-section>
      <div class="section-head" role="button" tabindex="0" aria-expanded="true"><i class="section-mark"></i><h2>Datos del oficio</h2><span>Numeracion</span><b class="section-toggle" aria-hidden="true">+</b></div>
    <div class="office-accordion-body grid">
      <?php if (!$gestion): ?><input type="hidden" name="accidente_id" id="accidente_id" value="<?= h((string) $data['accidente_id']) ?>"><?php endif; ?>

      <input type="hidden" name="anio_oficio" id="anio_oficio" value="<?= h($data['anio_oficio']) ?>">
      <?php if ($gestion || $cameraActa): ?><input type="hidden" name="oficial_ano_id" id="oficial_ano_id" value="<?= h($data['oficial_ano_id']) ?>"><?php endif; ?>
      <div class="c6">
        <label for="numero_oficio">Número*</label>
        <div class="field-row">
          <input type="number" name="numero_oficio" id="numero_oficio" min="1" step="1" value="<?= h($data['numero_oficio']) ?>" placeholder="Correlativo">
          <button class="btn mini" type="button" onclick="recalcularNumero().catch(console.error)" title="Sugerir siguiente número del año">↻</button>
        </div>
      </div>
      <div class="c6">
        <label for="fecha_emision">Fecha de emisión*</label>
        <input type="date" name="fecha_emision" id="fecha_emision" value="<?= h($data['fecha_emision']) ?>" required>
      </div>
      <?php if ($cameraActa): ?>
      <input type="hidden" name="tipo" id="tipo" value="SOLICITAR">
      <?php else: ?>
      <div class="c4">
        <label for="tipo">Tipo de asunto*</label>
        <select name="tipo" id="tipo" required>
          <?php foreach ($ctx['tipos'] as $tipo): ?>
            <option value="<?= h($tipo) ?>" <?= $data['tipo'] === $tipo ? 'selected' : '' ?>><?= h($tipo === 'REMITIR' ? 'Remite' : 'Solicita') ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php endif; ?>
      <div class="<?= $cameraActa ? 'c12' : 'c8' ?>">
        <label for="plantilla_nombre">Categoría / plantilla*</label>
        <div class="category-combobox" data-creatable-combobox data-suggest-on-type data-suggest-matches-only data-filter-select="#tipo" data-options="<?= h(json_encode(array_map(static fn(array $item): array => ['label' => $item['nombre'], 'search' => $item['busqueda'], 'tipo' => $item['tipo']], $plantillasAsunto), JSON_UNESCAPED_UNICODE)) ?>">
          <input id="plantilla_nombre" type="text" name="plantilla_nombre" value="<?= h($plantillaNombreActual) ?>" maxlength="160" autocomplete="off" placeholder="Escribe para buscar o crear una plantilla" role="combobox" aria-autocomplete="list" aria-expanded="false" required>
        </div>
        <div class="combo-hint" id="plantillaHint">Busca por nombre o contenido. Si no existe, el texto escrito se guardará como una plantilla nueva.</div>
      </div>

    </div>
    </section>

    <?php if ($gestion) ob_start(); ?>
    <section class="office-section accordion-section is-collapsed" data-accordion-section>
      <div class="section-head" role="button" tabindex="0" aria-expanded="false"><i class="section-mark"></i><h2>Destinatario</h2><span>Entidad</span><b class="section-toggle" aria-hidden="true">+</b></div>
      <div class="office-accordion-body grid">
      <?php include __DIR__ . '/app/Views/oficio_destinatario.php'; ?>

      </div>
    </section>

    <?php if ($gestion) $gestionRecipientSection = ob_get_clean(); ?>
    <section class="office-section accordion-section is-collapsed" data-accordion-section>
      <div class="section-head" role="button" tabindex="0" aria-expanded="false"><i class="section-mark"></i><h2>Asunto y contenido</h2><span>Detalle</span><b class="section-toggle" aria-hidden="true">+</b></div>
      <div class="office-accordion-body grid">
      <input type="hidden" name="asunto_id" id="asunto_id" value="<?= h($data['asunto_id']) ?>">
      <div class="c12">
        <label for="asunto_texto"><?= $gestion ? 'Contenido*' : 'Asunto*' ?></label>
        <div class="category-combobox" id="asuntoCombobox" data-creatable-combobox data-options="[]">
          <input type="text" name="asunto_texto" id="asunto_texto" value="<?= h($asuntoTextoActual) ?>" maxlength="500" required autocomplete="off" placeholder="Escribe o selecciona un asunto" role="combobox" aria-autocomplete="list" aria-expanded="false">
        </div>
        <div class="combo-hint">Puedes cambiarlo. Al guardar, el nuevo texto quedará disponible para esta categoría / plantilla.</div>
      </div>



      <div class="c12" id="diligenciasSolicitadasBox" style="display:none;">
        <div class="preview">
          <h4>Informacion de diligencias solicitada</h4>
          <div class="field-row" style="margin-bottom:10px; flex-wrap:wrap;">
            <div style="flex:1 1 260px;">
              <label for="tipo_diligencia_selector">Tipo de diligencia</label>
              <select id="tipo_diligencia_selector">
                <option value="">Selecciona una diligencia frecuente</option>
                <?php foreach (($ctx['tipos_diligencia'] ?? []) as $tipoDiligencia): ?>
                  <?php
                    $descripcionDiligencia = trim((string) ($tipoDiligencia['descripcion'] ?? ''));
                    $labelDiligencia = trim((string) ($tipoDiligencia['nombre'] ?? ''));
                    if ($descripcionDiligencia !== '') {
                        $labelDiligencia .= ' - ' . $descripcionDiligencia;
                    }
                  ?>
                  <option value="<?= h((string) ($tipoDiligencia['nombre'] ?? '')) ?>"><?= h($labelDiligencia) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button class="btn" type="button" id="btnAgregarDiligencia">Agregar</button>
          </div>
          <label for="diligencias_solicitadas">Diligencias*</label>
          <textarea name="diligencias_solicitadas" id="diligencias_solicitadas" placeholder="Escribe una diligencia por linea"><?= h($data['diligencias_solicitadas']) ?></textarea>
          <div class="muted">Puedes solicitar una o varias diligencias. Escribe cada una en una linea distinta.</div>
        </div>
      </div>

      <div class="c12">
        <label>Referencia</label>
        <input type="text" name="referencia_texto" id="referencia_texto" value="<?= h($data['referencia_texto']) ?>" placeholder="Ej.: Informe Técnico N° 162-2025-UIATN">
      </div>

      </div>
    </section>

    <?php if ($gestion) echo $gestionRecipientSection; ?>

    <section class="office-section" id="caseLinksSection" <?= ($showVehiculoInicial || $showFallecidoInicial || $showInformeMedicoInicial) ? '' : 'hidden' ?>>
      <div class="section-head"><i class="section-mark"></i><h2>Vinculos del caso</h2><span>Opcional</span></div>
      <div class="grid">
      <div class="c12" id="camaraRangoBox" style="display:none;">
        <div class="preview">
          <div id="camaraFechaBox" hidden><label for="camara_fecha">Día solicitado</label><input type="date" name="camara_fecha" id="camara_fecha" value="<?= h($data['camara_fecha'] ?? '') ?>" disabled></div><h4>Camara de video vigilancia</h4>
          <div class="field-row" style="margin-bottom:10px; flex-wrap:wrap;">
            <div style="flex:1 1 220px;">
              <label for="camara_rango_desde">Entre las</label>
              <input type="time" name="camara_rango_desde" id="camara_rango_desde" value="<?= h($camaraDesdeInicial) ?>">
            </div>
            <div style="flex:1 1 220px;">
              <label for="camara_rango_hasta">Hasta las</label>
              <input type="time" name="camara_rango_hasta" id="camara_rango_hasta" value="<?= h($camaraHastaInicial) ?>">
            </div>
          </div>
          <div class="muted">El día y el rango solicitado se guardarán con el oficio.</div>

        </div>
      </div>
      <div class="c6" id="vehiculoBox" style="<?= $showVehiculoInicial ? 'display:block;' : 'display:none;' ?>">
        <label id="vehiculoInvolucradoLabel">Vehículo involucrado</label>
        <input type="text" name="vehiculo_manual" id="vehiculo_manual" maxlength="300" placeholder="Placa del vehículo" value="<?= h($data['vehiculo_manual'] ?? '') ?>" hidden disabled>
        <select name="involucrado_vehiculo_id" id="involucrado_vehiculo_id" <?= $showVehiculoInicial ? 'required' : '' ?>>
          <option value="">Selecciona</option>
          <?php foreach ($vehiculosActuales as $item): ?>
            <option value="<?= h($item['id']) ?>" <?= (string) $data['involucrado_vehiculo_id'] === (string) $item['id'] ? 'selected' : '' ?>><?= h($item['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="c6" id="fallecidoBox" style="<?= ($showFallecidoInicial || $showInformeMedicoInicial) ? 'display:block;' : 'display:none;' ?>">
        <label id="personaInvolucradaLabel"><?= $showInformeMedicoInicial ? 'Persona herida, lesionada o fallecida' : 'Persona fallecida' ?></label>
        <input type="text" name="persona_manual" id="persona_manual" maxlength="300" placeholder="Nombre completo" value="<?= h($data['persona_manual'] ?? '') ?>" hidden disabled>
        <select name="involucrado_persona_id" id="involucrado_persona_id" <?= ($showFallecidoInicial || $showInformeMedicoInicial) ? 'required' : '' ?>>
          <option value="">Selecciona</option>
          <?php foreach ($personasCasoActuales as $item): ?>
            <option value="<?= h($item['id']) ?>" <?= (string) $data['involucrado_persona_id'] === (string) $item['id'] ? 'selected' : '' ?>><?= h($item['nombre']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php require __DIR__ . '/app/Views/oficio_defuncion_reniec.php'; ?>
      <?php require __DIR__ . '/app/Views/oficio_identificacion_cadaver.php'; ?>

      </div>
    </section>

      <?php require __DIR__.'/app/Views/oficio_firma.php'; ?>
      <div class="office-actions">
        <?php if ($embed): ?>
          <button class="btn" type="button" onclick="try{window.parent&&window.parent.postMessage({type:'oficio.close'},'*');}catch(e){}">Cancelar</button>
        <?php else: ?>
          <a class="btn" href="<?= h($returnTo !== '' ? $returnTo : $listarHref) ?>"><?= h($returnLabel) ?></a>
        <?php endif; ?>
        <?php if (!$embed): ?><button class="btn" type="submit" name="save_action" value="download">Guardar y descargar</button><?php endif; ?>
        <button class="btn primary" type="submit">Guardar oficio</button>
      </div>
  </form>
</div>

<div class="modal-backdrop" id="modalBackdrop">
  <div class="modal">
    <header>
      <h3 id="modalTitle">Nuevo registro</h3>
      <button class="btn" type="button" onclick="closeModal()">Cerrar</button>
    </header>
    <iframe id="modalFrame" src="about:blank"></iframe>
  </div>
</div>

<script>
const accSel = document.getElementById('accidente_id');
const plantillaInput = document.getElementById('plantilla_nombre');
const plantillasCatalogo = <?= json_encode($plantillasAsunto, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
let lastPresetAsuntoId = String(<?= json_encode((string) ($data['asunto_id'] ?? '')) ?>);
const plantillaHint = document.getElementById('plantillaHint');
const entidadSel = document.getElementById('entidad_id');
const entidadTextInp = document.getElementById('entidad_id_text');
const entidadCategoriaSel = document.getElementById('entidad_categoria');
const subSel = document.getElementById('subentidad_id');
const personaSel = document.getElementById('persona_id');
const personaTextInp = document.getElementById('persona_id_text');
const personaManualInp = document.getElementById('persona_destino_manual');
const tipoSel = document.getElementById('tipo');
const asuntoSel = document.getElementById('asunto_id');
const motivoTxt = document.getElementById('asunto_texto');
const asuntoCombobox = document.getElementById('asuntoCombobox');
const camaraRangoBox = document.getElementById('camaraRangoBox');
const camaraRangoDesdeInp = document.getElementById('camara_rango_desde');
const camaraRangoHastaInp = document.getElementById('camara_rango_hasta');
const fechaInp = document.getElementById('fecha_emision');
const anioInp = document.getElementById('anio_oficio');
const numInp = document.getElementById('numero_oficio');
const referenciaInp = document.getElementById('referencia_texto');
const tipoDiligenciaSelector = document.getElementById('tipo_diligencia_selector');
const btnAgregarDiligencia = document.getElementById('btnAgregarDiligencia');
const linkListado = document.getElementById('linkListado');
const entidadOptionsBox = document.getElementById('entidad_id_options');
const accordionSections = Array.from(document.querySelectorAll('[data-accordion-section]'));
let lastModal = null;
let entidadItemsCache = <?= json_encode($entidadesAutocomplete, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
let personaItemsCache = <?= json_encode($personasActuales, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
let lastEntidadLoaded = String(entidadSel ? (entidadSel.value || '') : '');
let entidadSuggestions = [];
let handlingInvalidField = false;
let plantillaRequestSerial = 0;

function openAccordionSection(section) {
  if (section && !accordionSections.includes(section)) return;
  accordionSections.forEach((item) => {
    const expanded = item === section;
    item.classList.toggle('is-collapsed', !expanded);
    item.classList.toggle('is-expanded', expanded);
    const body = item.querySelector('.office-accordion-body');
    if (body) body.style.setProperty('display', expanded ? 'grid' : 'none', 'important');
    const head = item.querySelector(':scope > .section-head');
    if (head) head.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    const icon = item.querySelector('.section-toggle');
    if (icon) icon.textContent = expanded ? '−' : '+';
  });
}

accordionSections.forEach((section) => {
  const head = section.querySelector(':scope > .section-head');
  if (!head) return;
  const toggleSection = () => openAccordionSection(section.classList.contains('is-expanded') ? null : section);
  head.addEventListener('click', toggleSection);
  head.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault();
    toggleSection();
  });
});
openAccordionSection(accordionSections[0]);

document.getElementById('frmOficio').addEventListener('invalid', (event) => {
  if (handlingInvalidField) return;
  const section = event.target.closest('[data-accordion-section]');
  if (!section) return;
  handlingInvalidField = true;
  openAccordionSection(section);
  setTimeout(() => { handlingInvalidField = false; }, 0);
}, true);

function normalizeText(value) {
  return String(value || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

function stripCamaraRangeLine(text) {
  return String(text || '')
    .split(/\r?\n/)
    .filter((line) => !normalizeText(line).startsWith('rango solicitado:'))
    .join('\n')
    .trim();
}

function extractCamaraRange(text) {
  const match = String(text || '').match(/Rango solicitado:\s*entre las\s*([0-2]\d:\d{2})\s*hasta las\s*([0-2]\d:\d{2})/i);
  return {
    desde: match ? match[1] : '',
    hasta: match ? match[2] : ''
  };
}

function camaraRangeLine() {
  if (!camaraRangoDesdeInp || !camaraRangoHastaInp) return '';
  const desde = String(camaraRangoDesdeInp.value || '').trim();
  const hasta = String(camaraRangoHastaInp.value || '').trim();
  if (!desde || !hasta) return '';
  return 'Rango solicitado: entre las ' + desde + ' hasta las ' + hasta + '.';
}

function syncCamaraRangeIntoMotivo() {
  // Las horas se guardan junto con el asunto en el servidor; el campo visible conserva solo el texto editable.
}

function addDiligenciaSolicitada(value) {
  const input = document.getElementById('diligencias_solicitadas');
  const text = String(value || '').trim();
  if (!input || text === '') return;
  const lines = String(input.value || '')
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter((line) => line !== '');
  if (!lines.some((line) => normalizeText(line) === normalizeText(text))) {
    lines.push(text);
  }
  input.value = lines.join('\n');
}

function hydrateCamaraRangeFromMotivo() {
  // Los valores iniciales se cargan desde el oficio en los campos de hora.
}

function defaultAsuntoTexto(item) {
  if (!item) return plantillaInput.value.trim();
  const name = normalizeText(item.nombre);
  if (name.includes('necropsia') || name.includes('autopsia')) return 'Protocolo de necropsia, por motivo que se indica.';
  if (name.includes('peritaje') && name.includes('constat')) return 'Peritaje técnico de constatación de daños y sistemas en vehículo, por motivo que se indica.';
  if (name.includes('camara') && (name.includes('video') || name.includes('vigilancia'))) return 'Cámara de video vigilancia, por motivo que se indica.';
  return stripCamaraRangeLine(String(item.detalle || item.nombre || ''));
}

function actualizarOpcionesAsunto(item) {
  if (!asuntoCombobox) return;
  const candidates = item ? [defaultAsuntoTexto(item), ...(item.textos || [])] : [];
  const unique = [...new Map(candidates.map((value) => [normalizeText(stripCamaraRangeLine(value)), stripCamaraRangeLine(value)])).values()]
    .filter((value) => value.trim() !== '');
  asuntoCombobox.dispatchEvent(new CustomEvent('combobox:set-options', { detail: unique }));
}

async function fetchJSON(url) {
  if (<?= (int)$editingId ?> > 0) url += '&id=<?= (int)$editingId ?>';
  const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
  const data = await response.json();
  if (!response.ok || data.ok === false) {
    throw new Error(data.msg || 'Error cargando datos.');
  }
  return data;
}

function fillSelect(select, items, selectedValue, placeholder, labelKey = 'nombre') {
  if (!select || String(select.tagName || '').toUpperCase() !== 'SELECT') return;
  select.innerHTML = '';
  const base = new Option(placeholder, '');
  select.add(base);
  items.forEach((item) => {
    const option = new Option(item[labelKey] || '', item.id);
    if (String(selectedValue) === String(item.id)) option.selected = true;
    select.add(option);
  });
}

function fillDatalist(listId, items, labelKey = 'nombre') {
  const list = document.getElementById(listId);
  if (!list) return;
  list.innerHTML = '';
  items.forEach((item) => {
    const option = document.createElement('option');
    option.value = String(item[labelKey] || '').trim();
    option.dataset.id = String(item.id || '');
    list.appendChild(option);
  });
}

function closeEntidadSuggestions() {
  if (entidadOptionsBox) entidadOptionsBox.classList.remove('open');
}

function openEntidadSuggestions() {
  if (entidadOptionsBox && entidadOptionsBox.innerHTML.trim() !== '') entidadOptionsBox.classList.add('open');
}

function renderEntidadSuggestions(filterValue = '') {
  if (!entidadOptionsBox) return;
  const normalizedFilter = normalizeText(filterValue).trim();
  const categoria = entidadCategoriaSel ? String(entidadCategoriaSel.value || '') : '';
  entidadSuggestions = entidadItemsCache.filter((item) => {
    if (categoria !== '' && String(item.categoria || '') !== categoria) return false;
    if (normalizedFilter === '') return true;
    return normalizeText(item.label || '').includes(normalizedFilter)
      || normalizeText(item.nombre || '').includes(normalizedFilter)
      || normalizeText(item.siglas || '').includes(normalizedFilter);
  }).slice(0, 20);

  entidadOptionsBox.innerHTML = '';
  if (entidadSuggestions.length === 0) {
    const empty = document.createElement('div');
    empty.className = 'combo-empty';
    empty.textContent = 'Valor nuevo: se guardará junto con el oficio para reutilizarlo.';
    entidadOptionsBox.appendChild(empty);
    openEntidadSuggestions();
    return;
  }

  entidadSuggestions.forEach((item) => {
    const row = document.createElement('div');
    row.className = 'combo-suggestion';
    row.textContent = String(item.label || '').trim();
    row.dataset.id = String(item.id || '');
    row.addEventListener('mousedown', (event) => {
      event.preventDefault();
      selectEntidadSuggestion(item);
    });
    entidadOptionsBox.appendChild(row);
  });
  openEntidadSuggestions();
}

async function selectEntidadSuggestion(item) {
  if (!item || !entidadSel || !entidadTextInp) return;
  entidadSel.value = String(item.id || '');
  entidadTextInp.value = String(item.label || '').trim();
  entidadTextInp.setCustomValidity('');
  closeEntidadSuggestions();
  await handleEntidadSelectionChange();
}

async function applyPlantillaPreset(asuntoId) {
  if (!asuntoId) return;
  const requestSerial = ++plantillaRequestSerial;
  try {
    const data = await fetchJSON('?ajax=plantilla_info&asunto_id=' + encodeURIComponent(asuntoId));
    if (requestSerial !== plantillaRequestSerial || String(asuntoSel.value) !== String(asuntoId)) return;
    const item = data.item || {};
    if (plantillaHint) {
      const downloadLabel = item.download && item.download.label ? ' Descarga habilitada: ' + item.download.label + '.' : ' Este asunto aun no tiene descarga Word configurada.';
      plantillaHint.textContent = 'Se cargó el asunto inicial; puedes editarlo antes de guardar.' + downloadLabel;
    }
    if (asuntoSel) asuntoSel.value = String(asuntoId);
    const catalogItem = plantillasCatalogo.find((template) => template.ids.includes(Number(asuntoId)));
    actualizarOpcionesAsunto(catalogItem);
    const templateName = normalizeText(catalogItem ? catalogItem.nombre : plantillaInput.value);
    const reuseLatest = item.source === 'latest' && (templateName.includes('necropsia') || templateName.includes('autopsia')
      || (templateName.includes('peritaje') && (templateName.includes('constat') || templateName.includes('dano'))));
    if (motivoTxt) motivoTxt.value = reuseLatest ? stripCamaraRangeLine(item.motivo || '') : defaultAsuntoTexto(catalogItem);
    const isReniec = templateName.includes('defuncion') && templateName.includes('reniec');
    if (isReniec) {
      entidadSel.value = String(item.entidad_id || '');
      setEntidadTextById(item.entidad_id);
      if (entidadTextInp) entidadTextInp.setCustomValidity('');
      closeEntidadSuggestions();
      await handleEntidadSelectionChange();
      if (requestSerial !== plantillaRequestSerial || String(asuntoSel.value) !== String(asuntoId)) return;
    }
    if (reuseLatest) {
      entidadSel.value = String(item.entidad_id || '');
      setEntidadTextById(item.entidad_id);
      closeEntidadSuggestions();
      lastEntidadLoaded = String(entidadSel.value);
      if (subSel) subSel.value = String(item.subentidad_id || '');
      document.getElementById('grado_cargo_id').value = String(item.grado_cargo_id || '');
      document.getElementById('grado_cargo_text').value = item.grado_cargo_nombre || '';
      await loadPersonas(item.entidad_id, item.persona_id || '');
      if (requestSerial !== plantillaRequestSerial || String(asuntoSel.value) !== String(asuntoId)) return;
      if (personaSel) personaSel.value = String(item.persona_id || '');
      if (personaManualInp) personaManualInp.value = item.persona_destino_manual || '';
      if (personaTextInp) {
        const recipient = personaItemsCache.find(person => String(person.id) === String(item.persona_id));
        personaTextInp.value = recipient ? recipient.nombre : (item.persona_destino_manual || '');
      }
      if (plantillaHint) plantillaHint.textContent = 'Se cargaron los datos del último oficio de esta plantilla. Puedes modificarlos antes de guardar.';
    }

    if (camaraRangoDesdeInp) camaraRangoDesdeInp.value = '';
    if (camaraRangoHastaInp) camaraRangoHastaInp.value = '';
    if (referenciaInp) referenciaInp.value = reuseLatest ? (item.referencia_texto || '') : '';
    const diligenciasInput = document.getElementById('diligencias_solicitadas');
    if (diligenciasInput) diligenciasInput.value = reuseLatest ? (item.diligencias_solicitadas || '') : '';

    await refreshAsuntoPreview();
    await toggleBoxesPorAsunto();
  } catch (error) {
    if (plantillaHint) plantillaHint.textContent = error.message || 'No se pudo cargar la configuracion de la plantilla.';
    console.error(error);
  }
}

function setEntidadTextById(entidadId) {
  if (!entidadTextInp) return;
  const matched = entidadItemsCache.find((item) => String(item.id || '') === String(entidadId || ''));
  entidadTextInp.value = matched ? String(matched.label || '').trim() : '';
}

function clearEntidadDependents() {
  fillSelect(subSel, [], '', 'Ninguna');
  personaItemsCache = [];
  fillDatalist('persona_id_options', []);
  if (personaSel) personaSel.value = '';
  if (personaTextInp) personaTextInp.value = '';
  if (personaManualInp) personaManualInp.value = '';
}

function syncEntidadDestino() {
  if (!entidadTextInp || !entidadSel) return { changed: false, matched: false, value: '' };
  entidadTextInp.setCustomValidity('');
  const typed = entidadTextInp.value.trim();
  const currentValue = String(entidadSel.value || '');

  if (typed === '') {
    entidadSel.value = '';
    return { changed: currentValue !== '', matched: false, value: '' };
  }

  const typedNormalized = normalizeText(typed);
  const categoria = entidadCategoriaSel ? String(entidadCategoriaSel.value || '') : '';
  const matched = entidadItemsCache.find((item) => {
    if (categoria !== '' && String(item.categoria || '') !== categoria) return false;
    const label = normalizeText(item.label || '');
    const nombre = normalizeText(item.nombre || '');
    const siglas = normalizeText(item.siglas || '');
    return typedNormalized === label || typedNormalized === nombre || (siglas !== '' && typedNormalized === siglas);
  });

  if (!matched) {
    entidadSel.value = '';
    return { changed: currentValue !== '', matched: false, value: '' };
  }

  entidadSel.value = String(matched.id || '');
  entidadTextInp.value = String(matched.label || '').trim();
  return { changed: currentValue !== entidadSel.value, matched: true, value: entidadSel.value };
}

function syncPersonaDestinoManual() {
  if (!personaTextInp || !personaSel || !personaManualInp) return;
  const typed = personaTextInp.value.trim();
  if (typed === '') {
    personaSel.value = '';
    personaManualInp.value = '';
    return;
  }

  const matched = personaItemsCache.find((item) => String(item.nombre || '').trim().toLowerCase() === typed.toLowerCase());
  if (matched) {
    personaSel.value = String(matched.id || '');
    personaManualInp.value = '';
    personaTextInp.value = String(matched.nombre || '').trim();
    return;
  }

  personaSel.value = '';
  personaManualInp.value = typed;
}

async function loadSubentidades(entidadId, selected = '') {
  if (!entidadId) {
    fillSelect(subSel, [], '', 'Ninguna');
    return;
  }
  const data = await fetchJSON('?ajax=subentidades&entidad_id=' + encodeURIComponent(entidadId));
  fillSelect(subSel, data.items || [], selected, 'Ninguna');
}

async function loadPersonas(entidadId, selected = '') {
  if (!entidadId) {
    personaItemsCache = [];
    fillDatalist('persona_id_options', []);
    if (personaSel) personaSel.value = '';
    return;
  }
  const data = await fetchJSON('?ajax=personas&entidad_id=' + encodeURIComponent(entidadId));
  personaItemsCache = data.items || [];
  fillDatalist('persona_id_options', personaItemsCache);
  if (selected) {
    const matched = personaItemsCache.find((item) => String(item.id) === String(selected));
    if (matched && personaTextInp) {
      personaTextInp.value = String(matched.nombre || '').trim();
    }
  }
  syncPersonaDestinoManual();
}

async function loadGradoCargo(selected = '') {
  const select = document.getElementById('grado_cargo_id');
  const current = selected || select.value;
  const data = await fetchJSON('?ajax=grado_cargo');
  fillSelect(select, data.items || [], current, '(Opcional)');
}

async function refreshAsuntoPreview() {
  // El asunto editable es la única vista previa necesaria.
}

function asuntoTexto() {
  const selected = plantillasCatalogo.find((item) => String(item.id) === String(asuntoSel.value));
  return (String(plantillaInput.value || '') + ' ' + String(selected ? selected.detalle : '')).toLowerCase();
}
function asuntoEsPeritaje() {
  const text = normalizeText(asuntoTexto());
  return text.includes('peritaje') && (text.includes('constat') || text.includes('dano'));
}
function asuntoEsNecropsia() {
  const text = asuntoTexto();
  const normalized = normalizeText(text);
  return (normalized.includes('defuncion') && normalized.includes('reniec')) || text.includes('protocolo de necropsia')
    || text.includes('protocolo de autopsia')
    || text.includes('necropsia')
    || (normalized.includes('identificacion') && normalized.includes('cadaver'));
}
function asuntoEsCamaraVideo() {
  const text = normalizeText(asuntoTexto());
  return text.includes('camara') && (text.includes('video') || text.includes('vigilancia'));
}
function asuntoEsSunarpHistorial() {
  const text = normalizeText(asuntoTexto());
  return text.includes('historial') && text.includes('transferenc');
}
function asuntoEsInformacionCertificado() {
  const text = normalizeText(asuntoTexto());
  return text.includes('informacion') && text.includes('certificado');
}
function asuntoEsIdentificacionVehiculo() {
  const text = normalizeText(asuntoTexto());
  return text.includes('identificacion') && text.includes('vehiculo');
}
function asuntoEsInformacionDiligencias() {
  const text = normalizeText(asuntoTexto());
  return text.includes('informacion') && text.includes('diligenc');
}
function asuntoEsInformeMedico() {
  const text = normalizeText(asuntoTexto());
  return text.includes('informe') && text.includes('medico');
}
async function loadVehiculosAccidente(selected = '') {
  const sel = document.getElementById('involucrado_vehiculo_id');
  if (!accSel.value) { fillSelect(sel, [], '', 'Selecciona'); return; }
  const data = await fetchJSON('?ajax=vehiculos_accidente&accidente_id=' + encodeURIComponent(accSel.value));
  fillSelect(sel, data.items || [], selected, 'Selecciona');
}
async function loadFallecidosAccidente(selected = '') {
  const sel = document.getElementById('involucrado_persona_id');
  if (!accSel.value) { fillSelect(sel, [], '', 'Selecciona'); return; }
  const data = await fetchJSON('?ajax=fallecidos_accidente&accidente_id=' + encodeURIComponent(accSel.value));
  fillSelect(sel, data.items || [], selected, 'Selecciona');
}
async function loadPersonasInformeMedico(selected = '') {
  const sel = document.getElementById('involucrado_persona_id');
  if (!accSel.value) { fillSelect(sel, [], '', 'Selecciona'); return; }
  const data = await fetchJSON('?ajax=personas_informe_medico&accidente_id=' + encodeURIComponent(accSel.value));
  fillSelect(sel, data.items || [], selected, 'Selecciona');
}
async function toggleBoxesPorAsunto() {
  toggleReniecFields(); toggleIdentificacionCadaverFields();
  const standalone = document.getElementById('case_mode')?.value === 'standalone';
  document.getElementById('vehiculoInvolucradoLabel').textContent = standalone ? 'Placa del vehículo' : 'Vehículo involucrado';
  const vehBox = document.getElementById('vehiculoBox');
  const fallBox = document.getElementById('fallecidoBox');
  const caseLinksSection = document.getElementById('caseLinksSection');
  const diligenciasBox = document.getElementById('diligenciasSolicitadasBox');
  const diligenciasInput = document.getElementById('diligencias_solicitadas');
  const requiresVehicle = asuntoEsPeritaje() || asuntoEsSunarpHistorial() || asuntoEsInformacionCertificado() || asuntoEsIdentificacionVehiculo();
  const vehSel = document.getElementById('involucrado_vehiculo_id');
  if (requiresVehicle) {
    vehBox.style.display = 'block';
    if (vehSel) vehSel.required = !standalone;
    await loadVehiculosAccidente(vehSel ? vehSel.value : '');
  } else {
    vehBox.style.display = 'none';
    if (vehSel) {
      vehSel.required = false;
      vehSel.value = '';
    }
  }
  const personaSel = document.getElementById('involucrado_persona_id');
  const personaLabel = document.getElementById('personaInvolucradaLabel');
  if (asuntoEsInformeMedico()) {
    fallBox.style.display = 'block';
    personaSel.required = !standalone;
    if (personaLabel) personaLabel.textContent = 'Persona herida, lesionada o fallecida';
    await loadPersonasInformeMedico(personaSel.value);
  } else if (asuntoEsNecropsia()) {
    fallBox.style.display = 'block';
    personaSel.required = !standalone;
    if (personaLabel) personaLabel.textContent = 'Persona fallecida';
    await loadFallecidosAccidente(personaSel.value);
  } else {
    fallBox.style.display = 'none';
    personaSel.required = false;
    personaSel.value = '';
  }
  if (camaraRangoBox) {
    const isCamara = asuntoEsCamaraVideo();
    camaraRangoBox.style.display = isCamara ? 'block' : 'none';
    if (!isCamara) {
      if (camaraRangoDesdeInp) camaraRangoDesdeInp.value = '';
      if (camaraRangoHastaInp) camaraRangoHastaInp.value = '';
    }
  }
  if (diligenciasBox && diligenciasInput) {
    const active = asuntoEsInformacionDiligencias();
    diligenciasBox.style.display = active ? 'block' : 'none';
    diligenciasInput.required = active;
  }
  for (const [select, manual, active] of [
    [vehSel, document.getElementById('vehiculo_manual'), requiresVehicle],
    [personaSel, document.getElementById('persona_manual'), asuntoEsInformeMedico() || asuntoEsNecropsia()]
  ]) {
    select.hidden = standalone; select.disabled = standalone;
    manual.hidden = !standalone; manual.disabled = !standalone || !active; manual.required = standalone && active;
  }
  document.querySelectorAll('[name="save_action"][value="download"], [data-review-save="download"]').forEach(button => {
    button.disabled = standalone;
    button.hidden = standalone;
  });
  const day = document.getElementById('camara_fecha');
  document.getElementById('camaraFechaBox').hidden = !standalone;
  day.disabled = !standalone || !asuntoEsCamaraVideo();
  if (caseLinksSection) {
    caseLinksSection.hidden = !asuntoEsCamaraVideo() && vehBox.style.display === 'none' && fallBox.style.display === 'none';
  }
}
async function recalcularNumero() {
  const year = parseInt(anioInp.value || '', 10);
  if (!year) return;
  const previousNumber = numInp.value;
  const data = await fetchJSON('?ajax=nextnum&anio=' + encodeURIComponent(year));
  if (parseInt(anioInp.value, 10) === year && numInp.value === previousNumber) numInp.value = data.next;
}

async function handleEntidadSelectionChange() {
  const entidadId = entidadSel ? String(entidadSel.value || '') : '';
  if (entidadId === lastEntidadLoaded) return;
  lastEntidadLoaded = entidadId;
  if (!entidadId) {
    clearEntidadDependents();
    await toggleBoxesPorAsunto();
    return;
  }
  await loadSubentidades(entidadId);
  await loadPersonas(entidadId);
  await toggleBoxesPorAsunto();
}
function syncListadoHref() {
  if (!linkListado) return;
  if (<?= $gestion ? 'true' : 'false' ?>) { linkListado.href = 'oficios_listar.php'; return; }
  const base = 'oficios_listar.php';
  if (accSel.value) linkListado.href = base + '?accidente_id=' + encodeURIComponent(accSel.value);
  else if (<?= json_encode($sidpolGet) ?>) linkListado.href = base + '?sidpol=' + encodeURIComponent(<?= json_encode($sidpolGet) ?>);
  else linkListado.href = base;
}
function openModal(title, url, kind) {
  lastModal = kind;
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('modalFrame').src = url;
  document.getElementById('modalBackdrop').style.display = 'flex';
}
function closeModal() {
  document.getElementById('modalBackdrop').style.display = 'none';
  document.getElementById('modalFrame').src = 'about:blank';
  const entidadId = entidadSel.value || '';
  const tipo = tipoSel.value || 'SOLICITAR';
  if (lastModal === 'subentidad' && entidadId) loadSubentidades(entidadId, subSel.value);
  else if (lastModal === 'persona' && entidadId) loadPersonas(entidadId, personaSel.value);
  else if (lastModal === 'cargo') loadGradoCargo(document.getElementById('grado_cargo_id').value);
  else if (lastModal === 'entidad' || lastModal === 'ano') location.reload();
  lastModal = null;
}
function openCreate(kind) {
  const entidadId = entidadSel.value || '';
  const tipo = tipoSel.value || 'SOLICITAR';
  if (kind === 'entidad') return openModal('Nueva entidad', 'oficio_entidad_nuevo.php', kind);
  if (kind === 'subentidad') { if (!entidadId) return alert('Selecciona primero una entidad.'); return openModal('Nueva subentidad', 'oficio_subentidad_nuevo.php?entidad_id=' + encodeURIComponent(entidadId), kind); }
  if (kind === 'persona') { if (!entidadId) return alert('Selecciona primero una entidad.'); return openModal('Nueva persona', 'oficio_persona_entidad_nuevo.php?entidad_id=' + encodeURIComponent(entidadId), kind); }
  if (kind === 'ano') return openModal('Nuevo nombre oficial del año', 'oficio_oficial_ano_nuevo.php', kind);
  if (kind === 'cargo') return openModal('Nuevo grado/cargo', 'oficio_cargo_nuevo.php', kind);
}
window.closeModal = closeModal;
window.openCreate = openCreate;

anioInp.addEventListener('change', () => recalcularNumero().catch(console.error));
fechaInp.addEventListener('change', () => {
  if (<?= $gestion ? 'true' : 'false' ?>) return;
  const year = (fechaInp.value || '').slice(0, 4);
  if (year && anioInp.value !== year) {
    anioInp.value = year;
    recalcularNumero().catch(console.error);
  }
});
const comisariaSel = document.getElementById('comisaria_id');
const encargadoSel = document.getElementById('encargado_id');
if (encargadoSel) {
  const districtSel = document.getElementById('oficio_distrito');
  const caseOptions = Array.from(accSel.options).filter(option => option.value).map(option => option.cloneNode(true));
  const stationOptions = Array.from(comisariaSel.options).filter(option => option.value).map(option => option.cloneNode(true));
  const initialCase = caseOptions.find(option => option.value === accSel.value);
  if (initialCase) districtSel.value = initialCase.dataset.distrito;
  const filterCases = () => {
    const selected = accSel.value;
    const matches = districtSel.value && comisariaSel.value
      ? caseOptions.filter(option => option.dataset.distrito === districtSel.value && option.dataset.comisaria === comisariaSel.value) : [];
    accSel.replaceChildren(new Option('Seleccionar expediente', ''), ...matches.map(option => option.cloneNode(true)));
    accSel.value = matches.some(option => option.value === selected) ? selected : '';
    accSel.disabled = !districtSel.value || !comisariaSel.value;
  };
  const filterStations = () => {
    const selected = comisariaSel.value;
    const ids = new Set(caseOptions.filter(option => option.dataset.distrito === districtSel.value).map(option => option.dataset.comisaria));
    const matches = stationOptions.filter(option => ids.has(option.value));
    comisariaSel.replaceChildren(new Option('Seleccionar comisaría', ''), ...matches.map(option => option.cloneNode(true)));
    comisariaSel.value = matches.some(option => option.value === selected) ? selected : '';
    comisariaSel.disabled = !districtSel.value;
    filterCases();
  };
  filterStations();
  document.addEventListener('office-case-filter', filterStations);
  const update = () => { syncListadoHref(); toggleBoxesPorAsunto().catch(console.error); };
  districtSel.addEventListener('change', () => { comisariaSel.value = ''; accSel.value = ''; encargadoSel.value = ''; filterStations(); update(); });
  comisariaSel.addEventListener('change', () => { accSel.value = ''; encargadoSel.value = ''; filterCases(); update(); });
  accSel.addEventListener('change', () => {
    const option = accSel.selectedOptions[0];
    encargadoSel.value = option?.dataset.encargado || '';
  });
}
accSel.addEventListener('change', () => { syncListadoHref(); toggleBoxesPorAsunto().catch(console.error); });
if (entidadTextInp) {
  const syncEntidadAndReload = async () => {
    syncEntidadDestino();
    renderEntidadSuggestions(entidadTextInp.value || '');
    await handleEntidadSelectionChange();
  };
  entidadTextInp.addEventListener('input', () => {
    syncEntidadAndReload().catch(console.error);
  });
  entidadTextInp.addEventListener('change', () => {
    syncEntidadAndReload().catch(console.error);
  });
  entidadTextInp.addEventListener('focus', () => {
    renderEntidadSuggestions(entidadTextInp.value || '');
  });
}
if (entidadCategoriaSel) {
  entidadCategoriaSel.addEventListener('change', async () => {
    const categoria = String(entidadCategoriaSel.value || '');
    const entidadActual = entidadItemsCache.find((item) => String(item.id || '') === String(entidadSel.value || ''));
    if (entidadActual && categoria !== '' && String(entidadActual.categoria || '') !== categoria) {
      entidadSel.value = '';
      entidadTextInp.value = '';
      lastEntidadLoaded = '';
      clearEntidadDependents();
    }
    renderEntidadSuggestions(entidadTextInp ? entidadTextInp.value : '');
    if (entidadTextInp) entidadTextInp.focus();
  });
}
function syncPlantillaSelection(loadPreset = false) {
  const typed = normalizeText(plantillaInput.value.trim());
  const match = plantillasCatalogo.find((item) => item.tipo === tipoSel.value && normalizeText(item.nombre) === typed);
  const previousId = asuntoSel.value;
  const currentId = Number(previousId);
  asuntoSel.value = match ? (match.ids.includes(currentId) ? String(currentId) : String(match.id)) : '';
  actualizarOpcionesAsunto(match);
  if (!match) {
    plantillaRequestSerial++;
    if (previousId) {
      if (motivoTxt) motivoTxt.value = '';
      if (referenciaInp) referenciaInp.value = '';
      const diligenciasInput = document.getElementById('diligencias_solicitadas');
      if (diligenciasInput) diligenciasInput.value = '';
      if (camaraRangoDesdeInp) camaraRangoDesdeInp.value = '';
      if (camaraRangoHastaInp) camaraRangoHastaInp.value = '';
    }
    lastPresetAsuntoId = '';
    if (loadPreset && typed && motivoTxt && !motivoTxt.value.trim()) motivoTxt.value = plantillaInput.value.trim();
  }
  if (loadPreset && match && lastPresetAsuntoId !== asuntoSel.value) {
    lastPresetAsuntoId = asuntoSel.value;
    applyPlantillaPreset(asuntoSel.value).catch(console.error);
  } else {
    if (plantillaHint && !match) plantillaHint.textContent = typed
      ? 'Plantilla nueva: se guardará al registrar el oficio.'
      : 'Busca por nombre o contenido. Si no existe, el texto escrito se guardará como una plantilla nueva.';
    refreshAsuntoPreview().then(toggleBoxesPorAsunto).catch(console.error);
  }
}
tipoSel.addEventListener('change', () => syncPlantillaSelection(true));
plantillaInput.addEventListener('input', () => syncPlantillaSelection(false));
plantillaInput.addEventListener('change', () => syncPlantillaSelection(true));
if (btnAgregarDiligencia && tipoDiligenciaSelector) {
  btnAgregarDiligencia.addEventListener('click', () => {
    addDiligenciaSolicitada(tipoDiligenciaSelector.value);
  });
}
if (personaTextInp) {
  personaTextInp.addEventListener('input', syncPersonaDestinoManual);
  personaTextInp.addEventListener('change', syncPersonaDestinoManual);
}
if (camaraRangoDesdeInp) {
  camaraRangoDesdeInp.addEventListener('input', syncCamaraRangeIntoMotivo);
  camaraRangoHastaInp.addEventListener('input', syncCamaraRangeIntoMotivo);
}
document.getElementById('frmOficio').addEventListener('submit', (event) => {
  syncEntidadDestino();
  if (!entidadTextInp.value.trim()) {
    openAccordionSection(entidadTextInp ? entidadTextInp.closest('[data-accordion-section]') : null);
    if (entidadTextInp) {
      entidadTextInp.setCustomValidity('Escribe o selecciona una entidad.');
      entidadTextInp.reportValidity();
    }
    event.preventDefault();
    return;
  }
  syncPersonaDestinoManual();
});

document.addEventListener('DOMContentLoaded', async () => {
  openAccordionSection(accordionSections[0]);
  syncListadoHref();
  syncEntidadDestino();
  syncPersonaDestinoManual();
  hydrateCamaraRangeFromMotivo();
  renderEntidadSuggestions(entidadTextInp ? entidadTextInp.value : '');
  closeEntidadSuggestions();
  syncPlantillaSelection(false);
  if (!numInp.value) await recalcularNumero();
  await refreshAsuntoPreview().catch(() => {});
  await toggleBoxesPorAsunto();
});

document.addEventListener('click', (event) => {
  if (!entidadTextInp || !entidadOptionsBox) return;
  const combo = entidadTextInp.closest('.combo-menu');
  if (combo && combo.contains(event.target)) return;
  closeEntidadSuggestions();
});
 </script>
<script src="assets/js/documento_recibido_categoria.js?v=<?= (int) filemtime(__DIR__ . '/assets/js/documento_recibido_categoria.js') ?>"></script>
<?php include __DIR__ . '/app/Views/oficio_confirmacion.php'; ?>
</body>
</html>

<script>
(() => {
  const mode = document.getElementById('case_mode');
  if (!mode) return;
  const form = document.getElementById('frmOficio');
  const apply = value => {
    const related = value === 'related';
    mode.value = value;
    document.getElementById('encargado_id').required = related;
    document.querySelector('label[for="comisaria_id"]').textContent = related ? 'Comisaría *' : 'Comisaría';
    document.querySelector('label[for="encargado_id"]').textContent = related ? 'Encargado *' : 'Encargado (opcional)';
    document.querySelector('label[for="accidente_id"]').textContent = related ? 'Expediente *' : 'Expediente';
    document.querySelectorAll('[data-related-case]').forEach(field => {
      field.hidden = !related;
      field.querySelectorAll('select').forEach(control => { control.disabled = !related; control.required = related; if (!related) control.value = ''; });
    });
    if (related) document.dispatchEvent(new Event('office-case-filter'));
    document.getElementById('office-assignment-title').textContent = related ? 'Distrito, comisaría, expediente y encargado' : 'Encargado del oficio';
    document.getElementById('office-mode-choice')?.remove();
    form.hidden = false;
    toggleBoxesPorAsunto().catch(console.error);
  };
  document.querySelectorAll('[data-case-mode]').forEach(button => button.addEventListener('click', () => { apply(button.dataset.caseMode); form.querySelector('select:not([disabled])')?.focus(); }));
  if (mode.value) apply(mode.value);
})();
</script>
