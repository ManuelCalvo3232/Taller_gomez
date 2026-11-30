-- Catálogo de marcas y modelos de autos y motos.
-- Un vehículo apunta a la lista (id_marca / id_modelo) o, si no está, guarda texto libre
-- (marca_otra / modelo_otro). "modelo" queda como texto para mostrar: "Marca Modelo".
CREATE TABLE marcas (                                            -- crea la tabla de marcas
  id_marca  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,             -- identificador único de la marca
  nombre    VARCHAR(60) NOT NULL UNIQUE                          -- nombre de la marca, obligatorio y sin repetir
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

CREATE TABLE modelos (                                           -- crea la tabla de modelos
  id_modelo INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,             -- identificador único del modelo
  id_marca  INT UNSIGNED NOT NULL,                               -- marca a la que pertenece el modelo
  tipo      ENUM('auto', 'moto') NOT NULL,                       -- si es auto o moto
  nombre    VARCHAR(80) NOT NULL,                                -- nombre del modelo
  UNIQUE KEY uq_modelo (id_marca, tipo, nombre),                 -- no permite repetir el mismo modelo para una marca y tipo
  CONSTRAINT fk_modelos_marca FOREIGN KEY (id_marca) REFERENCES marcas (id_marca)  -- clave foránea hacia marcas
    ON DELETE CASCADE                                            -- si se borra la marca, se borran sus modelos
) ENGINE = InnoDB;                                               -- usa el motor InnoDB

ALTER TABLE vehiculos                                                                    -- modifica la tabla de vehículos
  MODIFY modelo VARCHAR(150) NOT NULL,                                                   -- amplía el campo modelo a 150 caracteres
  ADD COLUMN id_marca    INT UNSIGNED NULL AFTER id_cliente,                             -- agrega la marca (de la lista), después de id_cliente
  ADD COLUMN id_modelo   INT UNSIGNED NULL AFTER id_marca,                               -- agrega el modelo (de la lista), después de id_marca
  ADD COLUMN marca_otra  VARCHAR(60) NULL AFTER id_modelo,                               -- agrega una marca escrita a mano, después de id_modelo
  ADD COLUMN modelo_otro VARCHAR(80) NULL AFTER marca_otra,                              -- agrega un modelo escrito a mano, después de marca_otra
  ADD CONSTRAINT fk_vehiculos_marca  FOREIGN KEY (id_marca)  REFERENCES marcas (id_marca)    -- clave foránea hacia marcas
    ON DELETE SET NULL,                                                                  -- si se borra la marca, queda en NULL
  ADD CONSTRAINT fk_vehiculos_modelo FOREIGN KEY (id_modelo) REFERENCES modelos (id_modelo)  -- clave foránea hacia modelos
    ON DELETE SET NULL;                                                                  -- si se borra el modelo, queda en NULL

-- Datos iniciales: marcas y modelos más conocidos. El admin puede sumar más.
CREATE TEMPORARY TABLE seed_modelos (                            -- crea una tabla temporal para cargar los datos iniciales
  marca  VARCHAR(60) NOT NULL,                                   -- nombre de la marca de cada fila
  tipo   ENUM('auto', 'moto') NOT NULL,                          -- si la fila es auto o moto
  nombre VARCHAR(80) NOT NULL                                    -- nombre del modelo
);                                                               -- cierra la creación de la tabla temporal

INSERT INTO seed_modelos (marca, tipo, nombre) VALUES            -- carga la lista de modelos iniciales
  ('Volkswagen', 'auto', 'Gol'), ('Volkswagen', 'auto', 'Gol Trend'), ('Volkswagen', 'auto', 'Polo'),      -- modelos de Volkswagen (parte 1)
  ('Volkswagen', 'auto', 'Virtus'), ('Volkswagen', 'auto', 'Voyage'), ('Volkswagen', 'auto', 'Saveiro'),   -- modelos de Volkswagen (parte 2)
  ('Volkswagen', 'auto', 'Amarok'), ('Volkswagen', 'auto', 'Taos'), ('Volkswagen', 'auto', 'Nivus'),       -- modelos de Volkswagen (parte 3)
  ('Volkswagen', 'auto', 'Fox'), ('Volkswagen', 'auto', 'Up!'),                                             -- modelos de Volkswagen (parte 4)
  ('Fiat', 'auto', 'Cronos'), ('Fiat', 'auto', 'Argo'), ('Fiat', 'auto', 'Uno'), ('Fiat', 'auto', 'Palio'),  -- modelos de Fiat (parte 1)
  ('Fiat', 'auto', 'Siena'), ('Fiat', 'auto', 'Strada'), ('Fiat', 'auto', 'Toro'), ('Fiat', 'auto', 'Mobi'),  -- modelos de Fiat (parte 2)
  ('Fiat', 'auto', 'Punto'), ('Fiat', 'auto', 'Fiorino'), ('Fiat', 'auto', '500'),                          -- modelos de Fiat (parte 3)
  ('Chevrolet', 'auto', 'Onix'), ('Chevrolet', 'auto', 'Prisma'), ('Chevrolet', 'auto', 'Cruze'),          -- modelos de Chevrolet (parte 1)
  ('Chevrolet', 'auto', 'Tracker'), ('Chevrolet', 'auto', 'S10'), ('Chevrolet', 'auto', 'Corsa'),          -- modelos de Chevrolet (parte 2)
  ('Chevrolet', 'auto', 'Classic'), ('Chevrolet', 'auto', 'Spin'),                                          -- modelos de Chevrolet (parte 3)
  ('Renault', 'auto', 'Clio'), ('Renault', 'auto', 'Logan'), ('Renault', 'auto', 'Sandero'),                -- modelos de Renault (parte 1)
  ('Renault', 'auto', 'Kangoo'), ('Renault', 'auto', 'Kwid'), ('Renault', 'auto', 'Duster'),                -- modelos de Renault (parte 2)
  ('Renault', 'auto', 'Oroch'), ('Renault', 'auto', 'Symbol'), ('Renault', 'auto', 'Captur'),              -- modelos de Renault (parte 3)
  ('Ford', 'auto', 'Ka'), ('Ford', 'auto', 'Fiesta'), ('Ford', 'auto', 'Focus'), ('Ford', 'auto', 'Ranger'),  -- modelos de Ford (parte 1)
  ('Ford', 'auto', 'EcoSport'), ('Ford', 'auto', 'Territory'),                                              -- modelos de Ford (parte 2)
  ('Toyota', 'auto', 'Etios'), ('Toyota', 'auto', 'Corolla'), ('Toyota', 'auto', 'Corolla Cross'),          -- modelos de Toyota (parte 1)
  ('Toyota', 'auto', 'Yaris'), ('Toyota', 'auto', 'Hilux'), ('Toyota', 'auto', 'SW4'), ('Toyota', 'auto', 'RAV4'),  -- modelos de Toyota (parte 2)
  ('Peugeot', 'auto', '208'), ('Peugeot', 'auto', '2008'), ('Peugeot', 'auto', '207'), ('Peugeot', 'auto', '308'),  -- modelos de Peugeot (parte 1)
  ('Peugeot', 'auto', '3008'), ('Peugeot', 'auto', 'Partner'),                                              -- modelos de Peugeot (parte 2)
  ('Citroën', 'auto', 'C3'), ('Citroën', 'auto', 'C3 Aircross'), ('Citroën', 'auto', 'C4 Cactus'),          -- modelos de Citroën (parte 1)
  ('Citroën', 'auto', 'Berlingo'), ('Citroën', 'auto', 'C5 Aircross'),                                      -- modelos de Citroën (parte 2)
  ('Nissan', 'auto', 'March'), ('Nissan', 'auto', 'Versa'), ('Nissan', 'auto', 'Sentra'),                  -- modelos de Nissan (parte 1)
  ('Nissan', 'auto', 'Frontier'), ('Nissan', 'auto', 'Kicks'), ('Nissan', 'auto', 'Tiida'),                -- modelos de Nissan (parte 2)
  ('Honda', 'auto', 'Fit'), ('Honda', 'auto', 'City'), ('Honda', 'auto', 'Civic'), ('Honda', 'auto', 'HR-V'),  -- modelos de Honda autos (parte 1)
  ('Honda', 'auto', 'CR-V'), ('Honda', 'auto', 'WR-V'),                                                    -- modelos de Honda autos (parte 2)
  ('Hyundai', 'auto', 'HB20'), ('Hyundai', 'auto', 'Creta'), ('Hyundai', 'auto', 'Accent'),                -- modelos de Hyundai (parte 1)
  ('Hyundai', 'auto', 'Elantra'), ('Hyundai', 'auto', 'Tucson'), ('Hyundai', 'auto', 'i10'),               -- modelos de Hyundai (parte 2)
  ('Hyundai', 'auto', 'Santa Fe'),                                                                          -- modelos de Hyundai (parte 3)
  ('Jeep', 'auto', 'Renegade'), ('Jeep', 'auto', 'Compass'), ('Jeep', 'auto', 'Wrangler'), ('Jeep', 'auto', 'Cherokee'),  -- modelos de Jeep
  ('Kia', 'auto', 'Sportage'), ('Kia', 'auto', 'Cerato'), ('Kia', 'auto', 'Rio'), ('Kia', 'auto', 'Picanto'),  -- modelos de Kia (parte 1)
  ('Kia', 'auto', 'Sorento'),                                                                               -- modelos de Kia (parte 2)
  ('Suzuki', 'auto', 'Swift'), ('Suzuki', 'auto', 'Vitara'), ('Suzuki', 'auto', 'Jimny'), ('Suzuki', 'auto', 'S-Presso'),  -- modelos de Suzuki autos
  ('Mitsubishi', 'auto', 'L200'), ('Mitsubishi', 'auto', 'Outlander'), ('Mitsubishi', 'auto', 'ASX'),      -- modelos de Mitsubishi (parte 1)
  ('Mitsubishi', 'auto', 'Montero Sport'),                                                                  -- modelos de Mitsubishi (parte 2)
  ('Honda', 'moto', 'Wave 110'), ('Honda', 'moto', 'Biz 125'), ('Honda', 'moto', 'CG 150 Titan'),           -- motos Honda (parte 1)
  ('Honda', 'moto', 'XR 150 L'), ('Honda', 'moto', 'Tornado 250'),                                          -- motos Honda (parte 2)
  ('Yamaha', 'moto', 'YBR 125'), ('Yamaha', 'moto', 'FZ 150'), ('Yamaha', 'moto', 'XTZ 125'),              -- motos Yamaha (parte 1)
  ('Yamaha', 'moto', 'MT-03'), ('Yamaha', 'moto', 'Crypton 110'),                                           -- motos Yamaha (parte 2)
  ('Motomel', 'moto', 'Blitz 110'), ('Motomel', 'moto', 'Skua 150'),                                        -- motos Motomel
  ('Zanella', 'moto', 'ZB 110'), ('Zanella', 'moto', 'RX 150'),                                             -- motos Zanella
  ('Gilera', 'moto', 'Smash 110'),                                                                          -- motos Gilera
  ('Corven', 'moto', 'Energy 110'), ('Corven', 'moto', 'Triax 150'),                                        -- motos Corven
  ('Suzuki', 'moto', 'GN 125');                                                                             -- motos Suzuki (última fila de datos)

INSERT IGNORE INTO marcas (nombre) SELECT DISTINCT marca FROM seed_modelos;                       -- inserta las marcas distintas, ignorando las que ya existan

INSERT IGNORE INTO modelos (id_marca, tipo, nombre)                                               -- inserta los modelos, ignorando los que ya existan
  SELECT m.id_marca, s.tipo, s.nombre FROM seed_modelos s JOIN marcas m ON m.nombre = s.marca;   -- toma cada modelo y busca el id de su marca

DROP TEMPORARY TABLE seed_modelos;                               -- borra la tabla temporal, ya no hace falta
