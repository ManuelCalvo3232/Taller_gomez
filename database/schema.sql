-- Taller Mecánico Gómez - esquema de base de datos
-- MySQL 8.0 o superior (CHECK y ENUM), motor InnoDB, charset utf8mb4

CREATE DATABASE IF NOT EXISTS taller_gomez                       -- crea la base si todavía no existe
  CHARACTER SET utf8mb4                                          -- codificación que soporta acentos y emojis
  COLLATE utf8mb4_unicode_ci;                                    -- reglas de comparación de texto sin distinguir mayúsculas

USE taller_gomez;                                                -- selecciona la base para las sentencias siguientes

-- Usuarios del sistema: clientes, mecánicos y administrador
CREATE TABLE usuarios (                                          -- crea la tabla de usuarios
  id_usuario     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,        -- identificador único del usuario
  email          VARCHAR(150) NOT NULL UNIQUE,                   -- email de login, obligatorio y sin repetir
  password_hash  VARCHAR(255) NOT NULL,                          -- hash de la contraseña (nunca la clave en texto plano)
  nombre         VARCHAR(100) NOT NULL,                          -- nombre del usuario
  telefono       VARCHAR(30)  NULL,                              -- teléfono (opcional)
  rol            ENUM('cliente', 'mecanico', 'admin') NOT NULL,  -- rol que define qué puede hacer en el sistema
  creado_en      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP  -- fecha de alta, se completa sola
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Vehículos registrados por cada cliente
CREATE TABLE vehiculos (                                         -- crea la tabla de vehículos
  id_vehiculo   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,         -- identificador único del vehículo
  id_cliente    INT UNSIGNED NOT NULL,                           -- cliente dueño del vehículo
  patente       VARCHAR(10)  NOT NULL UNIQUE,                    -- patente, obligatoria y sin repetir
  modelo        VARCHAR(80)  NOT NULL,                           -- modelo del vehículo como texto
  anio          SMALLINT UNSIGNED NOT NULL,                      -- año de fabricación
  kilometros    INT UNSIGNED NOT NULL,                           -- kilometraje actual
  CONSTRAINT chk_vehiculos_anio CHECK (anio BETWEEN 1950 AND 2100),  -- regla: el año tiene que estar entre 1950 y 2100
  CONSTRAINT fk_vehiculos_cliente                                -- clave foránea hacia usuarios
    FOREIGN KEY (id_cliente) REFERENCES usuarios (id_usuario)
    ON UPDATE CASCADE ON DELETE RESTRICT                         -- si cambia el id se actualiza; no se puede borrar un cliente con vehículos
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Turnos pedidos por el cliente. fecha_hora UNIQUE evita turnos superpuestos
CREATE TABLE turnos (                                            -- crea la tabla de turnos
  id_turno      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,         -- identificador único del turno
  id_vehiculo   INT UNSIGNED NOT NULL,                           -- vehículo que se trae al taller
  fecha_hora    DATETIME     NOT NULL UNIQUE,                    -- fecha y hora del turno, sin repetir
  motivo        VARCHAR(255) NOT NULL,                           -- motivo de la visita
  creado_en     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP, -- fecha de creación del turno, se completa sola
  CONSTRAINT fk_turnos_vehiculo                                  -- clave foránea hacia vehiculos
    FOREIGN KEY (id_vehiculo) REFERENCES vehiculos (id_vehiculo)
    ON UPDATE CASCADE ON DELETE RESTRICT                         -- no se puede borrar un vehículo con turnos
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Trabajo que nace de un turno. Cada turno genera como máximo un trabajo
CREATE TABLE trabajos (                                          -- crea la tabla de trabajos
  id_trabajo     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,        -- identificador único del trabajo
  id_turno       INT UNSIGNED NOT NULL UNIQUE,                   -- turno del que nace; único, así un turno tiene un solo trabajo
  id_mecanico    INT UNSIGNED NULL,                              -- mecánico asignado (puede no tener todavía)
  estado         ENUM('recibido', 'en_diagnostico', 'presupuestado',  -- estados posibles del trabajo (parte 1)
                      'aprobado', 'rechazado', 'en_reparacion', 'listo')  -- estados posibles del trabajo (parte 2)
                 NOT NULL DEFAULT 'recibido',                    -- arranca en recibido
  fecha_ingreso  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- fecha en que entró el auto, se completa sola
  CONSTRAINT fk_trabajos_turno                                   -- clave foránea hacia turnos
    FOREIGN KEY (id_turno) REFERENCES turnos (id_turno)
    ON UPDATE CASCADE ON DELETE RESTRICT,                        -- no se puede borrar un turno con trabajo
  CONSTRAINT fk_trabajos_mecanico                                -- clave foránea hacia usuarios (el mecánico)
    FOREIGN KEY (id_mecanico) REFERENCES usuarios (id_usuario)
    ON UPDATE CASCADE ON DELETE SET NULL                         -- si se borra el mecánico, el trabajo queda sin asignar
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Diagnóstico técnico del trabajo (uno por trabajo)
CREATE TABLE diagnosticos (                                      -- crea la tabla de diagnósticos
  id_diagnostico  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,       -- identificador único del diagnóstico
  id_trabajo      INT UNSIGNED NOT NULL UNIQUE,                  -- trabajo al que pertenece; único, un diagnóstico por trabajo
  descripcion     TEXT         NOT NULL,                         -- texto con el diagnóstico técnico
  creado_en       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,  -- fecha de creación, se completa sola
  CONSTRAINT fk_diagnosticos_trabajo                             -- clave foránea hacia trabajos
    FOREIGN KEY (id_trabajo) REFERENCES trabajos (id_trabajo)
    ON UPDATE CASCADE ON DELETE CASCADE                          -- si se borra el trabajo, se borra el diagnóstico
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Stock de repuestos del taller
CREATE TABLE repuestos (                                         -- crea la tabla de repuestos
  id_repuesto  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,          -- identificador único del repuesto
  nombre       VARCHAR(120)   NOT NULL,                          -- nombre del repuesto
  stock        INT UNSIGNED   NOT NULL DEFAULT 0,                -- unidades disponibles, arranca en 0
  precio       DECIMAL(12,2)  NOT NULL,                          -- precio de venta
  CONSTRAINT chk_repuestos_precio CHECK (precio >= 0)            -- regla: el precio no puede ser negativo
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Presupuesto enviado al cliente. El total se recalcula en el servidor
CREATE TABLE presupuestos (                                      -- crea la tabla de presupuestos
  id_presupuesto   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,      -- identificador único del presupuesto
  id_trabajo       INT UNSIGNED NOT NULL,                        -- trabajo al que corresponde
  total            DECIMAL(12,2) NOT NULL,                       -- importe total, calculado en el servidor
  estado           ENUM('enviado', 'aprobado', 'rechazado') NOT NULL DEFAULT 'enviado',  -- respuesta del cliente, arranca en enviado
  fecha_envio      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,  -- fecha de envío, se completa sola
  fecha_respuesta  TIMESTAMP NULL,                               -- fecha en que el cliente respondió (nula hasta entonces)
  CONSTRAINT chk_presupuestos_total CHECK (total >= 0),          -- regla: el total no puede ser negativo
  CONSTRAINT fk_presupuestos_trabajo                             -- clave foránea hacia trabajos
    FOREIGN KEY (id_trabajo) REFERENCES trabajos (id_trabajo)
    ON UPDATE CASCADE ON DELETE CASCADE                          -- si se borra el trabajo, se borran sus presupuestos
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Ítems de cada presupuesto: repuestos y mano de obra
CREATE TABLE items_presupuesto (                                 -- crea la tabla de ítems de presupuesto
  id_item          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,      -- identificador único del ítem
  id_presupuesto   INT UNSIGNED NOT NULL,                        -- presupuesto al que pertenece el ítem
  id_repuesto      INT UNSIGNED NULL,                            -- repuesto usado (nulo si es mano de obra)
  tipo             ENUM('repuesto', 'mano_obra') NOT NULL,       -- si el ítem es un repuesto o mano de obra
  descripcion      VARCHAR(150)  NOT NULL,                       -- texto que ve el cliente
  cantidad         INT UNSIGNED  NOT NULL,                       -- cantidad de unidades
  precio_unitario  DECIMAL(12,2) NOT NULL,                       -- precio por unidad
  CONSTRAINT chk_items_cantidad CHECK (cantidad > 0),            -- regla: la cantidad tiene que ser mayor a cero
  CONSTRAINT chk_items_precio CHECK (precio_unitario >= 0),      -- regla: el precio no puede ser negativo
  CONSTRAINT fk_items_presupuesto                                -- clave foránea hacia presupuestos
    FOREIGN KEY (id_presupuesto) REFERENCES presupuestos (id_presupuesto)
    ON UPDATE CASCADE ON DELETE CASCADE,                         -- si se borra el presupuesto, se borran sus ítems
  CONSTRAINT fk_items_repuesto                                   -- clave foránea hacia repuestos
    FOREIGN KEY (id_repuesto) REFERENCES repuestos (id_repuesto)
    ON UPDATE CASCADE ON DELETE SET NULL                         -- si se borra el repuesto, el ítem queda sin repuesto
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

-- Índices para las consultas más frecuentes del mecánico y del dashboard
CREATE INDEX idx_trabajos_estado ON trabajos (estado);           -- índice para filtrar trabajos por estado
CREATE INDEX idx_trabajos_mecanico ON trabajos (id_mecanico);    -- índice para buscar trabajos por mecánico
CREATE INDEX idx_presupuestos_estado ON presupuestos (estado);   -- índice para filtrar presupuestos por estado
