# Smoke Tests EcoSensor02

Reemplaza `https://TU-DOMINIO` y `TU_API_KEY` antes de ejecutar.

## Ingest

`sen55_temp_dbg` y `sen55_hum_dbg` son opcionales. El ejemplo los incluye; tambien debe aceptar el mismo JSON sin esos dos campos.

```powershell
$body = @{
  device_id = "EcoSensor02"
  fecha = "24-04-2026"
  hora = "12:00:00"
  ciudad = "Ciudad de Mexico"
  inicio = "11:50:00"
  pm1p0 = 1.1
  pm2p5 = 2.2
  pm4p0 = 3.3
  pm10p0 = 4.4
  voc = 55
  nox = 12
  cTe = 24.5
  cHu = 48.2
  co2 = 620
  sen55_temp_dbg = 24.1
  sen55_hum_dbg = 47.9
} | ConvertTo-Json

Invoke-RestMethod `
  -Method Post `
  -Uri "https://TU-DOMINIO/api/ingest.php" `
  -Headers @{ "X-API-Key" = "TU_API_KEY" } `
  -ContentType "application/json" `
  -Body $body
```

Respuesta esperada: `ok` en `true`, con `id`, `device_id` y `ts_utc`.

## Latest

```powershell
Invoke-RestMethod "https://TU-DOMINIO/api/read.php?op=latest"
```

Respuesta esperada: `ok` en `true` y `row` con la medicion mas reciente.

## Summary

```powershell
Invoke-RestMethod "https://TU-DOMINIO/api/read.php?op=summary"
```

Respuesta esperada: `first_row`, `latest_row` y `latest_location_row` sin errores.

## Export CSV

```powershell
Invoke-WebRequest `
  -Uri "https://TU-DOMINIO/api/export_csv.php" `
  -OutFile ".\historial_mediciones.csv"
```

Respuesta esperada: archivo CSV con encabezados de mediciones ambientales.

## Graph Data

```powershell
Invoke-RestMethod "https://TU-DOMINIO/api/upload_graph_data.php"
```

Respuesta esperada: `ok` en `true`, `meta.total_records` y arreglo `records`.
