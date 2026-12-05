-- Datos de la persona que recibe: independientes del propietario y conductor del vehículo.
CREATE TABLE IF NOT EXISTS acta_entrega_receptores (
  acta_id INT NOT NULL,
  tipo VARCHAR(20) NOT NULL,
  nombre VARCHAR(255) NOT NULL,
  tipo_documento VARCHAR(30) NOT NULL,
  numero_documento VARCHAR(30) NOT NULL,
  calidad VARCHAR(255) NOT NULL,
  domicilio VARCHAR(500) NOT NULL DEFAULT '',
  PRIMARY KEY (acta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
