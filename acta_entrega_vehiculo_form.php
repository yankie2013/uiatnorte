<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/db.php';

use App\Repositories\ActaRepository;
use App\Services\ActaService;

header('Content-Type: text/html; charset=utf-8');

function h($value): string { return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8'); }

$repository = new ActaRepository($pdo);
$service = new ActaService($repository);
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$accidenteId = (int) ($_GET['accidente_id'] ?? $_POST['accidente_id'] ?? 0);
$embed = (int) ($_GET['embed'] ?? $_POST['embed'] ?? 0) === 1;
$row = $id > 0 ? $repository->find($id) : null;
if ($id > 0 && !$row) {
    http_response_code(404);
    exit('Acta no encontrada');
}
if ($row) {
    $accidenteId = (int) $row['accidente_id'];
}
if ($accidenteId <= 0) {
    http_response_code(400);
    exit('Falta accidente_id');
}

$diligenciaId = (int) ($_POST['diligencia_id'] ?? $_GET['diligencia_id'] ?? 0);
if ($diligenciaId > 0) {
    try { \App\Support\DiligenciaDocumentLink::validate($pdo, $diligenciaId, $accidenteId); }
    catch (Throwable $e) { http_response_code(400); exit('La diligencia no pertenece a este expediente.'); }
}
$data = $service->defaults($row, $accidenteId);
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $service->defaults($_POST, $accidenteId);
    try {
        if ($id > 0) {
            $service->update($id, $_POST);
        } else {
            $id = $service->create($_POST);
        }
        if ($diligenciaId > 0) {
            \App\Support\DiligenciaActas::attach($pdo, $diligenciaId, $accidenteId, 'entrega', $id);
            \App\Support\DiligenciaDocumentLink::finish($diligenciaId, $embed);
        }
                if ($embed) {
            echo '<!doctype html><meta charset="utf-8"><script>window.parent.postMessage({type:"acta.saved"},"*")</script><body style="font:14px system-ui;padding:20px">Acta guardada...</body>';
            exit;
        }
        header('Location: accidente_vista_tabs.php?accidente_id=' . $accidenteId . '&tab=documentos-actas');
        exit;
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
    }
}
$ctx = $service->context($accidenteId);
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $id > 0 ? 'Editar' : 'Nueva' ?> acta de entrega de vehiculo</title>
<style>
:root{--bg:#f6f7fb;--panel:#fff;--text:#172033;--muted:#667085;--line:#dfe3ea;--primary:#b7791f;--soft:#fff8e7}*{box-sizing:border-box}body{margin:0;padding:20px;background:var(--bg);color:var(--text);font:14px/1.45 Inter,system-ui,sans-serif}.wrap{max-width:760px;margin:auto;background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:22px}.head,.actions{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:18px}.full{grid-column:1/-1}label{display:block;font-weight:700;margin-bottom:6px}input:not([type=checkbox]),select{width:100%;padding:12px;border:1px solid var(--line);border-radius:9px;background:#fff;color:var(--text);font-size:15px}.help{color:var(--muted);font-size:12px;margin-top:5px}.auto,.confirm{grid-column:1/-1;background:var(--soft);border:1px solid #f0d99a;border-radius:11px;padding:13px;color:#694b00}.auto strong{display:block;margin-bottom:4px}.confirm label{display:flex;align-items:flex-start;gap:10px;margin:0}.confirm input{margin-top:3px}.btn{display:inline-flex;padding:9px 13px;border:1px solid var(--line);border-radius:9px;background:#fff;color:var(--text);font-weight:700;text-decoration:none;cursor:pointer}.btn.primary{background:var(--primary);border-color:var(--primary);color:#fff}.receiver-fields{margin:0;padding:14px;border:1px solid var(--line);border-radius:10px}.receiver-fields[hidden]{display:none}.receiver-fields legend{font-weight:700;padding:0 5px}.error{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3;padding:10px;border-radius:9px;margin-top:12px}@media(max-width:720px){.grid{grid-template-columns:1fr}.full,.auto,.confirm{grid-column:auto}}
</style>
<script src="assets/js/horas-24.js?v=<?= filemtime(__DIR__.'/assets/js/horas-24.js') ?>" defer></script>
</head>
<body>
<?php if (!$embed) require_once __DIR__ . '/sidebar.php'; ?>

<div class="wrap">
  <div class="head">
    <div><h1 style="margin:0;font-size:1.25rem"><?= $id > 0 ? 'Editar' : 'Nueva' ?> acta de entrega de vehiculo</h1><div class="help">Selecciona el vehículo, la persona que lo recibe y la hora de entrega.</div></div>
    <?php if ($embed): ?><button class="btn" type="button" onclick="window.parent.postMessage({type:'acta.close'},'*')">Cerrar</button><?php else: ?><button class="btn" type="button" onclick="if(window.history.length>1){window.history.back();}else{window.location.href='accidente_vista_tabs.php?accidente_id=<?= (int) $accidenteId ?>&tab=documentos&subtab=actas';}">← Volver atrás</button><?php endif; ?>
  </div>
  <?php foreach ($errors as $error): ?><div class="error"><?= h($error) ?></div><?php endforeach; ?>
  <form method="post" class="grid">
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="accidente_id" value="<?= $accidenteId ?>">
    <input type="hidden" name="diligencia_id" value="<?= (int) $diligenciaId ?>"><input type="hidden" name="embed" value="<?= $embed ? 1 : 0 ?>">
    <div class="full">
      <label for="vehicle">Placa de rodaje del vehiculo</label>
      <select id="vehicle" name="involucrado_vehiculo_id" required>
        <option value="">Seleccionar...</option>
        <?php foreach ($ctx['vehicles'] as $vehicle): ?><option value="<?= (int) $vehicle['id'] ?>" data-has-owner="<?= !empty($vehicle['tiene_propietario']) ? '1' : '0' ?>" data-receptores="<?= h(json_encode($vehicle['receptores'], JSON_UNESCAPED_UNICODE)) ?>" <?= (string) $data['involucrado_vehiculo_id'] === (string) $vehicle['id'] ? 'selected' : '' ?>><?= h($vehicle['orden_participacion'] . ' - ' . $vehicle['placa'] . (!empty($vehicle['clase']) ? ' - ' . $vehicle['clase'] : '') . (!empty($vehicle['color']) ? ' - ' . $vehicle['color'] : '')) ?></option><?php endforeach; ?>
      </select>
      <div class="help">Los combinados vehiculares aparecen con ambas placas separadas por /.</div>
    </div>
    <div class="full"><label for="start">Hora de entrega</label><input id="start" type="time" name="hora_inicio" value="<?= h($data['hora_inicio']) ?>" required></div>
    <div class="full">
      <label for="receptor-tipo">¿Quién recibe el vehículo?</label>
      <select id="receptor-tipo" name="receptor_tipo" required>
        <option value="propietario" <?= $data['receptor_tipo'] === 'propietario' ? 'selected' : '' ?>>Propietario / representante legal</option>
        <option value="conductor" <?= $data['receptor_tipo'] === 'conductor' ? 'selected' : '' ?>>Conductor</option>
        <option value="otra" <?= $data['receptor_tipo'] === 'otra' ? 'selected' : '' ?>>Otra persona</option>
      </select>
      <p id="receptor-info" class="help" role="status"></p>
    </div>
    <fieldset class="full receiver-fields" id="receptor-manual" <?= $data['receptor_tipo'] !== 'otra' ? 'hidden' : '' ?>>
      <legend>Persona que recoge el vehículo</legend>
      <div class="grid" style="margin-top:8px">
        <div class="full"><label for="receptor-nombre">Nombres y apellidos</label><input id="receptor-nombre" name="receptor_nombre" value="<?= h($data['receptor_nombre']) ?>" maxlength="255"></div>
        <div><label for="receptor-dni">DNI</label><input id="receptor-dni" name="receptor_dni" value="<?= h($data['receptor_dni']) ?>" inputmode="numeric" pattern="[0-9]{8}" maxlength="8"></div>
        <div><label for="receptor-calidad">Parentesco o calidad en que recibe</label><input id="receptor-calidad" name="receptor_calidad" value="<?= h($data['receptor_calidad']) ?>" maxlength="255" placeholder="Ej.: hijo, cónyuge, apoderado"></div>
        <div class="full"><label for="receptor-domicilio">Domicilio (opcional)</label><input id="receptor-domicilio" name="receptor_domicilio" value="<?= h($data['receptor_domicilio']) ?>" maxlength="500"></div>
      </div>
    </fieldset>
    <div class="full"><label for="entrega-anexos">Elementos y documentos que se entregan (opcional)</label><textarea id="entrega-anexos" name="observaciones" rows="3" maxlength="5000" style="width:100%;box-sizing:border-box;padding:12px;border:1px solid #d6dfed;border-radius:10px;font:inherit" placeholder="Ej.: una (01) llave de contacto y una (01) tarjeta de identificación vehicular"><?= h($data['observaciones']) ?></textarea><p class="help">Indica las cantidades y los elementos entregados. Se incluirán al final del párrafo de entrega.</p></div>
    <div class="auto"><strong>Datos del acta</strong>La persona que recibe y la calidad indicada aparecerán en el acta. Se conservarán los datos del propietario y conductor registrados. La hora de culminación se calcula a los 20 minutos.</div>
    <div class="full actions"><span class="help">Caso #<?= $accidenteId ?></span><button class="btn primary" type="submit">Guardar acta</button></div>
  </form>
</div>
<script>
(() => {
 const vehicle=document.getElementById('vehicle'), mode=document.getElementById('receptor-tipo'), manual=document.getElementById('receptor-manual'), info=document.getElementById('receptor-info');
 const preserveInitial=<?= ($id > 0 || $_SERVER['REQUEST_METHOD'] === 'POST') ? 'true' : 'false' ?>;
 function update(changeDefault=false){
  let people={};try{people=JSON.parse(vehicle.selectedOptions[0]?.dataset.receptores || '{}');}catch{}
  for(const option of mode.options) option.disabled=option.value!=='otra'&&(!people[option.value]||people[option.value].fallecido);
  if(changeDefault){mode.value=people.propietario&&!people.propietario.fallecido?'propietario':people.conductor&&!people.conductor.fallecido?'conductor':'otra';}
  const isOther=mode.value==='otra';manual.hidden=!isOther;manual.disabled=!isOther;
  for(const input of manual.querySelectorAll('input')) input.required=isOther&&input.name!=='receptor_domicilio';
  const person=people[mode.value];
  info.textContent=!vehicle.value?'Selecciona el vehículo para consultar propietario y conductor.':isOther?'Ingresa los datos de quien recoge el vehículo y la calidad o parentesco en que lo hace.':person?.fallecido?'Esta persona figura como fallecida. Selecciona otra persona.':person?`${person.nombre} · ${person.tipo_documento} ${person.numero_documento} · ${person.calidad}`:'No hay una persona registrada para esta opción.';
 }
 vehicle.addEventListener('change',()=>update(true));mode.addEventListener('change',()=>update(false));update(!preserveInitial);
})();
</script>
</body>
</html>
