-- Tokens de un solo uso para aprobar o rechazar un presupuesto desde el mail.
-- Solo se guarda el hash SHA-256 del token, nunca el token en claro.
CREATE TABLE tokens_presupuesto (                                -- crea la tabla de tokens de presupuesto
  token_hash     CHAR(64) PRIMARY KEY,                           -- hash SHA-256 del token (64 caracteres hexadecimales), clave primaria
  id_presupuesto INT NOT NULL,                                   -- presupuesto al que pertenece el token
  creado_en      DATETIME NOT NULL,                              -- momento en que se generó el token
  expira_en      DATETIME NOT NULL,                              -- momento a partir del cual el token deja de ser válido
  usado_en       DATETIME NULL,                                  -- momento en que se usó el token (NULL si todavía no se usó)
  INDEX idx_tokens_presupuesto (id_presupuesto)                  -- índice para buscar tokens por presupuesto
);   -- cierra la definición de la tabla
