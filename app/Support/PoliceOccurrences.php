<?php
declare(strict_types=1);
namespace App\Support;

/** Plain text storage preserves compatibility with existing ITP consumers. */
final class PoliceOccurrences
{
    public const SEPARATOR="\n\n\n";
    public static function split(string $text): array
    {
        $text=str_replace(["\r\n","\r"],"\n",$text);
        return array_values(array_filter(array_map('trim',preg_split('/\n[\t ]*\n[\t ]*\n+/u',$text)),static fn($value)=>$value!==''));
    }
    public static function report(array $records): string
    {
        $items=[];
        foreach($records as $record)foreach(self::split((string)($record['ocurrencia_policial']??'')) as $text)$items[]=preg_replace('/\s+/u',' ',$text);
        return $items?implode(self::SEPARATOR,$items):'-';
    }
}
