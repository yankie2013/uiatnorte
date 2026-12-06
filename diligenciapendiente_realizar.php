<?php
require __DIR__.'/auth.php';
require_login();
require __DIR__.'/db.php';

use App\Repositories\DiligenciaPendienteRepository;
use App\Support\Access;
use App\Support\DiligenciaActas;
use App\Support\DiligenciaDocumentLink;

function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$row = (new DiligenciaPendienteRepository($pdo))->find($id);
if (!$row) { http_response_code(404); exit('Diligencia no encontrada.'); }
$caseId = (int) $row['accidente_id'];
Access::requireEdit($caseId);
$routes = ['oficio'=>['label'=>'Oficio', 'form'=>'oficios_nuevo.php'], 'citacion'=>['label'=>'Citación', 'form'=>'citacion_nuevo.php']];
foreach (DiligenciaActas::TYPES as $key=>$config) $routes[$key] = ['label'=>'Acta de '.$config['label'], 'form'=>$config['form']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        Access::checkCsrf();
        $kind = (string) ($_POST['kind'] ?? '');
        if (!isset($routes[$kind])) throw new InvalidArgumentException('Selecciona un documento válido.');
        DiligenciaDocumentLink::completeLinked($pdo, $id, $caseId, $kind);
        echo json_encode(['ok'=>true]);
    } catch (Throwable $e) {
        http_response_code(422);
        echo json_encode(['ok'=>false, 'message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
$kind = (string) ($_GET['kind'] ?? '');
$documentUrl = isset($routes[$kind]) ? $routes[$kind]['form'].'?'.http_build_query(['accidente_id'=>$caseId, 'diligencia_id'=>$id, 'embed'=>1]) : '';
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Realizar acción</title>
<style>
:root{color-scheme:light dark;--bg:#f7fafd;--card:#fff;--ink:#172033;--line:#d8e2ee;--muted:#66758a}*{box-sizing:border-box}body{margin:0;padding:14px;background:var(--bg);color:var(--ink);font:13px system-ui}h1{font-size:18px;margin:0 0 8px}p{color:var(--muted);line-height:1.5;margin:6px 0 14px}.actions{display:flex;flex-wrap:wrap;gap:8px}.btn{padding:9px 12px;border:1px solid var(--line);border-radius:8px;background:var(--card);color:var(--ink);font:inherit;text-decoration:none;cursor:pointer}.btn.primary{background:#0f8f83;border-color:#0f8f83;color:#fff}.task{padding:10px 12px;background:var(--card);border:1px solid var(--line);border-radius:9px;margin-bottom:14px}iframe{display:block;width:100%;height:73vh;border:1px solid var(--line);border-radius:10px;background:var(--card);margin-top:12px}#completion-status{padding:10px 0;line-height:1.5}#retry-completion[hidden]{display:none}@media(prefers-color-scheme:dark){:root{--bg:#0b1220;--card:#111b2e;--ink:#e8eef8;--line:#30405a;--muted:#9aa9bd}}
</style></head><body>
<?php if ($documentUrl === ''): ?>
<h1>Realizar acción</h1><p>Elige el documento que vas a elaborar. Al guardarlo, quedará vinculado y la diligencia se marcará como realizada.</p>
<div class="task"><?= h($row['contenido'] ?? '') ?></div>
<div class="actions"><?php foreach ($routes as $key=>$config): ?><a class="btn primary" href="<?= h('diligenciapendiente_realizar.php?'.http_build_query(['id'=>$id,'kind'=>$key])) ?>"><?= h($config['label']) ?></a><?php endforeach; ?></div>
<?php else: ?>
<div class="actions"><a class="btn" href="diligenciapendiente_realizar.php?id=<?= $id ?>">← Elegir otra acción</a><strong><?= h($routes[$kind]['label']) ?></strong></div>
<div id="completion-status" role="status" aria-live="polite">Completa y guarda el documento para registrar el resultado.</div>
<button class="btn primary" id="retry-completion" type="button" hidden>Reintentar registrar resultado</button>
<iframe id="action-document-frame" src="<?= h($documentUrl) ?>" title="<?= h($routes[$kind]['label']) ?>"></iframe>
<script>
const documentFrame = document.getElementById('action-document-frame');
const statusBox = document.getElementById('completion-status');
const retryButton = document.getElementById('retry-completion');
let saving = false;
async function completeAction() {
  if (saving) return;
  saving = true;
  retryButton.hidden = true;
  statusBox.textContent = 'Documento guardado. Registrando resultado de la diligencia…';
  try {
    const payload = new FormData();
    payload.append('id', <?= json_encode((string)$id) ?>);
    payload.append('kind', <?= json_encode($kind) ?>);
    payload.append('_csrf', <?= json_encode(Access::csrf()) ?>);
    const response = await fetch('diligenciapendiente_realizar.php?id=' + <?= json_encode((string)$id) ?>, {method:'POST',body:payload,headers:{'X-Requested-With':'XMLHttpRequest'}});
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'No se pudo registrar el resultado.');
    statusBox.textContent = 'Documento vinculado y diligencia realizada.';
    window.parent.postMessage({type:'diligencia.saved'}, window.location.origin);
  } catch(error) {
    statusBox.textContent = 'El documento ya se guardó. ' + (error instanceof Error ? error.message : 'No se pudo registrar el resultado.');
    retryButton.hidden = false;
  } finally { saving = false; }
}
retryButton.addEventListener('click', completeAction);
window.addEventListener('message', event => {
  if (event.origin !== location.origin || event.source !== documentFrame.contentWindow) return;
  if (event.data?.type === 'diligencia.saved') completeAction();
  if (['diligencia.close','oficio.close','citacion.close','acta.close'].includes(event.data?.type)) window.parent.postMessage({type:'diligencia.close'},location.origin);
});
</script>
<?php endif; ?>
</body></html>
