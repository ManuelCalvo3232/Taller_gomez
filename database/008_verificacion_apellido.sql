-- Apellido del usuario y fecha de verificación del email
ALTER TABLE usuarios                                                                              -- modifica la tabla usuarios
  ADD COLUMN apellido VARCHAR(100) NOT NULL DEFAULT '' AFTER nombre,                              -- agrega el apellido, vacío por defecto, después de nombre
  ADD COLUMN email_verificado_en DATETIME NULL AFTER rol;                                         -- agrega la fecha de verificación del email (nula si no está verificado), después de rol

-- Las cuentas que ya existían se dan por verificadas, para no bloquear a nadie
UPDATE usuarios SET email_verificado_en = NOW() WHERE email_verificado_en IS NULL;                -- marca como verificadas las cuentas sin fecha de verificación

-- Tokens de un solo uso para confirmar el email (solo se guarda el hash)
CREATE TABLE tokens_verificacion (                                                                -- crea la tabla de tokens de verificación de email
  token_hash  CHAR(64) PRIMARY KEY,                                                               -- hash SHA-256 del token, clave primaria
  id_usuario  INT UNSIGNED NOT NULL,                                                              -- usuario al que pertenece el token
  creado_en   DATETIME NOT NULL,                                                                  -- fecha de creación del token
  expira_en   DATETIME NOT NULL,                                                                  -- fecha de vencimiento del token
  usado_en    DATETIME NULL,                                                                      -- fecha en que se usó (nula si no se usó)
  INDEX idx_tokens_verif_usuario (id_usuario),                                                    -- índice para buscar tokens por usuario
  CONSTRAINT fk_tokens_verif_usuario                                                              -- clave foránea hacia usuarios
    FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)
    ON DELETE CASCADE                                                                             -- si se borra el usuario, se borran sus tokens
) ENGINE = InnoDB;                                                                                -- usa el motor InnoDB
