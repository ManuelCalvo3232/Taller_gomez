-- Cobros de los presupuestos aprobados (Mercado Pago, sandbox)
CREATE TABLE pagos (                                             -- crea la tabla de pagos
  id_pago         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,       -- identificador único del pago
  id_presupuesto  INT UNSIGNED  NOT NULL,                        -- presupuesto que se está cobrando
  monto           DECIMAL(12,2) NOT NULL,                        -- importe del pago, hasta 12 dígitos con 2 decimales
  estado          ENUM('pendiente', 'aprobado', 'rechazado') NOT NULL DEFAULT 'pendiente',  -- estado del cobro, arranca en pendiente
  preference_id   VARCHAR(100)  NULL,                            -- id de la preferencia de pago creada en Mercado Pago
  mp_payment_id   VARCHAR(50)   NULL UNIQUE,                     -- id del pago en Mercado Pago, único y puede ser nulo
  creado_en       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,  -- fecha de creación, se completa sola
  actualizado_en  TIMESTAMP     NULL ON UPDATE CURRENT_TIMESTAMP,    -- se actualiza sola cada vez que cambia el registro
  CONSTRAINT chk_pagos_monto CHECK (monto >= 0),                 -- regla: el monto no puede ser negativo
  INDEX idx_pagos_presupuesto (id_presupuesto),                  -- índice para buscar pagos por presupuesto
  CONSTRAINT fk_pagos_presupuesto FOREIGN KEY (id_presupuesto) REFERENCES presupuestos (id_presupuesto)  -- clave foránea hacia presupuestos
    ON DELETE CASCADE                                            -- si se borra el presupuesto, se borran también sus pagos
) ENGINE = InnoDB;                                               -- usa el motor InnoDB
