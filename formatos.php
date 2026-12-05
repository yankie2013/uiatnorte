<?php
require __DIR__.'/auth.php';
require_login();
use App\Support\WorkspacePage as Page;
header('Content-Type: text/html; charset=utf-8');
$formats = [
    ['name'=>'Acta ITP simple', 'category'=>'Actas', 'type'=>'simple'],
    ['name'=>'Acta ITP intersección', 'category'=>'Actas', 'type'=>'interseccion'],
];
$categories = array_values(array_unique(array_column($formats, 'category')));
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$category = is_string($_GET['categoria'] ?? null) && in_array($_GET['categoria'], $categories, true) ? $_GET['categoria'] : '';
$normalize = static fn(string $text): string => strtr(mb_strtolower($text, 'UTF-8'), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
$visible = 0;
$hasSearch = $query !== '' || $category !== '';
Page::start('Formatos', 'assets/css/formatos.css?v='.filemtime(__DIR__.'/assets/css/formatos.css'), null, true);
?>
<p class="formatos-intro">Busca y descarga los formatos disponibles en Word.</p>
<form class="formatos-filters" id="formatos-filters" method="get" role="search" aria-label="Buscar formatos">
  <div><label for="formato-categoria">Categoría</label><select id="formato-categoria" name="categoria">
    <option value="">Todas las categorías</option>
    <?php foreach ($categories as $item): ?><option value="<?= Page::escape($item) ?>" <?= $category === $item ? 'selected' : '' ?>><?= Page::escape($item) ?></option><?php endforeach; ?>
  </select></div>
  <div><label for="formato-buscar">Buscar formato</label><input id="formato-buscar" name="q" type="search" value="<?= Page::escape($query) ?>" placeholder="Ej.: acta, ITP, intersección" autocomplete="off"></div>
  <button type="submit" class="formato-download">Buscar</button>
</form>
<div class="formatos-results-wrap" id="formatos-results-wrap" <?= $hasSearch ? '' : 'hidden' ?>>
<table class="formatos-table" aria-label="Resultados de formatos">
  <thead><tr><th scope="col">Nombre del formato</th><th scope="col">Categoría</th><th scope="col">Archivo</th><th scope="col"><span class="formatos-sr-only">Descarga</span></th></tr></thead>
  <tbody>
<?php foreach ($formats as $format):
    $matches = $hasSearch && ($category === '' || $category === $format['category']) && str_contains($normalize($format['name'].' '.$format['category']), $normalize($query));
    if ($matches) $visible++;
?>
    <tr class="formato-row" data-category="<?= Page::escape($format['category']) ?>" data-search="<?= Page::escape($format['name'].' '.$format['category']) ?>" <?= $matches ? '' : 'hidden' ?>>
      <th scope="row"><?= Page::escape($format['name']) ?></th>
      <td><span class="formato-category"><?= Page::escape($format['category']) ?></span></td>
      <td><span class="formato-file">DOCX</span></td>
      <td><a href="itp_plantilla_descargar.php?tipo=<?= Page::escape($format['type']) ?>" class="formato-download" aria-label="Descargar <?= Page::escape($format['name']) ?> en Word"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M4 16v5h16v-5"/></svg><span>Descargar</span></a></td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="formatos-result" id="formatos-result" role="status" aria-live="polite"><?= !$hasSearch ? 'Escribe un nombre o selecciona una categoría para buscar formatos.' : ($visible ? $visible.' formato'.($visible === 1 ? '' : 's').' encontrado'.($visible === 1 ? '' : 's') : 'No se encontraron formatos. Prueba otra búsqueda o categoría.') ?></p>
<script src="assets/js/formatos.js?v=<?= filemtime(__DIR__.'/assets/js/formatos.js') ?>" defer></script>
<?php Page::end(); ?>
