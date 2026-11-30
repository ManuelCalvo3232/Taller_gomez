-- Tokens que PHP entrega al navegador para llamar a la API de Node.
-- Se guarda solo el hash SHA-256 del token, nunca el token en texto plano.
USE taller_gomez;                                                -- selecciona la base de datos taller_gomez

CREATE TABLE tokens_api (                                        -- crea la tabla de tokens de la API
  token_hash  CHAR(64) NOT NULL PRIMARY KEY,                     -- hash SHA-256 del token, clave primaria
  id_usuario  INT UNSIGNED NOT NULL,                             -- usuario dueño del token
  creado_en   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,      -- fecha de creación, se completa sola
  expira_en   DATETIME NOT NULL,                                 -- fecha de vencimiento del token
  CONSTRAINT fk_tokens_usuario                                   -- clave foránea hacia usuarios
    FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
    ON UPDATE CASCADE ON DELETE CASCADE                          -- si cambia o se borra el usuario, se actualiza o borra también el token
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

CREATE INDEX idx_tokens_expira ON tokens_api (expira_en);        -- índice para buscar tokens por fecha de vencimiento
