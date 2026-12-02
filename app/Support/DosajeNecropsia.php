<?php
declare(strict_types=1);
namespace App\Support;

/** Specimen-specific results remain readable by existing reports and templates. */
final class DosajeNecropsia
{
    public const LABELS=['dosaje_sangre_protocolo'=>'Sangre','dosaje_humor_vitreo_protocolo'=>'Humor vítreo','dosaje_orina_protocolo'=>'Orina'];
    public static function fields(string $text): array
    {
        $values=array_fill_keys(array_keys(self::LABELS),'');$other=[];
        foreach(preg_split('/\R/u',$text) as $line){
            $line=trim($line);if($line==='')continue;$matched=false;
            foreach(self::LABELS as $field=>$label)if(preg_match('/^'.preg_quote($label,'/').'\s*:\s*(.*)$/iu',$line,$match)){$values[$field]=$match[1];$matched=true;break;}
            if(!$matched)$other[]=$line;
        }
        foreach(self::LABELS as $field=>$label){
            $value=$values[$field];$values[$field.'_cualitativo']='';$values[$field.'_cuantitativo']='';
            if(preg_match('/^(Positivo|Negativo)(?:;|$)/iu',$value,$match)){
                $values[$field.'_cualitativo']=mb_strtolower($match[1]);
                if(preg_match('/Cuantitativo: ([0-9]+\.[0-9]{2})/u',$value,$amount))$values[$field.'_cuantitativo']=$amount[1];
            }
        }
        $values['dosaje_sin_muestra_protocolo']=implode("\n",$other);
        return $values;
    }
    public static function reading(string $amount,string $specimen): string
    {
        $hundredths=(int)round((float)$amount*100);$grams=intdiv($hundredths,100);$cents=$hundredths%100;
        $text=($grams===1?'Un':ucfirst(self::number($grams))).($grams===1?' gramo':' gramos');
        if($cents)$text.=' '.self::number($cents).($cents===1?' centigramo':' centigramos');
        return $text.' de alcohol por litro de '.$specimen;
    }
    private static function number(int $n): string
    {
        $small=['cero','un','dos','tres','cuatro','cinco','seis','siete','ocho','nueve','diez','once','doce','trece','catorce','quince','dieciséis','diecisiete','dieciocho','diecinueve','veinte','veintiún','veintidós','veintitrés','veinticuatro','veinticinco','veintiséis','veintisiete','veintiocho','veintinueve'];
        if($n<30)return $small[$n];
        if($n<100){$tens=[3=>'treinta',4=>'cuarenta',5=>'cincuenta',6=>'sesenta',7=>'setenta',8=>'ochenta',9=>'noventa'];return $tens[intdiv($n,10)].($n%10?' y '.self::number($n%10):'');}
        if($n===100)return 'cien';
        $hundreds=[1=>'ciento',2=>'doscientos',3=>'trescientos',4=>'cuatrocientos',5=>'quinientos',6=>'seiscientos',7=>'setecientos',8=>'ochocientos',9=>'novecientos'];
        return $hundreds[intdiv($n,100)].($n%100?' '.self::number($n%100):'');
    }
    public static function result(string $quality,string $amount,string $specimen): string
    {
        $quality=mb_strtolower(trim($quality));
        if($quality==='negativo')return 'Negativo; Conclusiones: La muestra analizada no presenta alcohol etilico';
        if($quality!=='positivo')throw new \InvalidArgumentException('Selecciona Positivo o Negativo en el dosaje de '.$specimen.'.');
        $amount=str_replace(',','.',trim($amount));
        if(!preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D',$amount)||(float)$amount<=0)throw new \InvalidArgumentException('Ingresa un resultado cuantitativo positivo, con hasta dos decimales, en '.$specimen.'.');
        $amount=number_format((float)$amount,2,'.','');
        return 'Positivo; Cuantitativo: '.$amount.'; Lectura: '.self::reading($amount,$specimen).'; Conclusiones: La muestra analizada presenta '.$amount.' g 0/00 de Alcohol Etilico';
    }
    public static function fromInput(array $input): string
    {
        $keys=array_merge(array_keys(self::LABELS),array_map(static fn($field)=>$field.'_cualitativo',array_keys(self::LABELS)));
        if(!array_intersect($keys,array_keys($input)))return trim((string)($input['dosaje_protocolo']??''));
        $lines=[];$legacy=trim((string)($input['dosaje_sin_muestra_protocolo']??''));if($legacy!=='')$lines[]=$legacy;
        foreach(self::LABELS as $field=>$label){
            if(array_key_exists($field.'_cualitativo',$input)){
                $quality=trim((string)$input[$field.'_cualitativo']);$amount=trim((string)($input[$field.'_cuantitativo']??''));
                $old=trim((string)($input[$field.'_anterior']??$input[$field]??''));
                if($quality===''&&$amount==='')$value=$old;
                else $value=self::result($quality,$amount,mb_strtolower($label));
            }else $value=trim((string)($input[$field]??''));
            if($value!=='')$lines[]=$label.': '.preg_replace('/\s+/u',' ',$value);
        }
        return implode("\n",$lines);
    }
}
