<?php
use App\Support\WorkspacePage as SearchPage;

$searchValue = static fn(mixed $value, string $fallback): string => trim((string) $value) !== '' ? trim((string) $value) : $fallback;
$searchPlate = static function (mixed $value): string {
    $plate = trim((string) $value);
    return $plate === '' || preg_match('/^SPLACA/i', $plate) ? 'Sin placa registrada' : $plate;
};
?>
<section class="search-results" aria-label="Resultados de la búsqueda">
  <div class="search-results-heading"><h2>Expedientes encontrados</h2><span><?= count($rows) ?><?= $more ? '+' : '' ?> en esta página</span></div>
  <?php if (!$rows): ?><p class="search-empty">No hay expedientes para esta búsqueda.</p><?php endif; ?>
  <div class="search-grid" role="region" aria-label="Tabla de expedientes" tabindex="0">
  <table><thead><tr><th scope="col">N°</th><th scope="col">SIDPOL</th><th scope="col">Fecha y hora</th><th scope="col">Lugar</th><th scope="col">Distrito</th><th scope="col">Comisaría / Jurisdicción</th><th scope="col">Estado</th><th scope="col">Participación</th><th scope="col">Nombres y apellidos</th><th scope="col">Unidad / Placa del participante</th><th scope="col">Vehículos del expediente</th><th scope="col">Responsable del caso</th><th scope="col">Consulta</th></tr></thead><tbody>
  <?php foreach ($rows as $index => $row):
      $case = (int) $row['id'];
      $href = 'gestion_expedientes.php?id=' . $case;
      $participants = $resultDetails['participants'][$case] ?? [];
      $vehicles = $resultDetails['vehicles'][$case] ?? [];
      $date = trim((string) ($row['fecha_accidente'] ?? ''));
      $parsedDate = $date !== '' && !str_starts_with($date, '0000-00-00') ? date_create_immutable($date) : false;
      $span = max(1, count($participants));
      foreach ($participants ?: [null] as $personIndex => $person):
  ?>
    <tr>
      <?php if ($personIndex === 0): ?>
      <th scope="row" rowspan="<?= $span ?>"><?= ($page - 1) * 50 + $index + 1 ?></th>
      <td rowspan="<?= $span ?>"><a class="js-case-modal-trigger" data-case-id="<?= $case ?>" href="<?= SearchPage::escape($href) ?>"><?= SearchPage::escape($searchValue($row['registro_sidpol'] ?? '', 'Sin SIDPOL registrado')) ?></a></td>
      <td rowspan="<?= $span ?>"><?= SearchPage::escape($parsedDate ? $parsedDate->format('d/m/Y H:i') : 'Sin fecha y hora registradas') ?></td>
      <td rowspan="<?= $span ?>" class="search-grid-text"><?= SearchPage::escape($searchValue(\App\Support\AccidentPlace::fromRecord($row, 'lugar', $case), 'Sin lugar registrado')) ?></td>
      <td rowspan="<?= $span ?>"><?= SearchPage::escape($searchValue($row['distrito_nombre'] ?? '', 'Sin distrito registrado')) ?></td>
      <td rowspan="<?= $span ?>" class="search-grid-text"><?= SearchPage::escape($searchValue($row['jurisdiccion'] ?? '', 'Sin jurisdicción registrada')) ?></td>
      <td rowspan="<?= $span ?>"><?= SearchPage::escape($searchValue($row['estado'] ?? '', 'Sin estado registrado')) ?></td>
      <?php endif; ?>
      <td><?= $person ? SearchPage::escape($searchValue($person['rol'] ?? '', 'Rol no registrado')) : '—' ?></td>
      <td class="search-grid-text"><?php
          $name = $person ? trim(implode(' ', [$person['nombres'] ?? '', $person['apellido_paterno'] ?? '', $person['apellido_materno'] ?? ''])) : '';
          echo SearchPage::escape($person ? $searchValue($name, 'Sin nombre registrado') : 'Sin participantes registrados.');
      ?></td>
      <td><?php foreach ($person['vehicles'] ?? [] as $vehicle): ?><div><?= SearchPage::escape(trim((string)($vehicle['orden_participacion'] ?? '')).' · '.$searchPlate($vehicle['placa'] ?? '')) ?></div><?php endforeach; ?></td>
      <?php if ($personIndex === 0): ?>
      <td rowspan="<?= $span ?>"><?php foreach ($vehicles as $vehicle): ?><div><?= SearchPage::escape(trim((string)($vehicle['orden_participacion'] ?? '')).' · '.$searchPlate($vehicle['placa'] ?? '')) ?></div><?php endforeach; ?><?= !$vehicles ? 'Sin vehículos registrados' : '' ?></td>
      <td rowspan="<?= $span ?>" class="search-grid-text"><?= SearchPage::escape(responsible_label($row['responsable'] ?? null, $row['responsable_grado'] ?? null)) ?></td>
      <td rowspan="<?= $span ?>"><a class="js-case-modal-trigger" data-case-id="<?= $case ?>" href="<?= SearchPage::escape($href) ?>">Ver gestión →</a></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; endforeach; ?>
  </tbody></table></div>
  <nav class="actions" aria-label="Páginas de resultados">
    <?php $query = ['q' => $q, 'filtro' => $filter, 'distrito' => $districtFilter ?? '', 'comisaria_id' => $stationFilter ?? '']; ?>
    <?php if ($page > 1): ?><a href="?<?= SearchPage::escape(http_build_query($query + ['pagina' => $page - 1])) ?>">← Anterior</a><?php endif; ?>
    <?php if ($more): ?><a href="?<?= SearchPage::escape(http_build_query($query + ['pagina' => $page + 1])) ?>">Siguiente →</a><?php endif; ?>
  </nav>
</section>
