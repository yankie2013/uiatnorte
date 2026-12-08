<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/db.php';
require_once __DIR__ . '/word_filename_helper.php';

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require __DIR__ . '/vendor/autoload.php';
}
if (!class_exists(\PhpOffice\PhpWord\PhpWord::class) && is_file(__DIR__ . '/PHPWord-1.4.0/vendor/autoload.php')) {
    require __DIR__ . '/PHPWord-1.4.0/vendor/autoload.php';
}

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use App\Support\ResponsibleTemplateProcessor as TemplateProcessor;

if (!class_exists(PhpWord::class) || !class_exists(IOFactory::class)) {
    http_response_code(500);
    exit('PhpWord no esta disponible para generar el DOCX.');
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('SET NAMES utf8mb4');

$tmpDir = __DIR__ . '/tmp';
if (!is_dir($tmpDir)) {
    @mkdir($tmpDir, 0775, true);
}
Settings::setTempDir($tmpDir);
Settings::setOutputEscapingEnabled(true);

$accidenteId = (int) ($_GET['accidente_id'] ?? $_GET['id'] ?? 0);
if ($accidenteId <= 0) {
    http_response_code(400);
    exit('Falta ?accidente_id');
}

use function App\Support\DatosGeneralesInforme\{
    textv_doc, fecha_doc, csv_lines_doc, itp_value_doc, itp_has_via2_doc,
    add_heading_doc, add_pairs_doc, save_template_doc_dg
};
require_once __DIR__ . '/app/Support/DatosGeneralesInforme.php';

try {
    $report = \App\Support\DatosGeneralesInforme\load($pdo, $accidenteId);
} catch (\OutOfBoundsException $e) {
    http_response_code(404);
    exit('Accidente no encontrado.');
}
$accidente = $report['accidente'];
$generalPairs = $report['generalPairs'];
$markers = $report['markers'];
$itp = $report['itp'];

$filename = uiat_docx_filename(['DATOS_GENERALES', 'Accidente', $accidenteId], 'DATOS_GENERALES_' . $accidenteId);
$templatePath = __DIR__ . '/plantillas/word_informe_datos_generales.docx';
$useTemplate = is_file($templatePath) && (string) ($_GET['sin_plantilla'] ?? '') !== '1';
if ($useTemplate) {
    if (!class_exists(TemplateProcessor::class)) {
        http_response_code(500);
        exit('TemplateProcessor no esta disponible para usar la plantilla DOCX.');
    }

    $tmp = tempnam($tmpDir, 'dgtpl_');
    if ($tmp === false) {
        http_response_code(500);
        exit('No se pudo crear el archivo temporal.');
    }

    save_template_doc_dg($templatePath, $tmp, $markers, $report['intervention']['wordData']);

    while (ob_get_level()) {
        @ob_end_clean();
    }
    if (headers_sent($fileSent, $lineSent)) {
        @unlink($tmp);
        http_response_code(500);
        exit('No se pudo iniciar la descarga del DOCX porque ya habia salida previa en ' . $fileSent . ':' . $lineSent);
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    @unlink($tmp);
    exit;
}

$phpWord = new PhpWord();
$phpWord->setDefaultFontName('Arial');
$phpWord->setDefaultFontSize(10);
$phpWord->addTableStyle('PairTableDatosGenerales', [
    'borderSize' => 6,
    'borderColor' => 'D1D5DB',
    'cellMargin' => 80,
]);

$section = $phpWord->addSection([
    'marginTop' => 900,
    'marginBottom' => 900,
    'marginLeft' => 900,
    'marginRight' => 900,
]);

$section->addText('INFORME DE DATOS GENERALES DEL ACCIDENTE', ['bold' => true, 'size' => 15], ['align' => 'center', 'spaceAfter' => 120]);
add_pairs_doc($section, [
    'Accidente' => '#' . $accidenteId,
    'SIDPOL' => textv_doc($accidente['sidpol'] ?? ''),
    'Registro SIDPOL' => textv_doc($accidente['registro_sidpol'] ?? ''),
    'Nro. informe policial' => textv_doc($accidente['nro_informe_policial'] ?? ''),
]);

add_heading_doc($section, 'II. DATOS DE LA INTERVENCION');
add_pairs_doc($section, $generalPairs);
$phpWord->addNumberingStyle('InterventionDashes', ['type'=>'singleLevel', 'levels'=>[['format'=>'bullet','text'=>'-','left'=>1134,'hanging'=>397,'tabPos'=>1134,'font'=>'Arial']]]);
foreach (\App\Support\InterventionSections::TITLES as $key=>$title) {
    $section->addText($title, ['bold'=>true,'underline'=>'single','size'=>12,'color'=>'000000'], ['indentation'=>['left'=>340],'keepNext'=>true,'spaceBefore'=>160]);
    foreach (\App\Support\InterventionSections::lines((string)($report['intervention']['wordData'][$key]??'')) as $line) {
        $section->addListItem($line,0,['name'=>'Arial','size'=>12],'InterventionDashes',['alignment'=>'both','spaceAfter'=>0]);
    }
}


add_heading_doc($section, 'III. INFORME TECNICO POLICIAL (ITP)');
if ($itp === []) {
    $section->addText('Sin ITP registrado para este accidente.', ['italic' => true, 'size' => 10, 'color' => '666666']);
} else {
    add_pairs_doc($section, [
        'Registro ITP' => '#' . (int) ($itp['id'] ?? 0),
        'Fecha ITP' => fecha_doc($itp['fecha_itp'] ?? ''),
        'Hora ITP' => textv_doc($itp['hora_itp'] ?? ''),
        'Forma de la via' => textv_doc($itp['forma_via'] ?? ''),
        'Punto de referencia' => textv_doc($itp['punto_referencia'] ?? ''),
        'Ubicacion GPS' => textv_doc($itp['ubicacion_gps'] ?? ''),
        'Localizacion de unidades' => preg_split('/\r?\n/', (string)($itp['localizacion_unidades'] ?? '')),
        'Ocurrencia policial' => \App\Support\PoliceOccurrences::split($markers['itp_ocurrencia_policial']??'-'),
        'Llegada al lugar' => textv_doc($itp['llegada_lugar'] ?? ''),
    ]);

    add_heading_doc($section, 'Via 1', 2);
    add_pairs_doc($section, [
        'Descripcion' => textv_doc($itp['descripcion_via1'] ?? ''),
        'Configuracion' => textv_doc($itp['configuracion_via1'] ?? ''),
        'Material' => textv_doc($itp['material_via1'] ?? ''),
        'Senializacion' => itp_value_doc($itp, 'senializacion_via1'),
        'Ordenamiento' => textv_doc($itp['ordenamiento_via1'] ?? ''),
        'Iluminacion' => textv_doc($itp['iluminacion_via1'] ?? ''),
        'Visibilidad' => textv_doc($itp['visibilidad_via1'] ?? ''),
        'Intensidad' => textv_doc($itp['intensidad_via1'] ?? ''),
        'Fluidez' => textv_doc($itp['fluidez_via1'] ?? ''),
        'Medidas' => csv_lines_doc($itp['medidas_via1'] ?? ''),
        'Observaciones' => csv_lines_doc($itp['observaciones_via1'] ?? ''),
    ]);

    if (itp_has_via2_doc($itp)) {
        add_heading_doc($section, 'Via 2', 2);
        add_pairs_doc($section, [
            'Descripcion' => textv_doc($itp['descripcion_via2'] ?? ''),
            'Configuracion' => textv_doc($itp['configuracion_via2'] ?? ''),
            'Material' => textv_doc($itp['material_via2'] ?? ''),
            'Senializacion' => itp_value_doc($itp, 'senializacion_via2'),
            'Ordenamiento' => textv_doc($itp['ordenamiento_via2'] ?? ''),
            'Iluminacion' => textv_doc($itp['iluminacion_via2'] ?? ''),
            'Visibilidad' => textv_doc($itp['visibilidad_via2'] ?? ''),
            'Intensidad' => textv_doc($itp['intensidad_via2'] ?? ''),
            'Fluidez' => textv_doc($itp['fluidez_via2'] ?? ''),
            'Medidas' => csv_lines_doc($itp['medidas_via2'] ?? ''),
            'Observaciones' => csv_lines_doc($itp['observaciones_via2'] ?? ''),
        ]);
    }

    add_heading_doc($section, 'Evidencias', 2);
    add_pairs_doc($section, [
        'Evidencia biologica' => textv_doc($itp['evidencia_biologica'] ?? ''),
        'Evidencia fisica' => textv_doc($itp['evidencia_fisica'] ?? ''),
        'Evidencia material' => textv_doc($itp['evidencia_material'] ?? ''),
    ]);
}

$tmp = tempnam($tmpDir, 'dgacc_');
if ($tmp === false) {
    http_response_code(500);
    exit('No se pudo crear el archivo temporal.');
}

IOFactory::createWriter($phpWord, 'Word2007')->save($tmp);

while (ob_get_level()) {
    @ob_end_clean();
}

if (headers_sent($fileSent, $lineSent)) {
    @unlink($tmp);
    http_response_code(500);
    exit('No se pudo iniciar la descarga del DOCX porque ya habia salida previa en ' . $fileSent . ':' . $lineSent);
}

header('Content-Description: File Transfer');
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($tmp));
readfile($tmp);
@unlink($tmp);
exit;
