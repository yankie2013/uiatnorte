<?php
/** Instalador compartido: identidad registrada fija; datos vacíos completables. */
if (PHP_SAPI !== 'cli' || !isset($pdo)) { http_response_code(404); exit; }
$hasNN = in_array('es_nn', $pdo->query('SHOW COLUMNS FROM personas')->fetchAll(PDO::FETCH_COLUMN), true);
$conditions=[];
foreach (['num_doc','apellido_paterno','apellido_materno','nombres','fecha_nacimiento','departamento_nac','provincia_nac','distrito_nac','nombre_padre','nombre_madre'] as $field) {
    $allowNN = $hasNN && $field === 'nombres' ? "NOT (OLD.es_nn=1 AND NEW.es_nn=0 AND NEW.nn_identificada_en IS NOT NULL) AND " : '';
    $conditions[]="($allowNN NULLIF(TRIM(OLD.`$field`),'') IS NOT NULL AND NOT (OLD.`$field` <=> NEW.`$field`))";
}
$conditions[]="(NULLIF(TRIM(OLD.num_doc),'') IS NOT NULL AND NOT (OLD.tipo_doc <=> NEW.tipo_doc))";
$nnRules = $hasNN ? "
 IF NEW.es_nn=1 THEN
 SET NEW.nombres=CONCAT('NN ',LPAD(NEW.nn_numero,GREATEST(2,CHAR_LENGTH(NEW.nn_numero)),'0'));
 END IF;
 IF NOT (OLD.nn_accidente_id <=> NEW.nn_accidente_id) OR NOT (OLD.nn_numero <=> NEW.nn_numero)
    OR (OLD.es_nn=0 AND NEW.es_nn<>0) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='El origen NN es inmutable';
 END IF;
 IF OLD.es_nn=1 AND NEW.es_nn=0 AND (NEW.nn_identificada_en IS NULL OR NULLIF(TRIM(NEW.nombres),'') IS NULL OR NEW.nombres REGEXP '^NN[[:space:]]*[0-9]*$') THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Completa la identidad para identificar al NN';
 END IF;
" : '';
$pdo->exec('DROP TRIGGER IF EXISTS bu_personas_identidad_inmutable');
$pdo->exec("CREATE TRIGGER bu_personas_identidad_inmutable BEFORE UPDATE ON personas FOR EACH ROW BEGIN
 $nnRules
 IF ".implode(' OR ',$conditions)." THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='La identidad registrada es fija; solo se pueden completar los datos vacíos';
 END IF;
END");
