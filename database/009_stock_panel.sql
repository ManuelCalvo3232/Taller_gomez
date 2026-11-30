-- Proveedores de repuestos
CREATE TABLE proveedores (                                                                        -- crea la tabla de proveedores
  id_proveedor  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,                                          -- identificador único del proveedor
  nombre        VARCHAR(120) NOT NULL,                                                            -- nombre del proveedor, obligatorio
  telefono      VARCHAR(30)  NULL,                                                                -- teléfono (opcional)
  email         VARCHAR(150) NULL,                                                                -- email (opcional)
  cuit          VARCHAR(13)  NULL,                                                                -- CUIT (opcional)
  creado_en     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP                                   -- fecha de alta, se completa sola
) ENGINE = InnoDB;                                                                                -- usa el motor InnoDB

-- "precio" pasa a ser el precio de venta. "costo" es el de la última compra.
ALTER TABLE repuestos                                                                             -- modifica la tabla de repuestos
  ADD COLUMN marca_vehiculo VARCHAR(50) NULL AFTER nombre,                                        -- agrega la marca del vehículo compatible, después de nombre
  ADD COLUMN categoria      VARCHAR(50) NULL AFTER marca_vehiculo,                                -- agrega la categoría del repuesto, después de marca_vehiculo
  ADD COLUMN costo          DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER precio,                        -- agrega el costo de compra, por defecto 0, después de precio
  ADD COLUMN stock_minimo   INT UNSIGNED NOT NULL DEFAULT 0 AFTER stock,                          -- agrega el stock mínimo para alertar, por defecto 0, después de stock
  ADD CONSTRAINT chk_repuestos_costo CHECK (costo >= 0);                                          -- regla: el costo no puede ser negativo

-- Cada entrada o salida de stock queda registrada
CREATE TABLE movimientos_stock (                                                                  -- crea la tabla de movimientos de stock
  id_movimiento   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,                                        -- identificador único del movimiento
  id_repuesto     INT UNSIGNED  NOT NULL,                                                         -- repuesto afectado
  tipo            ENUM('entrada', 'salida') NOT NULL,                                             -- si el stock entra o sale
  cantidad        INT UNSIGNED  NOT NULL,                                                         -- cantidad de unidades movidas
  costo_unitario  DECIMAL(12,2) NULL,                                                             -- costo por unidad (útil en entradas, opcional)
  id_proveedor    INT UNSIGNED  NULL,                                                             -- proveedor de la compra (opcional)
  motivo          VARCHAR(255)  NOT NULL,                                                         -- descripción del motivo del movimiento
  id_usuario      INT UNSIGNED  NOT NULL,                                                         -- usuario que registró el movimiento
  creado_en       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,                               -- fecha y hora del movimiento, se completa sola
  CONSTRAINT chk_mov_cantidad CHECK (cantidad > 0),                                               -- regla: la cantidad tiene que ser mayor a cero
  CONSTRAINT fk_mov_repuesto FOREIGN KEY (id_repuesto) REFERENCES repuestos (id_repuesto)         -- clave foránea hacia repuestos
    ON DELETE RESTRICT,                                                                           -- no permite borrar un repuesto con movimientos
  CONSTRAINT fk_mov_proveedor FOREIGN KEY (id_proveedor) REFERENCES proveedores (id_proveedor)    -- clave foránea hacia proveedores
    ON DELETE SET NULL,                                                                           -- si se borra el proveedor, queda en NULL
  CONSTRAINT fk_mov_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id_usuario)             -- clave foránea hacia usuarios
    ON DELETE RESTRICT,                                                                           -- no permite borrar un usuario con movimientos
  INDEX idx_mov_repuesto (id_repuesto)                                                            -- índice para buscar movimientos por repuesto
) ENGINE = InnoDB;                                                                                -- usa el motor InnoDB
