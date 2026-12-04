<?php
declare(strict_types=1);
namespace App\Support;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Keep generated Word settings consistent with the package's available parts. */
final class WordPackageCompatibility
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    public static function normalize(ZipArchive $zip, bool $preserveLineSpacing = true): void
    {
        $d=new DOMDocument();if(!$d->loadXML(self::readPart($zip, 'word/settings.xml'),LIBXML_NONET))throw new RuntimeException('Configuración Word no válida.');
        $x=new DOMXPath($d);$x->registerNamespace('w',self::W);$x->registerNamespace('m','http://schemas.openxmlformats.org/officeDocument/2006/math');
        if($preserveLineSpacing)foreach(iterator_to_array($x->query('//w:mailMerge')) as $merge)$merge->parentNode->removeChild($merge);
        // The prepared models omit note parts; their separator IDs must not survive.
        foreach (['footnote', 'endnote'] as $note) {
            if ($zip->locateName('word/'.$note.'s.xml') !== false) continue;
            foreach (iterator_to_array($x->query('/w:settings/w:'.$note.'Pr/w:'.$note)) as $reference) {
                $reference->parentNode->removeChild($reference);
            }
        }

        $update=$x->query('//w:updateFields')->item(0);
        if(!$update && $preserveLineSpacing)$update=$d->createElementNS(self::W,'w:updateFields');
        elseif($update)$update->parentNode->removeChild($update);
        // CT_Settings places updateFields before shape defaults and note settings.
        $before=$x->query('/w:settings/w:hdrShapeDefaults|/w:settings/w:footnotePr|/w:settings/w:endnotePr|/w:settings/w:compat|/w:settings/w:docVars|/w:settings/w:rsids|/w:settings/m:mathPr')->item(0);
        if($update)$d->documentElement->insertBefore($update,$before);
        // Opening a generated report must not request a global field refresh.
        if($update)$update->setAttributeNS(self::W,'w:val','false');
        if($preserveLineSpacing){
        $compat=$x->query('//w:compat')->item(0);if(!$compat){$compat=$d->createElementNS(self::W,'w:compat');$d->documentElement->appendChild($compat);}
        $shift=$x->query('w:doNotExpandShiftReturn',$compat)->item(0);
        if(!$shift && $preserveLineSpacing)$shift=$d->createElementNS(self::W,'w:doNotExpandShiftReturn');
        elseif($shift)$compat->removeChild($shift);
        // Compatibility flags precede the extensible compatSetting collection.
        if($shift)$compat->insertBefore($shift,$compat->firstChild);
        }
        $zip->addFromString('word/settings.xml',$d->saveXML());
        self::spaceHeadings($zip);
    }

    /** Some libzip versions cannot read a replaced entry until changes are saved. */
    private static function readPart(ZipArchive $zip, string $name): string
    {
        $xml = $zip->getFromName($name);
        if ($xml === false && $zip->locateName($name) !== false) {
            $path = $zip->filename;
            if (!$zip->close() || $zip->open($path) !== true) {
                throw new RuntimeException('No se pudo guardar y reabrir la plantilla Word.');
            }
            $xml = $zip->getFromName($name);
        }
        if (!is_string($xml) || $xml === '') {
            throw new RuntimeException('No se pudo leer la parte de la plantilla Word: '.$name);
        }
        return $xml;
    }

    /** A 12pt gap before each heading separates it from the previous section. */
    private static function spaceHeadings(ZipArchive $zip): void
    {
        $styles=new DOMDocument();$document=new DOMDocument();
        if(!$styles->loadXML(self::readPart($zip, 'word/styles.xml'),LIBXML_NONET)
            ||!$document->loadXML(self::readPart($zip, 'word/document.xml'),LIBXML_NONET))throw new RuntimeException('Formato Word no válido.');
        $sx=new DOMXPath($styles);$sx->registerNamespace('w',self::W);
        $headings=[];$parents=[];
        foreach($sx->query('/w:styles/w:style') as $style){
            $id=$style->getAttributeNS(self::W,'styleId');
            $name=$sx->evaluate('string(w:name/@w:val)',$style);
            $level=$sx->evaluate('string(w:pPr/w:outlineLvl/@w:val)',$style);
            if(($level!==''&&(int)$level<9)||preg_match('/^(?:heading|título|titulo|ttulo)\s*\d/iu',$name.' '.$id))$headings[$id]=true;
            $parents[$id]=$sx->evaluate('string(w:basedOn/@w:val)',$style);
        }
        $xp=new DOMXPath($document);$xp->registerNamespace('w',self::W);
        foreach($xp->query('//w:body//w:p') as $paragraph){
            $style=$xp->evaluate('string(w:pPr/w:pStyle/@w:val)',$paragraph);$seen=[];$heading=false;
            while($style!==''&&!isset($seen[$style])){
                if(isset($headings[$style])){$heading=true;break;}
                $seen[$style]=true;$style=$parents[$style]??'';
            }
            if(!$heading)continue;
            $properties=$xp->query('w:pPr',$paragraph)->item(0);
            $spacing=$xp->query('w:spacing',$properties)->item(0);
            if(!$spacing){
                $spacing=$document->createElementNS(self::W,'w:spacing');
                $before=$xp->query('w:ind|w:contextualSpacing|w:mirrorIndents|w:suppressOverlap|w:jc|w:textDirection|w:textAlignment|w:textboxTightWrap|w:outlineLvl|w:divId|w:cnfStyle|w:rPr|w:sectPr|w:pPrChange',$properties)->item(0);
                $properties->insertBefore($spacing,$before);
            }
            $spacing->setAttributeNS(self::W,'w:before',(string)max(240,(int)$spacing->getAttributeNS(self::W,'before')));
            $spacing->setAttributeNS(self::W,'w:beforeAutospacing','0');
            $spacing->removeAttributeNS(self::W,'beforeLines');
            // Word otherwise suppresses the gap between headings sharing a style.
            $contextual=$xp->query('w:contextualSpacing',$properties)->item(0);
            if($contextual)$contextual->setAttributeNS(self::W,'w:val','false');
        }
        $zip->addFromString('word/document.xml',$document->saveXML());
    }

    public static function clearParagraphIds(DOMDocument $document): void
    {
        $xpath=new DOMXPath($document);$xpath->registerNamespace('w',self::W);
        foreach($xpath->query('//w:body//w:p') as $paragraph){
            $paragraph->removeAttributeNS('http://schemas.microsoft.com/office/word/2010/wordml','paraId');
            $paragraph->removeAttributeNS('http://schemas.microsoft.com/office/word/2010/wordml','textId');
        }
    }
}
