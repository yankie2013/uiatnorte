<?php
declare(strict_types=1);
namespace App\Services;

/** Ordered report bullets sourced from the current case's saved unit narratives. */
final class ZonaConflictoConsideraciones
{
    public const FIRST='La Inspección Técnico Policial, realizada en el lugar del evento.';
    public const LAST='Parte de la secuencia del accidente.';

    public static function automatic(array $vehicles,array $people,array $narratives):array
    {
        $items=[['texto'=>self::FIRST]];
        foreach($vehicles as $vehicle){
            $type=mb_strtolower(trim((string)($vehicle['tipo']??'')))?:'vehículo';
            $article=preg_match('/^(camioneta|motocicleta|bicicleta|trimoto|motoneta|unidad)\b/u',$type)?'de la ':'del ';
            $plate=UnidadesInformeService::plate($vehicle);
            $identity=$article.$type.' de placa de rodaje '.$plate;
            $movement=UnidadesInformeOutline::narrativeText($narratives['vehiculo'][(string)($vehicle['involucrado_id']??'')]??[],'Sentido de circulación','sentido');
            $items[]=['texto'=>self::movement($identity,$movement)];
        }
        foreach($people as $person){
            if(!str_contains(mb_strtolower((string)($person['rol']??'')),'peat'))continue;
            $name=trim(implode(' ',array_filter([$person['nombres']??'',$person['apellido_paterno']??'',$person['apellido_materno']??''])));
            $identity='del peatón '.($name!==''?$name:'no identificado');
            $movement=UnidadesInformeOutline::narrativeText($narratives['persona'][(string)($person['id']??'')]??[],'Sentido de desplazamiento','desplazamiento');
            $items[]=['texto'=>self::movement($identity,$movement)];
        }
        $items[]=['texto'=>self::LAST];return $items;
    }
    private static function movement(string $identity,string $text):string
    {
        $text=trim($text);
        if($text==='')return 'El desplazamiento '.$identity.': pendiente de registrar.';
        $original=$text;
        $text=preg_replace('/^(?:realizaba\s+su\s+desplazamiento|realiz[oó]\s+su\s+desplazamiento|se\s+desplazaba|se\s+desplaz[oó]|su\s+desplazamiento\s+era)\s+/iu','',$text);
        if($text!==$original||preg_match('/^(por|en|de|desde|hacia|sobre|con)\s/iu',$text)){
            $text=mb_strtolower(mb_substr($text,0,1)).mb_substr($text,1);
            return 'El desplazamiento '.$identity.', '.rtrim($text,'.').'.';
        }
        return 'El desplazamiento '.$identity.': '.rtrim($text,'.').'.';
    }
    private static function key(string $text):string{return mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$text)));}
    public static function extras(array $manual,array $automatic):array
    {
        $seen=[];foreach(array_merge([['texto'=>self::FIRST],['texto'=>self::LAST]],$automatic) as $item)$seen[self::key((string)$item['texto'])]=true;
        $items=[];
        foreach($manual as $item){$text=trim((string)($item['texto']??''));$key=self::key($text);if($text===''||isset($seen[$key]))continue;$seen[$key]=true;$items[]=['texto'=>$text];}
        return $items;
    }
    public static function compose(array $automatic,array $manual=[]):array
    {
        $middle=[];
        foreach($automatic as $item){$key=self::key((string)$item['texto']);if(!in_array($key,[self::key(self::FIRST),self::key(self::LAST)],true))$middle[]=$item;}
        return array_merge([['texto'=>self::FIRST]],$middle,self::extras($manual,$automatic),[['texto'=>self::LAST]]);
    }
}
