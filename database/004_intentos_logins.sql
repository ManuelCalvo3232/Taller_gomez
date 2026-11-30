-- Registro de intentos fallidos de login, para limitar la fuerza bruta.
USE taller_gomez;                                                -- selecciona la base de datos taller_gomez

CREATE TABLE intentos_login (                                    -- crea la tabla de intentos de login
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,            -- identificador único que se incrementa solo
  ip         VARCHAR(45) NOT NULL,                               -- dirección IP desde la que se intentó (IPv4 o IPv6)
  creado_en  DATETIME    NOT NULL                                -- fecha y hora del intento fallido
) ENGINE = InnoDB;                                               -- usa el motor InnoDB (soporta claves foráneas y transacciones)

CREATE INDEX idx_intentos_ip_fecha ON intentos_login (ip, creado_en);  -- índice para buscar rápido los intentos por IP y fecha
