<?php
declare(strict_types=1);
namespace App\Services;

use App\Support\CondicionPersona;
use App\Support\WordListInstances;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/** Populate the user's Word patterns without rebuilding styles, lists or page furniture. */
final class UnidadesInformeWordService
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private ZipArchive $zip;
    private DOMDocument $dom;
    private DOMXPath $xp;
    private DOMElement $body;
    private array $patterns=[];
    private array $spacers=[];
    private WordListInstances $lists;
    private bool $pedestrian=false;

    public static function model(array $unit): string {
        if(!$unit['vehicles'])return 'peaton';
        foreach($unit['people'] as $p)if((str_contains(UnidadesInformeService::role($p),'conduc')||str_contains(UnidadesInformeService::role($p),'chofer'))&&CondicionPersona::esFallecido($p['lesion']??null))return 'fallecido';
        return 'vehiculo';
    }
    public function generate(array $report,array $unit,string $path): void {
        $model=self::model($unit);$template=dirname(__DIR__,2).'/plantillas/unidades/'.$model.'.docx';
        if(!is_file($template)||!copy($template,$path))throw new RuntimeException('No se encontró el modelo Word de las unidades.');
        $this->zip=new ZipArchive();if($this->zip->open($path)!==true)throw new RuntimeException('No se pudo abrir el documento Word.');
        try {
            $this->patterns=[];$this->spacers=[];$this->pedestrian=!$unit['vehicles'];$this->lists=new WordListInstances($this->zip);
            $this->dom=new DOMDocument();if(!$this->dom->loadXML($this->zip->getFromName('word/document.xml'),LIBXML_NONET))throw new RuntimeException('El modelo Word no es válido.');
            $this->xp=new DOMXPath($this->dom);$this->xp->registerNamespace('w',self::W);$this->body=$this->xp->query('/w:document/w:body')->item(0);
            foreach($this->xp->query('w:sdt',$this->body) as $sdt){
                $role=$this->xp->evaluate('string(w:sdtPr/w:tag/@w:val)',$sdt);
                $content=$this->xp->query('w:sdtContent/*',$sdt);
                if(!$content->length)continue;$this->patterns[$role]=$content->item(0)->cloneNode(true);
                $this->spacers[$role]=array_map(static fn($p)=>$p->cloneNode(true),array_slice(iterator_to_array($content),1));
            }
            $properties=$this->xp->query('w:sectPr',$this->body)->item(0)->cloneNode(true);
            while($this->body->firstChild)$this->body->removeChild($this->body->firstChild);
            $this->paragraph('titulo','DE LAS UNIDADES DE TRÁNSITO',true);
            $seen=[];
            foreach($this->orderedBlocks(UnidadesInformeOutline::build($unit)) as $block){
                $level=$this->nativeLevel($block);$title=$block['title'];
                if($block['type']==='heading'&&(int)$block['level']===0)$title=preg_replace('/^[A-Z]\.\s*/u','',$title);
                $signature=($block['kind']??'heading').':'.($block['recordId']??'').':'.($block['number']??'').':'.$title;
                $numbered=($block['number']??'')!==''||($block['type']==='heading'&&(int)$block['level']===0);
                if(!isset($seen[$signature])){
                    if(($block['number']??'')==='›')$this->paragraph('flecha',$title,true);
                    elseif($numbered)$this->paragraph('h'.$level,$title,true);
                    elseif($block['type']==='heading')$this->paragraph('h'.$level,$title,true);
                    elseif($level>=4&&$block['type']==='text'){
                        $this->bodyText('plano',$title.': '.($block['text']!==''?$block['text']:'Pendiente de completar.'));$seen[$signature]=true;continue;
                    }else $this->paragraph('plano',$title);
                    $seen[$signature]=true;
                }
                if($block['type']==='heading')continue;
                if($block['type']==='pairs'){
                    if($block['title']==='Peritaje técnico y constatación de daños')$this->peritaje($block['pairs']);
                    else foreach($block['pairs'] as $label=>$value){
                        $text=$label."\t: ".(trim((string)$value)!==''?$value:'Sin registrar');
                        if($block['title']==='Medidas'&&trim((string)$value)!=='')$text.=' m.';
                        $this->paragraph($block['title']==='Medidas'?'medida':'bullet',$text,true,false);
                    }
                }elseif($block['type']==='table')$this->tickets($block['columns'],$block['rows']);
                elseif($block['type']==='text'){
                    $text=$block['text']!==''?$block['text']:'Pendiente de completar.';
                    if($block['title']==='Documentos')foreach(preg_split('/\R\s*\R/',$text) as $line)$this->paragraph('bullet',$line,true);
                    else $this->bodyText('texto'.min(5,max(2,$level)),$text);
                }
            }
            $this->body->appendChild($properties);$this->zip->addFromString('word/document.xml',$this->dom->saveXML());$this->lists->save($this->zip);$this->settings();
        } finally {$this->zip->close();}
    }
    private function nativeLevel(array $block): int {
        $level=(int)($block['level']??1);
        if($this->pedestrian)return min(4,max(1,$level));
        return min(4,$level+1);
    }
    /** Keep multiple document records inside one numbered documents/peritaje section. */
    private function orderedBlocks(array $blocks): array {
        $result=[];$buffer=[];
        $flush=static function()use(&$result,&$buffer):void{
            $groups=[];foreach($buffer as $b)$groups[$b['title']][]=$b;
            foreach($groups as $group)foreach($group as $b)$result[]=$b;$buffer=[];
        };
        foreach($blocks as $b){if(($b['kind']??'')==='vehiculo')$buffer[]=$b;else{$flush();$result[]=$b;}}$flush();return $result;
    }
    private function paragraph(string $role,string $text,bool $nativeList=false,bool $space=true): void {
        if(!isset($this->patterns[$role]))throw new RuntimeException('Falta el patrón Word: '.$role);
        $source=$this->patterns[$role];$p=$this->dom->createElementNS(self::W,'w:p');$props=$this->xp->query('w:pPr',$source)->item(0);if($props)$p->appendChild($props->cloneNode(true));
        if($nativeList)$this->lists->bindSequence($p,'unidades');
        $r=$this->dom->createElementNS(self::W,'w:r');$props=$this->xp->query('w:r/w:rPr',$source)->item(0);if($props)$r->appendChild($props->cloneNode(true));
        $this->appendText($r,$text);$p->appendChild($r);$this->body->appendChild($p);
        if($space)foreach($this->spacers[$role]??[] as $blank)$this->body->appendChild($blank->cloneNode(true));
    }
    private function bodyText(string $role,string $text):void {
        $parts=preg_split('/\R\s*\R/',$text);
        foreach($parts as $i=>$part)$this->paragraph($role,$part,false,$i===count($parts)-1);
    }
    private function appendText(DOMElement $run,string $text): void {
        $text=preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u','',$text)??$text;
        foreach(preg_split('/(\r\n|\r|\n|\t)/',$text,-1,PREG_SPLIT_DELIM_CAPTURE) as $part){
            if($part==="\t")$run->appendChild($this->dom->createElementNS(self::W,'w:tab'));
            elseif(in_array($part,["\n","\r","\r\n"],true))$run->appendChild($this->dom->createElementNS(self::W,'w:br'));
            else {$t=$this->dom->createElementNS(self::W,'w:t');$t->setAttribute('xml:space','preserve');$t->appendChild($this->dom->createTextNode($part));$run->appendChild($t);}
        }
    }
    private function cell(DOMElement $cell,string $text): void {
        $p=$this->xp->query('w:p',$cell)->item(0);$run=$this->xp->query('w:r',$p)->item(0);
        foreach(iterator_to_array($run->childNodes) as $child)if($child instanceof DOMElement&&$child->localName!=='rPr')$run->removeChild($child);
        $this->appendText($run,$text);
    }
    private function peritaje(array $pairs): void {
        $intro=[];foreach(['Certificado N.º','Fecha','Perito'] as $key)if(trim((string)($pairs[$key]??''))!=='')$intro[]=$key.': '.$pairs[$key];
        if($intro)$this->bodyText('texto2',implode(', ',$intro).'.');
        $table=$this->patterns['tabla_peritaje']->cloneNode(true);$rows=iterator_to_array($this->xp->query('w:tr',$table));
        $labels=['Sistema eléctrico','Sistema de frenos','Sistema de dirección','Sistema de transmisión','Sistema de suspensión','Planta motriz','Otros','Daños constatados'];
        foreach($labels as $i=>$label){$cells=iterator_to_array($this->xp->query('w:tc',$rows[$i]));foreach(['-',$label,':',$i===7?'':(trim((string)($pairs[$label]??''))!==''?$pairs[$label]:'Sin registrar')] as $n=>$text)$this->cell($cells[$n],$text);}
        $last=iterator_to_array($this->xp->query('w:tc',$rows[8]));foreach($last as $i=>$cell)$this->cell($cell,$i===count($last)-1?(trim((string)($pairs['Daños constatados']??''))!==''?$pairs['Daños constatados']:'Sin registrar'):($i===count($last)-2?'-':''));
        $this->body->appendChild($table);
    }
    private function tickets(array $columns,array $data): void {
        $table=$this->patterns['tabla_papeletas']->cloneNode(true);$rows=iterator_to_array($this->xp->query('w:tr',$table));$pattern=$rows[1]->cloneNode(true);
        foreach($this->xp->query('w:tc',$rows[0]) as $i=>$cell)$this->cell($cell,$columns[$i]??'');
        // Repeat the model's own row instead of building a generic table.
        foreach(array_slice($rows,1) as $row)$table->removeChild($row);
        $trPr=$this->xp->query('w:trPr',$rows[0])->item(0);if(!$trPr){$trPr=$this->dom->createElementNS(self::W,'w:trPr');$rows[0]->insertBefore($trPr,$rows[0]->firstChild);}
        if(!$this->xp->query('w:tblHeader',$trPr)->length)$trPr->appendChild($this->dom->createElementNS(self::W,'w:tblHeader'));
        foreach($data?:[[]] as $item){$row=$pattern->cloneNode(true);foreach($this->xp->query('w:tc',$row) as $i=>$cell)$this->cell($cell,(string)($item[$columns[$i]]??''));$table->appendChild($row);}
        $this->body->appendChild($table);
    }
    private function settings():void {
        $d=new DOMDocument();if(!$d->loadXML($this->zip->getFromName('word/settings.xml'),LIBXML_NONET))throw new RuntimeException('Configuración Word no válida.');
        $x=new DOMXPath($d);$x->registerNamespace('w',self::W);$x->registerNamespace('m','http://schemas.openxmlformats.org/officeDocument/2006/math');
        foreach(iterator_to_array($x->query('//w:mailMerge')) as $merge)$merge->parentNode->removeChild($merge);
        $update=$x->query('//w:updateFields')->item(0);if(!$update){$update=$d->createElementNS(self::W,'w:updateFields');$before=$x->query('//w:compat|//w:docVars|//w:rsids|//m:mathPr')->item(0);$d->documentElement->insertBefore($update,$before);}$update->setAttributeNS(self::W,'w:val','true');
        $compat=$x->query('//w:compat')->item(0);if(!$compat){$compat=$d->createElementNS(self::W,'w:compat');$d->documentElement->appendChild($compat);}
        if(!$x->query('w:doNotExpandShiftReturn',$compat)->length)$compat->appendChild($d->createElementNS(self::W,'w:doNotExpandShiftReturn'));
        $this->zip->addFromString('word/settings.xml',$d->saveXML());
    }
}
