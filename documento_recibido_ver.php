<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/db.php';

use App\Repositories\DocumentoRecibidoRepository;
use App\Services\DocumentoRecibidoService;

header('Content-Type: text/html; charset=utf-8');

function h($s){ return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
function g($k,$d=''){ return isset($_GET[$k]) ? trim((string)$_GET[$k]) : $d; }

$service = new DocumentoRecibidoService(new DocumentoRecibidoRepository($pdo));
$id = (int)g('id', 0);
$embed = (int) g('embed', 0) === 1;
$row = $service->detalle($id);
if(!$row){
    http_response_code(404);
    exit('Documento no encontrado');
}
$documentoTitulo = implode(' ', array_filter([
    trim((string) ($row['tipo_documento'] ?? '')),
    trim((string) ($row['numero_documento'] ?? '')),
    trim((string) ($row['siglas_documento'] ?? '')),
], static fn($parte) => $parte !== '' && $parte !== '-'));
if ($documentoTitulo === '') {
    $documentoTitulo = 'Documento recibido';
}
$returnTo = g('return_to', '');
if ($returnTo === '') {
    $returnTo = 'documento_recibido_listar.php';
    if (!empty($row['accidente_id'])) {
        $returnTo .= '?accidente_id=' . urlencode((string)$row['accidente_id']);
    }
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Documento Recibido</title>
<style>
:root{--bg:#f3f7fb;--panel:#fff;--soft:#f7fafd;--text:#172033;--muted:#66758a;--border:#d8e2ee;--primary:#0f9f91;--primary-dark:#087d73}
@media(prefers-color-scheme:dark){:root{--bg:#0b1220;--panel:#111b2e;--soft:#0e1728;--text:#e8eef8;--muted:#9aa9bd;--border:#30405a;--primary:#14b8a6;--primary-dark:#0f9488}}
*{box-sizing:border-box}body{margin:0;font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;font-size:12px;padding:16px;background:var(--bg);color:var(--text)}body.is-embed{padding:12px;background:var(--soft)}
.wrap{max-width:960px;margin:0 auto;background:var(--panel);border:1px solid var(--border);border-radius:14px;padding:20px;box-shadow:0 8px 28px rgba(30,64,100,.06)}body.is-embed .wrap{padding:14px 18px}
.head>div{min-width:0;flex:1}.head h1{white-space:nowrap;overflow-x:auto;padding-bottom:2px}.head .state{flex-shrink:0}
.head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}.eyebrow{margin:0 0 4px;color:var(--primary-dark);font-size:9px;font-weight:750;letter-spacing:.09em;text-transform:uppercase}h1{margin:0;font-size:17px;line-height:1.35;letter-spacing:-.025em}.state{display:inline-flex;align-items:center;gap:6px;padding:5px 9px;border:1px solid rgba(15,159,145,.2);border-radius:999px;background:rgba(15,159,145,.09);color:var(--primary-dark);font-size:10px;font-weight:700}.state::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.detail-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px 20px}.card{min-width:0;padding:0 0 10px;border-bottom:1px solid var(--border);background:transparent}.card.full{grid-column:1/-1;padding:12px 14px;border:1px solid var(--border);border-radius:10px;background:var(--soft)}.card.full:first-child{border-left:3px solid var(--primary);background:linear-gradient(110deg,rgba(15,159,145,.07),var(--soft));padding-left:12px}.card.full:first-child .val{font-size:13px;font-weight:650;line-height:1.45}.lbl{font-size:9px;color:var(--muted);font-weight:700;letter-spacing:.05em;text-transform:uppercase;margin-bottom:5px}.val{font-size:12px;line-height:1.55;overflow-wrap:anywhere}.annex-list{margin:2px 0 0;padding-left:18px}.annex-list li+li{margin-top:5px}
.actions{display:flex;gap:8px;justify-content:flex-end;margin-top:16px;padding-top:12px;border-top:1px solid var(--border);flex-wrap:wrap}.btn{display:inline-flex;align-items:center;justify-content:center;padding:7px 12px;min-height:31px;border-radius:7px;border:1px solid var(--border);text-decoration:none;color:var(--text);background:var(--panel);font:inherit;font-size:11px;font-weight:650;cursor:pointer;transition:background .15s,border-color .15s,box-shadow .15s}.btn:hover{background:var(--soft);border-color:var(--muted)}.btn:focus-visible{outline:2px solid var(--primary);outline-offset:3px}.btn.primary{background:linear-gradient(135deg,var(--primary-dark),var(--primary));color:#fff;border-color:transparent;box-shadow:0 3px 8px rgba(15,159,145,.16)}.btn.primary:hover{background:var(--primary-dark)}.btn.danger{color:#b42318;border-color:rgba(180,35,24,.2)}.btn.danger:hover{background:rgba(180,35,24,.06)}
@media(max-width:620px){body,body.is-embed{padding:8px}.wrap,body.is-embed .wrap{padding:12px}.detail-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.head{align-items:center}h1{font-size:15px}}
@media(max-width:360px){.detail-grid{grid-template-columns:1fr}}
</style>
</head>
<body class="<?= $embed ? 'is-embed' : '' ?>">
<?php require_once __DIR__ . '/sidebar.php'; ?>

<div class="wrap">
<div class="head"><div><p class="eyebrow">Documentos recibidos</p><h1><?= h($documentoTitulo) ?></h1></div><span class="state"><?= h($row['estado']) ?: 'Sin estado' ?></span></div>
<div class="detail-grid">
  <div class="card full"><div class="lbl">Asunto</div><div class="val"><?= h($row['asunto']) ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Entidad o persona remitente</div><div class="val"><?= h($row['entidad_persona']) ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Tipo de documento</div><div class="val"><?= h($row['tipo_documento']) ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Categoría</div><div class="val"><?= h($row['categoria'] ?? '') ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Número de documento</div><div class="val"><?= h($row['numero_documento']) ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Siglas</div><div class="val"><?= h($row['siglas_documento'] ?? '') ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Fecha del documento</div><div class="val"><?= h($row['fecha_documento_resuelta'] ?? $row['fecha_documento'] ?? $row['fecha'] ?? '') ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Fecha de recepción</div><div class="val"><?= h($row['fecha_recepcion_resuelta'] ?? $row['fecha_recepcion'] ?? $row['fecha'] ?? '') ?: '-' ?></div></div>
  <div class="card"><div class="lbl">Accidente</div><div class="val"><?= !empty($row['accidente_id']) ? ('#' . (int)$row['accidente_id']) : '-' ?></div></div>
  <div class="card"><div class="lbl">Oficio relacionado</div><div class="val"><?= !empty($row['referencia_oficio_id']) ? ('#' . (int)$row['referencia_oficio_id']) : '-' ?></div></div>
  <div class="card full"><div class="lbl">Contenido</div><div class="val"><?= !empty($row['contenido']) ? nl2br(h($row['contenido'])) : '-' ?></div></div>
  <div class="card full"><div class="lbl">Anexos remitidos</div><div class="val"><?php if (!empty($row['anexos'])): ?><ol class="annex-list"><?php foreach ($row['anexos'] as $anexo): ?><li><?= nl2br(h($anexo['descripcion'] ?? '')) ?></li><?php endforeach; ?></ol><?php else: ?>-<?php endif; ?></div></div>
</div>
<div class="actions">
<?php if ($embed): ?>
  <button class="btn" type="button" onclick="try{window.parent&&window.parent.postMessage({type:'documento_recibido.close'},'*');}catch(e){}">Cerrar</button>
<?php else: ?>
  <a class="btn" href="<?= h($returnTo) ?>">Volver</a>
<?php endif; ?>
  <a class="btn primary" href="documento_recibido_editar.php?id=<?= (int)$row['id'] ?>&embed=<?= $embed ? 1 : 0 ?>&return_to=<?= urlencode($returnTo) ?>">Editar</a>
  <a class="btn danger" href="documento_recibido_eliminar.php?id=<?= (int)$row['id'] ?>&embed=<?= $embed ? 1 : 0 ?>&return_to=<?= urlencode($returnTo) ?>">Eliminar</a>
</div>
</div>
</body>
</html>
