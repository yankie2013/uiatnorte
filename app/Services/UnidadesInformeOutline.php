<?php
declare(strict_types=1);
namespace App\Services;

/** Numbered report outline shared by the screen and Word, with per-section drafts. */
final class UnidadesInformeOutline
{
    private static function slug(string $text): string {
        $text=strtr(mb_strtolower($text,'UTF-8'),['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u']);
        return trim(preg_replace('/[^a-z0-9]+/','-',$text),'-');
    }
    /** Same text override used by the report editor and derived report sections. */
    public static function narrativeText(array $narrative,string $title,string $field):string {
        $override=$narrative['apartados'][self::slug($title).'-base']??null;
        return (string)(is_array($override)&&isset($override['texto'])?$override['texto']:($narrative[$field]??''));
    }
    private static function join(array $parts): string {
        $parts=array_values(array_filter($parts,static fn($p)=>trim((string)$p)!==''));
        return $parts?implode(', ',$parts).'.':'';
    }
    private static function date(string $value): string {
        if($value==='')return '';
        $ts=strtotime($value);if($ts===false)return $value;
        $months=['ENE','FEB','MAR','ABR','MAY','JUN','JUL','AGO','SET','OCT','NOV','DIC'];
        return date('d',$ts).$months[(int)date('n',$ts)-1].date('Y',$ts).(str_contains($value,':')?' a las '.date('H:i',$ts).' horas':'');
    }
    private static function prose(array $block): string {
        $p=$block['pairs'];$title=$block['title'];
        $get=static fn($k)=>trim((string)($p[$k]??''));
        $item=static fn($key,$prefix)=>$get($key)!==''?$prefix.$get($key):'';
        if(str_starts_with($title,'Generales de ley')||str_starts_with($title,'Familiar más cercano')) {
            return self::join([$get('Nombres y apellidos'),$item('Edad','de ').($get('Edad')!==''?' años':''),$get('Fecha de nacimiento')!==''?'fecha de nacimiento '.self::date($get('Fecha de nacimiento')):'',$item('Natural de','natural de '),$item('Estado civil','estado civil '),$item('Ocupación','ocupación '),$item('Grado de instrucción','grado de instrucción '),$item('Documento','identificado con '),$item('Domicilio','domiciliado en '),$item('Celular','celular N.º '),$item('Correo electrónico','correo electrónico ')]);
        }
        if(str_starts_with($title,'Propietario del vehículo'))return self::join([$get('Nombre'),$item('Documento','identificado con '),$item('Domicilio','domiciliado en '),$item('Celular','celular N.º '),$item('Correo','correo electrónico '),$item('Representante legal','representado por '),$item('Documento del representante','documento del representante '),$item('Domicilio del representante','domicilio del representante '),$item('Celular del representante','celular '),$item('Correo del representante','correo ')]);
        if(in_array($title,['Manifestación','Manifestación del familiar'],true)) {
            $context=$block['context']??[];
            $pending=static fn($value)=>trim((string)$value)!==''?trim((string)$value):'Sin registrar';
            $unit=trim((string)($context['responsable_documento']['unidad']??''));
            $text='Recibida el '.$pending(self::date($get('Fecha'))).' a las '
                .$pending($get('Hora de inicio')!==''?substr($get('Hora de inicio'),0,5):'')
                .' horas, en la oficina de la '.$pending($unit);
            $lawyers=[];
            foreach($block['lawyers']??[] as $lawyer){
                $lawyers[]=$pending(UnidadesInformeService::name($lawyer)).', con registro '.$pending($lawyer['registro']??'')
                    .', teléfono celular N.° '.$pending($lawyer['celular']??'').', correo electrónico '
                    .$pending($lawyer['email']??'').', domicilio procesal en '.$pending($lawyer['domicilio_procesal']??'');
            }
            $text.=', en presencia de su abogado defensor '.($lawyers?implode(' y ',$lawyers):'Sin registrar')
                .' y con la participación del representante del Ministerio Público, '.$pending($context['fiscal_nombre']??'')
                .', '.$pending($context['fiscal_cargo']??'').' de '.$pending($context['fiscalia_nombre']??'').'.';
            return $text;
        }
        if($title==='Documentos') {
            $lines=[];
            if($get('Tarjeta de propiedad N.º')!==''||$get('Partida registral')!=='')$lines[]=self::join([$item('Tarjeta de propiedad N.º','Tarjeta de propiedad N.º '),$item('Oficina registral','oficina registral '),$item('Partida registral','partida registral N.º '),$item('Título','título N.º ')]);
            if($get('SOAT N.º')!==''||$get('Aseguradora')!=='')$lines[]=self::join([$item('SOAT N.º','Certificado SOAT N.º '),$item('Aseguradora','de la empresa aseguradora '),$get('Vigente desde')!==''?'vigente desde '.self::date($get('Vigente desde')):'',$get('Vigente hasta')!==''?'hasta el '.self::date($get('Vigente hasta')):'']);
            if($get('CITV N.º')!==''||$get('Certificadora')!=='')$lines[]=self::join([$item('CITV N.º','Certificado de inspección técnica vehicular N.º '),$item('Certificadora','expedido por '),$get('CITV desde')!==''?'vigente desde '.self::date($get('CITV desde')):'',$get('CITV hasta')!==''?'hasta el '.self::date($get('CITV hasta')):'']);
            return implode("\n\n",$lines);
        }
        if($title==='Protocolo de necropsia') {
            $parts=[];
            $intro=self::join([$item('Número','Protocolo de necropsia N.º '),$get('Fecha')!==''?'de fecha '.self::date($get('Fecha')):'']);
            if($intro!=='')$parts[]=$intro;
            if($get('Lesiones')!=='')$parts[]="Descripción de lesiones:\n".$get('Lesiones');
            if($get('Diagnóstico')!=='')$parts[]="Diagnóstico presuntivo de muerte\n“".$get('Diagnóstico').'”';
            $dosaje=\App\Support\DosajeNecropsia::section(['Sangre'=>$get('Alcohol etílico en sangre'),'Humor vítreo'=>$get('Alcohol etílico en humor vítreo'),'Orina'=>$get('Alcohol etílico en orina'),'Sin muestra especificada'=>$get('Dosaje sin muestra especificada')]);
            if($dosaje!=='')$parts[]=$dosaje;
            if($get('Toxicológico')!=='')$parts[]='Toxicológico: '.$get('Toxicológico');
            return implode("\n\n",$parts);
        }
        if($title==='Informe pericial de recepción de cadáver') {
            $pending=static fn($value)=>trim((string)$value)!==''?trim((string)$value):'Sin registrar';
            $text='N.° '.$pending($get('Número')).', de fecha '.$pending(self::date($get('Fecha')))
                .', expedido por la DITANFOR-Lima, el cual se adjunta al presente, correspondiente a Q.E.V.F. '
                .rtrim($pending($block['deceased_name']??''),'.').'.';
            if($get('Observaciones')!=='')$text.="\n\nObservaciones: ".$get('Observaciones');
            return $text;
        }
        if($title==='Acta de levantamiento de cadáver') {
            $context=$block['context']??[];$responsible=$context['responsable_documento']??[];
            $pending=static fn($value)=>trim((string)$value)!==''?trim((string)$value):'Sin registrar';
            $officer=trim(($responsible['grado']??'').' '.($responsible['nombre']??''));
            $narrative='Diligencia llevada a cabo el '.$pending(self::date($get('Fecha')))
                .', a las '.$pending($get('Hora')!==''?substr($get('Hora'),0,5):'').' horas, en '.$pending($get('Lugar'))
                .', por el personal policial de la '.$pending($responsible['unidad']??'').': '.$pending($officer)
                .', el médico legista del Instituto de Medicina Legal '.$pending($get('Médico legista'))
                .', con CMP N.° '.$pending($get('CMP')).' y el representante del Ministerio Público, '
                .$pending($context['fiscal_nombre']??'').', fiscal provincial de '.$pending($context['fiscalia_nombre']??'').'.';
            $injuries=preg_split('/\R/',$get('Descripción de lesiones'));
            $injuries=array_values(array_filter(array_map(static fn($line)=>trim(preg_replace('/^\s*[-•]\s*/u','',$line)), $injuries)));
            $text=$narrative."\n\nDescripción de lesiones:\n- ".($injuries?implode("\n- ",$injuries):'Sin registrar')
                ."\n\nDiagnóstico presuntivo de muerte\n“".$pending($get('Diagnóstico presuntivo de muerte')).'”';
            if($get('Posición del cuerpo')!=='')$text.="\n\nPosición del cuerpo: ".$get('Posición del cuerpo');
            if($get('Observaciones')!=='')$text.="\n\nObservaciones: ".$get('Observaciones');
            return $text;
        }
        if($title==='Licencia de conducir')return self::join([$item('Número','Licencia de conducir N.º '),$item('Clase','clase '),$item('Categoría','categoría '),$item('Expedido por','expedida por '),$get('Vigente desde')!==''?'vigente desde '.self::date($get('Vigente desde')):'',$get('Vigente hasta')!==''?'hasta el '.self::date($get('Vigente hasta')):'',$item('Restricciones','restricciones ')]);
        if($title==='Dosaje etílico')return self::join([$item('Certificado N.º','Certificado de dosaje etílico N.º '),$item('Registro','registro N.º '),$get('Fecha de extracción')!==''?'extracción el '.self::date($get('Fecha de extracción')):'',$item('Resultado cualitativo','resultado cualitativo '),$item('Resultado cuantitativo','resultado cuantitativo '),$item('Lectura','lectura '),$item('Observaciones','observaciones ')]);
        if($title==='Certificado médico legal')return self::join([$item('Número','Certificado Médico Legal N.º '),$get('Fecha')!==''?'de fecha '.self::date($get('Fecha')):'',$item('Atención facultativa','atención facultativa '),$item('Incapacidad médico legal','incapacidad médico legal '),$item('Observaciones','observaciones ')]);
        $items=[];foreach($p as $label=>$value)if(trim((string)$value)!=='')$items[]=$label.': '.($label==='Fecha de fallecimiento'?self::date((string)$value):$value);
        return implode("\n",$items);
    }
    private static function block(array $source,string $number,int $level,string $kind,array $record): array {
        $key=$source['key']??self::slug($source['title']).'-'.($source['source']??'base');
        $block=$source+['number'=>$number,'level'=>$level,'kind'=>$kind,'recordId'=>(int)($record['involucrado_id']??0),'key'=>$key];
        if($block['type']==='pairs'&&!in_array($block['title'],['Características','Medidas','Peritaje técnico y constatación de daños','Informe de Medicina Legal'],true)){
            $block['text']=self::prose($block);$block['type']='text';unset($block['pairs']);
        }
        if($block['title']==='Detalles de papeletas impuestas'&&$block['type']==='text'&&trim($block['text'])===''){
            $block['type']='table';$block['columns']=['Entidad','Papeleta','Fecha PIT','Falta'];$block['rows']=[];
        }
        $block['generated']=match($block['type']){'pairs'=>$block['pairs'],'table'=>$block['rows'],default=>$block['text']??''};
        $block['source_edit']=\App\Support\ParticipantDocumentLink::forBlock($block,$record);
        $override=$record['narrative']['apartados'][$key]??null;
        // Factual vehicle sections always read the original records. Retain old
        // report-only drafts for reference without letting them mask later edits.
        if (!empty($block['source_edit']['synchronized'])) {
            $block['legacy_draft']=$override;
            $override=null;
        }
        if($override!==null){
            if($block['type']==='pairs'&&isset($override['campos']))$block['pairs']=array_replace($block['pairs'],array_intersect_key($override['campos'],$block['pairs']));
            elseif($block['type']==='pairs'&&$block['title']==='Informe de Medicina Legal'&&isset($override['texto'])){
                $block['pairs']['Texto complementario']=$override['texto'];$block['generated']['Texto complementario']='';
            }
            elseif($block['type']==='table'&&isset($override['filas']))$block['rows']=$override['filas'];
            elseif($block['type']==='text'&&isset($override['texto']))$block['text']=$override['texto'];
        }
        if($block['title']==='Protocolo de necropsia'&&$block['type']==='text')$block['text']=\App\Support\DosajeNecropsia::formatReportText($block['text']);
        $block['edited']=$override!==null;
        return $block;
    }
    private static function heading(string $title,string $number,int $level): array {return ['type'=>'heading','title'=>$title,'number'=>$number,'level'=>$level];}
    public static function build(array $unit): array {
        $out=[];$major=1;
        foreach($unit['vehicles'] as $v){
            $out[]=self::heading(chr(64+$major++).'. '.($v['tipo_nombre']??'Vehículo').' de placa de rodaje '.UnidadesInformeService::plate($v),'',0);
            foreach(UnidadesInformeService::vehicleSections($v) as $b){
                $n=match($b['title']){'Características'=>'1.','Medidas'=>'2.','Sentido de circulación'=>'3.','Lugar y destino del recorrido efectuado'=>'4.','Documentos'=>'5.','Peritaje técnico y constatación de daños'=>'6.',default=>''};
                $out[]=self::block($b,$n,1,'vehiculo',$v);
            }
        }
        $personNumber=$unit['vehicles']?7:1;
        foreach($unit['people'] as $p){
            $out[]=self::heading(($p['rol_nombre']??'Involucrado').' ('.((int)($p['detenido']??0)===1?'DETENIDO · ':'').UnidadesInformeService::condition($p).')',$personNumber++.'.',1);
            $blocks=UnidadesInformeService::personSections($p);
            $rank=static function($b):int {
                $t=$b['title'];if($t==='Informe de Medicina Legal')return 140;if(str_starts_with($t,'Familiar más cercano'))return 50;
                return array_search($t,['Generales de ley','Sentido de desplazamiento','Actividad que desarrollaba en el lugar','Manifestación','Abogado defensor','Familiar más cercano','Manifestación del familiar','Acta de levantamiento de cadáver','Informe pericial de recepción de cadáver','Protocolo de necropsia','Epicrisis','Diligencias efectuadas · Documentos del occiso','Licencia de conducir','Dosaje etílico','Certificado médico legal','Récord del conductor','Datos de sanciones','Detalles de papeletas impuestas','Antecedentes policiales','Requisitorias','Observaciones de participación'],true)*10;
            };
            usort($blocks,static fn($a,$b)=>$rank($a)<=>$rank($b));
            $pedestrian=str_contains(UnidadesInformeService::role($p),'peat');
            $instrumental=false;$diligences=false;$background=false;$instrument=0;$diligence=0;
            foreach($blocks as $b){
                $title=$b['title'];$level=2;
                $n=match($title){'Generales de ley'=>'a.','Manifestación'=>'b.','Sentido de desplazamiento'=>'b.','Actividad que desarrollaba en el lugar'=>'c.',default=>''};
                $isDocument=in_array($title,['Licencia de conducir','Dosaje etílico','Certificado médico legal','Informe de Medicina Legal','Récord del conductor'],true);
                $isDiligence=str_starts_with($title,'Familiar más cercano')||in_array($title,['Acta de levantamiento de cadáver','Informe pericial de recepción de cadáver','Protocolo de necropsia','Epicrisis','Diligencias efectuadas · Documentos del occiso'],true);
                if($isDocument){if(!$instrumental){$out[]=self::heading('Documentos instrumentales',$pedestrian?'e.':'c.',2);$instrumental=true;}$n=(++$instrument).')';$level=3;}
                if($isDiligence){if(!$diligences){$out[]=self::heading('Diligencias efectuadas',$pedestrian?'d.':'b.',2);$diligences=true;}$n=(++$diligence).')';$level=3;}
                if(in_array($title,['Antecedentes policiales','Requisitorias'],true)){
                    if(!$background){$out[]=self::heading('Antecedentes y requisitorias',(++$instrument).')',3);$background=true;}$n='';$level=4;
                }
                if(in_array($title,['Datos de sanciones','Detalles de papeletas impuestas'],true)){$n='›';$level=4;}
                $out[]=self::block($b,$n,$level,'persona',$p);
            }
        }
        foreach($unit['owners'] as $o){
            $out[]=self::heading('Propietario del vehículo · '.($o['vehicle_plate']??''),$personNumber++.'.',1);
            $record=$o+['involucrado_id'=>(int)($o['id']??0)];$record['narrative']=$o['narrative']??[];
            foreach(UnidadesInformeService::ownerSections($o) as $b){
                $isLaw=str_starts_with($b['title'],'Propietario');
                $block=self::block($b,$isLaw?'a.':($b['title']==='Manifestación'?'b.':''),2,'propietario',$record);
                if($isLaw)$block['title']='Generales de ley';
                $out[]=$block;
            }
        }
        return $out;
    }
}
