<?php
require __DIR__ . '/../../../auth.php';
require_login();
require __DIR__ . '/../../../db.php';

use App\Support\Access;
use App\Support\WorkspacePage as Page;
use App\Repositories\DocumentoRecibidoRepository;

$global = $consultaDocumentosGlobal === true;
$title = $global ? 'Consulta global de documentos' : 'Documentos recepcionados';
$route = $global ? 'documentos_recepcion_consulta.php' : 'mis_documentos_recepcion.php';
$filters = [];
foreach (['q', 'tipo_documento', 'categoria', 'estado', 'desde', 'hasta'] as $key) {
    $filters[$key] = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}
$filters['pagina'] = max(1, min(100000, (int)($_GET['pagina'] ?? 1)));
$error = '';
foreach (['desde', 'hasta'] as $key) {
    if ($filters[$key] !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$key]);
        if (!$date || $date->format('Y-m-d') !== $filters[$key]) $error = 'Ingresa fechas válidas.';
    }
}
if ($filters['desde'] !== '' && $filters['hasta'] !== '' && $filters['desde'] > $filters['hasta']) $error = 'La fecha inicial debe ser anterior o igual a la final.';
if (!$global) $filters['registrador_id'] = Access::id();
elseif ((int)($_GET['registrador_id'] ?? 0) > 0) $filters['registrador_id'] = (int)$_GET['registrador_id'];
$repository = new DocumentoRecibidoRepository($pdo);
$rows = $error === '' ? $repository->search($filters) : [];
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
$users = $global ? $pdo->query('SELECT id,nombre FROM usuarios ORDER BY nombre')->fetchAll() : [];
Page::start($title, 'assets/css/documentos-consulta.css?v=' . filemtime(__DIR__ . '/../../../assets/css/documentos-consulta.css'));
?>
<p><?= $global ? 'Consulta los documentos registrados por todos los usuarios.' : 'Consulta los documentos que tú registraste, independientemente del responsable actual del expediente.' ?></p>
<?php Page::notice($error, true); ?>
<section aria-label="Filtros de documentos">
<form method="get" action="<?= $route ?>" class="document-search">
<label class="document-search-query">Buscar documento<input name="q" value="<?= Page::escape($filters['q']) ?>" placeholder="Número, siglas, asunto, entidad, contenido o SIDPOL"></label>
<?php foreach (['tipo_documento' => ['Tipo de documento', $repository->distinctTipos()], 'categoria' => ['Categoría', $repository->distinctCategorias()], 'estado' => ['Estado', ['Pendiente','Revisado','Archivado']]] as $key => [$label, $options]): ?>
<label><?= $label ?><select name="<?= $key ?>"><option value="">Todos</option><?php foreach ($options as $option): ?><option value="<?= Page::escape($option) ?>" <?= $filters[$key] === $option ? 'selected' : '' ?>><?= Page::escape($option) ?></option><?php endforeach; ?></select></label>
<?php endforeach; ?>
<label>Recepción desde<input type="date" name="desde" value="<?= Page::escape($filters['desde']) ?>"></label>
<label>Recepción hasta<input type="date" name="hasta" value="<?= Page::escape($filters['hasta']) ?>"></label>
<?php if ($global): ?><label>Registrado por<select name="registrador_id"><option value="">Todos los usuarios</option><?php foreach ($users as $user): ?><option value="<?= (int)$user['id'] ?>" <?= ($filters['registrador_id'] ?? 0) === (int)$user['id'] ? 'selected' : '' ?>><?= Page::escape($user['nombre']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<div class="actions"><button>Buscar</button><a class="button" href="<?= $route ?>">Limpiar</a></div>
</form>
</section>
<section aria-label="Resultados de documentos">
<p role="status"><?= count($rows) ?> documentos en esta página · Página <?= $filters['pagina'] ?></p>
<div class="table-scroll document-grid" tabindex="0" role="region" aria-label="Tabla de documentos; desplaza horizontalmente para ver todas las columnas"><table><thead><tr><th scope="col">N°</th><th scope="col">Fecha de recepción</th><th scope="col">Fecha del documento</th><th scope="col">Documento</th><th scope="col">Asunto</th><th scope="col">Entidad / Remitente</th><th scope="col">Contenido</th><th scope="col">Categoría</th><th scope="col">Expediente / SIDPOL</th><th scope="col">Registrado por</th><th scope="col">Estado</th><th scope="col">Consulta</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="12">No se encontraron documentos con estos filtros.</td></tr><?php endif; ?>
<?php foreach ($rows as $index => $row): ?>
<tr>
<th scope="row"><?= ($filters['pagina'] - 1) * 50 + $index + 1 ?></th>
<td><?= Page::escape($row['fecha_recepcion_resuelta'] ?? 'Sin fecha') ?></td>
<td><?= Page::escape($row['fecha_documento_resuelta'] ?? 'Sin fecha') ?></td>
<td class="document-grid-text"><?= Page::escape(trim(implode(' ', array_filter([
    trim((string)($row['tipo_documento'] ?? '')),
    trim((string)($row['numero_documento'] ?? '')),
    trim((string)($row['siglas_documento'] ?? '')),
], static fn($part) => $part !== ''))) ?: 'Sin identificación de documento') ?></td>
<td class="document-grid-text"><?= Page::escape($row['asunto'] ?? '') ?></td>
<td class="document-grid-text"><?= Page::escape($row['entidad_persona'] ?? '') ?></td>
<td class="document-grid-content"><?= Page::escape($row['contenido'] ?? '') ?></td>
<td><?= Page::escape($row['categoria'] ?? 'Sin categoría') ?></td>
<td><?= Page::escape($row['accidente_sidpol'] ?: ($row['accidente_id'] ? '#'.$row['accidente_id'] : 'Sin expediente')) ?></td>
<td><?= Page::escape($row['registrado_por_nombre'] ?? 'Sin autor identificado') ?></td>
<td><span class="tag"><?= Page::escape($row['estado']) ?></span></td>
<td><a href="documento_recibido_ver.php?id=<?= (int)$row['id'] ?>&amp;return_to=<?= rawurlencode($route.'?'.http_build_query(array_diff_key($filters, $global ? [] : ['registrador_id'=>true]))) ?>">Ver documento</a></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<nav class="actions" aria-label="Páginas de resultados">
<?php foreach ([-1 => 'Anterior', 1 => 'Siguiente'] as $direction => $label): if (($direction < 0 && $filters['pagina'] <= 1) || ($direction > 0 && !$more)) continue;
$params = $filters; $params['pagina'] += $direction; if (!$global) unset($params['registrador_id']); ?>
<a class="button" href="<?= Page::escape($route.'?'.http_build_query($params)) ?>"><?= $label ?></a>
<?php endforeach; ?>
</nav>
<?php if (!$global): ?><p class="muted">Los registros antiguos sin autor identificado se conservan en la consulta global.</p><?php endif; ?>
</section>
<?php Page::end(); ?>
