<?php
declare(strict_types=1);
namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Read-only browser view of the same generated DOCX used by the download. */
final class InformeWordHtmlPreview
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const R='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private DOMXPath $xp;
    private ZipArchive $zip;
    private array $styles=[],$numbers=[],$abstract=[],$counters=[],$relationships=[];

    public function render(string $path):string
    {
        $this->zip=new ZipArchive();
        if($this->zip->open($path)!==true)throw new RuntimeException('Informe Word no disponible.');
        try{
            $this->styles=$this->numbers=$this->abstract=$this->counters=$this->relationships=[];
            $doc=$this->xml('word/document.xml');$this->xp=$this->xpath($doc);
            $styles=$this->xpath($this->xml('word/styles.xml'));
            foreach($styles->query('/w:styles/w:style') as $style)$this->styles[$style->getAttributeNS(self::W,'styleId')]=$doc->importNode($style,true);
            $numbers=$this->xpath($this->xml('word/numbering.xml'));
            foreach($numbers->query('/w:numbering/w:abstractNum') as $num)$this->abstract[$num->getAttributeNS(self::W,'abstractNumId')]=$doc->importNode($num,true);
            foreach($numbers->query('/w:numbering/w:num') as $num)$this->numbers[$num->getAttributeNS(self::W,'numId')]=$doc->importNode($num,true);
            foreach($this->xml('word/_rels/document.xml.rels')->documentElement->childNodes as $rel){
                if($rel instanceof DOMElement&&$rel->getAttribute('TargetMode')!=='External')$this->relationships[$rel->getAttribute('Id')]=$rel->getAttribute('Target');
            }
            $html='';$closing=[];
            foreach($this->xp->query('/w:document/w:body/*') as $node){
                if($node->localName==='sectPr')continue;
                if($node->localName==='p'&&preg_match('/^Santa Rosa,\s+\d/u',trim($this->text($node))))$closing[]=$node;
                elseif($closing)$closing[]=$node;
                else $html.=$this->block($node);
            }
            if($closing)$html.=$this->closing($closing);
            return $html;
        }finally{$this->zip->close();}
    }
    private static function esc(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private function xml(string $part):DOMDocument
    {
        $doc=new DOMDocument();$xml=$this->zip->getFromName($part);
        if(!is_string($xml)||!$doc->loadXML($xml,LIBXML_NONET))throw new RuntimeException('Parte Word inválida.');
        return $doc;
    }
    private function xpath(DOMDocument $doc):DOMXPath{$xp=new DOMXPath($doc);$xp->registerNamespace('w',self::W);$xp->registerNamespace('r',self::R);return $xp;}
    private function value(string $query,DOMElement $node):string{return (string)$this->xp->evaluate('string('.$query.')',$node);}
    private function text(DOMElement $node):string{return implode('',array_map(static fn($n)=>$n->textContent,iterator_to_array($this->xp->query('.//w:t',$node))));}
    private function properties(DOMElement $paragraph):array
    {
        $chain=[];$seen=[];$id=$this->value('w:pPr/w:pStyle/@w:val',$paragraph);
        while(isset($this->styles[$id])&&!isset($seen[$id])){$seen[$id]=true;$style=$this->styles[$id];array_unshift($chain,$style);$id=$this->value('w:basedOn/@w:val',$style);}
        $chain[]=$paragraph;$result=[];
        foreach($chain as $node)foreach(['numId'=>'w:numPr/w:numId','level'=>'w:numPr/w:ilvl','align'=>'w:jc','before'=>'w:spacing/@w:before','after'=>'w:spacing/@w:after','left'=>'w:ind/@w:left','first'=>'w:ind/@w:firstLine','hanging'=>'w:ind/@w:hanging'] as $key=>$query){
            $query='w:pPr/'.$query.(str_contains($query,'@')?'':'/@w:val');$value=$this->value($query,$node);if($value!=='')$result[$key]=$value;
        }
        return $result;
    }
    private function label(array $properties):string
    {
        $id=$properties['numId']??'0';if($id==='0'||!isset($this->numbers[$id]))return '';
        $level=(int)($properties['level']??0);$num=$this->numbers[$id];$abstract=$this->abstract[$this->value('w:abstractNumId/@w:val',$num)]??null;if(!$abstract)return '';
        $levels=[];
        foreach($this->xp->query('w:lvl',$abstract) as $item)$levels[(int)$item->getAttributeNS(self::W,'ilvl')]=$item;
        foreach($this->xp->query('w:lvlOverride/w:lvl',$num) as $item)$levels[(int)$item->getAttributeNS(self::W,'ilvl')]=$item;
        if(!isset($levels[$level]))return '';
        $start=(int)($this->value('w:start/@w:val',$levels[$level])?:1);
        $override=$this->xp->query('w:lvlOverride[@w:ilvl="'.$level.'"]/w:startOverride',$num)->item(0);if($override)$start=(int)$override->getAttributeNS(self::W,'val');
        $this->counters[$id][$level]=isset($this->counters[$id][$level])?$this->counters[$id][$level]+1:$start;
        foreach(array_keys($this->counters[$id]) as $lower)if($lower>$level&&($this->value('w:lvlRestart/@w:val',$levels[$lower]??$levels[$level]))!=='0')unset($this->counters[$id][$lower]);
        $pattern=$this->value('w:lvlText/@w:val',$levels[$level]);
        if($this->value('w:numFmt/@w:val',$levels[$level])==='bullet')return str_contains($pattern,'-')?'-':'•';
        return preg_replace_callback('/%([1-9])/',function($match)use($id,$levels){$i=(int)$match[1]-1;$n=$this->counters[$id][$i]??(int)($this->value('w:start/@w:val',$levels[$i]??$levels[0])?:1);return $this->format($n,$this->value('w:numFmt/@w:val',$levels[$i]??$levels[0]));},$pattern)??'';
    }
    private function format(int $number,string $format):string
    {
        if(in_array($format,['upperLetter','lowerLetter'],true)){$s='';for($n=$number;$n>0;$n=intdiv($n-1,26))$s=chr(65+($n-1)%26).$s;return $format==='lowerLetter'?strtolower($s):$s;}
        if(in_array($format,['upperRoman','lowerRoman'],true)){$s='';foreach([1000=>'M',900=>'CM',500=>'D',400=>'CD',100=>'C',90=>'XC',50=>'L',40=>'XL',10=>'X',9=>'IX',5=>'V',4=>'IV',1=>'I'] as $n=>$digit)while($number>=$n){$s.=$digit;$number-=$n;}return $format==='lowerRoman'?strtolower($s):$s;}
        return (string)$number;
    }
    private function block(DOMElement $node):string
    {
        if($node->localName==='tbl'){
            $html='<table>';foreach($this->xp->query('w:tr',$node) as $row){$html.='<tr>';foreach($this->xp->query('w:tc',$row) as $cell){$span=(int)($this->value('w:tcPr/w:gridSpan/@w:val',$cell)?:1);$html.='<td colspan="'.$span.'">';foreach($this->xp->query('w:p|w:tbl',$cell) as $child)$html.=$this->block($child);$html.='</td>';}$html.='</tr>';}return $html.'</table>';
        }
        if($node->localName!=='p')return '';
        $properties=$this->properties($node);$label=$this->label($properties);$content='';
        foreach($this->xp->query('w:r|w:hyperlink/w:r',$node) as $run){
            $text='';foreach($run->childNodes as $child){
                if($child->localName==='t')$text.=self::esc($child->textContent);
                elseif($child->localName==='tab')$text.='<span class="word-tab">&#9;</span>';
                elseif($child->localName==='br')$text.='<br>';
                elseif($child->localName==='drawing')foreach($this->xp->query('.//*[local-name()="inline"]//*[local-name()="blip"]/@r:embed',$child) as $id){$image=$this->image($id->value);if($image!=='')$text.='<img class="report-photo" src="'.$image.'" alt="Fotografía del informe">';}
            }
            if($text==='')continue;
            $css=[];$size=$this->value('w:rPr/w:sz/@w:val',$run);if(is_numeric($size))$css[]='font-size:'.((float)$size/2).'pt';
            $color=$this->value('w:rPr/w:color/@w:val',$run);if(preg_match('/^[a-f0-9]{6}$/i',$color))$css[]='color:#'.$color;
            $font=$this->value('w:rPr/w:rFonts/@w:ascii',$run);if(preg_match('/^[\w -]+$/u',$font))$css[]='font-family:'.self::esc($font).',Arial,sans-serif';
            if($this->xp->query('w:rPr/w:b[not(@w:val="0") and not(@w:val="false")]',$run)->length)$css[]='font-weight:bold';
            if($this->xp->query('w:rPr/w:i[not(@w:val="0") and not(@w:val="false")]',$run)->length)$css[]='font-style:italic';
            if($this->xp->query('w:rPr/w:u[not(@w:val="none")]',$run)->length)$css[]='text-decoration:underline';
            $content.='<span style="'.implode(';',$css).'">'.$text.'</span>';
        }
        if($content==='')return '';
        $css=['text-align:'.(['both'=>'justify','center'=>'center','right'=>'right'][$properties['align']??'']??'left')];
        foreach(['before'=>'margin-top','after'=>'margin-bottom','left'=>'margin-left'] as $key=>$rule)if(isset($properties[$key]))$css[]=$rule.':'.max(0,min(144,(float)$properties[$key]/20)).'pt';
        $heading=(bool)preg_match('/^[IVXLCDM]+\.$/',$label)&&($properties['level']??'')==='0';
        return '<div class="word-paragraph'.($label!==''?' word-numbered':'').($heading?' word-chapter':'').'" style="'.implode(';',$css).'">'.($label!==''?'<span class="word-label">'.self::esc($label).'</span>':'').'<div>'.$content.'</div></div>';
    }
    private function image(string $id):string
    {
        $target=$this->relationships[$id]??'';if($target===''||str_contains($target,'..'))return '';
        $part=str_starts_with($target,'/')?substr($target,1):'word/'.$target;
        $bytes=$this->zip->getFromName($part);if(!is_string($bytes))return '';
        $type=match(strtolower(pathinfo($part,PATHINFO_EXTENSION))){'png'=>'image/png','jpg','jpeg'=>'image/jpeg','gif'=>'image/gif',default=>''};
        return $type!==''?'data:'.$type.';base64,'.base64_encode($bytes):'';
    }
    private function closing(array $nodes):string
    {
        $boxes=[];$crest='';
        foreach($nodes as $node){
            foreach($this->xp->query('.//*[local-name()="Choice"]//w:txbxContent',$node) as $box){$lines=[];foreach($this->xp->query('w:p',$box) as $paragraph){$text=trim($this->text($paragraph));if($text!=='')$lines[]=$text;}$joined=implode(' ',$lines);if(str_contains($joined,'___'))$boxes[]=$lines;}
            if($crest==='')foreach($this->xp->query('.//*[local-name()="Choice"]//*[local-name()="blip"]/@r:embed',$node) as $id){$crest=$this->image($id->value);if($crest!=='')break;}
        }
        $seal='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" role="img" aria-label="Sello UIAT Norte"><defs><path id="seal-top" d="M 20,100 A 80,80 0 0,1 180,100"/><path id="seal-bottom" d="M 25,105 A 75,75 0 0,0 175,105"/></defs><circle cx="100" cy="100" r="96" fill="none" stroke="black"/><circle cx="100" cy="100" r="91" fill="none" stroke="black"/><circle cx="100" cy="100" r="65" fill="none" stroke="black" stroke-width="2"/><text font-family="Arial" font-size="12" text-anchor="middle"><textPath href="#seal-top" startOffset="50%">POLICÍA NACIONAL DEL PERÚ</textPath></text><text font-family="Arial" font-size="12" text-anchor="middle"><textPath href="#seal-bottom" startOffset="50%">UIAT - NORTE</textPath></text>'.($crest!==''?'<image href="'.$crest.'" x="68" y="57" width="64" height="84"/>':'').'</svg>';
        $signature=static function(array $lines,string $id)use($seal):string{$html='<div class="signature-stamp">'.str_replace(['seal-top','seal-bottom'],['seal-top-'.$id,'seal-bottom-'.$id],$seal).'<div class="signature-data">';foreach($lines as $line){if(str_contains($line,'___')){$html.='<hr>';continue;}$html.='<div>'.self::esc($line).'</div>';}return $html.'</div></div>';};
        return '<section class="report-closing"><p class="closing-date">'.self::esc(trim($this->text($nodes[0]))).'</p><div class="closing-signatures"><div class="signature-conforme"><p>ES CONFORME</p>'.$signature($boxes[1]??[],'chief').'</div><div><p>EL INSTRUCTOR</p>'.$signature($boxes[0]??[],'instructor').'</div></div></section>';
    }
}
