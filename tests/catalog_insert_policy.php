<?php
declare(strict_types=1);
require __DIR__.'/../bootstrap/app.php';
use App\Support\CatalogInsertPolicy;

$guards = CatalogInsertPolicy::guards();
foreach ($guards as $table => $guard) {
    $prefix = "CREATE TRIGGER `rbac_{$table}_insert` BEFORE INSERT ON `$table` FOR EACH ROW BEGIN IF COALESCE(@rbac_migration,0)<>1 THEN ";
    $suffix = " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sin permiso para modificar este registro'; END IF; SET @test=1; END IF; END";
    $original = $prefix.'IF NOT COALESCE((rbac_admin()),0)'.$suffix;
    $expected = $prefix.'IF NOT COALESCE(('.$guard.'),0)'.$suffix;
    $actual = CatalogInsertPolicy::replaceGuard($original, $guard);
    if ($actual !== $expected) throw new RuntimeException("Se alteró contenido ajeno al permiso: $table");
    if (CatalogInsertPolicy::replaceGuard($actual, $guard) !== $actual) throw new RuntimeException("No es idempotente: $table");
}
try {
    CatalogInsertPolicy::replaceGuard('CREATE TRIGGER formato_desconocido', $guards['tipo_diligencia']);
    throw new LogicException('Se aceptó un trigger desconocido');
} catch (RuntimeException $e) {
    if ($e instanceof LogicException) throw $e;
}
echo 'OK: '.count($guards)." catálogos, sustitución acotada, idempotencia y rechazo de formato desconocido.\n";
