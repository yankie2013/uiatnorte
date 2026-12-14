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
        $data=$row ? json_decode($row['contenido'],true,32,JSON_THROW_ON_ERROR) : [];
        $manifestations=self::manifestations($pdo,$case);
        $inspections=self::inspections($pdo,$case);
        $videoVisualizations=self::videoVisualizations($pdo,$case);
        $automaticDiligencias=array_merge($inspections,$manifestations,$videoVisualizations);
        $automaticDiligenciasOriginal=$automaticDiligencias;
        $automaticDocumentsOriginal=self::receivedDocuments($pdo,$case);
        $automaticDiligencias=self::applyOverrides($automaticDiligenciasOriginal,$data['automaticOverrides']['diligencias']??[]);
        $automaticDocuments=self::applyOverrides($automaticDocumentsOriginal,$data['automaticOverrides']['documentos']??[]);
        $wordData=$data;
        $wordData['diligencias']=implode("\n",array_merge($automaticDiligencias,self::lines((string)($data['diligencias']??''))));
        $wordData['documentos']=implode("\n",array_merge($automaticDocuments,self::lines((string)($data['documentos']??''))));
        return ['data'=>$data,'version'=>(int)($row['version']??0),'manifestations'=>$manifestations,'automaticDiligencias'=>$automaticDiligencias,'automaticDocuments'=>$automaticDocuments,'automaticDiligenciasOriginal'=>$automaticDiligenciasOriginal,'automaticDocumentsOriginal'=>$automaticDocumentsOriginal,'wordData'=>$wordData];
    }
    public static function applyOverrides(array $originals,array $overrides):array
    {
        return array_map(static fn(string $text):string=>isset($overrides[hash('sha256',$text)])?(string)$overrides[hash('sha256',$text)]:$text,$originals);
    }
    public static function validateOverrides(string $json,array $originals):array
    {
        if(strlen($json)>1000000)throw new RuntimeException('Los ajustes son demasiado extensos.');
        $values=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($values)||count($values)>500)throw new RuntimeException('Los ajustes de los párrafos no son válidos.');
        $known=array_fill_keys(array_map(static fn(string $text):string=>hash('sha256',$text),$originals),true);$clean=[];
        foreach($values as $hash=>$value){
            if(!isset($known[$hash]))throw new RuntimeException('Cambió un registro de origen. Copia tu texto, recarga y vuelve a editar el párrafo actualizado.',409);
            if(!is_string($value)||trim($value)===''||mb_strlen($value)>20000)throw new RuntimeException('El párrafo debe contener entre 1 y 20 000 caracteres.');
            $clean[$hash]=trim(preg_replace('/\s*\R\s*/u',' ',$value));
        }
        return $clean;
    }
    public static function receivedDocuments(PDO $pdo,int $case): array {
        $s=$pdo->prepare("SELECT dv.*,v.placa,tv.nombre AS vehiculo_tipo
            FROM documento_vehiculo_activos dv
            JOIN involucrados_vehiculos_activos iv ON iv.id=dv.involucrado_vehiculo_id
            JOIN vehiculos v ON v.id=iv.vehiculo_id
            LEFT JOIN tipos_vehiculo tv ON tv.id=v.tipo_id
            WHERE iv.accidente_id=? ORDER BY iv.id,dv.fecha_peritaje,dv.id");
        $s->execute([$case]);$result=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
            $fields=['numero_peritaje','fecha_peritaje','perito_peritaje','danos_peritaje','sistema_electrico_peritaje','sistema_frenos_peritaje','sistema_direccion_peritaje','sistema_transmision_peritaje','sistema_suspension_peritaje','planta_motriz_peritaje','otros_peritaje'];
            foreach($fields as $field)if(trim((string)($row[$field]??''))!==''){$result[]=self::vehicleInspectionText($row);break;}
        }
        $s=$pdo->prepare("SELECT d.*,p.nombres,p.apellido_paterno,p.apellido_materno
            FROM documento_dosaje d JOIN personas p ON p.id=d.persona_id
            JOIN accidentes_activos a ON a.id=?
            WHERE EXISTS (SELECT 1 FROM involucrados_personas_activos ip WHERE ip.accidente_id=a.id AND ip.persona_id=d.persona_id)
               OR EXISTS (SELECT 1 FROM policial_interviniente_activos pi WHERE pi.accidente_id=a.id AND pi.persona_id=d.persona_id)
               OR EXISTS (SELECT 1 FROM familiar_fallecido_activos ff WHERE ff.accidente_id=a.id AND ff.familiar_persona_id=d.persona_id)
               OR EXISTS (SELECT 1 FROM propietario_vehiculo_activos pv WHERE pv.accidente_id=a.id AND (pv.propietario_persona_id=d.persona_id OR pv.representante_persona_id=d.persona_id))
            ORDER BY d.fecha_extraccion,d.id");
        $s->execute([$case]);
        $formatter=new \App\Services\DocumentoDosajeService(new \App\Repositories\DocumentoDosajeRepository($pdo));
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
            $quantity=$row['resultado_cuantitativo']??null;
            if($quantity!==null&&trim((string)$quantity)!==''){
                $row['cantidad_texto']=$formatter->cuantitativoTexto((string)$quantity);
                if((float)$quantity===floor((float)$quantity))$row['cantidad_texto']=preg_replace('/ (gramos?) de alcohol/u',' $1 cero centigramos de alcohol',$row['cantidad_texto']);
            }
            $result[]=self::dosageText($row);
        }
        return $result;
    }
    public static function vehicleInspectionText(array $row): string {
        $text='Se recibió el certificado de peritaje de constatación de daños y sistemas';
        if(!empty($row['numero_peritaje']))$text.=' Nro. '.trim($row['numero_peritaje']);
        if(!empty($row['fecha_peritaje']))$text.=', de fecha '.\App\Support\DatosGeneralesInforme\fecha_doc($row['fecha_peritaje']);
        $text.=', correspondiente al vehículo';
        if(!empty($row['vehiculo_tipo']))$text.=' tipo '.trim($row['vehiculo_tipo']);
        $plate=\App\Support\DatosGeneralesInforme\vehiculo_placa_visible_doc($row['placa']??'');
        if($plate!==''&&$plate!=='-')$text.=' de placa de rodaje '.$plate;
        return $text.'.';
    }
    public static function dosageText(array $row): string {
        $text='Se recibió el certificado de dosaje etílico';
        if(!empty($row['numero']))$text.=' Nro. '.trim($row['numero']);
        if(!empty($row['numero_registro']))$text.=' (registro Nro. '.trim($row['numero_registro']).')';
        $name=trim(implode(' ',array_filter([$row['nombres']??'', $row['apellido_paterno']??'', $row['apellido_materno']??''])));
        $text.=', correspondiente a la persona de '.$name;
        if(!empty($row['resultado_cualitativo']))$text.=', con el resultado "'.trim($row['resultado_cualitativo']).'"';
        if(!empty($row['cantidad_texto']))$text.=', cantidad '.lcfirst($row['cantidad_texto']);
        return $text.'.';
    }
    public static function videoVisualizations(PDO $pdo,int $case): array {
        $s=$pdo->prepare('SELECT av.id,av.fecha_visualizacion,av.hora_inicio FROM actas_visualizacion_activos av WHERE av.accidente_id=? ORDER BY av.fecha_visualizacion,av.hora_inicio,av.id');
        $s->execute([$case]);
        return array_map([self::class,'videoVisualizationText'],$s->fetchAll(PDO::FETCH_ASSOC));
    }
    public static function videoVisualizationText(array $row): string {
        $text='Se realizó el acta de visualización de videos de cámaras de video';
        if(!empty($row['fecha_visualizacion']))$text.=', el día '.\App\Support\DatosGeneralesInforme\fecha_doc($row['fecha_visualizacion']);
        if(!empty($row['hora_inicio']))$text.=' a las '.substr($row['hora_inicio'],0,5).' horas';
        return $text.'.';
    }
    public static function inspections(PDO $pdo,int $case): array {
        $s=$pdo->prepare("SELECT i.id,i.accidente_id,i.fecha_itp,i.hora_itp,a.lugar,
            CONCAT_WS(' ',f.nombres,f.apellido_paterno,f.apellido_materno) AS fiscal_nombre,
            fa.nombre AS fiscalia_nombre
            FROM itp_activos i JOIN accidentes_activos a ON a.id=i.accidente_id
            LEFT JOIN fiscales f ON f.id=a.fiscal_id LEFT JOIN fiscalia fa ON fa.id=a.fiscalia_id
            WHERE i.accidente_id=? ORDER BY i.fecha_itp,i.hora_itp,i.id");
        $s->execute([$case]);$result=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
            $row['lugar']=AccidentPlace::fromRecord($row,'lugar',$case);
            $result[]=self::inspectionText($row);
        }
        return $result;
    }
    public static function inspectionText(array $row): string {
        $text='Se realizó la Inspección Técnico Policial en el lugar de los hechos';
        $place=trim((string)($row['lugar']??''));if($place!==''&&$place!=='-')$text.=', '.$place;
        if(!empty($row['fecha_itp']))$text.=', el día '.\App\Support\DatosGeneralesInforme\fecha_doc($row['fecha_itp']);
        if(!empty($row['hora_itp']))$text.=' a las '.substr($row['hora_itp'],0,5).' horas';
        $fiscal=trim((string)($row['fiscal_nombre']??''));$office=trim((string)($row['fiscalia_nombre']??''));
        if($fiscal!=='')$text.=', con presencia del fiscal '.$fiscal.($office!==''?', de la '.$office:'');
        elseif($office!=='')$text.=', correspondiente a la '.$office;
        return $text.'.';
    }
    public static function manifestations(PDO $pdo, int $case): array {
        $s=$pdo->prepare("SELECT m.id, m.persona_id, m.fecha, m.horario_inicio, m.modalidad,
            p.nombres, p.apellido_paterno, p.apellido_materno,
            COALESCE(
              (SELECT GROUP_CONCAT(DISTINCT CONCAT(LOWER(COALESCE(pr.Nombre,'involucrado')),
                IF(v.placa IS NULL OR v.placa='', '', CONCAT(' del vehículo de placa ',v.placa))) SEPARATOR ' y ')
               FROM involucrados_personas_activos ip
               LEFT JOIN participacion_persona pr ON pr.Id=ip.rol_id
               LEFT JOIN vehiculos v ON v.id=ip.vehiculo_id
               WHERE ip.accidente_id=m.accidente_id AND ip.persona_id=m.persona_id),
              (SELECT 'efectivo policial interviniente' FROM policial_interviniente_activos pi WHERE pi.accidente_id=m.accidente_id AND pi.persona_id=m.persona_id LIMIT 1),
              (SELECT IF(pv.propietario_persona_id=m.persona_id,'propietario del vehículo','representante legal del propietario') FROM propietario_vehiculo_activos pv WHERE pv.accidente_id=m.accidente_id AND (pv.propietario_persona_id=m.persona_id OR pv.representante_persona_id=m.persona_id) LIMIT 1),
              (SELECT 'familiar del fallecido' FROM familiar_fallecido_activos ff WHERE ff.accidente_id=m.accidente_id AND ff.familiar_persona_id=m.persona_id LIMIT 1),
              'participante del expediente') AS rol_descripcion
            FROM Manifestacion_activos m JOIN personas p ON p.id=m.persona_id
            WHERE m.accidente_id=? ORDER BY m.fecha,m.horario_inicio,m.id");
        $s->execute([$case]);
        $rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(!$rows)return [];
        $owners=$pdo->prepare("SELECT pv.propietario_persona_id, pv.representante_persona_id,
            iv.id AS unidad_id, iv.orden_participacion, component.id AS componente_id, v.placa
            FROM propietario_vehiculo_activos pv
            JOIN involucrados_vehiculos_activos iv ON iv.id=pv.vehiculo_inv_id AND iv.accidente_id=pv.accidente_id
            JOIN involucrados_vehiculos_activos component ON component.accidente_id=iv.accidente_id
              AND (component.id=iv.id OR (TRIM(COALESCE(iv.orden_participacion,''))<>'' AND component.orden_participacion=iv.orden_participacion))
            JOIN vehiculos v ON v.id=component.vehiculo_id
            WHERE pv.accidente_id=? ORDER BY iv.id,component.id");
        $owners->execute([$case]);$descriptions=self::ownerDescriptions($owners->fetchAll(PDO::FETCH_ASSOC));
        foreach($rows as &$row){
            $id=(int)($row['persona_id']??0);
            if(isset($descriptions[$id])&&in_array($row['rol_descripcion'],['propietario del vehículo','representante legal del propietario'],true))$row['rol_descripcion']=$descriptions[$id];
        }
        unset($row);
        return array_map([self::class,'manifestationText'],$rows);
    }
    public static function ownerDescriptions(array $rows): array {
        $people=[];
        foreach($rows as $row){
            $unit=trim((string)($row['orden_participacion']??'')) ?: 'vehiculo-'.(int)$row['unidad_id'];
            foreach(['propietario_persona_id'=>'propietario','representante_persona_id'=>'representante legal del propietario'] as $field=>$role){
                $id=(int)($row[$field]??0);if($id<=0)continue;
                $key=$role.':'.$unit;$people[$id][$key]['role']=$role;
                $plate=\App\Support\DatosGeneralesInforme\vehiculo_placa_visible_doc($row['placa']??'');
                if($plate!==''&&$plate!=='-')$people[$id][$key]['plates'][$plate]=true;
            }
        }
        $result=[];
        foreach($people as $id=>$units){
            $parts=[];foreach($units as $unit){
                $plates=array_keys($unit['plates']??[]);$combined=count($plates)>1;
                $prefix=$unit['role']==='propietario'?'propietario del ':'representante legal del propietario del ';
                $parts[]=$prefix.($combined?'combinado vehicular':'vehículo').($plates?($combined?' de placas de rodaje ':' de placa de rodaje ').implode(' y ',$plates):'');
            }
            $result[$id]=implode('; ',$parts);
        }
        return $result;
    }
    public static function manifestationText(array $row): string {
        $name=trim(implode(' ',array_filter([$row['nombres']??'', $row['apellido_paterno']??'', $row['apellido_materno']??''])));
        $text='Se recibió la manifestación de '.$name.', '.($row['rol_descripcion']??'participante del expediente');
        $mode=mb_strtolower(trim((string)($row['modalidad']??'')),'UTF-8');
        if($mode!=='')$text.=', de manera '.$mode;
        if(!empty($row['fecha']))$text.=', realizada el día '.\App\Support\DatosGeneralesInforme\fecha_doc($row['fecha']);
        if(!empty($row['horario_inicio']))$text.=' a las '.substr($row['horario_inicio'],0,5).' horas';
        $text.=', en la oficina del Departamento de Investigación de Accidentes de Tránsito Lima Norte';
        return $text.'.';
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
