<?php
require __DIR__.'/auth.php';
require_login();
require __DIR__.'/db.php';
if (\App\Support\Access::role()==='guardia') {
    $draftId=(int)($_POST['accidente_id']??$_GET['accidente_id']??0);
    $check=$pdo->prepare('SELECT rbac_guardia_draft(?)');$check->execute([$draftId]);
    if (!$check->fetchColumn()) { http_response_code(403); exit('Solo puedes agregar datos a tu registro de guardia antes de entregarlo y dentro de las primeras 12 horas.'); }
}


use App\Repositories\InvolucradoPersonaRepository;
use App\Services\InvolucradoPersonaService;

header('Content-Type: text/html; charset=utf-8');

function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
function ipost($k,$d=null){ return isset($_POST[$k]) ? trim($_POST[$k]) : $d; }
function iget($k,$d=null){ return isset($_GET[$k])  ? trim($_GET[$k])  : $d; }
function okjson($a){ header('Content-Type: application/json; charset=utf-8'); echo json_encode($a,JSON_UNESCAPED_UNICODE); exit; }
$guidedEmbed = \App\Support\Access::role()==='guardia' && (string)($_GET['guided_embed'] ?? $_POST['guided_embed'] ?? '')==='1';

function safe_return_to($value, $fallback){
  return \App\Support\RegistrationReturn::resolve((string) $value, $fallback);
}

$repo = new InvolucradoPersonaRepository($pdo);
$service = new InvolucradoPersonaService($repo);

if (iget('ajax')==='buscar_persona' && isset($_GET['dni'])) {
  try {
    $dni   = preg_replace('/\D/','',iget('dni',''));
    $accId = (int)iget('accidente_id',0);
    $persona = $service->buscarPersona($dni, $accId);
    okjson(['ok'=>!!$persona,'persona'=>$persona,'schema_ready'=>$repo->missingSnapshotColumns()===[]]);
  } catch (Throwable $e) {
    error_log('Error al buscar involucrado: '.$e->getMessage());
    http_response_code(500);
    okjson(['ok'=>false,'msg'=>'No se pudo consultar la persona. Revisa el registro de errores PHP del servidor.']);
  }
}
if (iget('ajax')==='persona_por_id' && isset($_GET['id'])) {
  try {
    $persona = $repo->personaBasicaById((int)iget('id',0));
    if ($persona && $accId=(int)iget('accidente_id',0)) {
      $fecha=$repo->accidenteFecha($accId);
      $persona['edad_calculada']=!empty($fecha) && !empty($persona['fecha_nacimiento']) && $fecha >= $persona['fecha_nacimiento']
        ? (new DateTime($persona['fecha_nacimiento']))->diff(new DateTime($fecha))->y
        : null;
    }
    okjson(['ok'=>!!$persona,'persona'=>$persona,'schema_ready'=>$repo->missingSnapshotColumns()===[]]);
  } catch (Throwable $e) {
    error_log('Error al cargar involucrado: '.$e->getMessage());
    http_response_code(500);
    okjson(['ok'=>false,'msg'=>'No se pudo cargar la persona. Revisa el registro de errores PHP del servidor.']);
  }
}

if (iget('ajax')==='crear_persona' && $_SERVER['REQUEST_METHOD']==='POST') {
  try{
    $persona = $service->crearPersona($_POST);
    okjson(['ok'=>true,'id'=>$persona['id'],'label'=>$persona['label'],'dup'=>$persona['dup']]);
  }catch(Throwable $e){
    okjson(['ok'=>false,'msg'=>$e->getMessage()]);
  }
}

if (iget('ajax')==='vehiculos_por_accidente' && isset($_GET['accidente_id'])) {
  $aid=(int)iget('accidente_id',0);
  okjson($repo->vehiculosPorAccidente($aid));
}

$accidentes = $repo->accidentes();
if (\App\Support\Access::role()==='guardia') $accidentes=array_values(array_filter($accidentes,static fn($a)=>(int)$a['id']===$draftId));
$accidente_id = (int)iget('accidente_id', ($accidentes[0]['id'] ?? 0));
$accidente_fecha = $accidente_id ? $repo->accidenteFecha($accidente_id) : null;
$return_to = safe_return_to(iget('return_to', ''), 'accidente_vista_tabs.php?accidente_id='.$accidente_id);
$roles = $repo->roles();
$lesiones = ['Ileso','Herido','Fallecido'];

$ok=''; $err='';
if ($_SERVER['REQUEST_METHOD']==='POST' && !isset($_GET['ajax'])) {
  try{
    $result = $service->registrar([
      'accidente_id' => (int)ipost('accidente_id',0),
      'persona_id' => (int)ipost('persona_id',0),
      'no_identificada' => ipost('no_identificada',''),
      'edad_aproximada' => ipost('edad_aproximada',''),
      'rol_id' => (int)ipost('rol_id',0),
      'vehiculo_id' => ipost('vehiculo_id','')==='' ? null : (int)ipost('vehiculo_id'),
      'lesion' => ipost('lesion','Ileso'),
      'detenido' => ipost('detenido',''),
      'ocupacion' => ipost('ocupacion',''),
      'nombres' => ipost('nombres',''),
      'apellido_paterno' => ipost('apellido_paterno',''),
      'apellido_materno' => ipost('apellido_materno',''),
      'num_doc' => ipost('num_doc',''),
      'sexo' => ipost('sexo',''),
      'fecha_nacimiento' => ipost('fecha_nacimiento',''),
      'nacionalidad' => ipost('nacionalidad',''),
      'departamento_nac' => ipost('departamento_nac',''),
      'provincia_nac' => ipost('provincia_nac',''),
      'distrito_nac' => ipost('distrito_nac',''),
      'nombre_padre' => ipost('nombre_padre',''),
      'nombre_madre' => ipost('nombre_madre',''),

      'observaciones' => ipost('observaciones',''),
      'next' => (int)ipost('next',0),
      'orden_persona' => strtoupper(trim(ipost('orden_persona',''))),
      'estado_civil' => ipost('estado_civil',''),
      'grado_instruccion' => ipost('grado_instruccion',''),
      'numero_hijos' => ipost('numero_hijos',''),
      'domicilio' => ipost('domicilio',''),
      'domicilio_departamento' => ipost('domicilio_departamento',''),
      'domicilio_provincia' => ipost('domicilio_provincia',''),
      'domicilio_distrito' => ipost('domicilio_distrito',''),
      'celular' => ipost('celular',''),
      'email' => ipost('email',''),
    ]);

    \App\Support\CaseParticipantEmbed::saved();
    $postReturnTo = safe_return_to(ipost('return_to', ''), 'accidente_vista_tabs.php?accidente_id='.$result['accidente_id']);
    if($result['next']===1 && !$guidedEmbed) header('Location: involucrados_personas_nuevo.php?ok=1&accidente_id='.$result['accidente_id'].($guidedEmbed?'&guided_embed=1':'').'&return_to='.urlencode($postReturnTo));
    else header('Location: '.$postReturnTo);
    exit;
  }catch(Throwable $e){
    $err='Error: '.$e->getMessage();
    $accidente_id = (int)ipost('accidente_id', $accidente_id);
    $accidente_fecha = $accidente_id ? $repo->accidenteFecha($accidente_id) : null;
    $return_to = safe_return_to(ipost('return_to', $return_to), 'accidente_vista_tabs.php?accidente_id='.$accidente_id);
  }
}

$ok = iget('ok','');
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Nuevo involucrado – Persona | UIAT Norte</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<style>
 :root{
  color-scheme: light dark;
  --bg-light:#f6f7fb; --bg-dark:#0b0f16;
  --card-light:rgba(255,255,255,.85); --card-dark:rgba(20,25,35,.8);
  --line-light:rgba(0,0,0,.08); --line-dark:rgba(255,255,255,.12);
  --ink-light:#1f2937; --ink-dark:#e2e8f0;
  --muted-light:#6b7280; --muted-dark:#9aa4b2;
  --brand:#4f8cff; --brand2:#9b7bff;
  --ok:#10b981; --danger:#ef4444;
  --radius:14px; --radius-lg:18px;
  --fs:13px; --fs-sm:11.5px;
  --input-h:32px;
  --shadow-light:0 8px 22px rgba(0,0,0,.08);
  --shadow-dark:0 8px 22px rgba(0,0,0,.45);
}
*{box-sizing:border-box}
body{
  margin:0; font:var(--fs)/1.45 "Inter",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial;
  color:var(--ink-dark); background:linear-gradient(135deg,var(--bg-dark),#111827);
}
@media (prefers-color-scheme: light){
  body{ color:var(--ink-light); background:linear-gradient(135deg,var(--bg-light),#e8ebf4); }
}
.wrap{ max-width:920px; margin:16px auto; padding:0 12px; }
.title{ font-size:20px; font-weight:800; margin:0 0 4px; background:linear-gradient(90deg,var(--brand),var(--brand2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; }
.subtitle{ color:var(--muted-dark); font-size:var(--fs-sm); margin-bottom:10px; }
.card{ background:var(--card-dark); border:1px solid var(--line-dark); border-radius:var(--radius-lg); padding:12px; margin-bottom:10px; }
@media(prefers-color-scheme:light){ .card{ background:var(--card-light); border:1px solid var(--line-light);} }
.grid-2{display:grid; gap:8px; grid-template-columns:1fr 1fr;}
.grid-3{display:grid; gap:8px; grid-template-columns:1fr 1fr 1fr;}
@media(max-width:860px){ .grid-2,.grid-3{grid-template-columns:1fr;} }
label{display:block; margin:0 0 3px 2px; font-size:var(--fs-sm); font-weight:700; color:var(--muted-dark);}
input,select,textarea{width:100%; height:var(--input-h); font-size:var(--fs); padding:6px 10px; border-radius:var(--radius); border:1px solid var(--line-dark); background:rgba(255,255,255,.04); color:inherit; outline:none;}
textarea{min-height:60px; resize:vertical}
.inline{display:flex; gap:6px; align-items:center}
.inline #dni{width:160px;max-width:100%;flex:0 1 160px;min-width:0}
.actions{display:flex; gap:8px; flex-wrap:wrap; justify-content:flex-end; margin-top:10px}
.btn{border:1px solid var(--line-dark); border-radius:var(--radius); cursor:pointer; padding:6px 12px; font-size:var(--fs-sm); font-weight:700; background:linear-gradient(180deg,rgba(255,255,255,.06),rgba(255,255,255,.02));}
.btn.primary{background:linear-gradient(180deg,var(--brand),#386bdf); color:#fff;}
.btn.safe{background:linear-gradient(180deg,var(--ok),#059669); color:#fff;}
.btn.mini{padding:4px 8px}
.ok{background:rgba(16,185,129,.12); border:1px solid rgba(16,185,129,.35); color:#10b981; padding:6px 10px; border-radius:var(--radius); margin-bottom:8px; font-weight:700;}
.err{background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.35); color:#ef4444; padding:6px 10px; border-radius:var(--radius); margin-bottom:8px; font-weight:700;}
/* Modal */
.modal-xl{position:fixed; inset:0; display:none; align-items:center; justify-content:center; background:rgba(0,0,0,.55); z-index:60; padding:14px;}
.modal-xl.show{display:flex;}
.modal-xl .box{width:min(100%,1000px); border-radius:var(--radius-lg); border:1px solid var(--line-dark); background:var(--card-dark);}
@media(prefers-color-scheme:light){ .modal-xl .box{background:var(--card-light); border:1px solid var(--line-light);} }
.modalbar{display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 12px; border-bottom:1px solid var(--line-dark); background:rgba(255,255,255,.04);}
.modalbar .ttl{font-weight:800; font-size:var(--fs);}
.modalbar .x{border:1px solid var(--line-dark); background:transparent; color:inherit; border-radius:10px; padding:4px 8px; cursor:pointer;}
.ifwrap{position:relative; height:min(76vh,760px);}
.ifwrap iframe{position:absolute; inset:0; width:100%; height:100%; border:0;}
</style>
<style>
body.guided-embed{background:#f3f8f6;color:#203f38;margin:0;padding:0!important;color-scheme:light;--brand:#1b6956;--brand2:#308b76;--muted-dark:#58736b;--line-dark:#ccded7}
.guided-embed .wrap{margin:0!important;max-width:none!important;padding:16px!important}
.guided-embed .topbar{display:none}
.guided-embed .title{font-size:22px;margin-bottom:6px}
.guided-embed .subtitle{font-size:12px;color:#58736b}
.guided-embed .card{background:linear-gradient(145deg,#fff,#f7fbf9);border:1px solid #cddfd7;border-top:4px solid #28775f;padding:20px;border-radius:18px;box-shadow:0 8px 24px #1b59400a}
.guided-embed .grid-3{gap:14px;margin-top:14px}
.guided-embed label{color:#46675d;font-size:12px;margin-bottom:6px}
.guided-embed input,.guided-embed select,.guided-embed textarea{background:#fff;border:1px solid #bfd5cb;border-radius:10px;min-height:38px;color:#203f38}
.guided-embed input[readonly]{background:#edf4f0;border-color:#dce7e1;color:#365b4e}
.guided-embed input:focus,.guided-embed select:focus,.guided-embed textarea:focus{border-color:#2b8569;box-shadow:0 0 0 3px #2b85691a}
.guided-embed details{border:1px solid #c9ded3;border-radius:12px;background:#edf5f0;overflow:hidden}
.guided-embed summary{padding:13px 16px;cursor:pointer;color:#235d49}
.guided-embed summary:hover{background:#e1eee6}
.guided-embed summary:focus-visible{outline:2px solid #28775f;outline-offset:-3px}
.guided-embed summary .subtitle{display:inline;margin-left:6px}
.guided-embed details[open] summary{border-bottom:1px solid #c9ded3}
.guided-embed details>.grid-3{padding:0 16px 16px}
.guided-embed .btn{background:#e5f0e9;border:1px solid #bad5c7;color:#205e49;min-height:36px;border-radius:10px}
.guided-embed .btn:hover{filter:brightness(.96)}
.guided-embed .btn.primary{background:#205e49;border-color:#205e49;color:white}
.guided-embed .btn.safe{background:#daf0e3;border-color:#acd4bc;color:#205e49}
.guided-embed .actions{border-top:1px solid #d5e4dc;padding-top:16px;margin-top:18px;gap:10px}
@media(max-width:600px){.guided-embed .wrap{padding:8px!important}.guided-embed .card{padding:14px}.guided-embed summary .subtitle{display:block;margin:4px 0 0}.guided-embed .inline{flex-wrap:wrap}}
</style>
<style>
#formIP input,#formIP select,#formIP textarea{border:1px solid #b8c8dc;background:#fff;color:#20334b;min-height:40px}
#formIP input[readonly]{background:#edf2f7;color:#4b6078}
#formIP input:focus,#formIP select:focus,#formIP textarea:focus{outline:2px solid #93b4ec;outline-offset:1px}
.person-form-block{margin-top:16px;padding:16px;border:1px solid #cbd8e8;border-radius:12px;background:#f8faff}
.person-form-block h2{font-size:15px;margin:0 0 12px;color:#284b76}
#formIP details{border:1px solid #d4deeb;border-radius:10px;margin-bottom:10px;background:#fff}
#formIP summary{padding:10px;cursor:pointer}
#formIP details>.grid-3{padding:0 12px 12px}
#formIP label{color:#45617e;margin-top:6px;margin-bottom:5px}
#formIP textarea{height:auto}
@media(max-width:760px){.person-form-block{padding:12px}.inline{flex-wrap:wrap}}
html[data-theme-resolved="dark"] .person-form-block{background:#172334;border-color:#40516b}
html[data-theme-resolved="dark"] #formIP input,html[data-theme-resolved="dark"] #formIP select,html[data-theme-resolved="dark"] #formIP textarea,html[data-theme-resolved="dark"] #formIP details{background:#1e2b40;color:#e5edf7;border-color:#536783}
</style>
<?php if (\App\Support\CaseParticipantEmbed::active()): ?>
<style>body{margin:0!important;padding:0!important;background:transparent!important}.wrap,.container{max-width:none!important;margin:0!important;padding:12px!important}.topbar{display:none!important}</style>
<script src="assets/js/participant-embed.js" defer></script>
<?php endif; ?>
</head>
<body class="<?= $guidedEmbed ? 'guided-embed' : '' ?>">
<?php if (\App\Support\Access::role()==='guardia' && !$guidedEmbed): ?>
<div style="max-width:1100px;margin:20px auto;padding:18px;border-radius:16px;background:#e2f3ee">
<strong>Registro guiado de guardia · Paso 3: personas</strong>
<p>Busca primero el registro existente. Agrega los datos conocidos y guarda para continuar.</p>
<a href="guardia_registro.php?accidente_id=<?= $draftId ?>&amp;paso=personas">Volver al registro guiado</a></div>
<?php endif ?>

<?php if (!$guidedEmbed && !\App\Support\CaseParticipantEmbed::active()) require_once __DIR__ . '/sidebar.php'; ?>

<div class="wrap">
  <h1 class="title">Nuevo involucrado – Persona</h1>
  <div class="subtitle">Busca por DNI, registra una persona nueva o selecciona persona no identificada (NN).</div>

  <?php if($ok): ?><div class="ok">Guardado correctamente.</div><?php endif; ?>
  <?php if($err): ?><div class="err"><?=h($err)?></div><?php endif; ?>
  <div class="err" id="schemaWarning" style="display:none">La base de datos del servidor necesita la migración de copias históricas antes de guardar personas involucradas.</div>

  <form method="post" class="card" autocomplete="off" id="formIP">
    <input type="hidden" name="next" id="next" value="0">
    <input type="hidden" name="persona_id" id="persona_id" value="0">
    <input type="hidden" name="guided_embed" value="<?= $guidedEmbed ? '1' : '0' ?>">
    <input type="hidden" name="return_to" value="<?=h($return_to)?>">

    <?php if ($guidedEmbed || $accidente_id > 0): ?>
      <input type="hidden" name="accidente_id" id="accidente_id" value="<?= (int)$accidente_id ?>">
    <?php endif; ?>
    <label style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="no_identificada" id="no_identificada" value="1" style="width:20px;min-height:20px"> Persona no identificada (NN)</label>
    <p id="nnHelp" class="subtitle" hidden>Se creará un NN independiente para este expediente. La numeración se asigna al guardar; no requiere documento ni nombres. Indica los datos conocidos y describe a la persona en Observaciones.</p>
    <div<?= $guidedEmbed ? '' : ' class="grid-2"' ?>>
      <?php if (!$guidedEmbed && $accidente_id <= 0): ?>
      <div>
        <label>Accidente</label>
        <select name="accidente_id" id="accidente_id" required>
          <option value="">— Seleccionar —</option>
          <?php foreach($accidentes as $a): ?>
            <option value="<?=$a['id']?>" <?=($accidente_id==$a['id']?'selected':'')?>><?=h($a['nom'])?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div>
        <label>DNI</label>
        <div class="inline">
          <input type="text" id="dni" placeholder="DNI (8 dígitos)" maxlength="15">
          <button class="btn mini" type="button" id="btnBuscarDNI">Buscar</button>
          <button class="btn mini" type="button" data-modalxl="modal-per" data-src="persona_nuevo.php?embed=1&from=involucrados&accidente_id=<?= (int)$accidente_id ?>">＋ Nueva</button>
        </div>
      </div>
    </div>

    <section class="person-form-block"><h2>Identificación de la persona</h2>
    <div class="grid-3" style="margin-top:8px">
      <div><label>Nombres</label><input type="text" id="nombres" name="nombres" readonly></div>
      <div><label>Apellido paterno</label><input type="text" id="ap" name="apellido_paterno" readonly></div>
      <div><label>Apellido materno</label><input type="text" id="am" name="apellido_materno" readonly></div>
    </div>

    <div class="grid-3">
      <div><label>DNI</label><input type="text" id="dni_show" name="num_doc" readonly></div>
      <div><label>Edad</label><input type="number" id="edad" name="edad_aproximada" min="0" max="120" readonly></div>
      <div><label>Sexo</label><input type="text" id="sexo" name="sexo" readonly></div>
    </div>

    <details style="margin-top:10px">
      <summary><strong>Datos de la ficha de la persona</strong> <span class="subtitle">(los campos vacíos se pueden completar)</span></summary>
      <div class="grid-3" style="margin-top:8px">
        <div><label>Fecha de nacimiento</label><input type="text" id="fecha_nacimiento" name="fecha_nacimiento" readonly></div>
        <div><label>Nacionalidad</label><input type="text" id="nacionalidad" name="nacionalidad" readonly></div>

        <div><label>Departamento de nacimiento</label><input type="text" id="departamento_nac" name="departamento_nac" readonly></div>
        <div><label>Provincia de nacimiento</label><input type="text" id="provincia_nac" name="provincia_nac" readonly></div>
        <div><label>Distrito de nacimiento</label><input type="text" id="distrito_nac" name="distrito_nac" readonly></div>
        <div><label>Nombre del padre</label><input type="text" id="nombre_padre" name="nombre_padre" readonly></div>
        <div><label>Nombre de la madre</label><input type="text" id="nombre_madre" name="nombre_madre" readonly></div>
      </div>
    </details>

    <details style="margin-top:10px">
      <summary><strong>Datos vigentes para este accidente</strong> <span class="subtitle">(solo esta copia; no cambia otros registros)</span></summary>
      <div class="grid-3" style="margin-top:8px">
        <div><label>Ocupación</label><input name="ocupacion" id="ocupacion"></div>
        <div><label>Estado civil</label><input name="estado_civil" id="estado_civil"></div>
        <div><label>Grado de instrucción</label><input name="grado_instruccion" id="grado_instruccion"></div>
        <div><label>Número de hijos</label><input type="number" min="0" max="99" name="numero_hijos" id="numero_hijos"></div>
        <div><label>Domicilio</label><input name="domicilio" id="domicilio"></div>
        <div><label>Departamento del domicilio</label><input name="domicilio_departamento" id="domicilio_departamento"></div>
        <div><label>Provincia del domicilio</label><input name="domicilio_provincia" id="domicilio_provincia"></div>
        <div><label>Distrito del domicilio</label><input name="domicilio_distrito" id="domicilio_distrito"></div>
        <div><label>Celular</label><input name="celular" id="celular"></div>
        <div><label>Correo</label><input type="email" name="email" id="email"></div>
      </div>
    </details>

    </section>
    <section class="person-form-block"><h2>Participación en el accidente</h2>
    <div class="grid-3">
      <div>
        <label>Rol</label>
        <select name="rol_id" id="rol_id" required>
          <option value="">— Seleccionar —</option>
          <?php foreach($roles as $r): ?>
            <option value="<?=$r['id']?>" data-req-veh="<?=$r['req_veh']?>"><?=h($r['nombre'])?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label>Vehículo</label>
        <select name="vehiculo_id" id="vehiculo_id"><option value="">— Sin vehículo —</option></select>
        <div id="veh_msg" class="subtitle">Este rol NO requiere vehículo.</div>
      </div>
      <div>
        <label>Lesión</label>
        <select name="lesion" id="lesion"><?php foreach($lesiones as $l): ?><option value="<?=$l?>"><?=$l==='Herido'?'Lesionado o herido':($l==='Fallecido'?'Fallecido u occiso':$l)?></option><?php endforeach; ?></select>
      </div>
    </div>

    <div id="detenido_field" hidden><label for="detenido">¿El conductor está detenido?</label><select name="detenido" id="detenido" disabled><option value="">Sin información</option><option value="1">Sí, detenido</option><option value="0">No</option></select></div>
    <!-- Campo NUEVO: Orden persona (A, B, C...), habilitado solo para peaton/pasajero/ocupante/testigo -->
    <div style="margin-top:8px">
      <label>Orden persona</label>
      <select name="orden_persona" id="orden_persona" disabled>
        <option value="">—</option>
        <?php foreach(range('A','Z') as $L): ?>
          <option value="<?=$L?>"><?=$L?></option>
        <?php endforeach; ?>
      </select>
      <div class="subtitle" id="op_msg">Solo para Peatón / Pasajero / Ocupante / Testigo</div>
    </div>

    <label>Observaciones</label>
    <textarea name="observaciones" rows="4" placeholder="Notas u observaciones…"></textarea>
    </section>

    <div class="actions">
      <a class="btn" href="<?=h($return_to)?>">Cancelar</a>
      <button class="btn primary" type="submit" id="btnGuardar">Guardar</button>
      <button class="btn safe" type="submit" id="btnNext">Agregar siguiente</button>
    </div>
  </form>
</div>

<!-- MODAL XL: Persona -->
<div class="modal-xl" id="modal-per">
  <div class="box">
    <div class="modalbar">
      <div class="ttl">🧑‍💼 Registrar nueva persona</div>
      <button type="button" class="x" data-closexl="modal-per">Cerrar ✕</button>
    </div>
    <div class="ifwrap">
      <iframe id="frame-per" src="about:blank" loading="lazy"></iframe>
    </div>
  </div>
</div>

<script>
const ACCIDENTE_FECHA = <?= $accidente_fecha ? json_encode($accidente_fecha) : 'null' ?>;
function $(s,ctx=document){ return ctx.querySelector(s); }
function $all(s,ctx=document){ return Array.from(ctx.querySelectorAll(s)); }

/* -------- Modal Persona -------- */
function openModal(id, srcId, src){
  const m = $('#'+id), f = $('#'+srcId);
  if(!m || !f) return;
  document.body.style.overflow='hidden';
  m.classList.add('show');
  if(src) f.src = src;
}
function closeModal(id, srcId){
  const m = $('#'+id), f = $('#'+srcId);
  if(!m || !f) return;
  f.src='about:blank';
  m.classList.remove('show');
  document.body.style.overflow='';
}
$all('[data-modalxl]').forEach(b=>{
  b.addEventListener('click', ()=> {
    const url = new URL(b.getAttribute('data-src'), window.location.href);
    url.searchParams.set('dni', ($('#dni').value || '').replace(/\D/g, ''));
    openModal(b.getAttribute('data-modalxl'), 'frame-per', url.href);
  });
});
$all('[data-closexl]').forEach(b=>{
  b.addEventListener('click', ()=> closeModal(b.getAttribute('data-closexl'), 'frame-per'));
});
window.addEventListener('keydown',e=>{ if(e.key==='Escape'){ closeModal('modal-per','frame-per'); }});

/* -------- Vehículos por accidente -------- */
async function cargarVehiculos(){
  const aid = $('#accidente_id').value;
  const sel = $('#vehiculo_id');
  sel.innerHTML = '<option value="">— Sin vehículo —</option>';
  if(!aid) return;
  try{
    const r = await fetch(`?ajax=vehiculos_por_accidente&accidente_id=${encodeURIComponent(aid)}`);
    const j = await r.json();
    j.forEach(it=>{
      const o=document.createElement('option'); o.value=it.id; o.textContent=it.t; sel.appendChild(o);
    });
    const requestedVehicle = <?= json_encode((string) (int) ipost('vehiculo_id', iget('vehiculo_id', 0))) ?>;
    if (aid === <?= json_encode((string) $accidente_id) ?> && Array.from(sel.options).some(o => o.value === requestedVehicle)) sel.value = requestedVehicle;
  }catch(_){}
}
$('#accidente_id').addEventListener('change', async ()=>{
  await cargarVehiculos();
  const personaId=$('#persona_id').value;
  if (!personaId || personaId==='0') return;
  try {
    const r=await fetch(`?ajax=persona_por_id&id=${encodeURIComponent(personaId)}&accidente_id=${encodeURIComponent($('#accidente_id').value)}`);
    const j=await r.json();
    if (j.ok) $('#edad').value=j.persona.edad_calculada ?? j.persona.edad ?? '';
  } catch (_) {}
});
cargarVehiculos();

/* -------- Datos de la persona y copia para este accidente -------- */
const camposFicha = ['fecha_nacimiento','nacionalidad','departamento_nac','provincia_nac','distrito_nac','nombre_padre','nombre_madre'];
const camposCopia = ['ocupacion','estado_civil','grado_instruccion','numero_hijos','domicilio','domicilio_departamento','domicilio_provincia','domicilio_distrito','celular','email'];
function limpiarPersona(){
  $('#persona_id').value = '0';
  ['nombres','ap','am','dni_show','sexo','edad',...camposFicha,...camposCopia].forEach(k=>{
    const campo=$('#'+k); if(campo) campo.value='';
  });
}
function cargarPersona(p){
  if ($('#no_identificada').checked) return;
  $('#persona_id').value = p.id;
  $('#dni').value = p.num_doc || '';
  $('#nombres').value = p.nombres || '';
  $('#ap').value = p.apellido_paterno || '';
  $('#am').value = p.apellido_materno || '';
  $('#dni_show').value = p.num_doc || '';
  $('#sexo').value = p.sexo || '';
  $('#edad').value = p.edad_calculada ?? p.edad ?? '';
  [...camposFicha,...camposCopia].forEach(k=>{
    const campo=$('#'+k); if(campo) campo.value=p[k] ?? '';
  });
  ['nombres','ap','am','dni_show','sexo',...camposFicha].forEach(k=>{const campo=$('#'+k);if(campo) campo.readOnly = String(campo.value).trim() !== '';});
}
function aplicarNoIdentificada(){
  const nn = $('#no_identificada').checked;
  limpiarPersona();
  $('#dni').value = '';
  $('#nnHelp').hidden = !nn;
  ['dni','btnBuscarDNI'].forEach(id => $('#'+id).disabled = nn);
  $all('[data-modalxl]').forEach(button => button.disabled = nn);
  $('#edad').readOnly = !nn;
  $('#sexo').readOnly = !nn;
  $('#sexo').placeholder = nn ? 'M / F (opcional)' : '';
  $('#edad').previousElementSibling.textContent = nn ? 'Edad aproximada (opcional)' : 'Edad';
  ['nombres','ap','am','dni_show',...camposFicha].forEach(id => $('#'+id).readOnly = true);
}
$('#no_identificada').addEventListener('change', aplicarNoIdentificada);
$('#dni').addEventListener('input', ()=>{
  if ($('#dni').value.trim() !== $('#dni_show').value) limpiarPersona();
});

/* -------- Buscar por DNI -------- */
$('#btnBuscarDNI').addEventListener('click', async ()=>{
  const dni = ($('#dni').value||'').trim();
  if(!dni){ alert('Ingresa DNI'); return; }
  const accId = $('#accidente_id').value || '';
  try{
    const r = await fetch(`?ajax=buscar_persona&dni=${encodeURIComponent(dni)}&accidente_id=${encodeURIComponent(accId)}`);
    if (r.status === 403) {
      limpiarPersona();
      alert('El registro de guardia ya no permite agregar personas. Vuelve al registro guiado.');
      return;
    }
    const j = await r.json();
    if ($('#no_identificada').checked || $('#dni').value.trim() !== dni || $('#accidente_id').value !== accId) return;
    $('#schemaWarning').style.display = j.schema_ready === false ? 'block' : 'none';
    if(j.ok){
      cargarPersona(j.persona);
    }else{
      limpiarPersona();
      alert(j.msg || 'No se encontró. Usa “Nueva” para registrarla.');
    }
  }catch(_){ limpiarPersona(); alert('Error al buscar'); }
});

window.addEventListener('message', async (event)=>{
  if(event.data?.type!=='persona_creada' || !event.data.id) return;
  closeModal('modal-per','frame-per');
  try {
    const response=await fetch(`?ajax=persona_por_id&id=${encodeURIComponent(event.data.id)}&accidente_id=${encodeURIComponent($('#accidente_id').value)}`);
    const result=await response.json();
    $('#schemaWarning').style.display = result.schema_ready === false ? 'block' : 'none';
    if(result.ok) {
      cargarPersona(result.persona);
    } else if (result.msg) {
      alert(result.msg);
    }
  } catch (_) { alert('No se pudo cargar la persona recién registrada.'); }
});

/* Normalizar texto (sin tildes, minúsculas) */
function normalize(txt){
  return (txt||'').toLowerCase()
    .normalize('NFD').replace(/[\u0300-\u036f]/g,'');
}

/* -------- Reglas rol/vehículo + Orden persona -------- */
function applyRoleVehicleRequirement(){
  const sel = document.getElementById('rol_id');
  const req = Number(sel.options[sel.selectedIndex]?.dataset?.reqVeh || 0);
  const rolTxt = sel.options[sel.selectedIndex]?.text || '';

  const veh = document.getElementById('vehiculo_id');
  const msg = document.getElementById('veh_msg');
  if(req){
    veh.disabled = false;
    veh.required = true;
    msg.textContent = 'Este rol requiere vehículo.';
  }else{
    veh.value = '';
    veh.disabled = true;
    veh.required = false;
    msg.textContent = 'Este rol NO requiere vehículo.';
  }

  // Orden persona (solo peaton/pasajero/ocupante/testigo)
  const opSel = document.getElementById('orden_persona');
  const opMsg = document.getElementById('op_msg');
  const r = normalize(rolTxt);
  const conductor = r === 'conductor';
  document.getElementById('detenido_field').hidden = !conductor;
  document.getElementById('detenido').disabled = !conductor;
  if (!conductor) document.getElementById('detenido').value = '';
  const allowOrden = /(peaton|pasajero|ocupante|testigo)/.test(r);

  if(allowOrden){
    opSel.disabled = false;
    opMsg.textContent = 'Seleccione A, B, C… (orden dentro del grupo)';
  }else{
    opSel.value = '';
    opSel.disabled = true;
    opMsg.textContent = 'Solo para Peatón / Pasajero / Ocupante / Testigo';
  }
}
document.getElementById('rol_id').addEventListener('change', applyRoleVehicleRequirement);
const initialRole = <?= json_encode(iget('rol', '') === 'peaton' ? 'peaton' : ((int) iget('vehiculo_id', 0) > 0 ? 'conductor' : '')) ?>;
if (initialRole) {
  const roleSelect = document.getElementById('rol_id');
  const option = Array.from(roleSelect.options).find(o => normalize(o.textContent.trim()) === initialRole);
  if (option) roleSelect.value = option.value;
}
applyRoleVehicleRequirement(); // al cargar
<?php if ($err !== '' && ipost('no_identificada','') === '1'): ?>
$('#no_identificada').checked = true;
aplicarNoIdentificada();
const datosNN = <?= json_encode(array_intersect_key($_POST, array_flip(['sexo','edad_aproximada','rol_id','lesion','detenido','orden_persona','observaciones','ocupacion','estado_civil','grado_instruccion','numero_hijos','domicilio','domicilio_departamento','domicilio_provincia','domicilio_distrito','celular','email'])), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
Object.entries(datosNN).forEach(([name, value]) => {
  const field = document.getElementById('formIP').elements.namedItem(name);
  if (field) field.value = value;
});
applyRoleVehicleRequirement();
<?php endif; ?>

/* -------- Botones submit -------- */
document.getElementById('btnNext').addEventListener('click', ()=>{ document.getElementById('next').value='1'; });
document.getElementById('btnGuardar').addEventListener('click', ()=>{ document.getElementById('next').value='0'; });
</script>
</body>
</html>
