<?php
declare(strict_types=1);
namespace App\Support;
use DOMDocument;
use DOMXPath;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use ZipArchive;

/** Personaliza una copia temporal de la plantilla ANTES de incorporar datos del expediente. */
final class ResponsibleTemplateProcessor extends TemplateProcessor
{
    private bool $officeTemplate=false;
    private ?array $officeSignature=null;
    private ?array $sourceProfile=null;
    public function useOfficeSignature(array $signer):void{$this->officeSignature=$signer;}
    public function saveAs($fileName):void {
        parent::saveAs($fileName);
        if(!$this->officeTemplate)return;
        $signer=$this->officeSignature;
        if($signer===null){
            $id=(int)($_GET['oficio_id']??0);
            if($id>0){$pdo=\App\Database\Database::connection();$row=(new \App\Repositories\OficioRepository($pdo))->find($id);if($row&&(new \App\Services\OficioFirmanteService($pdo))->available())$signer=\App\Services\OficioFirmanteService::document($row);}
        }
        if($signer)OficioSignatureWord::apply((string)$fileName,$signer,$this->sourceProfile??(isset($row)?Access::documentProfile($row):[]));
    }
    public function __construct($documentTemplate, ?array $profile = null) {
        $this->officeTemplate=in_array(basename((string)$documentTemplate),['oficio_camaras.docx','oficio_peritaje.docx','oficio_protocolo.docx','oficio_remitir_diligencia.docx','resultado_dosaje.docx','oficio_informe_medico.docx','oficio_defuncion_reniec.docx','oficio_sunarp_historial_transferencias.docx','oficio_informacion_certificado_uper.docx','oficio_informacion_diligencias_comisaria.docx','identificacion_cadaver_UTANFOR.docx','oficio_identificacion_vehiculo-DEPPIRV.docx'],true);
        $copy=tempnam(sys_get_temp_dir(),'uiat_tpl_');
        if($copy===false || !copy($documentTemplate,$copy))throw new RuntimeException('No se pudo preparar la plantilla.');
        try {
            $profile ??= self::contextProfile();
            $this->sourceProfile=$profile;
            $zip=new ZipArchive();if($zip->open($copy)!==true)throw new RuntimeException('Plantilla Word no disponible.');
            for($i=0;$i<$zip->numFiles;$i++) {
                $name=$zip->getNameIndex($i);
                if(!preg_match('~^word/(document|header\d*|footer\d*)\.xml$~',$name))continue;
                $xml=$zip->getFromIndex($i);if(!is_string($xml))continue;
                $dom=new DOMDocument();$dom->preserveWhiteSpace=true;
                if(!$dom->loadXML($xml,LIBXML_NONET))throw new RuntimeException('Plantilla XML inválida.');
                $xp=new DOMXPath($dom);$xp->registerNamespace('w','http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $afterName=false;$changed=false;
                foreach($xp->query('//w:p') as $paragraph) {
                    $nodes=iterator_to_array($xp->query('.//w:t',$paragraph));
                    $text=implode('',array_map(fn($n)=>$n->textContent,$nodes));
                    // Los saltos de línea del resumen no deben estirar los espacios
                    // al heredar la justificación de la plantilla.
                    if (strpos($text, '${acc_unidades_participantes}') !== false) {
                        $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
                        $properties = $xp->query('./w:pPr', $paragraph)->item(0);
                        if (!$properties) {
                            $properties = $dom->createElementNS($namespace, 'w:pPr');
                            $paragraph->insertBefore($properties, $paragraph->firstChild);
                        }
                        $alignment = $xp->query('./w:jc', $properties)->item(0);
                        if (!$alignment) {
                            $alignment = $dom->createElementNS($namespace, 'w:jc');
                            $properties->appendChild($alignment);
                        }
                        $alignment->setAttributeNS($namespace, 'w:val', 'left');
                        $changed = true;
                    }
                    $namePattern='/Giancarlo\s+(?:(?:Jorge|J\.)\s+)?MERINO\s+SANCHO/iu';
                    $hasName=(bool)preg_match($namePattern,$text);
                    $replacements=[];
                    if($hasName) {
                        if(!$profile)throw new RuntimeException('No se identificó al responsable del expediente para esta plantilla.');
                        $replacements[$namePattern]=(string)$profile['nombre'];
                    }
                    if($profile && ($hasName || $afterName))$replacements['/ST3\.?\s*PNP\.?|ST3\.(?=\s)/iu']=(string)($profile['grado']??'');
                    if($profile) {
                        $replacements['/(?:SA\s*[-–]\s*)?31486778(?![0-9@])/u']=($profile['cip']??'')!==''?(string)$profile['cip']:'CIP no consignado';
                        $replacements['/Unidad de Investigaci[oó]n de Accidentes de Tr[aá]nsito Norte|UIAT\s+Norte/iu']=(string)($profile['unidad']??'DEPIAT');
                        $replacements['/986571975/u']=($profile['telefono']??'')!==''?(string)$profile['telefono']:'teléfono no consignado';
                        $replacements['/31486778[^\s<]*@[^\s<]+/u']=(string)($profile['email']??'correo no consignado');
                    }
                    foreach($replacements as $pattern=>$replacement) {
                        $current=implode('',array_map(fn($n)=>$n->textContent,$nodes));
                        if(!preg_match_all($pattern,$current,$matches,PREG_OFFSET_CAPTURE))continue;
                        foreach(array_reverse($matches[0]) as [$match,$offset]) {
                            $start=$offset;$end=$offset+strlen($match);$cursor=0;$inserted=false;
                            foreach($nodes as $node) {
                                $value=$node->textContent;$length=strlen($value);$nodeEnd=$cursor+$length;
                                if($nodeEnd>$start && $cursor<$end) {
                                    $left=substr($value,0,max(0,$start-$cursor));$right=substr($value,min($length,max(0,$end-$cursor)));
                                    $node->textContent=$left.(!$inserted?$replacement:'').$right;$inserted=true;
                                    $node->setAttribute('xml:space','preserve');
                                }
                                $cursor=$nodeEnd;
                            }
                            $changed=true;
                        }
                    }
                    $afterName=$hasName;
                }
                if($changed)$zip->addFromString($name,$dom->saveXML());
            }
            WordPackageCompatibility::normalize($zip, false);
            $zip->close();parent::__construct($copy);
        } finally {if(is_file($copy))unlink($copy);}
    }
    /** Cada línea es un párrafo: solo los datos personales se justifican. */
    public function setParticipantSummary(string $value): void
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->loadXML($this->tempDocumentMainPart, LIBXML_NONET);
        $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', $namespace);
        foreach ($xp->query('//w:p') as $paragraph) {
            $text = '';
            foreach ($xp->query('.//w:t', $paragraph) as $node) $text .= $node->textContent;
            if (trim($text) !== '${acc_unidades_participantes}') continue;
            $personal = false;
            foreach (preg_split('/\r?\n/', $value) as $line) {
                if (trim($line) === '') continue;
                $copy = $paragraph->cloneNode(true);
                $properties = $xp->query('./w:pPr', $copy)->item(0);
                $runProperties = $xp->query('.//w:rPr', $copy)->item(0);
                $runProperties = $runProperties ? $runProperties->cloneNode(true) : null;
                foreach (iterator_to_array($copy->childNodes) as $child) {
                    if ($child !== $properties) $copy->removeChild($child);
                }
                if (!$properties) {
                    $properties = $dom->createElementNS($namespace, 'w:pPr');
                    $copy->appendChild($properties);
                }
                $alignment = $xp->query('./w:jc', $properties)->item(0);
                if (!$alignment) {
                    $alignment = $dom->createElementNS($namespace, 'w:jc');
                    $properties->appendChild($alignment);
                }
                $alignment->setAttributeNS($namespace, 'w:val', $personal ? 'both' : 'left');
                $run = $dom->createElementNS($namespace, 'w:r');
                if ($runProperties) $run->appendChild($runProperties);
                $content = $dom->createElementNS($namespace, 'w:t');
                $content->appendChild($dom->createTextNode($line));
                $run->appendChild($content);
                $copy->appendChild($run);
                $paragraph->parentNode->insertBefore($copy, $paragraph);
                // Los encabezados de rol preceden siempre a los datos personales.
                $personal = !$personal && !preg_match('/^UT-\d+\b/u', $line) && $line !== '-';
            }
            $paragraph->parentNode->removeChild($paragraph);
        }
        $this->tempDocumentMainPart = $dom->saveXML();
        $this->setValue('acc_unidades_participantes', $value);
    }

    public function setPoliceOccurrences(string $value): void
    {
        $ns='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $dom=new DOMDocument();$dom->preserveWhiteSpace=true;
        if(!$dom->loadXML($this->tempDocumentMainPart,LIBXML_NONET))throw new RuntimeException('Documento Word inválido.');
        $xp=new DOMXPath($dom);$xp->registerNamespace('w',$ns);
        foreach(iterator_to_array($xp->query('//w:p')) as $paragraph){
            $text=implode('',array_map(static fn($n)=>$n->textContent,iterator_to_array($xp->query('.//w:t',$paragraph))));
            if(!str_contains($text,'${itp_ocurrencia_policial}'))continue;
            foreach(PoliceOccurrences::split($value) as $item){
                $copy=$paragraph->cloneNode(true);
                $properties=$xp->query('./w:pPr',$copy)->item(0);
                $runProperties=$xp->query('.//w:rPr',$copy)->item(0)?->cloneNode(true);
                foreach(iterator_to_array($copy->childNodes) as $node)if($node!==$properties)$copy->removeChild($node);
                if(!$properties){$properties=$dom->createElementNS($ns,'w:pPr');$copy->appendChild($properties);}
                $alignment=$xp->query('./w:jc',$properties)->item(0);
                if(!$alignment){$alignment=$dom->createElementNS($ns,'w:jc');$properties->appendChild($alignment);}
                $alignment->setAttributeNS($ns,'w:val','both');
                $run=$dom->createElementNS($ns,'w:r');if($runProperties)$run->appendChild($runProperties);
                $content=$dom->createElementNS($ns,'w:t');$content->appendChild($dom->createTextNode(str_replace('${itp_ocurrencia_policial}',$item,$text)));
                $run->appendChild($content);$copy->appendChild($run);$paragraph->parentNode->insertBefore($copy,$paragraph);
            }
            $paragraph->parentNode->removeChild($paragraph);
        }
        $this->tempDocumentMainPart=$dom->saveXML();
    }

    private static function contextProfile(): ?array {
        if (is_array($GLOBALS['data']['responsable_documento'] ?? null)) return $GLOBALS['data']['responsable_documento'];
        foreach(['oficio','of','row','acta','manifestacion','registro'] as $key) {
            $row=$GLOBALS[$key]??null;
            if(is_array($row) && (!empty($row['gestion']) || !empty($row['responsable_documento'])))return Access::documentProfile($row);
        }
        foreach(['oficio','of','row','acta','manifestacion','registro'] as $key) {
            $row=$GLOBALS[$key]??null;
            if(is_array($row) && !empty($row['accidente_id']))return Access::profile((int)$row['accidente_id']);
        }
        $case=(int)($GLOBALS['accidenteId']??$GLOBALS['accidente_id']??$GLOBALS['accId']??$_GET['accidente_id']??0);
        if(!$case && isset($GLOBALS['acc']['id']))$case=(int)$GLOBALS['acc']['id'];
        if(!$case && isset($GLOBALS['accidente']['id']))$case=(int)$GLOBALS['accidente']['id'];
        return $case>0?Access::profile($case):null;
    }
}
