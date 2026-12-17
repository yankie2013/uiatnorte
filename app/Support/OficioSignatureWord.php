<?php
declare(strict_types=1);
namespace App\Support;
use App\Services\OficioFirmanteService;
use DOMDocument;use DOMXPath;use DOMElement;use ZipArchive;

final class OficioSignatureWord
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    public static function apply(string $file,array $signer,array $instructor=[]):void
    {
        if(!$signer)return;
        $z=new ZipArchive();if($z->open($file)!==true)throw new \RuntimeException('No se pudo incorporar la firma.');
        try{
            $d=new DOMDocument();$d->loadXML($z->getFromName('word/document.xml'),LIBXML_NONET);$x=new DOMXPath($d);$x->registerNamespace('w',self::W);$body=$x->query('/w:document/w:body')->item(0);
            $nodes=iterator_to_array($body->childNodes);$closing=null;
            foreach($nodes as $i=>$node){if(!$node instanceof DOMElement)continue;$text='';foreach($x->query('.//w:t',$node) as $t)$text.=$t->textContent;if(preg_match('/Dios\s+guarde\s+a\s+Ud/iu',$text))$closing=$i;}
            if($closing===null)throw new \RuntimeException('La plantilla de oficio no contiene el cierre esperado.');
            // The original handwriting/seal may be anchored just before the closing salutation.
            foreach($nodes as $i=>$node){if($i<max(0,$closing-2)||!$node instanceof DOMElement||$node->localName==='sectPr')continue;
                foreach(iterator_to_array($x->query('.//*[local-name()="AlternateContent"]|.//w:drawing|.//w:pict',$node)) as $drawing)if($drawing->parentNode)$drawing->parentNode->removeChild($drawing);
                if($i>$closing){$text='';foreach($x->query('.//w:t',$node) as $t)$text.=$t->textContent;
                    if(trim($text)===''||preg_match('~^[\p{L}./\s]+$~u',trim($text))&&mb_strlen(trim($text))<24||str_contains($text,'firma_')||str_contains($text,'____'))$body->removeChild($node);
                }
            }
            $rels=new DOMDocument();$rels->loadXML($z->getFromName('word/_rels/document.xml.rels'),LIBXML_NONET);
            $types=new DOMDocument();$types->loadXML($z->getFromName('[Content_Types].xml'),LIBXML_NONET);
            $addImage=function(string $path)use($z,$rels,$types):string{
                $bytes=file_get_contents(OficioFirmanteService::path($path));$size=getimagesizefromstring($bytes);$ext=$size[2]===IMAGETYPE_PNG?'png':'jpeg';
                $filename='uiat_firma_'.hash('sha256',$bytes).'.'.$ext;$rid='rIdUIAT'.bin2hex(random_bytes(8));
                $z->addFromString('word/media/'.$filename,$bytes);$r=$rels->createElementNS('http://schemas.openxmlformats.org/package/2006/relationships','Relationship');$r->setAttribute('Id',$rid);$r->setAttribute('Type','http://schemas.openxmlformats.org/officeDocument/2006/relationships/image');$r->setAttribute('Target','media/'.$filename);$rels->documentElement->appendChild($r);
                $found=false;foreach($types->getElementsByTagName('Default') as $e)if($e->getAttribute('Extension')===$ext)$found=true;
                if(!$found){$e=$types->createElementNS('http://schemas.openxmlformats.org/package/2006/content-types','Default');$e->setAttribute('Extension',$ext);$e->setAttribute('ContentType',$ext==='png'?'image/png':'image/jpeg');$types->documentElement->appendChild($e);}return $rid;
            };
            $element=static function(string $name,?string $val=null)use($d):DOMElement{$e=$d->createElementNS(self::W,'w:'.$name);if($val!==null)$e->setAttributeNS(self::W,'w:val',$val);return $e;};
            $paragraph=static function(string $text,bool $bold=false,bool $center=false)use($d,$element):DOMElement{
                $p=$element('p');$pr=$element('pPr');$pr->appendChild($element('keepNext'));$space=$element('spacing');$space->setAttributeNS(self::W,'w:after','0');$space->setAttributeNS(self::W,'w:before','0');$pr->appendChild($space);$pr->appendChild($element('jc',$center?'center':'left'));$p->appendChild($pr);$r=$element('r');$rp=$element('rPr');$fonts=$element('rFonts');$fonts->setAttributeNS(self::W,'w:ascii','Arial');$fonts->setAttributeNS(self::W,'w:hAnsi','Arial');$rp->appendChild($fonts);if($bold)$rp->appendChild($element('b'));$rp->appendChild($element('sz',$center?'16':'20'));$r->appendChild($rp);$t=$element('t');$t->appendChild($d->createTextNode($text));$r->appendChild($t);$p->appendChild($r);return $p;
            };
            $emu=static fn(float $points):int=>(int)round($points*12700);
            $ns=[
                'wp'=>'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing',
                'a'=>'http://schemas.openxmlformats.org/drawingml/2006/main',
                'pic'=>'http://schemas.openxmlformats.org/drawingml/2006/picture',
                'wpg'=>'http://schemas.microsoft.com/office/word/2010/wordprocessingGroup',
                'wps'=>'http://schemas.microsoft.com/office/word/2010/wordprocessingShape',
                'r'=>'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
            ];
            $create=static function(string $prefix,string $name,array $attributes=[])use($d,$ns):DOMElement{
                $node=$d->createElementNS($ns[$prefix],$prefix.':'.$name);foreach($attributes as $key=>$value)$node->setAttribute($key,(string)$value);return $node;
            };
            $id=random_int(100000,10000000);
            $sealSize=getimagesize(OficioFirmanteService::path($signer['sello_archivo']));
            $signatureSize=getimagesize(OficioFirmanteService::path($signer['firma_archivo']));
            $signatureW=144.0;$signatureH=$signatureW*$signatureSize[1]/$signatureSize[0];
            if($signatureH>92){$signatureW*=92/$signatureH;$signatureH=92;}
            $textHeight=6;foreach(['cip','nombre','grado','cargo'] as $key)$textHeight+=max(1,ceil(mb_strlen((string)$signer[$key])/42))*10;$textHeight=max(54,$textHeight);
            $height=max(158,99+$textHeight+3);
            $width=435;
            $section=$x->query('w:sectPr',$body)->item(0);
            $pageWidth=(int)$x->evaluate('string(w:pgSz/@w:w)',$section);
            $marginLeft=(int)$x->evaluate('string(w:pgMar/@w:left)',$section);$marginRight=(int)$x->evaluate('string(w:pgMar/@w:right)',$section);
            $actualWidth=$pageWidth>0?min($width,($pageWidth-$marginLeft-$marginRight)/20):$width;
            $actualHeight=$height*$actualWidth/$width;
            $sdt=$element('sdt');$sp=$element('sdtPr');$sp->appendChild($element('tag','uiat_oficio_firma'));$sdt->appendChild($sp);$content=$element('sdtContent');$sdt->appendChild($content);
            // Reserve space in the document, while the grouped shapes remain movable in front of text.
            $p=$element('p');$pr=$element('pPr');$spacing=$element('spacing');foreach(['before'=>0,'after'=>0,'line'=>(int)ceil($actualHeight*20)] as $key=>$value)$spacing->setAttributeNS(self::W,'w:'.$key,(string)$value);$spacing->setAttributeNS(self::W,'w:lineRule','exact');$pr->appendChild($spacing);$p->appendChild($pr);$content->appendChild($p);
            $run=$element('r');$p->appendChild($run);$drawing=$element('drawing');$run->appendChild($drawing);
            $anchor=$create('wp','anchor',['distT'=>0,'distB'=>0,'distL'=>0,'distR'=>0,'simplePos'=>0,'relativeHeight'=>251659264,'behindDoc'=>0,'locked'=>0,'layoutInCell'=>0,'allowOverlap'=>1]);$drawing->appendChild($anchor);
            $anchor->appendChild($create('wp','simplePos',['x'=>0,'y'=>0]));
            foreach(['H'=>'column','V'=>'paragraph'] as $direction=>$relative){$pos=$create('wp','position'.$direction,['relativeFrom'=>$relative]);$offset=$create('wp','posOffset');$offset->appendChild($d->createTextNode('0'));$pos->appendChild($offset);$anchor->appendChild($pos);}
            $anchor->appendChild($create('wp','extent',['cx'=>$emu($actualWidth),'cy'=>$emu($actualHeight)]));
            $anchor->appendChild($create('wp','effectExtent',['l'=>0,'t'=>0,'r'=>0,'b'=>0]));
            $anchor->appendChild($create('wp','wrapNone'));
            $anchor->appendChild($create('wp','docPr',['id'=>$id++,'name'=>'Firma del jefe de unidad - bloque flotante','descr'=>'Sello, firma manuscrita, raya y datos del jefe agrupados delante del texto.']));
            $anchor->appendChild($create('wp','cNvGraphicFramePr'));
            $graphic=$create('a','graphic');$data=$create('a','graphicData',['uri'=>$ns['wpg']]);$graphic->appendChild($data);$anchor->appendChild($graphic);
            $group=$create('wpg','wgp');$data->appendChild($group);$group->appendChild($create('wpg','cNvGrpSpPr'));
            $groupProperties=$create('wpg','grpSpPr');$transform=$create('a','xfrm');
            foreach(['off'=>['x'=>0,'y'=>0],'ext'=>['cx'=>$emu($actualWidth),'cy'=>$emu($actualHeight)],'chOff'=>['x'=>0,'y'=>0],'chExt'=>['cx'=>$emu($width),'cy'=>$emu($height)]] as $name=>$attrs)$transform->appendChild($create('a',$name,$attrs));$groupProperties->appendChild($transform);$group->appendChild($groupProperties);
            $geometry=static function(DOMElement $parent,float $left,float $top,float $w,float $h,string $preset='rect')use($create,$emu):void{
                $t=$create('a','xfrm');$t->appendChild($create('a','off',['x'=>$emu($left),'y'=>$emu($top)]));$t->appendChild($create('a','ext',['cx'=>$emu($w),'cy'=>$emu($h)]));$parent->appendChild($t);
                $geom=$create('a','prstGeom',['prst'=>$preset]);$geom->appendChild($create('a','avLst'));$parent->appendChild($geom);
            };
            $picture=static function(string $rid,string $name,float $left,float $top,float $w,float $h)use($create,$geometry,$group,&$id,$ns):void{
                $pic=$create('pic','pic');$nv=$create('pic','nvPicPr');$nv->appendChild($create('pic','cNvPr',['id'=>$id++,'name'=>$name]));$nv->appendChild($create('pic','cNvPicPr'));$pic->appendChild($nv);
                $fill=$create('pic','blipFill');$blip=$create('a','blip');$blip->setAttributeNS($ns['r'],'r:embed',$rid);$fill->appendChild($blip);$stretch=$create('a','stretch');$stretch->appendChild($create('a','fillRect'));$fill->appendChild($stretch);$pic->appendChild($fill);
                $props=$create('pic','spPr');$geometry($props,$left,$top,$w,$h);$pic->appendChild($props);$group->appendChild($pic);
            };
            $picture($addImage($signer['sello_archivo']),'Sello de la unidad',166,48,84,84*$sealSize[1]/$sealSize[0]);
            $picture($addImage($signer['firma_archivo']),'Firma manuscrita del jefe',250+(185-$signatureW)/2,0,$signatureW,$signatureH);
            // A real vector line is independent of the handwriting in the scanned image.
            $line=$create('wps','wsp');$line->appendChild($create('wps','cNvPr',['id'=>$id++,'name'=>'Raya de firma sobre el CIP']));$line->appendChild($create('wps','cNvSpPr'));
            $lineProps=$create('wps','spPr');$geometry($lineProps,250,96,185,0,'line');$lineProps->appendChild($create('a','noFill'));$stroke=$create('a','ln',['w'=>6350]);$fill=$create('a','solidFill');$fill->appendChild($create('a','srgbClr',['val'=>'000000']));$stroke->appendChild($fill);$lineProps->appendChild($stroke);$line->appendChild($lineProps);$line->appendChild($create('wps','bodyPr'));$group->appendChild($line);
            $textBox=static function(string $name,array $paragraphs,float $left,float $top,float $w,float $h)use($create,$geometry,$group,$element,&$id):void{
                $shape=$create('wps','wsp');$shape->appendChild($create('wps','cNvPr',['id'=>$id++,'name'=>$name]));$shape->appendChild($create('wps','cNvSpPr',['txBox'=>1]));$props=$create('wps','spPr');$geometry($props,$left,$top,$w,$h);$props->appendChild($create('a','noFill'));$stroke=$create('a','ln');$stroke->appendChild($create('a','noFill'));$props->appendChild($stroke);$shape->appendChild($props);
                $box=$create('wps','txbx');$body=$element('txbxContent');foreach($paragraphs as $para)$body->appendChild($para);$box->appendChild($body);$shape->appendChild($box);
                $bodyProps=$create('wps','bodyPr',['lIns'=>0,'tIns'=>0,'rIns'=>0,'bIns'=>0,'anchor'=>'t','wrap'=>'square']);$bodyProps->appendChild($create('a','noAutofit'));$shape->appendChild($bodyProps);$group->appendChild($shape);
            };
            $initials=static function(string $name):string{$out='';foreach(preg_split('/\s+/u',trim($name)) as $part)if($part!=='')$out.=mb_substr($part,0,1);return $out;};
            $textBox('Iniciales del jefe e instructor',[$paragraph($initials($signer['nombre']).'/'.mb_strtolower($initials((string)($instructor['nombre']??''))))],0,116,150,25);
            $labels=[];foreach([$signer['cip'],$signer['nombre'],$signer['grado'],$signer['cargo']] as $text)$labels[]=$paragraph((string)$text,true,true);
            $textBox('Código y datos del jefe', $labels,250,99,185,$textHeight);
            $body->insertBefore($sdt,$section);
            $z->addFromString('word/document.xml',$d->saveXML());$z->addFromString('word/_rels/document.xml.rels',$rels->saveXML());$z->addFromString('[Content_Types].xml',$types->saveXML());
        }finally{$z->close();}
    }
}
