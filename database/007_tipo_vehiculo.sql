-- Los vehículos pueden ser autos o motos.
-- Los registros existentes quedan como 'auto'.
ALTER TABLE vehiculos                                                                   -- modifica la tabla vehiculos
  ADD COLUMN tipo ENUM('auto', 'moto') NOT NULL DEFAULT 'auto' AFTER patente,           -- agrega la columna tipo (auto o moto), por defecto 'auto', después de patente
  ADD COLUMN cilindrada SMALLINT UNSIGNED NULL AFTER tipo;                              -- agrega la cilindrada (opcional, sin valor obligatorio), después de tipo
