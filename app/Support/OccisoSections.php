<?php
declare(strict_types=1);
namespace App\Support;

final class OccisoSections
{
    public const LABELS = ['levantamiento'=>'Levantamiento','protocolo'=>'Protocolo de necropsia','epicrisis'=>'Epicrisis','pericial'=>'Informe pericial'];
    public const FIELDS = [
        'levantamiento'=>['fecha_levantamiento','hora_levantamiento','lugar_levantamiento','posicion_cuerpo_levantamiento','lesiones_levantamiento','presuntivo_levantamiento','legista_levantamiento','cmp_legista','observaciones_levantamiento'],
        'protocolo'=>['numero_protocolo','fecha_protocolo','hora_protocolo','lesiones_protocolo','presuntivo_protocolo','dosaje_protocolo','toxicologico_protocolo'],
        'epicrisis'=>['nosocomio_epicrisis','numero_historia_epicrisis','tratamiento_epicrisis','fecha_fallecimiento_epicrisis','hora_alta_epicrisis'],
        'pericial'=>['numero_pericial','fecha_pericial','hora_pericial','observaciones_pericial'],
    ];
    public static function hasData(array $record, string $section): bool
    {
        foreach (self::FIELDS[$section] ?? [] as $field) if (trim((string)($record[$field] ?? '')) !== '') return true;
        return false;
    }
    public static function action(array $record, string $section): string
    {
        return (self::hasData($record,$section) ? 'Editar ' : 'Registrar ').mb_strtolower(self::LABELS[$section]);
    }
    public static function scope(array $input): string
    {
        $section = (string)($input['section'] ?? '');
        if ($section !== '' && !isset(self::FIELDS[$section])) throw new \InvalidArgumentException('Sección de occiso inválida.');
        return $section;
    }
}
