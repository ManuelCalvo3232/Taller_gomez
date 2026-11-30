-- Pagos cobrados en el taller (efectivo o transferencia), registrados por el mecánico.
-- Los pagos anteriores quedan como 'mercadopago'.
ALTER TABLE pagos                                                                                              -- modifica la tabla pagos
  ADD COLUMN metodo ENUM('mercadopago', 'efectivo', 'transferencia') NOT NULL DEFAULT 'mercadopago' AFTER monto,  -- agrega el método de pago, por defecto mercadopago, después de monto
  ADD COLUMN id_registrador INT UNSIGNED NULL AFTER metodo,                                                    -- agrega el usuario que registró el pago (puede ser nulo), después de metodo
  ADD CONSTRAINT fk_pagos_registrador FOREIGN KEY (id_registrador) REFERENCES usuarios (id_usuario)            -- crea la clave foránea hacia usuarios
    ON DELETE SET NULL;                                                                                        -- si se borra el usuario, el campo queda en NULL
