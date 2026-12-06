<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../../bootstrap/app.php';
$options = getopt('', ['apply']);
$pdo = \App\Database\Database::connection();
$name = 'rbac_tipo_diligencia_insert';
$row = $pdo->query('SHOW CREATE TRIGGER `'.$name.'`')->fetch(PDO::FETCH_ASSOC);
$original = $row['SQL Original Statement'];
$guard = "EXISTS(SELECT 1 FROM usuarios WHERE id=@actor_id AND activo=1 AND rol IN ('admin','jefe_emi','adjunto'))";
$sql = preg_replace_callback('/IF NOT COALESCE\(\((.*?)\),0\) THEN/s', static fn($m) => 'IF NOT COALESCE(('.$guard.'),0) THEN', $original, 1, $count);
if ($count !== 1) throw new RuntimeException('No se reconoce el permiso del trigger. No se modificó nada.');
if (!isset($options['apply'])) {
    echo "PLAN: permitir agregar tipos de diligencia a admin, JEFE EMI y adjunto. Actualización, eliminación y auditoría sin cambios. Use --apply.\n";
    exit;
}
if ($sql !== $original) {
    $pdo->exec('DROP TRIGGER `'.$name.'`');
    try { $pdo->exec($sql); }
    catch (Throwable $e) { $pdo->exec($original); throw $e; }
}
echo "Permiso de creación de tipos de diligencia actualizado.\n";
