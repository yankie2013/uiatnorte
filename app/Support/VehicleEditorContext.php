<?php
declare(strict_types=1);
namespace App\Support;

/** Check the case relation before opening an embedded source editor. */
final class VehicleEditorContext
{
    public static function check(\PDO $pdo, string $column, int $id): void
    {
        if (!CaseParticipantEmbed::active()) return;
        $case=(int)($_GET['accidente_id']??$_POST['accidente_id']??0);
        if (!in_array($column,['vehiculo_id','id'],true)) throw new \InvalidArgumentException('Relación inválida.');
        $st=$pdo->prepare("SELECT COUNT(*) FROM involucrados_vehiculos_activos WHERE accidente_id=? AND $column=?");
        $st->execute([$case,$id]);
        if ($case<=0 || !$st->fetchColumn()) {http_response_code(403);exit('El vehículo no pertenece al expediente.');}
        if (Access::role()!=='guardia') Access::requireEdit($case);
    }
}
