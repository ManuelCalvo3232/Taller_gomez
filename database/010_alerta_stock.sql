-- Registro de las alertas de stock bajo enviadas al administrador (sirve para no repetirlas seguido)
CREATE TABLE alertas_stock (                                     -- crea la tabla de alertas de stock enviadas
  id_alerta           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,   -- identificador único de la alerta
  id_usuario          INT UNSIGNED NOT NULL,                     -- usuario que recibió la alerta
  cantidad_repuestos  INT UNSIGNED NOT NULL,                     -- cantidad de repuestos con stock bajo al momento de la alerta
  creado_en           TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,  -- fecha y hora de la alerta, se completa sola
  CONSTRAINT fk_alertas_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)  -- clave foránea hacia usuarios
    ON DELETE RESTRICT,                                          -- impide borrar un usuario que tenga alertas asociadas
  INDEX idx_alertas_fecha (creado_en)                            -- índice para buscar alertas por fecha
) ENGINE = InnoDB;                                               -- usa el motor InnoDB
