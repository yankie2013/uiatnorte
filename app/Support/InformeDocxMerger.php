<?php
declare(strict_types=1);
namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Merge native Word packages, preserving source styles, lists and related parts. */
final class InformeDocxMerger
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const R='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const REL='http://schemas.openxmlformats.org/package/2006/relationships';
    private const CT='http://schemas.openxmlformats.org/package/2006/content-types';
    private ZipArchive $out;
    private ZipArchive $source;
    private DOMDocument $document;
    private DOMDocument $styles;
    private DOMDocument $numbers;
    private DOMDocument $rels;
    private DOMDocument $types;
    private DOMDocument $sourceTypes;
    private array $styleMap=[],$numMap=[],$abstractMap=[],$partMap=[],$headings=[],$documentReferences=[];
    private string $prefix='';
    private ?string $defaultStyle=null;
    private int $drawingId=1,$bookmarkId=1;

    public function merge(array $parts,string $output): void
    {
        if(!$parts || !copy($parts[0]['path'],$output))throw new RuntimeException('No se pudo iniciar el informe completo.');
        $this->out=new ZipArchive();if($this->out->open($output)!==true)throw new RuntimeException('No se pudo abrir el informe.');
        try{
            $this->document=$this->read($this->out,'word/document.xml');$this->styles=$this->read($this->out,'word/styles.xml');$this->numbers=$this->read($this->out,'word/numbering.xml');$this->rels=$this->read($this->out,'word/_rels/document.xml.rels');$this->types=$this->read($this->out,'[Content_Types].xml');
            $this->headings=[];$body=$this->xp($this->document)->query('/w:document/w:body')->item(0);
            $this->collectHeadings($this->document,$this->styles,'general');
            $chapterPattern=null;$unitCount=0;
            foreach(array_slice($parts,1) as $i=>$part){
                $this->prefix='full'.($i+1).'_';$this->partMap=[];
                $this->source=new ZipArchive();if($this->source->open($part['path'])!==true)throw new RuntimeException('Componente Word no disponible.');
                try{
                    if($this->source->getFromName('word/theme/theme1.xml')!==$this->out->getFromName('word/theme/theme1.xml'))throw new RuntimeException('Los componentes usan temas Word diferentes; revisa las plantillas antes de unirlos.');
                    $src=$this->read($this->source,'word/document.xml');$sourceStyles=$this->read($this->source,'word/styles.xml');$sourceNumbers=$this->read($this->source,'word/numbering.xml');$this->sourceTypes=$this->read($this->source,'[Content_Types].xml');
                    foreach(['footnoteReference','endnoteReference','commentReference','altChunk'] as $tag)if($src->getElementsByTagNameNS(self::W,$tag)->length)throw new RuntimeException('Un componente contiene notas o contenido vinculado que requiere revisión.');
                    $this->prepareMaps($sourceStyles,$sourceNumbers);
                    $this->documentReferences=[];foreach($src->getElementsByTagName('*') as $node)foreach($node->attributes as $attribute)if($attribute->namespaceURI===self::R)$this->documentReferences[$attribute->value]=true;
                    $map=$this->importRelationships('word/document.xml','word/document.xml',$this->rels,true);
                    $this->rewrite($src,$map);
                    $this->rewrite($sourceStyles,[]);$this->rewrite($sourceNumbers,[]);
                    $this->importStyles($sourceStyles);
                    $this->importNumbers($sourceNumbers);
                    $srcBody=$this->xp($src)->query('/w:document/w:body')->item(0);
                    // One units chapter; each unit continues its A/B/... hierarchy.
                    if($part['kind']==='unidad' && $unitCount++>0){
                        foreach(iterator_to_array($srcBody->childNodes) as $p){if($p instanceof DOMElement && str_contains($p->textContent,'DE LAS UNIDADES DE TRÁNSITO')){$srcBody->removeChild($p);break;}}
                    }
                    if($part['kind']==='descripcion')foreach($srcBody->childNodes as $p)if($p instanceof DOMElement&&$p->localName==='p'&&trim($p->textContent)!==''){$chapterPattern=$p->cloneNode(true);break;}
                    // Speed, comparative damage, evidence and integral analysis belong to one chapter.
                    $manualChapter=null;
                    if($part['kind']==='velocidad' && $chapterPattern){
                        $heading=$src->importNode($chapterPattern,true);$texts=$heading->getElementsByTagNameNS(self::W,'t');
                        foreach(iterator_to_array($texts) as $j=>$t)$t->textContent=$j===0?'ANÁLISIS DEL ACCIDENTE':'';
                        $srcBody->insertBefore($heading,$srcBody->firstChild);$manualChapter=$heading;
                    }
                    $headingOffset=count($this->headings);
                    $this->collectHeadings($src,$sourceStyles,$part['kind']);
                    if($manualChapter)array_splice($this->headings,$headingOffset,0,[['node'=>$manualChapter,'level'=>0]]);
                    $previous=$this->xp($this->document)->query('w:sectPr',$body)->item(0);
                    if($previous){
                        $body->removeChild($previous);$p=$this->document->createElementNS(self::W,'w:p');$pr=$this->document->createElementNS(self::W,'w:pPr');$pr->appendChild($previous);$p->appendChild($pr);$body->appendChild($p);
                    }
                    foreach(iterator_to_array($srcBody->childNodes) as $node){
                        $copy=$this->document->importNode($node,true);
                        if($copy instanceof DOMElement&&$copy->localName==='sectPr')$this->continuation($copy);
                        $body->appendChild($copy);
                        // Replace source-node handles with the corresponding imported paragraph handles.
                        $this->replaceHeadingHandles($node,$copy);
                    }
                }finally{$this->source->close();}
            }
            $this->bindReportSequence();$this->uniqueIdentifiers();
            WordPackageCompatibility::clearParagraphIds($this->document);
            $this->save('word/document.xml',$this->document);$this->save('word/styles.xml',$this->styles);$this->save('word/numbering.xml',$this->numbers);$this->save('word/_rels/document.xml.rels',$this->rels);$this->save('[Content_Types].xml',$this->types);
        }finally{$this->out->close();}
    }
    private function read(ZipArchive $zip,string $part): DOMDocument
    {
        $xml=$zip->getFromName($part);$d=new DOMDocument();
        if(!is_string($xml)||!$d->loadXML($xml,LIBXML_NONET))throw new RuntimeException('Parte Word no válida: '.$part);
        return $d;
    }
    private function xp(DOMDocument $d):DOMXPath{$x=new DOMXPath($d);$x->registerNamespace('w',self::W);return $x;}
    private function save(string $part,DOMDocument $d):void{if(!$this->out->addFromString($part,$d->saveXML()))throw new RuntimeException('No se pudo guardar '.$part);}
    private function prepareMaps(DOMDocument $styles,DOMDocument $numbers):void
    {
        $this->styleMap=[];$this->numMap=['0'=>'0'];$this->abstractMap=[];$this->defaultStyle=null;
        foreach($styles->getElementsByTagNameNS(self::W,'style') as $s){$id=$s->getAttributeNS(self::W,'styleId');$this->styleMap[$id]=$this->prefix.$id;if($s->getAttributeNS(self::W,'default')==='1'&&$s->getAttributeNS(self::W,'type')==='paragraph')$this->defaultStyle=$this->prefix.$id;}
        $maxNum=0;$maxAbstract=0;foreach($this->numbers->getElementsByTagNameNS(self::W,'num') as $n)$maxNum=max($maxNum,(int)$n->getAttributeNS(self::W,'numId'));foreach($this->numbers->getElementsByTagNameNS(self::W,'abstractNum') as $n)$maxAbstract=max($maxAbstract,(int)$n->getAttributeNS(self::W,'abstractNumId'));
        foreach($numbers->getElementsByTagNameNS(self::W,'num') as $n)$this->numMap[$n->getAttributeNS(self::W,'numId')]=(string)++$maxNum;
        foreach($numbers->getElementsByTagNameNS(self::W,'abstractNum') as $n)$this->abstractMap[$n->getAttributeNS(self::W,'abstractNumId')]=(string)++$maxAbstract;
        if($numbers->getElementsByTagNameNS(self::W,'numPicBullet')->length)throw new RuntimeException('La plantilla contiene viñetas gráficas no admitidas.');
    }
    private function rewrite(DOMDocument $d,array $relationships):void
    {
        $styleRefs=['pStyle','rStyle','tblStyle','basedOn','next','link','numStyleLink','styleLink'];
        foreach($d->getElementsByTagName('*') as $node){
            if($node->namespaceURI===self::W){
                $name=$node->localName;
                if($name==='bookmarkStart')$node->setAttributeNS(self::W,'w:name',$this->prefix.$node->getAttributeNS(self::W,'name'));
                if($name==='hyperlink'&&$node->hasAttributeNS(self::W,'anchor'))$node->setAttributeNS(self::W,'w:anchor',$this->prefix.$node->getAttributeNS(self::W,'anchor'));
                if($name==='instrText')$node->textContent=preg_replace('/\b(REF|PAGEREF)\s+(\S+)/', '$1 '.$this->prefix.'$2', $node->textContent)??$node->textContent;
                if($name==='style'){$node->setAttributeNS(self::W,'w:styleId',$this->styleMap[$node->getAttributeNS(self::W,'styleId')]);$node->removeAttributeNS(self::W,'default');}
                elseif(in_array($name,$styleRefs,true)){$id=$node->getAttributeNS(self::W,'val');if(isset($this->styleMap[$id]))$node->setAttributeNS(self::W,'w:val',$this->styleMap[$id]);}
                elseif($name==='num')$node->setAttributeNS(self::W,'w:numId',$this->numMap[$node->getAttributeNS(self::W,'numId')]);
                elseif($name==='abstractNum')$node->setAttributeNS(self::W,'w:abstractNumId',$this->abstractMap[$node->getAttributeNS(self::W,'abstractNumId')]);
                elseif($name==='numId'){$id=$node->getAttributeNS(self::W,'val');if(!isset($this->numMap[$id]))throw new RuntimeException('Referencia de numeración sin definición.');$node->setAttributeNS(self::W,'w:val',$this->numMap[$id]);}
                elseif($name==='abstractNumId')$node->setAttributeNS(self::W,'w:val',$this->abstractMap[$node->getAttributeNS(self::W,'val')]);
            }
            foreach(iterator_to_array($node->attributes) as $attribute)if($attribute->namespaceURI===self::R&&isset($relationships[$attribute->value]))$attribute->value=$relationships[$attribute->value];
        }
        // Paragraphs without a style must inherit this component's defaults, not the base's.
        if($this->defaultStyle){$x=$this->xp($d);foreach(iterator_to_array($x->query('//w:p[not(w:pPr/w:pStyle)]')) as $p){$pr=$x->query('w:pPr',$p)->item(0);if(!$pr){$pr=$d->createElementNS(self::W,'w:pPr');$p->insertBefore($pr,$p->firstChild);}$style=$d->createElementNS(self::W,'w:pStyle');$style->setAttributeNS(self::W,'w:val',$this->defaultStyle);$pr->insertBefore($style,$pr->firstChild);}}
    }
    private function importStyles(DOMDocument $source):void
    {
        $x=$this->xp($source);
        foreach(iterator_to_array($x->query('/w:styles/w:style')) as $style){
            if($style->getAttributeNS(self::W,'styleId')===$this->defaultStyle){
                foreach(['pPr','rPr'] as $kind){$defaults=$x->query('/w:styles/w:docDefaults/w:'.$kind.'Default/w:'.$kind)->item(0);$own=$x->query('w:'.$kind,$style)->item(0);if(!$defaults)continue;
                    $merged=$defaults->cloneNode(true);if($own){foreach(iterator_to_array($own->childNodes) as $child){if(!$child instanceof DOMElement)continue;foreach(iterator_to_array($merged->childNodes) as $old)if($old instanceof DOMElement&&$old->localName===$child->localName)$merged->removeChild($old);$merged->appendChild($child->cloneNode(true));}$style->removeChild($own);}$style->appendChild($merged);
                }
            }
            $name=$x->query('w:name',$style)->item(0);if($name)$name->setAttributeNS(self::W,'w:val',$this->prefix.$name->getAttributeNS(self::W,'val'));
            foreach(iterator_to_array($x->query('w:aliases',$style)) as $alias)$style->removeChild($alias);
            $this->styles->documentElement->appendChild($this->styles->importNode($style,true));
        }
    }
    private function importNumbers(DOMDocument $source):void
    {
        foreach($source->documentElement->childNodes as $n)if($n instanceof DOMElement&&in_array($n->localName,['abstractNum','num'],true)){
            $copy=$this->numbers->importNode($n,true);$before=$this->xp($this->numbers)->query('/w:numbering/'.($n->localName==='abstractNum'?'w:num|/w:numbering/w:numIdMacAtCleanup':'w:numIdMacAtCleanup'))->item(0);$this->numbers->documentElement->insertBefore($copy,$before);
        }
    }
    private function normalizePath(string $path):string
    {
        $out=[];foreach(explode('/',str_replace('\\','/',$path)) as $piece){if($piece===''||$piece==='.')continue;if($piece==='..'){if(!$out)throw new RuntimeException('Relación Word fuera del paquete.');array_pop($out);}else $out[]=$piece;}return implode('/',$out);
    }
    private function relative(string $from,string $to):string
    {
        $a=explode('/',dirname($from));$b=explode('/',$to);while($a&&$b&&$a[0]===$b[0]){array_shift($a);array_shift($b);}return str_repeat('../',count($a)).implode('/',$b);
    }
    private function relPart(string $part):string{return dirname($part).'/_rels/'.basename($part).'.rels';}
    private function importRelationships(string $oldPart,string $newPart,DOMDocument $dest,bool $document=false):array
    {
        $xml=$this->source->getFromName($this->relPart($oldPart));if($xml===false)return [];
        $src=new DOMDocument();if(!$src->loadXML($xml,LIBXML_NONET))throw new RuntimeException('Relaciones Word no válidas.');$map=[];
        foreach($src->documentElement->childNodes as $rel){if(!$rel instanceof DOMElement)continue;
            $type=basename($rel->getAttribute('Type'));
            if($document && !isset($this->documentReferences[$rel->getAttribute('Id')]))continue;
            if($document&&in_array($type,['styles','stylesWithEffects','numbering','settings','webSettings','fontTable','theme'],true))continue;
            $id='rId'.$this->prefix.($dest->documentElement->childNodes->length+1);$map[$rel->getAttribute('Id')]=$id;$copy=$dest->importNode($rel,true);$copy->setAttribute('Id',$id);
            if($rel->getAttribute('TargetMode')!=='External'){$target=$rel->getAttribute('Target');$old=$this->normalizePath(str_starts_with($target,'/')?$target:dirname($oldPart).'/'.$target);$new=$this->copyPart($old);$copy->setAttribute('Target',$this->relative($newPart,$new));}
            $dest->documentElement->appendChild($copy);
        }
        return $map;
    }
    private function copyPart(string $old):string
    {
        if(isset($this->partMap[$old]))return $this->partMap[$old];
        $new='word/'.$this->prefix.$old;$this->partMap[$old]=$new;$bytes=$this->source->getFromName($old);if($bytes===false)throw new RuntimeException('Falta un recurso Word: '.$old);
        $rels=new DOMDocument();$rels->loadXML('<Relationships xmlns="'.self::REL.'"/>');$map=$this->importRelationships($old,$new,$rels);
        if(str_ends_with($old,'.xml')){$d=new DOMDocument();if(!$d->loadXML($bytes,LIBXML_NONET))throw new RuntimeException('Recurso XML no válido.');$this->rewrite($d,$map);$bytes=$d->saveXML();}
        $this->out->addFromString($new,$bytes);if($map)$this->save($this->relPart($new),$rels);
        $contentType='';foreach($this->sourceTypes->documentElement->childNodes as $ct){if(!$ct instanceof DOMElement)continue;if($ct->localName==='Override'&&$ct->getAttribute('PartName')==='/'.$old){$contentType=$ct->getAttribute('ContentType');break;}if($ct->localName==='Default'&&$ct->getAttribute('Extension')===pathinfo($old,PATHINFO_EXTENSION))$contentType=$ct->getAttribute('ContentType');}
        if($contentType==='')throw new RuntimeException('Tipo de recurso Word desconocido.');$ct=$this->types->createElementNS(self::CT,'Override');$ct->setAttribute('PartName','/'.$new);$ct->setAttribute('ContentType',$contentType);$this->types->documentElement->appendChild($ct);
        return $new;
    }
    private function collectHeadings(DOMDocument $d,DOMDocument $styles,string $kind):void
    {
        $sx=$this->xp($styles);$x=$this->xp($d);$definitions=[];
        foreach($sx->query('/w:styles/w:style') as $s){$id=$s->getAttributeNS(self::W,'styleId');$definitions[$id]=['parent'=>$sx->evaluate('string(w:basedOn/@w:val)',$s),'level'=>$sx->evaluate('string(w:pPr/w:outlineLvl/@w:val)',$s)];}
        foreach($x->query('/w:document/w:body/w:p') as $p){
            $style=$x->evaluate('string(w:pPr/w:pStyle/@w:val)',$p);$seen=[];$level='';
            while(isset($definitions[$style])&&!isset($seen[$style])){$seen[$style]=true;$level=$definitions[$style]['level'];if($level!=='')break;$style=$definitions[$style]['parent'];}
            if($level===''||(int)$level>8||trim($p->textContent)==='')continue;
            // Explicit analysis restarts (roads, evidence and conflict areas) keep their own native lists.
            if($kind!=='unidad'&&$kind!=='general'&&$x->query('w:pPr/w:numPr',$p)->length)continue;
            $this->headings[]=['node'=>$p,'level'=>(int)$level];
        }
    }
    private function replaceHeadingHandles(\DOMNode $source,\DOMNode $copy):void
    {
        foreach($this->headings as &$entry)if($entry['node']===$source)$entry['node']=$copy;unset($entry);
    }
    private function bindReportSequence():void
    {
        if(!$this->headings)return;
        $first=$this->headings[0]['node'];$x=$this->xp($this->document);$style=$x->evaluate('string(w:pPr/w:pStyle/@w:val)',$first);$sx=$this->xp($this->styles);
        $id=$x->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)',$first);$seen=[];
        while($id===''&&$style!==''&&!isset($seen[$style])){$seen[$style]=true;$node=$sx->query('/w:styles/w:style[@w:styleId="'.$style.'"]')->item(0);if(!$node)break;$id=$sx->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)',$node);$style=$sx->evaluate('string(w:basedOn/@w:val)',$node);}
        $nx=$this->xp($this->numbers);$original=$nx->query('/w:numbering/w:num[@w:numId="'.$id.'"]')->item(0);if(!$original)throw new RuntimeException('La plantilla base no define una lista multinivel.');
        $next=1;foreach($this->numbers->getElementsByTagNameNS(self::W,'num') as $num)$next=max($next,(int)$num->getAttributeNS(self::W,'numId')+1);
        $num=$original->cloneNode(true);$num->setAttributeNS(self::W,'w:numId',(string)$next);foreach(iterator_to_array($nx->query('w:lvlOverride',$num)) as $override)$num->removeChild($override);
        $before=$nx->query('/w:numbering/w:numIdMacAtCleanup')->item(0);$this->numbers->documentElement->insertBefore($num,$before);
        foreach($this->headings as $entry){$p=$entry['node'];$pr=$x->query('w:pPr',$p)->item(0);if(!$pr){$pr=$this->document->createElementNS(self::W,'w:pPr');$p->insertBefore($pr,$p->firstChild);}$old=$x->query('w:numPr',$pr)->item(0);if($old)$pr->removeChild($old);
            $np=$this->document->createElementNS(self::W,'w:numPr');foreach(['ilvl'=>$entry['level'],'numId'=>$next] as $name=>$value){$n=$this->document->createElementNS(self::W,'w:'.$name);$n->setAttributeNS(self::W,'w:val',(string)$value);$np->appendChild($n);}
            $before=null;foreach($pr->childNodes as $child)if($child instanceof DOMElement&&!in_array($child->localName,['pStyle','keepNext','keepLines','pageBreakBefore','framePr','widowControl'],true)){$before=$child;break;}$pr->insertBefore($np,$before);
        }
    }
    private function continuation(DOMElement $section):void
    {
        $x=$this->xp($section->ownerDocument);$type=$x->query('w:type',$section)->item(0);if(!$type){$type=$section->ownerDocument->createElementNS(self::W,'w:type');$before=$x->query('w:pgSz|w:pgMar|w:paperSrc|w:pgBorders|w:lnNumType|w:pgNumType|w:cols|w:formProt|w:vAlign|w:noEndnote|w:titlePg|w:textDirection',$section)->item(0);$section->insertBefore($type,$before);}$type->setAttributeNS(self::W,'w:val','continuous');
        foreach($x->query('w:pgNumType',$section) as $n)$n->removeAttributeNS(self::W,'start');
    }
    private function uniqueIdentifiers():void
    {
        $x=$this->xp($this->document);$bookmarks=[];
        foreach($x->query('//*[@*[local-name()="id"]]') as $node){
            if($node->localName==='docPr')$node->setAttribute('id',(string)$this->drawingId++);
            if($node->namespaceURI===self::W&&$node->localName==='bookmarkStart'){$old=$node->getAttributeNS(self::W,'id');$bookmarks[$old]=(string)$this->bookmarkId++;$node->setAttributeNS(self::W,'w:id',$bookmarks[$old]);}
            elseif($node->namespaceURI===self::W&&$node->localName==='bookmarkEnd'){$old=$node->getAttributeNS(self::W,'id');if(isset($bookmarks[$old]))$node->setAttributeNS(self::W,'w:id',$bookmarks[$old]);}
        }
    }
}
