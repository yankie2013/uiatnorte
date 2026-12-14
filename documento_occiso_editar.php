<?php
require __DIR__.'/auth.php';
require_login();
require __DIR__.'/db.php';
if (\App\Support\CaseParticipantEmbed::active()) {
    $modalCase=(int)($_GET['accidente_id']??$_POST['accidente_id']??0);
    if($modalCase>0)\App\Support\Access::requireEdit($modalCase);
    if($_SERVER['REQUEST_METHOD']==='POST')\App\Support\Access::checkCsrf();
}


use App\Repositories\DocumentoOccisoRepository;
use App\Services\DocumentoOccisoService;

header('Content-Type: text/html; charset=utf-8');

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function g($k,$d=null){ return isset($_GET[$k])?trim($_GET[$k]):$d; }

$service = new DocumentoOccisoService(new DocumentoOccisoRepository($pdo));
$id = (int)g('id',0);
$embed = (int)g('embed',0);
$return_to = g('return_to','');
$section = trim((string)($_POST['section'] ?? g('section', '')));
$validSections = ['levantamiento', 'protocolo', 'epicrisis', 'pericial'];
if (!in_array($section, $validSections, true)) {
  $section = '';
}
if($id<=0){ die('ID invalido'); }

$it = $service->detalle($id);
if(!$it){ die('No encontrado'); }

$sectionAction = $section !== '' ? \App\Support\OccisoSections::action($it, $section) : 'Editar registro de occiso';
$ok = false;
$err = '';
if($_SERVER['REQUEST_METHOD']==='POST'){
  try {
    $service->actualizar($id, array_replace($_POST, ['section'=>$section]));
    \App\Support\CaseParticipantEmbed::saved();
    $ok = true;
    $it = $service->detalle($id) ?? $it;
  } catch (Throwable $e) {
    $err = $e->getMessage();
    $it = $service->mergeOld($it, $_POST);
  }
}

$persona_lbl = trim(($it['nombres']??'').' '.($it['apellido_paterno']??'').' '.($it['apellido_materno']??''));
if($persona_lbl==='') $persona_lbl = 'ID '.$it['persona_id'];
$acc_lbl = trim(implode(' · ', array_filter([
  $it['registro_sidpol']??'',
  (!empty($it['fecha_accidente']) ? date('Y-m-d',strtotime($it['fecha_accidente'])) : 's/f'),
  \App\Support\AccidentPlace::fromRecord($it, 'lugar_accidente')
])));
if($acc_lbl==='') $acc_lbl = '#'.$it['accidente_id'];
?><!doctype html>
<html lang="es" data-theme="auto">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Documento Occiso — Editar #<?= (int)$id ?></title>
<style>
/* =========== Theming (Claro / Oscuro) =========== */
:root{
  --bg:#f6f7fb; --card:#fff; --text:#111; --muted:#5b6471;
  --bd:#e6e8ee; --primary:#2563eb; --primary-ink:#fff; --shadow:0 10px 24px rgba(17,24,39,.08);
}
@media (prefers-color-scheme: dark){
  :root{ --bg:#0f1115; --card:#141821; --text:#eef2ff; --muted:#a3adc2;
         --bd:#2a3040; --primary:#5b8cff; --primary-ink:#0b1020; --shadow:0 12px 28px rgba(0,0,0,.45); }
}
:root[data-theme="light"]{ --bg:#f6f7fb; --card:#fff; --text:#111; --muted:#5b6471; --bd:#e6e8ee; --primary:#2563eb; --primary-ink:#fff; --shadow:0 10px 24px rgba(17,24,39,.08); }
:root[data-theme="dark"] { --bg:#0f1115; --card:#141821; --text:#eef2ff; --muted:#a3adc2; --bd:#2a3040; --primary:#5b8cff; --primary-ink:#0b1020; --shadow:0 12px 28px rgba(0,0,0,.45); }

/* Layout */
*{box-sizing:border-box}
body{margin:0; font:13px/1.35 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif; background:var(--bg); color:var(--text);}
.wrap{max-width:1200px; margin:14px auto; padding:0 10px;}
.topbar{display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:12px;}
h2{margin:0; font-size:18px; font-weight:800; letter-spacing:.2px}
.theme{display:flex; align-items:center; gap:8px;}
.theme button{border:1px solid var(--bd); background:var(--card); color:var(--text); border-radius:10px; padding:6px 10px; font-weight:700; cursor:pointer; box-shadow:var(--shadow);}

/* Grid 2 col */
.cols{display:grid; grid-template-columns:1fr 1fr; gap:16px;}
@media (max-width: 900px){ .cols{grid-template-columns:1fr;} }

/* Card */
.card{background:var(--card); border:1px solid var(--bd); border-radius:16px; box-shadow:var(--shadow); overflow:hidden; display:flex; flex-direction:column; min-width:0;}
.card-h{padding:10px 14px; font-size:12.5px; font-weight:800; letter-spacing:.3px; text-transform:uppercase; color:var(--muted); border-bottom:1px solid var(--bd); background:linear-gradient(180deg, rgba(255,255,255,.02), transparent);}
.card-b{ padding:14px; display:grid; gap:12px; }

/* Grids internos */
.g2{display:grid; grid-template-columns:1fr 1fr; gap:12px;}
.g3{display:grid; grid-template-columns:repeat(3,1fr); gap:12px;}
@media (max-width: 640px){ .g2,.g3{grid-template-columns:1fr;} }

/* Inputs compactos */
label{display:block; font-size:11px; font-weight:700; color:var(--muted); margin:2px 1px 4px;}
input,select,textarea{width:100%; border:1px solid var(--bd); background:transparent; color:var(--text); border-radius:8px; padding:6px 8px; font-size:12px; outline:none; transition: box-shadow .15s ease, border-color .15s ease;}
textarea{ min-height:80px; resize:vertical; line-height:1.35; }
input:focus,select:focus,textarea:focus{ border-color:var(--primary); box-shadow: 0 0 0 2px color-mix(in srgb, var(--primary) 25%, transparent); }

/* Alertas y acciones */
.alert{padding:10px 12px; border-radius:12px; margin-bottom:12px; font-size:12.5px; border:1px solid var(--bd);}
.alert.ok{ background: color-mix(in srgb, var(--primary) 14%, transparent); border-color: color-mix(in srgb, var(--primary) 35%, var(--bd)); }
.alert.err{ background: color-mix(in srgb, crimson 12%, transparent); border-color: color-mix(in srgb, crimson 40%, var(--bd)); }
.actions{display:flex; justify-content:flex-end; gap:10px; margin-top:12px;}
.btn{ border:1px solid var(--bd); background:var(--card); color:var(--text); padding:10px 14px; border-radius:12px; font-weight:800; cursor:pointer; }
.btn.primary{ background:var(--primary); color:var(--primary-ink); border-color:transparent; }
.btn:hover{ filter:brightness(1.03); }

/* —— Multi-input compacto ( + en última fila, × en llenos ) —— */
.multi { display:grid; gap:8px; }
.multi .rows { display:grid; gap:8px; }
.multi .row { display:grid; grid-template-columns:1fr auto; gap:8px; }
.multi .row input{ width:100%; border:1px solid var(--bd); background:transparent; color:var(--text); border-radius:8px; padding:6px 8px; font-size:12px; }
.multi .ctrls{ display:flex; gap:6px; align-items:center; }
.multi .btn-mini{ border:1px solid var(--bd); background:var(--card); color:var(--text); border-radius:8px; padding:4px 10px; font-weight:800; cursor:pointer; line-height:1; }
.multi .btn-mini.add{ border-style:dashed; }
.multi .btn-mini.remove{ border-style:solid; }
.occiso-tabbar{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px;padding:8px;border:1px solid var(--bd);border-radius:14px;background:color-mix(in srgb,var(--card) 88%,var(--primary) 12%);}
.occiso-tab{border:1px solid var(--bd);background:var(--card);color:var(--text);border-radius:8px;padding:8px 12px;font-weight:900;font-size:12px;cursor:pointer;box-shadow:var(--shadow);}
.occiso-tab.is-active{border-color:var(--primary);background:var(--primary);color:var(--primary-ink);}
.occiso-tabpanels{display:grid;gap:12px;}
.occiso-tab-panel[hidden]{display:none;}
.occiso-tab-panel .card{box-shadow:var(--shadow);}
</style>
<?php require __DIR__.'/partials/participant_document_form_assets.php'; ?>
</head>
<body>
<?php if(!\App\Support\CaseParticipantEmbed::active())require_once __DIR__ . '/sidebar.php'; ?>

<div class="wrap">
  <div class="topbar">
    <h2>Documento Occiso — Editar <span style="opacity:.6">#<?= (int)$id ?></span></h2>
  </div>

  <?php if($ok): ?>
    <div class="alert ok">Cambios guardados.</div>
    <script>try{window.parent&&window.parent.postMessage({type:'occiso.updated'},'*');}catch(e){}</script>
  <?php elseif($err): ?>
    <div class="alert err"><b>Error:</b> <?=h($err)?></div>
  <?php endif; ?>

 <form method="post" autocomplete="off">
  <input type="hidden" name="section" value="<?=h($section)?>">
  <?php if ($section !== ''): ?>
    <div class="occiso-form-intro"><h2><?=h($sectionAction)?></h2><p>Completa los datos disponibles. Puedes guardar y continuar después; las demás secciones conservan sus datos.</p></div>
  <?php endif; ?>

  <?php if (!$embed): ?>
  <!-- Relaciones arriba, ancho completo (solo lectura, igual estilo) -->
  <div class="card" style="margin-bottom:16px;">
    <div class="card-h">Relaciones</div>
    <div class="card-b">
      <div class="g2">
        <div>
          <label>Persona</label>
          <input type="text" value="<?=h($persona_lbl)?>" readonly>
        </div>
        <div>
          <label>Accidente</label>
          <input type="text" value="<?=h($acc_lbl)?>" readonly>
        </div>
      </div>
    </div>
  </div>

  <?php endif; ?>

  <!-- Resto en dos columnas -->
  <div class="cols">
    <!-- Columna izquierda: Levantamiento + Pericial -->
    <div class="col">
      <div class="card">
        <div class="card-h">Levantamiento</div>
        <div class="card-b">
          <div class="g3">
            <div><label>Fecha</label><input type="date" name="fecha_levantamiento" value="<?=h($it['fecha_levantamiento']??'')?>"></div>
            <div><label>Hora</label><input type="text" data-time24 inputmode="numeric" placeholder="HH:MM" maxlength="8" pattern="([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?" title="Hora en formato de 24 horas, por ejemplo 09:30 o 21:30" name="hora_levantamiento" value="<?=h($it['hora_levantamiento']??'')?>"></div>
            <div><label>Lugar</label><input type="text" name="lugar_levantamiento" value="<?=h($it['lugar_levantamiento']??'')?>" maxlength="255"></div>
          </div>
          <div class="g2">
            <div><label>Posición del cuerpo</label><input type="text" name="posicion_cuerpo_levantamiento" value="<?=h($it['posicion_cuerpo_levantamiento']??'')?>" maxlength="255"></div>
            <div><label>Presuntivo</label><input type="text" name="presuntivo_levantamiento" value="<?=h($it['presuntivo_levantamiento']??'')?>" maxlength="255"></div>
          </div>
          <!-- Legista / CMP -->
          <div class="g2">
            <div><label>Legista</label><input type="text" name="legista_levantamiento" value="<?=h($it['legista_levantamiento']??'')?>" maxlength="255"></div>
            <div><label>CMP del legista</label><input type="text" name="cmp_legista" value="<?=h($it['cmp_legista']??'')?>" maxlength="20"></div>
          </div>
          <!-- Observaciones y Lesiones (MultiInput) -->
          <div>
            <label>Observaciones</label>
            <div class="multi" data-name="observaciones_levantamiento">
              <div class="rows"></div>
              <textarea name="observaciones_levantamiento" hidden><?=h($it['observaciones_levantamiento']??'')?></textarea>
            </div>
          </div>
          <div>
            <label>Lesiones</label>
            <div class="multi" data-name="lesiones_levantamiento" data-lesion-editor>
              <div class="rows"></div>
              <textarea name="lesiones_levantamiento" hidden><?=h($it['lesiones_levantamiento']??'')?></textarea>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-h">Pericial</div>
        <div class="card-b">
          <div class="g3">
            <div><label>N° pericial</label><input type="text" name="numero_pericial" value="<?=h($it['numero_pericial']??'')?>" maxlength="50"></div>
            <div><label>Fecha</label><input type="date" name="fecha_pericial" value="<?=h($it['fecha_pericial']??'')?>"></div>
            <div><label>Hora</label><input type="text" data-time24 inputmode="numeric" placeholder="HH:MM" maxlength="8" pattern="([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?" title="Hora en formato de 24 horas, por ejemplo 09:30 o 21:30" name="hora_pericial" value="<?=h($it['hora_pericial']??'')?>"></div>
          </div>
          <div>
            <label>Observaciones</label>
            <div class="multi" data-name="observaciones_pericial">
              <div class="rows"></div>
              <textarea name="observaciones_pericial" hidden><?=h($it['observaciones_pericial']??'')?></textarea>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Columna derecha: Protocolo + Epicrisis -->
    <div class="col">
      <div class="card">
        <div class="card-h">Protocolo de necropsia</div>
        <div class="card-b">
          <div class="g3">
            <div><label>N° protocolo</label><input type="text" name="numero_protocolo" value="<?=h($it['numero_protocolo']??'')?>" maxlength="50"></div>
            <div><label>Fecha</label><input type="date" name="fecha_protocolo" value="<?=h($it['fecha_protocolo']??'')?>"></div>
            <div><label>Hora</label><input type="text" data-time24 inputmode="numeric" placeholder="HH:MM" maxlength="8" pattern="([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?" title="Hora en formato de 24 horas, por ejemplo 09:30 o 21:30" name="hora_protocolo" value="<?=h($it['hora_protocolo']??'')?>"></div>
          </div>
          <div class="g3">
            <div><label>Presuntivo</label><input type="text" name="presuntivo_protocolo" value="<?=h($it['presuntivo_protocolo']??'')?>" maxlength="255"></div>
            <div><label>Toxicológico</label><input type="text" name="toxicologico_protocolo" value="<?=h($it['toxicologico_protocolo']??'')?>" maxlength="255"></div>
          </div>
          <?php require __DIR__.'/partials/necropsia_dosaje_form.php'; ?>
          <?php if(trim((string)($it['dosaje_sin_muestra_protocolo']??''))!==''): ?><div><label>Dosaje anterior (sin muestra especificada)</label><textarea name="dosaje_sin_muestra_protocolo" rows="2"><?=h($it['dosaje_sin_muestra_protocolo'])?></textarea></div><?php endif; ?>

          <div>
            <label>Lesiones</label>
            <div class="multi" data-name="lesiones_protocolo" data-lesion-editor>
              <div class="rows"></div>
              <textarea name="lesiones_protocolo" hidden><?=h($it['lesiones_protocolo']??'')?></textarea>
            </div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-h">Epicrisis</div>
        <div class="card-b">
          <div class="g2">
            <div><label>Nosocomio</label><input type="text" name="nosocomio_epicrisis" value="<?=h($it['nosocomio_epicrisis']??'')?>" maxlength="255"></div>
            <div><label>N° Historia clínica</label><input type="text" name="numero_historia_epicrisis" value="<?=h($it['numero_historia_epicrisis']??'')?>" maxlength="50"></div>
            <div><label>Fecha de fallecimiento</label><input type="date" name="fecha_fallecimiento_epicrisis" value="<?=h($it['fecha_fallecimiento_epicrisis']??'')?>"></div>
            <div><label>Hora de alta o fallecimiento</label><input type="text" data-time24 inputmode="numeric" placeholder="HH:MM" maxlength="8" pattern="([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?" title="Hora en formato de 24 horas, por ejemplo 09:30 o 21:30" name="hora_alta_epicrisis" value="<?=h($it['hora_alta_epicrisis']??'')?>"></div>
          </div>
          <div>
            <label>Tratamiento</label>
            <div class="multi" data-name="tratamiento_epicrisis">
              <div class="rows"></div>
              <textarea name="tratamiento_epicrisis" hidden><?=h($it['tratamiento_epicrisis']??'')?></textarea>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="actions">
    <button type="submit" class="btn primary">Guardar <?=h($section !== '' ? mb_strtolower(\App\Support\OccisoSections::LABELS[$section]) : 'cambios')?></button>
    <?php if($return_to): ?>
      <a class="btn" href="<?=h($return_to)?>">Cerrar</a>
    <?php else: ?>
      <button type="button" class="btn" onclick="cerrar()">Cerrar</button>
    <?php endif; ?>
  </div>
</form>
</div>

<script>
const OCCISO_SECTION_LOCK = <?= json_encode($section, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

/* ===== MultiInput v2 ( + en última fila, × en llenos ) — mismo componente de “nuevo” ===== */
(function(){
  function makeRow(value=''){
    const row = document.createElement('div');
    row.className = 'row';
    row.innerHTML = `
      <input type="text" placeholder="Escribe aquí…" value="${value.replace(/"/g,'&quot;')}">
      <div class="ctrls"></div>
    `;
    return row;
  }

  function renderControls(container){
    const rows = Array.from(container.querySelectorAll('.row'));
    const lastIndex = rows.length - 1;

    rows.forEach((row, idx)=>{
      const input = row.querySelector('input');
      const ctrls = row.querySelector('.ctrls');
      ctrls.innerHTML = '';

      const val = input.value.trim();
      const isLast = idx === lastIndex;

      if (val !== '') {
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'btn-mini remove';
        rm.textContent = '×';
        rm.title = 'Quitar';
        rm.onclick = ()=>{
          row.remove();
          ensureAtLeastOne(container);
          renderControls(container);
          syncHidden(container);
        };
        ctrls.appendChild(rm);
      }

      if (isLast) {
        const add = document.createElement('button');
        add.type = 'button';
        add.className = 'btn-mini add';
        add.textContent = '+';
        add.title = 'Agregar';
        add.onclick = ()=>{
          const rowsBox = container.querySelector('.rows');
          rowsBox.appendChild(makeRow(''));
          renderControls(container);
        };
        ctrls.appendChild(add);
      }

      input.oninput = ()=>{ renderControls(container); };
      input.onkeydown = (event) => {
        if (event.key !== 'Tab' || event.shiftKey) return;
        if (!isLast) return;
        if (input.value.trim() === '') return;

        event.preventDefault();
        const rowsBox = container.querySelector('.rows');
        rowsBox.appendChild(makeRow(''));
        renderControls(container);
      };
    });
  }

  function ensureAtLeastOne(container){
    const rows = container.querySelector('.rows');
    if (!rows.querySelector('.row')) rows.appendChild(makeRow(''));
  }

  function syncHidden(container){
    const hidden = container.querySelector('textarea[hidden]');
    const values = Array.from(container.querySelectorAll('.row input'))
      .map(i=>i.value.trim()).filter(Boolean);
    hidden.value = values.join('\n');
  }

  document.querySelectorAll('.multi:not([data-lesion-editor])').forEach(m=>{
    const rowsBox = m.querySelector('.rows');
    const hidden  = m.querySelector('textarea[hidden]');

    // Inicial: usar el contenido del textarea hidden (con saltos de línea) para filas
    const initial = (hidden.value || '').split(/\r?\n/).map(s=>s.trim()).filter(Boolean);
    if (initial.length) initial.forEach(v=>rowsBox.appendChild(makeRow(v)));
    else rowsBox.appendChild(makeRow(''));

    renderControls(m);
    m.closest('form').addEventListener('submit', ()=>{ syncHidden(m); });
  });
})();

/* ===== Cerrar embebido ===== */
function cerrar(){
  try{ window.parent && window.parent.postMessage({type:'occiso.close'}, '*'); }catch(e){}
  if(<?=json_encode((bool)$return_to)?>){ location.href = <?=json_encode($return_to)?>; return; }
  if(history.length>1) history.back();
}
</script>
</body>
</html>
