<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/db.php';
require __DIR__ . '/google_calendar.php';

use App\Repositories\CitacionRepository;
use App\Services\CitacionService;
use App\Support\CalendarAccess;

header('Content-Type: text/html; charset=utf-8');

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$citacionRepository = new CitacionRepository($pdo);
$service = new CitacionService($citacionRepository);
$calendarOwner = CalendarAccess::ownsConnectedCalendar();
$accidenteId = (int) ($_GET['accidente_id'] ?? 0);
$embed = (int) ($_GET['embed'] ?? $_POST['embed'] ?? 0) === 1;
$returnTo = trim((string) ($_GET['return_to'] ?? $_POST['return_to'] ?? ''));
$diligenciaId = (int) ($_POST['diligencia_id'] ?? $_GET['diligencia_id'] ?? 0);
if ($returnTo === '') {
    $returnTo = 'accidente_vista_tabs.php?accidente_id=' . $accidenteId . '&tab=participantes';
}
$returnLabel = str_contains($returnTo, 'diligenciapendiente_ver.php') ? 'Volver a la diligencia pendiente' : 'Volver a Participantes';
$downloadReturnLabel = str_contains($returnTo, 'diligenciapendiente_ver.php') ? 'Descargar Word y volver a la diligencia' : 'Descargar Word y volver a Participantes';
if ($accidenteId <= 0) {
    http_response_code(400);
    exit('Falta accidente_id');
}

$ctx = $service->formContext($accidenteId);
$data = $service->defaultData();
$baseCitacionId = (int) ($_POST['base_citacion_id'] ?? $_GET['base_citacion_id'] ?? 0);
$baseCitacion = null;
if ($baseCitacionId > 0) {
    $baseCitacion = $citacionRepository->find($baseCitacionId);
    if (!$baseCitacion || (int) $baseCitacion['accidente_id'] !== $accidenteId) {
        http_response_code(404);
        exit('La citación no pertenece a este expediente.');
    }
    $data = $service->defaultData($baseCitacion);
    $data['en_calidad'] = '';
}
$error = '';
$success = '';
$newId = null;

if ($diligenciaId > 0) {
    try {
        \App\Support\DiligenciaDocumentLink::validate($pdo, $diligenciaId, $accidenteId);
    } catch (Throwable $e) {
        http_response_code(400);
        exit(h($e->getMessage()));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'persona' => $_POST['persona'] ?? '',
        'en_calidad' => $_POST['en_calidad'] ?? '',
        'fecha' => $_POST['fecha'] ?? '',
        'hora' => $_POST['hora'] ?? '',
        'lugar' => $_POST['lugar'] ?? '',
        'motivo' => $_POST['motivo'] ?? '',
        'orden_citacion' => $_POST['orden_citacion'] ?? 1,
        'oficio_id' => $_POST['oficio_id'] ?? '',
    ];

    if ($baseCitacion) {
        foreach (['fecha', 'hora', 'lugar', 'motivo', 'oficio_id'] as $field) {
            $data[$field] = $field === 'motivo' ? \App\Support\CitacionMotivo::texto($baseCitacion) : ($baseCitacion[$field] ?? '');
        }
    }
    try {
        $created = $service->create($accidenteId, $data);
        $newId = (int) $created['id'];
        $success = 'Citación registrada correctamente.';
        if ($calendarOwner) try {
            $calendarDetail = gc_crear_evento_citacion_detalle($service->calendarPayload($accidenteId, $newId, $created));
            $linkEvento = (string) ($calendarDetail['html_link'] ?? '');
            $service->updateCalendarSync($newId, [
                'event_id' => (string) ($calendarDetail['event_id'] ?? ''),
                'event_link' => $linkEvento !== '' ? $linkEvento : null,
                'sync_status' => 'sincronizado',
                'synced_at' => date('Y-m-d H:i:s'),
                'last_error' => null,
            ]);
            if ($linkEvento) {
                $success .= ' Evento creado en Google Calendar.';
            }
        } catch (Throwable $calendarError) {
            $service->updateCalendarSync($newId, [
                'event_id' => null,
                'event_link' => null,
                'sync_status' => 'error',
                'synced_at' => null,
                'last_error' => $calendarError->getMessage(),
            ]);
            $success .= ' (No se pudo crear el evento en Google Calendar: ' . $calendarError->getMessage() . ')';
        }
        if ($diligenciaId > 0) {
            \App\Support\DiligenciaDocumentLink::attach($pdo, $diligenciaId, $accidenteId, 'citacion', (int) $newId);
            \App\Support\DiligenciaDocumentLink::finish($diligenciaId, $embed);
        }
        if ($embed && (int) ($_GET['modal'] ?? $_POST['modal'] ?? 0) === 1) {
            echo '<!doctype html><html lang="es"><meta charset="utf-8"><p>Citación registrada correctamente.</p><script>window.parent.postMessage(' . json_encode(['type' => 'citacion.saved', 'id' => $newId], JSON_HEX_TAG | JSON_HEX_AMP) . ', window.location.origin);</script></html>';
            exit;
        }
        if ($baseCitacion) {
            header('Location: citacion_listar.php?accidente_id=' . $accidenteId . ($embed ? '&embed=1' : '') . '&return_to=' . urlencode($returnTo), true, 303);
            exit;
        }
        $data = $service->defaultData();
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$hoy = date('Y-m-d');
if (!$embed) {
    include __DIR__ . '/sidebar.php';
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Nueva Citación</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="style_mushu.css">
<style>
:root{--page:#f6f8fc;--card:#fff;--text:#0f172a;--muted:#64748b;--border:#d7deea;--primary:#1d4ed8;--ok:#166534;--danger:#b91c1c}
@media (prefers-color-scheme: dark){:root{--page:#0b1220;--card:#0f172a;--text:#e5e7eb;--muted:#94a3b8;--border:#23314d;--primary:#3b82f6;--ok:#bbf7d0;--danger:#fecaca}}
body{background:var(--page);color:var(--text)}.wrap{max-width:1020px;margin:24px auto;padding:0 12px}.card{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:16px}.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:10px}.c12{grid-column:span 12}.c6{grid-column:span 6}.c3{grid-column:span 3}.btn{padding:10px 14px;border-radius:10px;border:1px solid var(--border);background:var(--card);color:var(--text);font-weight:700;text-decoration:none;cursor:pointer}.btn.primary{background:var(--primary);color:#fff;border-color:transparent}.badge{display:inline-block;padding:3px 8px;border-radius:999px;background:rgba(29,78,216,.12);color:var(--primary);border:1px solid rgba(29,78,216,.18);font-size:11px}.ok{background:rgba(22,163,74,.12);color:var(--ok);padding:10px;border-radius:10px;margin:10px 0}.err{background:rgba(220,38,38,.12);color:var(--danger);padding:10px;border-radius:10px;margin:10px 0}.small{color:var(--muted);font-size:12px}.hstack{display:flex;align-items:center;gap:8px}label{font-weight:700;color:var(--muted);font-size:13px}input,select,textarea{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:12px;background:transparent;color:var(--text);box-sizing:border-box}textarea{min-height:110px;resize:vertical}.actions{display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;margin-top:16px}body.is-embed{background:transparent}.is-embed .wrap{max-width:none;margin:0;padding:12px}.is-embed h1{font-size:22px}.is-embed .card{padding:14px}@media(max-width:820px){.c6,.c3{grid-column:span 12}}

@media(max-width:760px){
  .citation-create-page .wrap{margin:10px auto;padding:0 10px}
  .citation-create-page .wrap>h1{display:block!important;font-size:21px;margin-bottom:4px!important}
  .citation-create-page #frmCitacion{padding:12px;border-radius:12px;margin-top:10px}
  .citation-create-page #frmCitacion>.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px 10px!important}
  .citation-create-page #frmCitacion>.grid>.c12,.citation-create-page #frmCitacion>.grid>.c6{grid-column:1/-1!important}
  .citation-create-page #frmCitacion>.grid>.c3{grid-column:span 1!important}
  .citation-create-page #frmCitacion label{display:block;font-size:12px;line-height:1.3;margin-bottom:4px;color:var(--text)}
  .citation-create-page #frmCitacion input,.citation-create-page #frmCitacion select{height:44px!important;min-height:44px!important;border-radius:9px;padding:8px 10px!important;font-size:16px;min-width:0;max-width:100%}
  .citation-create-page #frmCitacion select{padding-right:30px!important}
  .citation-create-page .wrap>.actions{gap:6px!important;margin-top:10px}
  .citation-create-page .wrap>.actions>.btn{font-size:12px;padding:8px;min-height:44px}
  .citation-create-page .hstack{gap:6px}
  .citation-create-page .hstack>.btn{flex:none;min-width:44px;min-height:44px;padding:8px}
  .citation-create-page .citation-calendar{margin-top:10px!important;padding:12px}
  .citation-create-page .citation-calendar>summary{cursor:pointer;font-size:13px;font-weight:700;min-height:24px}
  .citation-create-page .citation-calendar iframe{height:360px!important}
}
</style>
<script src="assets/js/horas-24.js?v=<?= filemtime(__DIR__.'/assets/js/horas-24.js') ?>" defer></script>
</head>
<body class="citation-create-page <?= $embed ? 'is-embed' : '' ?>">
<div class="wrap">
  <h1 style="margin:0 0 10px">Citación <span class="badge">Nueva</span></h1>
  <div class="small">Accidente ID: <?= (int) $accidenteId ?></div>

  <div class="actions">
    <?php if (str_contains($returnTo, 'diligenciapendiente_ver.php')): ?>
      <a class="btn primary" href="<?= h($returnTo) ?>">Volver a la diligencia pendiente</a>
    <?php endif; ?>
    <?php if (!str_contains($returnTo, 'diligenciapendiente_ver.php')): ?>
      <a class="btn" href="<?= h($returnTo) ?>">&larr; Volver atr&aacute;s</a>
    <?php endif; ?>
    <a class="btn" href="citacion_listar.php?accidente_id=<?= (int) $accidenteId ?>&return_to=<?= urlencode($returnTo) ?>">Ver citaciones</a>
    <button class="btn primary" type="submit" form="frmCitacion">Guardar citación</button>
  </div>

  <?php if ($error !== ''): ?><div class="err"><?= h($error) ?></div><?php endif; ?>
  <?php if ($success !== ''): ?><div class="ok"><?= h($success) ?><?php if ($newId): ?> - <a class="btn js-download-return" href="citacion_diligencia.php?citacion_id=<?= (int) $newId ?>" data-return-to="<?= h($returnTo) ?>"><?= h($downloadReturnLabel) ?></a><?php endif; ?></div><?php endif; ?>
  <?php if ($success !== '' && $newId && str_contains($returnTo, 'diligenciapendiente_ver.php')): ?>
    <div class="actions" style="justify-content:flex-start;margin-top:0;">
      <a class="btn primary" href="<?= h($returnTo) ?>">Volver a la diligencia pendiente</a>
    </div>
  <?php endif; ?>

  <form method="post" class="card" id="frmCitacion">
    <?php if ($embed): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
    <input type="hidden" name="diligencia_id" value="<?= (int) $diligenciaId ?>">
    <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
    <?php if ($baseCitacion): ?>
      <input type="hidden" name="base_citacion_id" value="<?= $baseCitacionId ?>">
      <p class="small">Agregar participante a la citación existente. Se conservarán su fecha, hora, lugar, motivo y oficio.</p>
    <?php endif; ?>
    <div class="grid">
      <div class="c12">
        <label>Persona a citar*</label>
        <select name="persona" required>
          <option value="">Selecciona</option>
          <?php foreach ($ctx['personas'] as $persona): ?>
            <?php
              $val = $persona['fuente'] . ':' . $persona['fuente_id'];
              $doc = trim(($persona['tipo_doc'] ?? '') . ' ' . ($persona['num_doc'] ?? ''));
              $txt = '[' . $persona['fuente'] . '] ' . trim((string) ($persona['nombre'] ?? '')) . ' - ' . ($persona['relacion'] ?? '');
              if ($doc !== '') $txt .= ' · ' . $doc;
              if (!empty($persona['extra'])) $txt .= ' · ' . $persona['extra'];
            ?>
            <option value="<?= h($val) ?>" <?= $data['persona'] === $val ? 'selected' : '' ?>><?= h($txt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="c6">
        <label>En calidad de*</label>
        <select name="en_calidad" required>
          <option value="">Selecciona</option>
          <?php foreach ($ctx['calidades'] as $calidad): ?>
            <option value="<?= h($calidad) ?>" <?= $data['en_calidad'] === $calidad ? 'selected' : '' ?>><?= h($service->calidadLabel((string) $calidad)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="c3"><label>Fecha*</label><input type="date" name="fecha" value="<?= h($data['fecha'] ?: $hoy) ?>" required></div>
      <div class="c3"><label>Hora*</label><input type="time" name="hora" value="<?= h($data['hora'] ?: '09:00') ?>" required></div>

      <div class="c12">
        <label>Lugar*</label>
        <div class="hstack">
          <select id="lugar_sel" style="flex:1;">
            <option value="">Selecciona</option>
            <option value="Carretera Panamericana Norte Km. 42 (alt. Garita control SUNAT)-Santa Rosa- sede UIAT NORTE">Carretera Panamericana Norte Km. 42 (alt. Garita control SUNAT)-Santa Rosa- sede UIAT NORTE</option>
            <option value="Lugar de los hechos">Lugar de los hechos</option>
          </select>
          <button type="button" id="btnLugarOtro" class="btn">＋</button>
        </div>
        <input id="lugar_otro" type="text" placeholder="Escribe el lugar..." style="display:none; margin-top:8px;">
        <input type="hidden" name="lugar" id="lugar_final" value="<?= h($data['lugar']) ?>">
      </div>

      <div class="c12">
        <label>Motivo*</label>
        <div class="hstack">
          <select id="motivo_sel" style="flex:1;">
            <option value="">Selecciona</option>
            <option value="Rendir manifestación">Rendir manifestación</option>
            <option value="Visualización de video">Visualización de video</option>
            <option value="Imposición de PIT">Imposición de PIT</option>
            <option value="Diligencia DIRCRI">Diligencia DIRCRI</option>
            <option value="Entrega vehiculo">Entrega vehiculo</option>
            <option value="Entrega enseres">Entrega enseres</option>
            <option value="Entrega documentos">Entrega documentos</option>
          </select>
          <button type="button" id="btnMotivoOtro" class="btn">＋</button>
        </div>
        <textarea id="motivo_otro" rows="4" placeholder="Escribe el motivo..." style="display:none; margin-top:8px;"></textarea>
        <input type="hidden" name="motivo" id="motivo_final" value="<?= h($data['motivo']) ?>">
      </div>
    </div>
  </form>

  <?php if ($calendarOwner): ?>
  <details class="card citation-calendar" open style="margin-top:16px;">
    <summary>Calendario de turnos</summary>
    <p class="small">Aquí puedes ver tus días de servicio y franco.</p>
    <div style="border-radius:12px;overflow:hidden;">
      <iframe src="https://calendar.google.com/calendar/embed?height=600&wkst=1&ctz=America%2FLima&showPrint=0&src=YTg4ZTg1MjI3NDkwZDZhMzJlNDcyMzIwMDZjMDYxZjljMDYyNmIzMmM2M2E1ZmQ2NWRkMGVlNGVkNTFlNTYwZUBncm91cC5jYWxlbmRhci5nb29nbGUuY29t&src=MjUzNmFiZGUzMWY3YjA5ZmNhMDBhMGQ4NjEwZTY0ZDM3MWMwNDBmMGQ4ZWU0YTlhZTdlMWJhMmZhY2RiNjFkYUBncm91cC5jYWxlbmRhci5nb29nbGUuY29t&src=N250Ym05aGFibG00am0wbGJpMXN2Mm83YTRAZ3JvdXAuY2FsZW5kYXIuZ29vZ2xlLmNvbQ&color=%2333b679&color=%23d50000&color=%23009688" style="border:solid 1px #777;width:100%;height:600px;" frameborder="0" scrolling="no"></iframe>
    </div>
  </details>
  <?php endif; ?>
</div>
<script>
(function(){
  const calendarPanel = document.querySelector('.citation-calendar');
  if (calendarPanel) {
    const mobile = window.matchMedia('(max-width:760px)');
    const syncCalendar = () => calendarPanel.open = !mobile.matches;
    syncCalendar();
    mobile.addEventListener('change', syncCalendar);
  }
  const form = document.getElementById('frmCitacion');
  const lugarSel = document.getElementById('lugar_sel');
  const lugarOtro = document.getElementById('lugar_otro');
  const lugarFinal = document.getElementById('lugar_final');
  const btnLugar = document.getElementById('btnLugarOtro');
  const motivoSel = document.getElementById('motivo_sel');
  const motivoOtro = document.getElementById('motivo_otro');
  const motivoFinal = document.getElementById('motivo_final');
  const btnMotivo = document.getElementById('btnMotivoOtro');
  const downloadReturn = document.querySelector('.js-download-return');
  let usandoLugarCustom = false;
  let usandoMotivoCustom = false;

  if (downloadReturn) {
    downloadReturn.addEventListener('click', (event) => {
      event.preventDefault();
      const downloadFrame = document.createElement('iframe');
      downloadFrame.hidden = true;
      downloadFrame.src = downloadReturn.href;
      document.body.appendChild(downloadFrame);
      window.setTimeout(() => {
        window.location.href = downloadReturn.dataset.returnTo;
      }, 900);
    });
  }

  function initPreset(select, other, hidden, toggleBtn, setFlag) {
    const preset = (hidden.value || '').trim();
    if (!preset) return;
    let found = false;
    for (const opt of select.options) { if (opt.value === preset) { found = true; break; } }
    if (found) {
      select.value = preset;
    } else {
      setFlag(true);
      other.style.display = select.tagName === 'TEXTAREA' ? 'block' : 'block';
      select.style.display = 'none';
      toggleBtn.textContent = '✕';
      other.value = preset;
    }
  }

  initPreset(lugarSel, lugarOtro, lugarFinal, btnLugar, (v)=> usandoLugarCustom = v);
  initPreset(motivoSel, motivoOtro, motivoFinal, btnMotivo, (v)=> usandoMotivoCustom = v);
  <?php if ($baseCitacion): ?>
  [lugarSel, motivoSel, btnLugar, btnMotivo].forEach(control => control.disabled = true);
  [lugarOtro, motivoOtro, ...document.querySelectorAll('[name="fecha"], [name="hora"], [name="oficio_id"]')].forEach(control => control.readOnly = true);
  <?php endif; ?>

  btnLugar.addEventListener('click', ()=>{
    usandoLugarCustom = !usandoLugarCustom;
    lugarOtro.style.display = usandoLugarCustom ? 'block' : 'none';
    lugarSel.style.display = usandoLugarCustom ? 'none' : 'block';
    btnLugar.textContent = usandoLugarCustom ? '✕' : '＋';
    if (usandoLugarCustom && lugarSel.value) lugarOtro.value = lugarSel.value;
  });

  btnMotivo.addEventListener('click', ()=>{
    usandoMotivoCustom = !usandoMotivoCustom;
    motivoOtro.style.display = usandoMotivoCustom ? 'block' : 'none';
    motivoSel.style.display = usandoMotivoCustom ? 'none' : 'block';
    btnMotivo.textContent = usandoMotivoCustom ? '✕' : '＋';
    if (usandoMotivoCustom && motivoSel.value) motivoOtro.value = motivoSel.value;
  });

  form.addEventListener('submit', (event)=>{
    lugarFinal.value = (usandoLugarCustom ? lugarOtro.value : lugarSel.value).trim();
    motivoFinal.value = (usandoMotivoCustom ? motivoOtro.value : motivoSel.value).trim();
    if (!lugarFinal.value) {
      event.preventDefault();
      alert('Indica el lugar.');
      return;
    }
    if (!motivoFinal.value) {
      event.preventDefault();
      alert('Indica el motivo.');
    }
  });
})();
</script>
</body>
</html>
