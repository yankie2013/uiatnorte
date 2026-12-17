<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../../bootstrap/app.php';

use App\Support\CatalogInsertPolicy;

$options = getopt('', ['apply']);
$pdo = \App\Database\Database::connection();
$changes = [];
// Validar todos antes de ejecutar DDL (MySQL no permite revertirlo con rollback).
foreach (CatalogInsertPolicy::guards() as $table => $guard) {
    $name = 'rbac_'.$table.'_insert';
    $st = $pdo->prepare('SELECT ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');
    $st->execute([$name]);
    if ($st->fetchColumn() === false) {
        throw new RuntimeException("Falta el trigger $name. Ejecute primero la migración multiusuario.");
    }
    $row = $pdo->query('SHOW CREATE TRIGGER `'.$name.'`')->fetch(PDO::FETCH_ASSOC);
    $original = $row['SQL Original Statement'];
    $sql = CatalogInsertPolicy::replaceGuard($original, $guard);
    if ($sql !== $original) $changes[$name] = [$original, $sql];
}
echo count($changes)." permisos de creación por actualizar.\n";
if (!isset($options['apply'])) {
    foreach ($changes as $name => $_) echo "PLAN: $name\n";
    echo "Use --apply para aplicar. Edición, eliminación y auditoría se conservan.\n";
    exit;
}
foreach ($changes as $name => [$original, $sql]) {
    $pdo->exec('DROP TRIGGER `'.$name.'`');
    try { $pdo->exec($sql); }
    catch (Throwable $e) { $pdo->exec($original); throw $e; }
    echo "Actualizado: $name\n";
}
echo "Catálogos reutilizables actualizados.\n";
