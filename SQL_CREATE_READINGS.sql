CREATE TABLE `readings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `device_id` VARCHAR(100) NOT NULL,
  `ts_utc` DATETIME NOT NULL,
  `fecha` DATE NULL,
  `hora` TIME NULL,
  `ciudad` VARCHAR(120) NULL,
  `inicio` TIME NULL,

  `pm1_0` DOUBLE NULL,
  `pm2_5` DOUBLE NULL,
  `pm4_0` DOUBLE NULL,
  `pm10` DOUBLE NULL,
  `voc_index` DOUBLE NULL,
  `nox_index` DOUBLE NULL,
  `temp_c` DOUBLE NULL,
  `rh_pct` DOUBLE NULL,
  `co2_ppm` INT NULL,

  `sen55_temp_dbg` DOUBLE NULL,
  `sen55_hum_dbg` DOUBLE NULL,

  PRIMARY KEY (`id`),

  KEY `idx_ts_utc_id` (`ts_utc`, `id`),
  KEY `idx_fecha_hora_ts_id` (`fecha`, `hora`, `ts_utc`, `id`),
  KEY `idx_fecha_ts_id` (`fecha`, `ts_utc`, `id`),
  KEY `idx_fecha_ciudad_ts_id` (`fecha`, `ciudad`, `ts_utc`, `id`),
  KEY `idx_device_ts` (`device_id`, `ts_utc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
