<?php
declare(strict_types=1);
require __DIR__.'/diligencia_estado_guardar.php';
$property->setValue(null, $p);
$_SESSION['user'] = ['id'=>1, 'rol'=>'jefe_emi'];
$p->exec('ALTER TABLE diligencias_pendientes ADD COLUMN estado_manual TEXT DEFAULT NULL');
$repo = new App\Repositories\DiligenciaInboxRepository($p);
$check($repo->find(3)['estado'] === 'Realizado', 'Existing automatic status preserved');
// Task 3 has an office and a received reply, which normally imply completion.
foreach (['Pendiente', 'En proceso', 'Realizado'] as $next) {
    $row = $repo->changeState(3, $next);
    $check($row['estado'] === $next, 'Manual selection overrides linked evidence: '.$next);
    $check($p->query('SELECT estado_manual FROM diligencias_pendientes WHERE id=3')->fetchColumn() === $next, 'Manual selection persisted');
    $detail = (new App\Repositories\DiligenciaPendienteRepository($p))->find(3);
    $check($detail['estado'] === $next, 'Detail matches inbox');
    $results = $repo->search('', $next);
    $check(in_array(3, array_map('intval', array_column($results['rows'], 'id')), true), 'State filter includes manual selection');
    $check($results['total'] === $repo->counts()[$next], 'Counters match filtered list');
}
$p->exec('UPDATE diligencias_pendientes SET estado_manual=NULL, estado=\'Pendiente\' WHERE id=3');
$check($repo->find(3)['estado'] === 'Realizado', 'NULL preserves automatic calculation');
$property->setValue(null, null);
unset($_SESSION['user']);
echo "PASS: manual status persists across detail, inbox, filters and counters.\n";
