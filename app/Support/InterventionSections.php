<?php
declare(strict_types=1);
namespace App\Support;

use PDO;
use RuntimeException;
use DOMDocument;
use DOMXPath;
use ZipArchive;

final class InterventionSections
{
    public const SECTION = 'datos-intervencion';
    public const TITLES = ['antecedentes'=>'B. ANTECEDENTES','diligencias'=>'C. DILIGENCIAS EFECTUADAS','documentos'=>'D. DOCUMENTOS RECIBIDOS'];
    public static function lines(string $text): array {
        return array_values(array_filter(array_map(static fn($line)=>trim(preg_replace('/^\s*[-–—]\s*/u','', $line)),preg_split('/\R/u',$text) ?: []),static fn($line)=>$line!==''));
    }
    public static function load(PDO $pdo, int $case): array {
        $s=$pdo->prepare('SELECT contenido, version FROM accidente_analisis_informe WHERE accidente_id=? AND seccion=?');
        $s->execute([$case,self::SECTION]);$row=$s->fetch(PDO::FETCH_ASSOC);
        return ['data'=>$row ? json_decode($row['contenido'],true,32,JSON_THROW_ON_ERROR) : [],'version'=>(int)($row['version']??0)];
    }
    /** Preserve the template's heading-2 numbering and add native dash lists. */
    public static function appendWord(string $path, array $data): void {
        $w='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $zip=new ZipArchive();if($zip->open($path)!==true)throw new RuntimeException('No se pudo abrir el Word.');
        try {
            $dom=new DOMDocument();$dom->loadXML($zip->getFromName('word/document.xml'),LIBXML_NONET);
            $xp=new DOMXPath($dom);$xp->registerNamespace('w',$w);
            $body=$xp->query('/w:document/w:body')->item(0);
            $heading=null;
            foreach($xp->query('./w:p',$body) as $p) {
                if(trim(implode('',array_map(static fn($n)=>$n->textContent,iterator_to_array($xp->query('.//w:t',$p)))))==='SITUACIÓN')$heading=$p;
            }
            if(!$heading)throw new RuntimeException('La plantilla no contiene el título Situación.');
            $numbering=new DOMDocument();$numbering->loadXML($zip->getFromName('word/numbering.xml'),LIBXML_NONET);
            $nx=new DOMXPath($numbering);$nx->registerNamespace('w',$w);
            $max=static function($nodes) { $max=0;foreach($nodes as $n)$max=max($max,(int)$n->nodeValue);return $max+1; };
            $aid=$max($nx->query('//w:abstractNum/@w:abstractNumId'));$nid=$max($nx->query('//w:num/@w:numId'));
            $fragment=$numbering->createDocumentFragment();
            $fragment->appendXML('<w:abstractNum xmlns:w="'.$w.'" w:abstractNumId="'.$aid.'"><w:multiLevelType w:val="singleLevel"/><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="-"/><w:lvlJc w:val="left"/><w:pPr><w:tabs><w:tab w:val="num" w:pos="1134"/></w:tabs><w:ind w:left="1134" w:hanging="397"/></w:pPr><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/></w:rPr></w:lvl></w:abstractNum>');
            $firstNum=$nx->query('/w:numbering/w:num')->item(0);$numbering->documentElement->insertBefore($fragment,$firstNum);
            $fragment=$numbering->createDocumentFragment();$fragment->appendXML('<w:num xmlns:w="'.$w.'" w:numId="'.$nid.'"><w:abstractNumId w:val="'.$aid.'"/></w:num>');$numbering->documentElement->appendChild($fragment);
            $anchor=$xp->query('./w:sectPr',$body)->item(0);
            // Insert before the template's trailing blank lines, after Situation's final field.
            for($tail=$body->lastChild;$tail;$tail=$tail->previousSibling){
                if($tail->nodeType!==XML_ELEMENT_NODE||$tail->localName==='sectPr')continue;
                if($tail->localName!=='p'||trim($tail->textContent)!=='')break;
                $anchor=$tail;
            }
            foreach(self::TITLES as $key=>$title) {
                $p=$heading->cloneNode(true);
                $p->removeAttributeNS('http://schemas.microsoft.com/office/word/2010/wordml','paraId');
                $p->removeAttributeNS('http://schemas.microsoft.com/office/word/2010/wordml','textId');
                $props=$xp->query('./w:pPr',$p)->item(0);
                foreach(iterator_to_array($p->childNodes) as $node)if($node!==$props)$p->removeChild($node);
                $r=$dom->createElementNS($w,'w:r');$t=$dom->createElementNS($w,'w:t');$t->appendChild($dom->createTextNode(substr($title,3)));$r->appendChild($t);$p->appendChild($r);$body->insertBefore($p,$anchor);
                foreach(self::lines((string)($data[$key]??'')) as $line) {
                    $p=$dom->createElementNS($w,'w:p');$f=$dom->createDocumentFragment();
                    $f->appendXML('<w:pPr xmlns:w="'.$w.'"><w:numPr><w:ilvl w:val="0"/><w:numId w:val="'.$nid.'"/></w:numPr><w:spacing w:after="0" w:afterAutospacing="0"/><w:ind w:left="1134" w:hanging="397"/><w:jc w:val="both"/></w:pPr><w:r xmlns:w="'.$w.'"><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="24"/></w:rPr><w:t/></w:r>');$p->appendChild($f);
                    $xp->query('.//w:t',$p)->item(0)->appendChild($dom->createTextNode($line));$body->insertBefore($p,$anchor);
                }
            }
            $zip->addFromString('word/document.xml',$dom->saveXML());$zip->addFromString('word/numbering.xml',$numbering->saveXML());
        } finally {$zip->close();}
    }
}
