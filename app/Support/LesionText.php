<?php
declare(strict_types=1);
namespace App\Support;

/** Plain-text headings and individual injuries, compatible with the existing text columns. */
final class LesionText
{
    public static function isHeading(string $line): bool
    {
        if(preg_match('/^[•●▪◦‣*\-–—]\s*/u',trim($line)))return false;
        $text=trim(rtrim(preg_replace('/^#{1,6}\s*/u','',$line),':'));
        if($text===''||mb_strlen($text)>110||preg_match('/^\d|[.!?;,]/u',$text))return false;
        if(preg_match('/^(?:herida|excoriaci[oó]n|excoriaciones|equimosis|hematoma|fractura|contusi[oó]n|lesi[oó]n|laceraci[oó]n|escoriaci[oó]n)\b/iu',$text))return false;
        return str_ends_with(trim($line),':')||(preg_match('/\p{L}/u',$text)&&mb_strtoupper($text,'UTF-8')===$text);
    }
    public static function groups(string $text): array
    {
        $groups=[];$group=['heading'=>'','items'=>[]];
        foreach(preg_split('/\R/u',$text) as $line){
            $line=trim($line);if($line==='')continue;
            if(self::isHeading($line)){
                if($group['items'])$groups[]=$group;
                $group=['heading'=>rtrim(preg_replace('/^#{1,6}\s*/u','',$line),':'),'items'=>[]];
            }else $group['items'][]=preg_replace('/^[-•]\s*/u','',$line);
        }
        if($group['items'])$groups[]=$group;
        return $groups;
    }
    public static function html(string $text): string
    {
        $escape=static fn($value)=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$html='';
        foreach(self::groups($text) as $group){
            $html.='<div class="lesion-protocol-group">';
            if($group['heading']!=='')$html.='<strong>'.$escape($group['heading']).'</strong>';
            $html.='<ul>';foreach($group['items'] as $item)$html.='<li>'.$escape($item).'</li>';
            $html.='</ul></div>';
        }
        return $html;
    }
}
