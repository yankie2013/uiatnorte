<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$source=file_get_contents(dirname(__DIR__).'/acta_entrega_vehiculo_descargar.php');
$start=strpos($source,'function acta_name(');$end=strpos($source,'$id = (int)');eval(substr($source,$start,$end-$start));
$start=strpos($source,'$usesConductorAsOwner =');$end=strpos($source,'$composite =');$logic=substr($source,$start,$end-$start);
$deliveryVehicles=[['placa'=>'PRUEBA']];
$row=array_fill_keys(['propietario_tipo_doc','propietario_num_doc','propietario_domicilio','propietario_celular','propietario_email','representante_tipo_doc','representante_num_doc','rol_legal','ruc','domicilio_fiscal','razon_social','tipo_propietario'], '');
$row+=['conductor_tipo_doc'=>'DNI','conductor_num_doc'=>'11111111','conductor_nombres'=>'Conductor','conductor_apellido_paterno'=>'Prueba','conductor_apellido_materno'=>'','conductor_domicilio'=>'','conductor_celular'=>'','conductor_email'=>'','fecha_entrega'=>'2026-12-05','hora_inicio'=>'10:00','accidente_distrito'=>'Distrito de prueba','propietario_vehiculo_id'=>null,'receptor'=>['tipo'=>'otra','nombre'=>'Familiar de prueba','tipo_documento'=>'DNI','numero_documento'=>'01234567','calidad'=>'Hijo','domicilio'=>'']];
eval($logic);
if(!str_contains($ownerPresentation,'Familiar de prueba')||!str_contains($ownerPresentation,'en calidad de Hijo')||str_contains($ownerPresentation,'en calidad de propietario'))throw new RuntimeException('Recipient wording is wrong.');
if(!str_contains($deliveryText,'01234567')||str_contains($deliveryText,'su propietaria'))throw new RuntimeException('Delivery clause misidentifies recipient.');
// Fill the actual presentation fields and delivery paragraph.
$template=new PhpOffice\PhpWord\TemplateProcessor(dirname(__DIR__).'/plantillas/acta_entrega_vehiculo.docx');
foreach($template->getVariables() as $key)$template->setValue($key,match($key){'acta_presentacion_propietario'=>$ownerPresentation,'acta_receptor_entrega'=>$deliveryText,default=>'Dato de prueba'});
$tmp=tempnam(sys_get_temp_dir(),'acta_recipient_');$template->saveAs($tmp);$zip=new ZipArchive();$zip->open($tmp);$xml=$zip->getFromName('word/document.xml');$zip->close();unlink($tmp);
$doc=new DOMDocument();if(!$doc->loadXML($xml))throw new RuntimeException('Invalid generated Word XML.');
if(!str_contains($doc->textContent,'Familiar de prueba')||!str_contains($doc->textContent,'01234567')||!str_contains($doc->textContent,'en calidad de Hijo'))throw new RuntimeException('Recipient did not reach Word.');
echo "PASS: manual receiver presentation, capacity, DNI and generated Word XML.\n";
