<?php
declare(strict_types=1);
namespace App\Services;
use InvalidArgumentException;
final class DescripcionAnaliticaService
{
    public const INSPECTION_DEFAULTS = [
        'metodo' => 'Se utilizó el método lineal, al tratarse de un lugar de campo abierto, con la finalidad de hallar, fijar o localizar huellas o evidencias relacionadas en el lugar del evento.',
        'perennizacion' => "Planimétrica\nFotográfica\nDescriptiva",
    ];

    public static function withDefaults(array $data): array
    {
        $data['inspeccion'] ??= [];
        foreach (self::INSPECTION_DEFAULTS as $key => $value) {
            if (trim((string) ($data['inspeccion'][$key] ?? '')) === '') $data['inspeccion'][$key] = $value;
        }
        $data['medidas'] ??= [];
        foreach ($data['vias'] ?? [] as $index => $road) {
            $remaining = [];
            foreach (preg_split('/\r?\n|,(?=\s*[-–•])/u', (string)($road['medidas']??'')) as $line) {
                $line = trim(preg_replace('/^\s*[-–•]\s*/u', '', $line));
                if ($line === '') continue;
                $parts = explode(':', $line, 2);
                try {
                    if (count($parts) !== 2 || trim($parts[0]) === '') throw new InvalidArgumentException('Medida anterior sin estructura.');
                    $measure = ['detalle'=>trim((string)($road['nombre']??'')) . ' — ' . trim($parts[0]), 'valor'=>self::meters($parts[1])];
                    if (!in_array($measure, $data['medidas'], true)) $data['medidas'][] = $measure;
                } catch (InvalidArgumentException) { $remaining[] = $line; }
            }
            $data['vias'][$index]['medidas'] = implode("\n", $remaining);
        }
        return $data;
    }

    public static function meters(string $value): string
    {
        $value = trim(preg_replace('/\s*m\.?$/iu', '', trim($value)));
        $value = str_replace(',', '.', $value);
        if (!preg_match('/^\d+(?:\.\d+)?$/D', $value) || !is_finite((float)$value) || (float)$value > 999999.99) throw new InvalidArgumentException('Medida no válida. Usa un número positivo, por ejemplo 5.6.');
        [$integer,$decimal] = explode('.', number_format((float)$value, 2, '.', ''));
        return str_pad($integer, 2, '0', STR_PAD_LEFT).'.'.$decimal.' m.';
    }

    public static function validate(array $data): array
    {
        $text = static function ($value): string {
            if (!is_scalar($value) || mb_strlen((string) $value) > 20000) throw new InvalidArgumentException('Campo no válido (máximo 20 000 caracteres).');
            return trim((string) $value);
        };
        $result = [];
        $inspection = $data['inspeccion'] ?? [];
        if (!is_array($inspection)) throw new InvalidArgumentException('Inspección no válida.');
        foreach (['fecha','hora','lugar','llegada','metodo','perennizacion','clima','referencia'] as $key) $result['inspeccion'][$key] = $text($inspection[$key] ?? '');
        $schemas = [
            'vias' => ['nombre','descripcion','configuracion','material','control','ordenamiento','maniobrabilidad','iluminacion','visibilidad','intensidad','fluidez','medidas','observaciones','fotografia','pie'],
            'consideraciones' => ['texto'], 'medidas' => ['detalle','valor'], 'aproximaciones' => ['tipo','titulo','descripcion'], 'posiciones' => ['unidad','ubicacion'],
        ];
        foreach ($schemas as $key => $fields) {
            $items = $data[$key] ?? [];
            if (!is_array($items) || !array_is_list($items) || count($items) > 200) throw new InvalidArgumentException('Lista no válida (máximo 200 elementos).');
            $result[$key] = [];
            foreach ($items as $row) {
                if (!is_array($row)) throw new InvalidArgumentException('Registro no válido.');
                $item = [];
                foreach ($fields as $field) $item[$field] = $text($row[$field] ?? '');
                if ($key === 'medidas') {
                    if ($item['detalle'] === '' || $item['valor'] === '') throw new InvalidArgumentException('Indica qué se mide y su medida.');
                    $item['valor'] = self::meters($item['valor']);
                }
                if ($key === 'aproximaciones' && !in_array($item['tipo'], ['', 'impacto','despiste','volcadura','caida'], true)) throw new InvalidArgumentException('Tipo de zona de conflicto no válido.');
                if (isset($item['fotografia']) && $item['fotografia'] !== '' && (str_contains($item['fotografia'], '../') || !preg_match('~^(?:https?://[^\s]+|uploads/[a-zA-Z0-9_./-]+)$~D', $item['fotografia']))) throw new InvalidArgumentException('La fotografía debe ser una URL HTTP/HTTPS o una ruta de uploads.');
                if (array_filter($item, static fn($value) => $value !== '')) $result[$key][] = $item;
            }
        }
        $result['evidencias'] = CaseSceneService::evidence($data['evidencias'] ?? []);
        return self::withDefaults($result);
    }
}
