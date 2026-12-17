<?php
declare(strict_types=1);
namespace App\Support;

final class IdentificacionCadaver
{
    public const FIELDS=['protocolo_numero'=>'Número de protocolo de necropsia','fecha_ingreso'=>'Fecha de ingreso a la morgue','morgue'=>'Morgue'];
    public static function matches(string $text):bool
    {
        $text=strtr(mb_strtolower($text),['ó'=>'o','á'=>'a','é'=>'e','í'=>'i','ú'=>'u']);
        return str_contains($text,'identificacion')&&str_contains($text,'cadaver');
    }
    public static function validate(mixed $input):array
    {
        if(!is_array($input))throw new \InvalidArgumentException('Completa los datos para identificar el cadáver.');
        $data=[];
        foreach(self::FIELDS as $key=>$label){$v=$input[$key]??'';if(!is_string($v)||trim($v)===''||mb_strlen($v)>300)throw new \InvalidArgumentException('Completa '.$label.' (máximo 300 caracteres).');$data[$key]=trim($v);}
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$data['fecha_ingreso']);
        if(!$date||$date->format('Y-m-d')!==$data['fecha_ingreso'])throw new \InvalidArgumentException('La fecha de ingreso a la morgue no es válida.');
        return $data;
    }
    public static function date(string $date,bool $long=false):string
    {
        $stamp=strtotime($date);if($date===''||$stamp===false)return '';
        $months=$long?['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre']:['ENE','FEB','MAR','ABR','MAY','JUN','JUL','AGO','SET','OCT','NOV','DIC'];
        return $long?date('j',$stamp).' de '.$months[(int)date('n',$stamp)-1].' de '.date('Y',$stamp):date('d',$stamp).$months[(int)date('n',$stamp)-1].date('Y',$stamp);
    }
    public static function values(array $oficio,array $data,array $profile):array
    {
        $data=self::validate($data);
        $name=trim(implode(' ',array_filter([$oficio['fall_nombres']??'',$oficio['fall_ap']??'',$oficio['fall_am']??''])))?:'NN';
        $date=(string)($oficio['fecha_accidente']??'');
        $time=trim((string)($oficio['hora_accidente']??''));
        if($time===''&&str_contains($date,' '))$time=substr($date,11,5);
        $time=$time!==''?' a las '.substr($time,0,5).' horas, aproximadamente':'';
        $initials='';foreach(preg_split('/\s+/u',trim((string)($profile['nombre']??''))) as $part)$initials.=mb_substr($part,0,1);
        return $data+[
            'nombre_oficial_ano'=>$oficio['nombre_oficial_ano']??'',
            'oficio_fecha'=>self::date((string)($oficio['fecha_emision']??''),true),
            'oficio_numero'=>$oficio['numero']??'','oficio_anio'=>$oficio['anio']??'',
            'destinatario_cargo'=>$oficio['grado_cargo_nombre']??'Señor',
            'destinatario_nombre'=>trim((string)($oficio['persona_destino_manual']??''))?:trim(implode(' ',array_filter([$oficio['dest_nombres']??'',$oficio['dest_ap']??'',$oficio['dest_am']??'']))),
            'entidad_nombre'=>$oficio['entidad_nombre']??'',
            'fallecido_nombre'=>$name,
            'fecha_ingreso_abrev'=>self::date($data['fecha_ingreso']),
            'referencia_texto'=>trim((string)($oficio['referencia_texto']??''))?:'Informe Pericial N.º '.$data['protocolo_numero'].'.',
            'accidente_fecha_abrev'=>self::date($date),'accidente_hora'=>$time,
            'accidente_lugar'=>AccidentPlace::fromRecord($oficio,'lugar'),
            'firma_cip'=>!empty($profile['cip'])?'CIP '.$profile['cip']:'',
            'firma_nombre'=>$profile['nombre']??'','firma_grado'=>$profile['grado']??'',
            'firma_cargo'=>$profile['cargo']??'Instructor','firma_unidad'=>$profile['unidad']??'',
            'firma_iniciales'=>$initials!==''?$initials.'.':'',
        ];
    }
}
