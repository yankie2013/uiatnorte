-- Synthetic extension of office_fixture.sql and search_fixture.sql. Temporary databases only.
ALTER TABLE accidentes ADD COLUMN creado_en DATETIME;
UPDATE accidentes SET fecha_accidente='2000-01-01 10:00:00',creado_en='2026-12-01 08:00:00' WHERE id=1;
UPDATE accidentes SET creado_en='2026-12-10 08:00:00' WHERE id=2;
UPDATE accidentes SET creado_en='2026-12-31 08:00:00' WHERE id=3;
UPDATE accidentes SET estado='Con diligencias',fecha_accidente='2000-01-02 23:59:59',creado_en='2026-12-02 08:00:00' WHERE id=4;
UPDATE accidentes SET estado='Desestimado',fecha_accidente='1990-01-01 10:00:00',creado_en='2026-12-02 08:00:00' WHERE id=5;
INSERT INTO accidentes(id,sidpol,registro_sidpol,fecha_accidente,estado,lugar,responsable_id,cod_dep,cod_prov,cod_dist,comisaria_id,creado_en)
 VALUES(6,'FIC-006','TEST-006','2030-01-01 00:00:00','Resuelto','Ficticio',10,'99','98','97',1,NULL),
 (7,'FIC-007','TEST-007','2000-01-01 00:00:00','Pendiente','Ficticio',30,'99','98','97',1,NULL),
 (8,'FIC-008','TEST-008','2000-01-01 00:00:00','Con diligencias','Ficticio',40,'99','98','97',1,NULL);
INSERT INTO expediente_colaboradores VALUES(2,11,'2000-01-01');
INSERT INTO expediente_transferencias VALUES(4,12,'archivo','pendiente'),(5,12,'investigacion','aceptada');
DROP VIEW accidentes_activos;
CREATE VIEW accidentes_activos AS SELECT * FROM accidentes WHERE eliminado_en IS NULL;
