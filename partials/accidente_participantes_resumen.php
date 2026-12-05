<?php
(static function () use ($summaryUnits, $personas, $propietarios, $policias, $familiares, $abogados, $accidente_id, $manifestacionPersonaOptions) {
    $canManageParticipants = \App\Support\Access::canEdit((int) $accidente_id);
    $lastRoleGroup = '';
    $relativesShown = []; $lawyersShown = [];
    $renderPerson = null;
    $renderPerson = static function (array $person, string $role, string $target, string $name = '', bool $includeFamily = true) use (&$lastRoleGroup, &$renderPerson, $familiares, $abogados, $propietarios, &$relativesShown, &$lawyersShown): void {
        $roleKey = mb_strtolower($role);
        $roleGroup = match (true) {
            str_contains($roleKey, 'conductor') => 'Conductor',
            str_contains($roleKey, 'ocupante') => 'Ocupantes',
            str_contains($roleKey, 'pasajero') => 'Pasajeros',
            str_contains($roleKey, 'propietario') => 'Propietario',
            str_contains($roleKey, 'peat') => 'Peatones',
            str_contains($roleKey, 'testig') => 'Testigos',
            str_contains($roleKey, 'policial') => 'Efectivos policiales',
            str_contains($roleKey, 'familiar') => 'Familiares',
            str_contains($roleKey, 'abogado') => 'Abogados',
            default => $role,
        };
        $roleTone = match ($roleGroup) {
            'Conductor' => 'blue', 'Ocupantes', 'Pasajeros' => 'teal',
            'Propietario', 'Testigos' => 'amber', 'Familiares' => 'violet',
            'Abogados' => 'indigo', 'Efectivos policiales' => 'green',
            default => 'blue',
        };
        $roleIcon = match ($roleGroup) {
            'Conductor' => '🚘',
            'Ocupantes', 'Pasajeros' => '💺',
            'Propietario' => '🔑',
            'Peatones' => '🚶',
            'Efectivos policiales' => '👮',
            'Familiares' => '👥',
            'Abogados' => '⚖️',
            default => '👤',
        };
        $mobileIconPath = match ($roleGroup) {
            'Conductor' => 'M4 16V9l2-4h12l2 4v7 M4 10h16 M7 14h1 M16 14h1 M6 16v3 M18 16v3',
            'Propietario' => 'M14 4a5 5 0 1 1-3 9l-7 7H2v-3l7-7a5 5 0 0 1 5-6 M16 7h.01',
            'Abogados' => 'M12 3v17 M6 20h12 M4 7h16 M6 7l-4 7h8L6 7 M18 7l-4 7h8l-4-7',
            default => 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0 M4 21v-2a8 8 0 0 1 16 0v2',
        };
        if ($lastRoleGroup !== $roleGroup) {
            echo '<h4 class="overview-role-group overview-person-group-heading" data-tone="' . h($roleTone) . '">' . h($roleGroup) . ':</h4>';
            $lastRoleGroup = $roleGroup;
        }
        $related = [];
        $companyOwner = null;
        $representedId = 0;
        if (str_starts_with($target, 'persona-')) {
            $representedId = (int) ($person['persona_id'] ?? 0);
            foreach ($includeFamily ? $familiares : [] as $relative) {
                if ((int) ($relative['fallecido_inv_id'] ?? 0) !== (int) ($person['involucrado_id'] ?? 0)) continue;
                $relativesShown[(int) $relative['id']] = true;
                $related[] = [project_prefixed_record($relative, 'fam_'), 'Familiar · ' . ($relative['parentesco'] ?? ''), 'familiar-registro-' . (int) $relative['id']];
            }
        } elseif (str_starts_with($target, 'propietario-registro-')) {
            foreach ($propietarios as $owner) {
                if ($target !== 'propietario-registro-' . (int) $owner['id']) continue;
                if (($owner['tipo_propietario'] ?? '') === 'JURIDICA') {
                    $companyOwner = $owner;
                    $representedId = (int) ($owner['representante_persona_id'] ?? 0);
                } else {
                    $representedId = (int) ($owner['propietario_persona_id'] ?? 0);
                }
                break;
            }
        } elseif (str_starts_with($target, 'familiar-registro-')) {
            foreach ($familiares as $relative) if ($target === 'familiar-registro-' . (int) $relative['id']) $representedId = (int) ($relative['familiar_persona_id'] ?? 0);
        }
        if ($representedId > 0) foreach ($abogados as $lawyer) {
            if ((int) ($lawyer['persona_id'] ?? 0) !== $representedId) continue;
            $lawyersShown[(int) $lawyer['id']] = true;
            $related[] = [$lawyer, 'Abogado', 'sidebar-abogado-' . (int) $lawyer['id']];
        }
        if ($related) echo '<div class="overview-linked-row">';
        $phone = preg_replace('/\D+/', '', (string) ($person['celular'] ?? ''));
        if (strlen($phone) === 9) $phone = '51' . $phone;
        ?>
        <div class="participant-overview-person<?= needs_occ($person) ? ' is-fatal' : '' ?><?= $roleGroup === 'Testigos' ? ' is-witness' : '' ?>" data-tone="<?= h($roleTone) ?>">
          <span class="overview-person-icon" aria-hidden="true"><span class="overview-legacy-icon"><?= needs_occ($person) ? '💀' : h($roleIcon) ?></span><svg class="overview-modern-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="<?= h($mobileIconPath) ?>"/></svg></span>
          <div class="overview-person-info">
            <span class="overview-person-role-glass"><?= h($roleGroup) ?></span>
            <?php if ($role !== $roleGroup && !in_array($roleGroup, ['Conductor', 'Abogados'], true)): ?><div class="overview-person-role"><?= h($role) ?></div><?php endif; ?>
            <strong><?= h($name !== '' ? $name : person_label($person)) ?></strong>
            <?php if ($roleGroup === 'Abogados'): ?><span class="overview-condition"><?= !empty($person['es_actual']) ? '✅' : 'Anterior' ?></span><?php endif; ?>
            <p><?php if (!empty($person['lesion'])): ?><span class="overview-condition <?= h(lesion_chip_class((string) $person['lesion'])) ?>"><?= h($person['lesion']) ?></span> <?php endif; ?><span class="overview-person-meta"><?= h(person_heading_meta($person)) ?></span></p>
            <?php if ($phone !== '' && $companyOwner === null): ?><p>Celular: <?= h($person['celular']) ?></p><?php endif; ?>
            <?php if ($companyOwner !== null): ?>
              <?php if (!empty($companyOwner['ruc'])): ?><p>RUC <?= h($companyOwner['ruc']) ?></p><?php endif; ?>
              <div class="overview-company-representative">
                <div class="overview-person-role"><?= h(trim((string) ($companyOwner['rol_legal'] ?? '')) ?: 'Representante legal / gerente') ?></div>
                <?php if (!empty($companyOwner['representante_persona_id'])):
                    $representative = project_prefixed_record($companyOwner, 'rep_');
                    foreach (['domicilio', 'celular', 'email'] as $field) {
                        if ((int) ($companyOwner['snapshot_guardado'] ?? 0) === 1) {
                            $representative[$field] = $companyOwner[$field . '_rep_snapshot'] ?? '';
                        }
                    }
                ?>
                  <strong><?= h(person_label($representative)) ?></strong>
                  <?php if (trim((string) ($representative['num_doc'] ?? '')) !== ''): ?><p><?= h(trim((string) ($representative['tipo_doc'] ?? '') . ' ' . $representative['num_doc'])) ?></p><?php endif; ?>
                  <?php foreach (['celular' => 'Celular', 'email' => 'Correo', 'domicilio' => 'Domicilio'] as $field => $label): ?>
                    <?php if (trim((string) ($representative[$field] ?? '')) !== ''): ?><p><?= h($label) ?>: <?= h($representative[$field]) ?></p><?php endif; ?>
                  <?php endforeach; ?>
                  <?php
                    $representativePhone = preg_replace('/\D+/', '', (string) ($representative['celular'] ?? ''));
                    if (strlen($representativePhone) === 9) $representativePhone = '51' . $representativePhone;
                  ?>
                  <?php if ($representativePhone !== ''): ?>
                    <div class="case-person-actions" style="margin-top:6px" aria-label="Contacto del representante">
                      <?= render_whatsapp_message_actions($representativePhone, whatsapp_message_pack($GLOBALS['modalidades'] ?? [], $GLOBALS['A']['fecha_accidente'] ?? null, \App\Support\AccidentPlace::fromRecord($GLOBALS['A'], 'lugar', (int) ($GLOBALS['A']['id'] ?? 0)), $GLOBALS['A']['registro_sidpol'] ?? null)) ?>
                    </div>
                  <?php endif; ?>
                <?php else: ?><p class="overview-person-meta">Sin representante registrado.</p><?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
          <div class="case-person-actions">
            <?php if ($phone !== ''): ?>
              <?php $overviewWhatsAppMessages=whatsapp_message_pack($GLOBALS['modalidades']??[], $GLOBALS['A']['fecha_accidente']??null, \App\Support\AccidentPlace::fromRecord($GLOBALS['A'], 'lugar', (int) ($GLOBALS['A']['id'] ?? 0)), $GLOBALS['A']['registro_sidpol']??null); ?>
              <?= render_whatsapp_message_actions($phone,$overviewWhatsAppMessages) ?>
            <?php endif; ?>

          </div>
          <button type="button" class="participant-card-open js-sidebar-view-person" data-person-target="<?= h($target) ?>" data-vehicle-only="0" aria-label="Abrir ficha de <?= h($name !== '' ? $name : person_label($person)) ?>"></button>
        </div>
        <?php
        if ($related) {
            $savedGroup = $lastRoleGroup;
            echo '<aside class="overview-related-people" aria-label="Familiares y defensa vinculados">';
            foreach ($related as [$linkedPerson, $linkedRole, $linkedTarget]) {
                $lastRoleGroup = '';
                $renderPerson($linkedPerson, $linkedRole, $linkedTarget);
            }
            echo '</aside></div>';
            $lastRoleGroup = $savedGroup;
        }
    };
    $vehiclesWithOwner = [];
    foreach ($propietarios as $owner) {
        $vehiclesWithOwner[(int) ($owner['vehiculo_inv_id'] ?? 0)] = true;
    }
    $peopleWithFamily = [];
    foreach ($familiares as $relative) {
        $peopleWithFamily[(int) ($relative['fallecido_inv_id'] ?? 0)] = true;
    }
    $vehiclesWithDriver = [];
    foreach ($personas as $person) {
        if (is_conductor($person)) {
            $vehiclesWithDriver[(int) ($person['vehiculo_id'] ?? $person['veh_id'] ?? 0)] = true;
        }
    }
    $renderFamilyActions = static function (array $people) use ($accidente_id, $canManageParticipants, $peopleWithFamily): void {
        if (!$canManageParticipants) return;
        $deceased = array_values(array_filter($people, static fn(array $person): bool => needs_occ($person)));
        foreach ($deceased as $person) {
            $id = (int) ($person['involucrado_id'] ?? 0);
            if ($id <= 0 || isset($peopleWithFamily[$id])) continue;
            $label = '+ Familiar' . (count($people) > 1 ? ' · ' . person_label($person) : '');
            echo '<a class="overview-add-related" href="familiar_fallecido_nuevo.php?accidente_id=' . (int) $accidente_id . '&amp;fallecido_inv_id=' . $id . '" title="Agregar familiar de ' . h(person_label($person)) . '">' . h($label) . '</a>';
        }
    };
    $unitIndex = 0;
    $seen = []; $ownersSeen = [];
    ?>
    <section class="participants-overview" aria-label="Resumen de todos los participantes">
      <div class="overview-title-actions">
        <h2>Participantes</h2>
        <div class="case-new-actions">
          <button class="btn-shell btn-nuevo case-new-trigger case-command-button js-case-new-trigger" type="button" aria-expanded="false" aria-controls="case-new-menu">NUEVO</button>
          <div class="case-new-menu" id="case-new-menu" hidden>
            <a class="case-new-item js-participant-list" href="involucrados_personas_listar.php?accidente_id=<?= (int) $accidente_id ?>"><span class="case-new-icon" aria-hidden="true">👤</span><span>Persona involucrada<small>Ver listado de personas</small></span></a>
            <a class="case-new-item js-participant-list" href="involucrados_vehiculos_listar.php?accidente_id=<?= (int) $accidente_id ?>"><span class="case-new-icon" aria-hidden="true">🚘</span><span>Vehículo involucrado<small>Ver listado de vehículos</small></span></a>
            <a class="case-new-item js-participant-list" href="familiar_fallecido_listar.php?accidente_id=<?= (int) $accidente_id ?>"><span class="case-new-icon" aria-hidden="true">👥</span><span>Familiar<small>Ver listado de familiares</small></span></a>
            <a class="case-new-item js-participant-list" href="propietario_vehiculo_listar.php?accidente_id=<?= (int) $accidente_id ?>"><span class="case-new-icon" aria-hidden="true">🔑</span><span>Propietario<small>Ver listado de propietarios</small></span></a>
            <a class="case-new-item js-participant-list" href="abogado_listar.php?accidente_id=<?= (int) $accidente_id ?>"><span class="case-new-icon" aria-hidden="true">⚖️</span><span>Abogado<small>Ver listado de abogados</small></span></a>
            <a class="case-new-item js-participant-list" href="policial_interviniente_listar.php?accidente_id=<?= (int) $accidente_id ?>"><span class="case-new-icon" aria-hidden="true">👮</span><span>Efectivo policial<small>Ver listado de efectivos</small></span></a>
          </div>
        </div>
        <a class="btn-shell btn-citacion case-command-button js-citations-panel" href="citacion_listar.php?accidente_id=<?= (int) $accidente_id ?>&return_to=<?= urlencode('accidente_vista_tabs.php?accidente_id=' . (int) $accidente_id . '&tab=participantes') ?>"><span class="case-command-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4 M17 3v4 M3 11h18 M8 15h3 M8 18h6"/></svg></span>CITACIONES</a>
        <div class="case-manifest-actions">
          <button class="btn-shell case-manifest-trigger case-command-button js-case-manifest-trigger" type="button" aria-expanded="false" aria-controls="case-manifest-menu"><span class="case-command-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H5v18h14V11 M9 15l1-4 9-9 3 3-9 9-4 1 M8 18h7"/></svg></span>MANIFESTACIÓN</button>
          <div class="case-new-menu case-manifest-menu" id="case-manifest-menu" hidden>
            <?php if ($manifestacionPersonaOptions === []): ?>
              <div class="case-manifest-empty">No hay personas vinculadas al accidente para crear una manifestación.</div>
            <?php else: ?>
              <form class="case-manifest-form js-case-manifest-form" action="documento_manifestacion_nuevo.php" method="get">
                <label for="case-manifest-persona">Persona</label>
                <select id="case-manifest-persona" name="persona_id" required>
                  <option value="">Seleccionar persona...</option>
                  <?php foreach ($manifestacionPersonaOptions as $manifestacionPersona): ?>
                    <option value="<?= (int) $manifestacionPersona['persona_id'] ?>" data-rol-id="<?= (int) $manifestacionPersona['rol_id'] ?>"><?= h(manifestacion_persona_icono($manifestacionPersona['condicion']) . ' ' . $manifestacionPersona['nombre'] . ($manifestacionPersona['condicion'] !== '' ? ' — ' . $manifestacionPersona['condicion'] : '')) ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="hidden" name="rol_id" value="" class="js-case-manifest-role">
                <input type="hidden" name="accidente_id" value="<?= (int) $accidente_id ?>">
                <input type="hidden" name="return_to" value="<?= h('accidente_vista_tabs.php?accidente_id=' . (int) $accidente_id . '&tab=participantes') ?>">
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <section id="case-citations-panel" hidden aria-label="Citaciones del expediente">
        <button type="button" class="btn-shell" id="case-citations-back">← Participantes</button>
        <iframe id="case-citations-frame" title="Listado de citaciones" data-src="citacion_listar.php?accidente_id=<?= (int) $accidente_id ?>&amp;embed=1" style="width:100%;min-height:500px;border:0;margin-top:14px"></iframe>
      </section>
      <section id="case-participant-list-panel" hidden aria-label="Listado de participantes">
        <iframe id="case-participant-list-frame" title="Listado de participantes" style="width:100%;min-height:500px;border:0;margin-top:12px"></iframe>
      </section>
      <div id="case-participants-content">
      <?php foreach ($summaryUnits as $unit):
          $unitDrivers = array_values(array_filter($unit['personas'], 'is_conductor'));
          $unitHasDeceasedDriver = (bool) array_filter($unitDrivers, 'needs_occ');
          $unitHue = 190 + (($unitIndex++ * 47) % 100);
      ?>
        <article class="participant-overview-unit<?= $unitHasDeceasedDriver ? ' is-fatal-unit' : '' ?>" style="--unit-accent:<?= $unitHasDeceasedDriver ? '#b54d55' : 'hsl('.$unitHue.' 42% 43%)' ?>;">
          <header class="overview-unit-heading"><h3><?= h(rtrim(summary_unit_heading($unit), ':')) ?></h3>

          <span class="overview-unit-drivers">
            <?php if ($unitDrivers): ?>
              <span><?= count($unitDrivers) === 1 ? 'Conductor:' : 'Conductores:' ?></span>
              <?php foreach ($unitDrivers as $driverIndex => $driver): ?>
                <?php $driverAge = trim((string) ($driver['edad'] ?? '')); ?>
                <?= $driverIndex > 0 ? ' · ' : '' ?><span class="overview-driver<?= needs_occ($driver) ? ' is-fatal' : '' ?>"><strong><?= h(person_label($driver)) ?> (<?= h($driverAge !== '' ? $driverAge . ' años' : 'edad no registrada') ?>)</strong><?php if (needs_occ($driver)): ?> <span class="overview-driver-status">Fallecido</span><?php endif; ?></span>
              <?php endforeach; ?>
            <?php else: ?>
              <span>Conductor no registrado</span>
            <?php endif; ?>
          </span>
          <?php if ($canManageParticipants): ?>
            <span class="overview-unit-add-actions">
              <?php foreach ($unit['vehiculos'] as $linkedVehicle):
                $linkedVehicleId = (int) ($linkedVehicle['veh_id'] ?? 0);
                $linkedParticipationId = (int) ($linkedVehicle['inv_vehiculo_id'] ?? 0);
                $linkedPlate = (string) ($linkedVehicle['veh_placa'] ?: 'Sin placa');
                $suffix = count($unit['vehiculos']) > 1 ? ' · ' . $linkedPlate : '';
              ?>
                <?php if ($linkedVehicleId > 0 && !isset($vehiclesWithDriver[$linkedVehicleId])): ?><a class="overview-add-related" href="involucrados_personas_nuevo.php?accidente_id=<?= (int) $accidente_id ?>&amp;vehiculo_id=<?= $linkedVehicleId ?>" title="Agregar conductor del vehículo <?= h($linkedPlate) ?>">+ Conductor<?= h($suffix) ?></a><?php endif; ?>
                <?php if ($linkedParticipationId > 0 && !isset($vehiclesWithOwner[$linkedParticipationId])): ?><a class="overview-add-related" href="propietario_vehiculo_nuevo.php?accidente_id=<?= (int) $accidente_id ?>&amp;vehiculo_inv_id=<?= $linkedParticipationId ?>" title="Agregar propietario del vehículo <?= h($linkedPlate) ?>">+ Propietario<?= h($suffix) ?></a><?php endif; ?>
              <?php endforeach; ?>
            </span>
          <?php endif; ?>
          <?php $renderFamilyActions($unit['personas']); ?></header>
          <?php foreach ($unit['vehiculos'] as $vehicle): ?>
          <section class="participant-relation-card relation-ownership" aria-label="Vehículo, propietario y defensa">
            <h4 class="participant-relation-title">Vehículo y propietario</h4>
            <div class="participant-relation-members">
            <div class="overview-unit-vehicle">
              <span class="overview-vehicle-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m5 10 1.5-4h11L19 10M4 10h16v8H4zM7 18v2m10-2v2M7 13h1m8 0h1M9 16h6"/></svg></span>
              <div class="overview-unit-vehicle-info">
                <div class="overview-vehicle-identity">
                  <strong><?= h($vehicle['veh_placa'] ?: 'Sin placa registrada') ?></strong>
                <span class="overview-unit-vehicle-type"><?= h(trim((string) ($vehicle['veh_tipo'] ?? '')) ?: 'Tipo no registrado') ?></span>
                </div>
              </div>
              <button type="button" class="participant-card-open js-sidebar-view-person" data-person-target="expediente-vehiculo-<?= (int) $vehicle['inv_vehiculo_id'] ?>" data-vehicle-only="1" aria-label="Abrir ficha del vehículo <?= h($vehicle['veh_placa'] ?: 'sin placa registrada') ?>"></button>
            </div>
            <?php
              foreach ($propietarios as $owner) {
                  $ownerVehicle = (int) ($owner['vehiculo_inv_id'] ?? 0);
                  $matches = $ownerVehicle > 0
                      ? $ownerVehicle === (int) ($vehicle['inv_vehiculo_id'] ?? 0)
                      : trim((string) ($owner['orden_participacion'] ?? '')) === trim((string) $unit['ut']);
                  if (!$matches || isset($ownersSeen[(int) $owner['id']])) continue;
                  $ownersSeen[(int) $owner['id']] = true;
                  $renderPerson(project_prefixed_record($owner, 'owner_'), 'Propietario del vehículo · ' . ($owner['placa'] ?? ''), 'propietario-registro-' . (int) $owner['id'], (string) ($owner['razon_social'] ?? ''), false);
              }
            ?>
            </div>
          </section>
          <?php endforeach; ?>
          <?php if (!$unit['personas']): ?>
            <p class="overview-person-meta overview-unit-pending"><span aria-hidden="true">◷</span> Pendiente de registrar conductor, pasajeros u ocupantes.</p>
          <?php endif; ?>
          <?php
          $lastRoleGroup = '';
          $unitPeople = $unit['personas'];
          usort($unitPeople, static fn(array $a, array $b): int => (is_conductor($b) <=> is_conductor($a)) ?: strcmp((string) ($a['orden_persona'] ?? ''), (string) ($b['orden_persona'] ?? '')));
          foreach ($unitPeople as $person) {
              $seen[(int) $person['involucrado_id']] = true;
              $role = (string) ($person['rol_nombre'] ?? 'Participante');
              if (is_pasajero_ocupante($person) && !empty($person['orden_persona'])) $role .= ' "' . $person['orden_persona'] . '"';
              echo '<section class="participant-relation-card relation-person"><h4 class="participant-relation-title">' . h(is_conductor($person) ? 'Conductor y defensa' : $role . ' y defensa') . '</h4><div class="participant-relation-members">';
              $renderPerson($person, $role, 'persona-' . (int) $person['involucrado_id'], '', false);
              echo '</div></section>';
          }
          foreach ($unitPeople as $person) {
              if (!needs_occ($person)) continue;
              $linkedRelatives = array_filter($familiares, static fn(array $relative): bool => (int) ($relative['fallecido_inv_id'] ?? 0) === (int) $person['involucrado_id']);
              if (!$linkedRelatives) continue;
              echo '<section class="participant-relation-card relation-family"><h4 class="participant-relation-title">Familiares y defensa de <button type="button" class="relation-deceased-link js-sidebar-view-person" data-person-target="persona-' . (int) $person['involucrado_id'] . '" data-vehicle-only="0">' . h(person_label($person)) . '</button> · Fallecido</h4><div class="participant-relation-members">';
              foreach ($linkedRelatives as $relative) {
                  $relativesShown[(int) $relative['id']] = true;
                  $renderPerson(project_prefixed_record($relative, 'fam_'), 'Familiar · ' . ($relative['parentesco'] ?? ''), 'familiar-registro-' . (int) $relative['id']);
              }
              echo '</div></section>';
          } ?>
        </article>
      <?php endforeach; ?>
      <?php foreach ($personas as $person): if (isset($seen[(int) $person['involucrado_id']])) continue; ?>
        <?php
        $isWitness = str_contains(role_key($person), 'testig');
        $personAge = trim((string) ($person['edad'] ?? ''));
        ?>
        <article class="participant-overview-unit<?= needs_occ($person) ? ' is-fatal-unit' : '' ?><?= $isWitness ? ' is-witness-unit' : '' ?>"><header><h3><?= h(trim((string) ($person['orden_participacion'] ?? '') . ' · ' . (string) ($person['rol_nombre'] ?? 'Participante'), ' ·')) ?></h3>
          <span class="overview-unit-drivers overview-participant-name"><strong><?= h(person_label($person)) ?> (<?= h($personAge !== '' ? $personAge . ' años' : 'edad no registrada') ?>)</strong></span>
          <?php $renderFamilyActions([$person]); ?></header>
        <?php $renderPerson($person, (string) ($person['rol_nombre'] ?? 'Participante'), 'persona-' . (int) $person['involucrado_id']); ?></article>
      <?php endforeach; ?>
      <?php foreach ($propietarios as $owner) { if (isset($ownersSeen[(int) $owner['id']])) continue;
          $renderPerson(project_prefixed_record($owner, 'owner_'), 'Propietario del vehículo · ' . ($owner['placa'] ?? ''), 'propietario-registro-' . (int) $owner['id'], (string) ($owner['razon_social'] ?? ''));
      }
      ?>
      <section class="overview-police-group">
        <header class="overview-role-group" data-tone="green">
          <h3>Efectivos policiales</h3>
          <?php if (!$policias): ?>
            <a class="overview-add-related" href="policial_interviniente_nuevo.php?accidente_id=<?= (int) $accidente_id ?>">+ Policía</a>
          <?php endif; ?>
        </header>
        <?php
        $lastRoleGroup = 'Efectivos policiales';
        foreach ($policias as $person) $renderPerson($person, 'Efectivo policial', 'policia-registro-' . (int) $person['id']);
        if (!$policias) echo '<p class="overview-person-meta">No hay efectivos policiales registrados.</p>';
        ?>
      </section>
      <?php
      foreach ($familiares as $person) if (!isset($relativesShown[(int) $person['id']])) $renderPerson(project_prefixed_record($person, 'fam_'), 'Familiar · ' . ($person['parentesco'] ?? ''), 'familiar-registro-' . (int) $person['id']);
      foreach ($abogados as $person) if (!isset($lawyersShown[(int) $person['id']])) $renderPerson($person, 'Abogado', 'sidebar-abogado-' . (int) $person['id']);
      if (!$personas && !$summaryUnits && !$propietarios && !$policias && !$familiares && !$abogados) echo '<p>No hay participantes registrados.</p>';
      ?>
      </div>
    </section>
<?php })(); ?>
