<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$options = getopt('', ['database:', 'apply']);
require __DIR__.'/../../db.php';
$database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if (($options['database'] ?? '') !== $database) { fwrite(STDERR, "Indica --database=NOMBRE_REAL para seleccionar la base de destino.\n"); exit(2); }
if (!isset($options['apply'])) { echo "Destino: $database. Agregar estado NN, numeración por expediente y transición de identificación. Sin cambios.\n"; exit; }
$columns = $pdo->query('SHOW COLUMNS FROM personas')->fetchAll(PDO::FETCH_COLUMN);
foreach (['es_nn'=>'TINYINT(1) NOT NULL DEFAULT 0', 'nn_accidente_id'=>'INT NULL', 'nn_numero'=>'INT UNSIGNED NULL', 'nn_identificada_en'=>'DATETIME NULL', 'nn_vinculada_id'=>'INT NULL'] as $name=>$type) {
    if (!in_array($name, $columns, true)) $pdo->exec("ALTER TABLE personas ADD COLUMN `$name` $type");
}
$indexes = $pdo->query('SHOW INDEX FROM personas')->fetchAll(PDO::FETCH_ASSOC);
if (!in_array('uq_persona_nn_expediente', array_column($indexes,'Key_name'), true)) $pdo->exec('ALTER TABLE personas ADD UNIQUE KEY uq_persona_nn_expediente(nn_accidente_id,nn_numero)');
$pdo->exec('DROP TRIGGER IF EXISTS bi_personas_nn');
$pdo->exec("CREATE TRIGGER bi_personas_nn BEFORE INSERT ON personas FOR EACH ROW BEGIN
 IF NEW.es_nn=1 THEN
 IF NEW.nn_accidente_id IS NULL OR NEW.nn_numero IS NULL OR NEW.nn_numero<1 OR NEW.num_doc IS NOT NULL THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='El NN requiere un expediente y un número; no admite documento';
 END IF;
 SET NEW.nombres=CONCAT('NN ',LPAD(NEW.nn_numero,GREATEST(2,CHAR_LENGTH(NEW.nn_numero)),'0'));
 END IF;
END");
require __DIR__.'/persona_identidad_trigger.php';
echo "Soporte NN instalado en $database. No se alteraron personas existentes ni sus participaciones.\n";
