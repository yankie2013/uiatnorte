<?php
require __DIR__.'/auth.php';
require_login();
require __DIR__.'/db.php';
if (\App\Support\CaseParticipantEmbed::active()) {
    $modalCase=(int)($_GET['accidente_id']??$_POST['accidente_id']??0);
    if($modalCase>0)\App\Support\Access::requireEdit($modalCase);
    if($_SERVER['REQUEST_METHOD']==='POST')\App\Support\Access::checkCsrf();
}


use App\Repositories\DocumentoRmlRepository;
use App\Services\DocumentoRmlService;

header('Content-Type: text/html; charset=utf-8');

function h($s){ return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
function g($k,$d=null){ return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $d; }

$service = new DocumentoRmlService(new DocumentoRmlRepository($pdo));
$id = (int) g('id', 0);
$embed = g('embed', '0') === '1';
$return_to = g('return_to', '');
$err = '';
$ctx = $service->editarContexto($id);
if (!$ctx) {
    http_response_code(404);
    exit('No encontrado');
}
$row = $ctx['row'];
$per = $ctx['persona'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $embed = (($_POST['embed'] ?? '0') === '1');
        $return_to = (string) ($_POST['return_to'] ?? $return_to);
        $service->actualizar($id, $_POST);
        \App\Support\CaseParticipantEmbed::saved();
        if ($embed) {
            echo '<!doctype html><meta charset="utf-8"><script>try{ window.parent.postMessage({type:"rml.saved"}, "*"); }catch(_){ }</script><body style="font:13px Inter, sans-serif">Guardado...</body>';
            exit;
        }
        header('Location: documento_rml_leer.php?id=' . $id);
        exit;
    } catch (Throwable $e) {
        $err = $e->getMessage();
        $row = array_merge($row, [
            'numero' => $_POST['numero'] ?? ($row['numero'] ?? ''),
            'fecha' => $_POST['fecha'] ?? ($row['fecha'] ?? ''),
            'incapacidad_medico' => $_POST['incapacidad_medico'] ?? ($row['incapacidad_medico'] ?? ''),
            'atencion_facultativo' => $_POST['atencion_facultativo'] ?? ($row['atencion_facultativo'] ?? ''),
            'observaciones' => $_POST['observaciones'] ?? ($row['observaciones'] ?? ''),
        ]);
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>RML - Editar</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
:root{color-scheme: light dark;--bg:#0b1020;--panel:#0f1628;--line:#22304a;--ink:#e8eefc;--muted:#9aa4b2;--chip:#121a30;--r:14px}
@media (prefers-color-scheme: light){:root{--bg:#f6f7fb;--panel:#ffffff;--line:#e5e7eb;--ink:#0f172a;--muted:#64748b;--chip:#f3f4f9}}
*{box-sizing:border-box}body{margin:0;background:radial-gradient(900px 500px at 8% -10%, rgba(136,170,255,.18), transparent 60%),radial-gradient(900px 500px at 92% -10%, rgba(136,170,255,.14), transparent 50%),var(--bg);color:var(--ink);font:13px/1.45 Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto}.wrap{max-width:920px;margin:20px auto;padding:0 14px}h1{margin:0 0 10px;font-size:22px;font-weight:900;letter-spacing:.2px;display:flex;align-items:center;gap:8px}.badge{font-size:11px;border:1px solid var(--line);background:var(--chip);border-radius:999px;padding:2px 8px;color:var(--muted);font-weight:800}.card{background:linear-gradient(180deg,rgba(255,255,255,.02),rgba(255,255,255,.01));border:1px solid var(--line);border-radius:var(--r);padding:12px;box-shadow:0 10px 26px rgba(0,0,0,.22)}.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:8px}.col-12{grid-column:span 12}.col-6{grid-column:span 6}.col-4{grid-column:span 4}@media (max-width:940px){.col-6,.col-4{grid-column:span 12}}label{display:block;color:var(--muted);font-weight:800;margin:0 0 4px;font-size:11.5px}input,textarea{width:100%;padding:8px 10px;border-radius:10px;border:1px solid var(--line);background:var(--chip);color:inherit;font-size:13px}textarea{min-height:84px;resize:vertical}.rowin{display:flex;gap:6px;align-items:center}.btn{padding:8px 12px;border-radius:10px;border:1px solid var(--line);background:var(--chip);color:inherit;text-decoration:none;font-weight:800;cursor:pointer;height:34px}.btn.primary{background:#2e3b66;border-color:#3d4a78}.btn.small{padding:6px 10px;height:32px;font-size:12.5px}.actions{display:flex;gap:8px;justify-content:flex-end;margin-top:10px}.err{background:#3f1012;color:#ffd6d6;border:1px solid #7a1616;padding:8px 10px;border-radius:10px;margin:10px 0;font-size:13px}.bar{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px}
</style>
<?php require __DIR__.'/partials/participant_document_form_assets.php'; ?>
</head>
<body>
<?php if(!\App\Support\CaseParticipantEmbed::active())require_once __DIR__ . '/sidebar.php'; ?>
<div class="wrap">
  <div class="bar">
    <h1>RML - Editar <span class="badge">ID #<?= (int) $row['id'] ?></span></h1>
    <div class="rowin">
      <?php if (!$embed): ?><a class="btn small" href="documento_rml_leer.php?id=<?= (int) $row['id'] ?>">Ver</a><?php endif; ?>
      <a class="btn small" href="<?= $embed && $return_to ? h($return_to) : 'documento_rml_listar.php?persona_id=' . (int) $row['persona_id'] ?>">Volver</a>
    </div>
  </div>
  <?php if ($err): ?><div class="err"><?= h($err) ?></div><?php endif; ?>
  <form method="post" class="card" autocomplete="off">
    <input type="hidden" name="embed" value="<?= $embed ? '1' : '0' ?>">
    <input type="hidden" name="return_to" value="<?= h($return_to) ?>">
    <div class="grid">
      <div class="col-6"><label>Persona</label><input value="<?= h(($per['nom'] ?? '-') . ' - DNI ' . ($per['num_doc'] ?? '-')) ?>" readonly></div>
      <div class="col-6"><label>N&uacute;mero</label><input name="numero" value="<?= h($row['numero'] ?? '') ?>" required></div>
      <div class="col-4"><label>Fecha</label><input type="date" name="fecha" value="<?= h($row['fecha'] ?? '') ?>" required></div>
      <div class="col-4"><label>Incapacidad m&eacute;dico</label><input name="incapacidad_medico" value="<?= h($row['incapacidad_medico'] ?: '') ?>" placeholder='Ej. 3 o "No requiere"'></div>
      <div class="col-4"><label>Atenci&oacute;n facultativo</label><input name="atencion_facultativo" value="<?= h($row['atencion_facultativo'] ?: '') ?>" placeholder='Ej. 1 o "No requiere"'></div>
      <div class="col-12"><label>Observaciones</label><textarea name="observaciones" rows="4"><?= h($row['observaciones'] ?: '') ?></textarea></div>
    </div>
    <div class="actions">
      <a class="btn" href="<?= $embed && $return_to ? h($return_to) : 'documento_rml_listar.php?persona_id=' . (int) $row['persona_id'] ?>">Cancelar</a>
      <button class="btn primary" type="submit">Guardar cambios</button>
    </div>
  </form>
</div></body></html>
