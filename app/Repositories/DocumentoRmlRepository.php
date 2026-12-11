<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class DocumentoRmlRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function personaById(int $personaId): ?array
    {
        $sql = "SELECT id, num_doc, CONCAT(nombres,' ',apellido_paterno,' ',apellido_materno) AS nom FROM personas WHERE id=? LIMIT 1";
        $st = $this->pdo->prepare($sql);
        $st->execute([$personaId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function find(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM documento_rml_activos WHERE id=? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findWithPersona(int $id): ?array
    {
        $sql = "SELECT r.*, CONCAT(pe.nombres,' ',pe.apellido_paterno,' ',pe.apellido_materno) AS per_nom, pe.num_doc
                  FROM documento_rml_activos r
             LEFT JOIN personas pe ON pe.id=r.persona_id
                 WHERE r.id=? LIMIT 1";
        $st = $this->pdo->prepare($sql);
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function create(array $payload): int
    {
        $sql = 'INSERT INTO documento_rml (persona_id, numero, fecha, incapacidad_medico, atencion_facultativo, observaciones, accidente_id, creado_en) VALUES (?,?,?,?,?,?,?,NOW())';
        $st = $this->pdo->prepare($sql);
        $st->execute($payload);
        return (int) $this->pdo->lastInsertId();
    }

    public function caseForPerson(int $personaId, int $caseId): int
    {
        $sql = 'SELECT DISTINCT ip.accidente_id FROM involucrados_personas_activos ip WHERE ip.persona_id=?';
        $params = [$personaId];
        if ($caseId > 0) {
            $sql .= ' AND ip.accidente_id=?';
            $params[] = $caseId;
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $cases = array_values(array_filter(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)),
            static fn(int $id): bool => \App\Support\Access::canEdit($id)));
        if (count($cases) !== 1) {
            throw new \InvalidArgumentException('Abre el certificado desde un expediente editable en el que participe esta persona.');
        }
        return $cases[0];
    }

    public function update(int $id, array $payload): void
    {
        $sql = 'UPDATE documento_rml SET numero=?, fecha=?, incapacidad_medico=?, atencion_facultativo=?, observaciones=? WHERE id=?';
        $st = $this->pdo->prepare($sql);
        $st->execute([...$payload, $id]);
    }

    public function delete(int $id): void
    {
        $st = $this->pdo->prepare('DELETE FROM documento_rml WHERE id=? LIMIT 1');
        $st->execute([$id]);
    }

    public function search(int $personaId): array
    {
        $sql = "SELECT r.*, CONCAT(pe.nombres,' ',pe.apellido_paterno,' ',pe.apellido_materno) AS per_nom, pe.num_doc
                  FROM documento_rml_activos r
             LEFT JOIN personas pe ON pe.id = r.persona_id";
        $params = [];
        if ($personaId > 0) {
            $sql .= ' WHERE r.persona_id = ?';
            $params[] = $personaId;
        }
        $sql .= ' ORDER BY r.fecha DESC, r.id DESC';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
