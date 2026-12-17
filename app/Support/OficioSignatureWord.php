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
            $picture=static function(string $rid,int $cx,int $cy,string $name)use($d,$paragraph):DOMElement{
                $p=$paragraph('',false,true);$r=$d->createElementNS(self::W,'w:r');$p->appendChild($r);$drawing=$d->createElementNS(self::W,'w:drawing');$r->appendChild($drawing);$id=random_int(100000,10000000);
                $xml='<wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><wp:extent cx="'.$cx.'" cy="'.$cy.'"/><wp:docPr id="'.$id.'" name="'.$name.'"/><wp:cNvGraphicFramePr/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="'.$name.'"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="'.$rid.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$cx.'" cy="'.$cy.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline>';
                $fragment=$d->createDocumentFragment();$fragment->appendXML($xml);$drawing->appendChild($fragment);return $p;
            };
            $sdt=$element('sdt');$sp=$element('sdtPr');$sp->appendChild($element('tag','uiat_oficio_firma'));$sdt->appendChild($sp);$content=$element('sdtContent');$sdt->appendChild($content);
            $tbl=$element('tbl');$tp=$element('tblPr');$w=$element('tblW');$w->setAttributeNS(self::W,'w:w','5000');$w->setAttributeNS(self::W,'w:type','pct');$tp->appendChild($w);$borders=$element('tblBorders');foreach(['top','left','bottom','right','insideH','insideV'] as $edge)$borders->appendChild($element($edge,'nil'));$tp->appendChild($borders);$tbl->appendChild($tp);
            $grid=$element('tblGrid');foreach([2800,1900,3800] as $width){$c=$element('gridCol');$c->setAttributeNS(self::W,'w:w',(string)$width);$grid->appendChild($c);}$tbl->appendChild($grid);
            $row=$element('tr');$trp=$element('trPr');$trp->appendChild($element('cantSplit'));$row->appendChild($trp);$cells=[];
            foreach([2800,1900,3800] as $width){$cell=$element('tc');$pr=$element('tcPr');$cw=$element('tcW');$cw->setAttributeNS(self::W,'w:w',(string)$width);$cw->setAttributeNS(self::W,'w:type','dxa');$pr->appendChild($cw);$pr->appendChild($element('vAlign','bottom'));$cell->appendChild($pr);$cells[]=$cell;$row->appendChild($cell);}
            $initials=static function(string $name):string{$out='';foreach(preg_split('/\s+/u',trim($name)) as $part)if($part!=='')$out.=mb_substr($part,0,1);return $out;};
            $cells[0]->appendChild($paragraph($initials($signer['nombre']).'/'.mb_strtolower($initials((string)($instructor['nombre']??'')))));
            $sealSize=getimagesize(OficioFirmanteService::path($signer['sello_archivo']));
            $cells[1]->appendChild($picture($addImage($signer['sello_archivo']),1143000,(int)(1143000*$sealSize[1]/$sealSize[0]),'Sello de la unidad'));
            $size=getimagesize(OficioFirmanteService::path($signer['firma_archivo']));$cx=1828800;$cy=(int)($cx*$size[1]/$size[0]);if($cy>1371600){$cx=(int)($cx*1371600/$cy);$cy=1371600;}
            $cells[2]->appendChild($picture($addImage($signer['firma_archivo']),$cx,$cy,'Firma del jefe de unidad'));
            foreach([$signer['cip'],$signer['nombre'],$signer['grado'],$signer['cargo']] as $text)$cells[2]->appendChild($paragraph((string)$text,true,true));
            // Last paragraph must not keep the following page with the signature table.
            $last=$cells[2]->lastChild;foreach(iterator_to_array($x->query('w:pPr/w:keepNext',$last)) as $keep)$keep->parentNode->removeChild($keep);
            $tbl->appendChild($row);$content->appendChild($tbl);$section=$x->query('w:sectPr',$body)->item(0);$body->insertBefore($sdt,$section);
            $z->addFromString('word/document.xml',$d->saveXML());$z->addFromString('word/_rels/document.xml.rels',$rels->saveXML());$z->addFromString('[Content_Types].xml',$types->saveXML());
        }finally{$z->close();}
    }
}
