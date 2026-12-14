<?php
declare(strict_types=1);
namespace App\Support;

final class ExpedienteDeletionPolicy
{
    // Only a transition from active to deleted is delegated to the current owner.
    public const OWNER_TRANSITION = "OLD.eliminado_en IS NULL AND NEW.eliminado_en IS NOT NULL AND NEW.eliminado_por=@actor_id AND TRIM(COALESCE(NEW.motivo_eliminacion,''))<>'' AND EXISTS(SELECT 1 FROM usuarios WHERE id=@actor_id AND activo=1 AND rol='jefe_emi' AND id=OLD.responsable_id)";
    public const OLD_RULE = "IF (NOT (NEW.eliminado_en <=> OLD.eliminado_en) OR NOT (NEW.eliminado_por <=> OLD.eliminado_por)) AND NOT rbac_admin() THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Solo el administrador elimina registros'; END IF;";
    public static function rule(): string
    {
        return "IF (NOT (NEW.eliminado_en <=> OLD.eliminado_en) OR NOT (NEW.eliminado_por <=> OLD.eliminado_por) OR NOT (NEW.motivo_eliminacion <=> OLD.motivo_eliminacion)) AND NOT rbac_admin() AND NOT (".self::OWNER_TRANSITION.") THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Solo el administrador o el JEFE EMI responsable pueden eliminar; restaurar requiere administrador'; END IF;";
    }
}
