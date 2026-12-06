<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$options = getopt('', ['database:', 'apply']);
require __DIR__ . '/../../db.php';
$database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if (($options['database'] ?? '') !== $database) { fwrite(STDERR, "Confirme --database=NOMBRE_REAL.\n"); exit(2); }
if (!isset($options['apply'])) { echo "PLAN: los anexos heredan el permiso de edición del expediente del documento.\n"; exit; }
foreach (['INSERT', 'UPDATE', 'DELETE'] as $event) {
    $row = $event === 'DELETE' ? 'OLD' : 'NEW';
    $guard = "rbac_case((SELECT accidente_id FROM documentos_recibidos WHERE id=$row.documento_recibido_id))";
    if ($event === 'UPDATE') $guard .= ' AND rbac_case((SELECT accidente_id FROM documentos_recibidos WHERE id=OLD.documento_recibido_id))';
    $name = 'rbac_documentos_recibidos_anexos_' . strtolower($event);
    $pdo->exec("DROP TRIGGER IF EXISTS `$name`");
    $pdo->exec("CREATE TRIGGER `$name` BEFORE $event ON documentos_recibidos_anexos FOR EACH ROW BEGIN
        IF COALESCE(@rbac_migration,0)<>1 THEN
          IF NOT COALESCE(($guard),0) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sin permiso para modificar los anexos de este expediente'; END IF;
        END IF; END");
}
echo "Permisos de anexos actualizados; auditoría conservada.\n";
