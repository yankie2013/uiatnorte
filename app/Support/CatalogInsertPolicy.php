<?php
declare(strict_types=1);
namespace App\Support;

/** Permisos para aportar opciones reutilizables sin editar las existentes. */
final class CatalogInsertPolicy
{
    public const ADDITIVE_TABLES = [
        'comisarias', 'comisaria_distrito', 'fiscalia', 'fiscales',
        'modalidad_accidente', 'consecuencia_accidente',
        'oficio_categoria_entidad', 'oficio_entidad', 'oficio_oficial_ano', 'grado_cargo',
        'oficio_asunto', 'oficio_subentidad', 'oficio_persona_entidad',
        'categoria_vehiculos', 'marcas_vehiculo', 'modelos_vehiculo',
        'tipos_vehiculo', 'carroceria_vehiculo', 'enlace_interes', 'guardia_hospitales',
    ];

    public static function guards(): array
    {
        $active = 'EXISTS(SELECT 1 FROM usuarios WHERE id=@actor_id AND activo=1)';
        return array_fill_keys(self::ADDITIVE_TABLES, $active) + [
            'tipo_diligencia' => "EXISTS(SELECT 1 FROM usuarios WHERE id=@actor_id AND activo=1 AND rol IN ('admin','jefe_emi','adjunto'))",
            'catalogo_aportaciones' => "($active AND NEW.usuario_id=@actor_id)",
        ];
    }

    public static function replaceGuard(string $original, string $guard): string
    {
        $sql = preg_replace_callback('/IF NOT COALESCE\(\((.*?)\),0\) THEN/s',
            static fn() => 'IF NOT COALESCE(('.$guard.'),0) THEN', $original, 1, $count);
        if ($count !== 1) {
            throw new \RuntimeException('No se reconoce el permiso del trigger. No se modificó nada.');
        }
        return $sql;
    }
}
