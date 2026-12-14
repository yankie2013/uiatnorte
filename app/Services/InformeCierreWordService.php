<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\ResponsibleTemplateProcessor;
use App\Support\WordPackageCompatibility;
use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Original Word seals and signature boxes, kept together after the annex list. */
final class InformeCierreWordService
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public function generate(array $profile,string $output,?DateTimeImmutable $date=null):void
    {
        $processor=new ResponsibleTemplateProcessor(dirname(__DIR__,2).'/plantillas/analisis_del_informe.docx',$profile);
        $processor->saveAs($output);
        $zip=new ZipArchive();
        if($zip->open($output)!==true)throw new RuntimeException('No se pudo preparar el cierre del informe.');
        try{
            $dom=new DOMDocument();
            if(!$dom->loadXML($zip->getFromName('word/document.xml'),LIBXML_NONET))throw new RuntimeException('Modelo del cierre inválido.');
            $xp=new DOMXPath($dom);$xp->registerNamespace('w',self::W);
            $body=$xp->query('/w:document/w:body')->item(0);
            $started=false;$finished=false;$kept=[];
            foreach(iterator_to_array($body->childNodes) as $node){
                if($node->localName==='sectPr')continue;
                $text=implode('',array_map(static fn($n)=>$n->textContent,iterator_to_array($xp->query('.//w:t',$node))));
                if(str_starts_with(trim($text),'Santa Rosa,'))$started=true;
                if($started&&!$finished){$kept[]=$node;if(str_contains($text,'JEFE DEL GMIAT'))$finished=true;}
                else $body->removeChild($node);
            }
            if(!$started||!$finished)throw new RuntimeException('Falta el bloque original de sellos del informe.');
            $date=($date??new DateTimeImmutable('now',new DateTimeZone('America/Lima')))->setTimezone(new DateTimeZone('America/Lima'));
            $months=[1=>'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
            $line='Santa Rosa, '.$date->format('j').' de '.$months[(int)$date->format('n')].' de '.$date->format('Y').'.';
            foreach($xp->query('.//w:t',$kept[0]) as $i=>$node)$node->textContent=$i===0?$line:'';
            foreach($kept as $i=>$paragraph){
                $pr=$xp->query('w:pPr',$paragraph)->item(0);
                if(!$pr){$pr=$dom->createElementNS(self::W,'w:pPr');$paragraph->insertBefore($pr,$paragraph->firstChild);}
                foreach(['keepNext','keepLines','spacing'] as $tag)foreach(iterator_to_array($xp->query('w:'.$tag,$pr)) as $old)$pr->removeChild($old);
                $pr->appendChild($dom->createElementNS(self::W,'w:keepLines'));
                if($i<count($kept)-1)$pr->appendChild($dom->createElementNS(self::W,'w:keepNext'));
                $spacing=$dom->createElementNS(self::W,'w:spacing');
                $spacing->setAttributeNS(self::W,'w:before','0');
                $spacing->setAttributeNS(self::W,'w:after','0');
                $pr->appendChild($spacing);
            }
            // Reserve real line height for the floating original drawings. Link the
            // entire closing to this final spacer so it moves together when necessary.
            $last=$kept[count($kept)-1];
            $xp->query('w:pPr',$last)->item(0)->appendChild($dom->createElementNS(self::W,'w:keepNext'));
            $spacer=$dom->createElementNS(self::W,'w:p');$pr=$dom->createElementNS(self::W,'w:pPr');
            $spacing=$dom->createElementNS(self::W,'w:spacing');$spacing->setAttributeNS(self::W,'w:line','2000');$spacing->setAttributeNS(self::W,'w:lineRule','exact');$spacing->setAttributeNS(self::W,'w:after','0');$pr->appendChild($spacing);$spacer->appendChild($pr);
            $body->insertBefore($spacer,$xp->query('w:sectPr',$body)->item(0));
            // Red is a template editing cue, not part of the final signature block.
            foreach($xp->query('//w:color') as $color){$color->setAttributeNS(self::W,'w:val','000000');$color->removeAttributeNS(self::W,'themeColor');}
            WordPackageCompatibility::clearParagraphIds($dom);
            $zip->addFromString('word/document.xml',$dom->saveXML());
            WordPackageCompatibility::normalize($zip);
        }finally{$zip->close();}
    }
}
