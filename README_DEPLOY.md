# Deploy EcoSensor02 WiFi

EcoSensor02 es la variante WiFi sin ota. Este paquete publica el sitio y los endpoints PHP necesarios para recibir y consultar mediciones ambientales.

## Pasos

1. Crear una base de datos MySQL en Hostinger.
2. Ejecutar `SQL_CREATE_READINGS.sql` en esa base de datos.
3. Crear manualmente `api/config.php` en Hostinger usando `config.example.php` como referencia.
4. Completar `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` y `API_KEY` con los valores reales.
5. Conectar el repositorio EcoSensor02 con Hostinger.
6. Hacer el primer deploy desde Hostinger.
7. Ejecutar las pruebas de `SMOKE_TESTS.md`.

## Notas

- No subir `api/config.php` ni credenciales reales.
- No subir binarios de firmware.
- Los endpoints publicos de lectura no requieren llave.
- Los endpoints de escritura requieren `X-API-Key`.
