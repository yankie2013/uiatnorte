-- La elección explícita tiene prioridad sobre el cálculo por documentos vinculados.
-- Los registros existentes conservan el cálculo automático (NULL).
ALTER TABLE diligencias_pendientes
    ADD COLUMN estado_manual VARCHAR(20) NULL DEFAULT NULL;
