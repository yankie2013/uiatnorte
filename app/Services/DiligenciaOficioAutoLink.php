<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class DiligenciaOficioAutoLink
{
    public function __construct(private PDO $pdo) {}
    public function syncOficio(int $id): void
    {
        PeritajePendienteVehiculo::transaction($this->pdo, function () use ($id): void {
            (new PeritajeOficioLink($this->pdo))->syncOficio($id);
            (new FallecidoPendientePersona($this->pdo))->syncOficio($id);
            (new MunicipalidadCamarasPendiente($this->pdo))->syncOficio($id);
        });
    }
    public function syncCase(int $id): void
    {
        (new PeritajeOficioLink($this->pdo))->syncCase($id);
        (new FallecidoPendientePersona($this->pdo))->syncCase($id);
        (new MunicipalidadCamarasPendiente($this->pdo))->syncCase($id);
    }
}
