<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Repositories/DocumentoVehiculoRepository.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE documento_vehiculo_activos (involucrado_vehiculo_id INTEGER, perito_peritaje TEXT)');
$pdo->exec('CREATE TABLE involucrados_vehiculos_activos (id INTEGER)');
$pdo->exec('INSERT INTO involucrados_vehiculos_activos VALUES (1)');
$insert = $pdo->prepare('INSERT INTO documento_vehiculo_activos VALUES (?, ?)');
$name = 'ST3. PNP Valentin FERNANDEZ NOLASCO';
foreach ([[1,$name], [1,' '.$name.' '], [1,''], [1,null], [99,'Documento no visible']] as $row) $insert->execute($row);
$repo = new App\Repositories\DocumentoVehiculoRepository($pdo);
if ($repo->peritosRegistrados() !== [$name]) throw new RuntimeException('Expected unique saved names from visible documents only.');
$insert->execute([1,'SO1. PNP Otro Perito']);
if (count($repo->peritosRegistrados()) !== 2) throw new RuntimeException('New saved names must become available.');
echo "PASS: saved names, trimming, duplicates, empty values and visible documents.\n";
