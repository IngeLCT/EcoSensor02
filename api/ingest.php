<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

header_json();
require_api_key();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok'=>false,'error'=>'method_not_allowed','allowed'=>'POST']); exit;
}

$raw = file_get_contents('php://input') ?: '';
$data = json_decode($raw, true);
if (!is_array($data)) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'invalid_json']); exit;
}

function pick($a, array $keys) {
  foreach ($keys as $k) if (array_key_exists($k,$a) && $a[$k]!=='' && $a[$k]!==null) return $a[$k];
  return null;
}
function fnum($v){ return is_numeric($v)?(float)$v:null; }
function inum($v){ return is_numeric($v)?(int)$v:null; }

/* Campos obligatorios del ESP */
$device_id = pick($data, ['device_id','id']);
$hora      = pick($data, ['hora']);            // HH:MM:SS (siempre)
$fecha_in  = pick($data, ['fecha']);           // dd-mm-YYYY (solo cuando cambia de día)

if (!$device_id || !is_string($device_id)) {
  http_response_code(422); echo json_encode(['ok'=>false,'error'=>'missing_device_id']); exit;
}
if (!is_string($hora) || !preg_match('/^\d{2}:\d{2}:\d{2}$/',$hora)) {
  http_response_code(422); echo json_encode(['ok'=>false,'error'=>'missing_or_bad_hora']); exit;
}

/* Resolver fecha:
   - si viene en el payload, usarla;
   - si NO viene, tomar la de la ÚLTIMA fila insertada (en zona MX);
   - si la tabla está vacía: 422 (no inventamos fecha). */
$tzMX = new DateTimeZone('America/Mexico_City');
try {
  $pdo = pdo();

  if ($fecha_in) {
    if (!preg_match('/^\d{2}-\d{2}-\d{4}$/',$fecha_in)) {
      http_response_code(422); echo json_encode(['ok'=>false,'error'=>'bad_fecha_format']); exit;
    }
    $fecha_sql = DateTime::createFromFormat('d-m-Y', $fecha_in, $tzMX);
  } else {
    $st = $pdo->query("SELECT ts_utc FROM readings ORDER BY id DESC LIMIT 1");
    $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
    if (!$row) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'missing_fecha_bootstrap']); exit; }
    $dtLast = new DateTime($row['ts_utc'].' UTC');
    $dtLast->setTimezone($tzMX);
    $fecha_in = $dtLast->format('d-m-Y');
    $fecha_sql = DateTime::createFromFormat('d-m-Y', $fecha_in, $tzMX);
  }

  if (!$fecha_sql) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'bad_fecha']); exit; }

  // Construir ts_utc a partir de fecha+hora en MX → UTC
  $dt = DateTime::createFromFormat('d-m-Y H:i:s', $fecha_in.' '.$hora, $tzMX);
  if (!$dt) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'bad_fecha_hora']); exit; }
  $dt_utc = clone $dt; $dt_utc->setTimezone(new DateTimeZone('UTC'));
  $ts_utc = $dt_utc->format('Y-m-d H:i:s');

  // Formatos SQL para fecha/hora
  $fecha_sql_str = $fecha_sql->format('Y-m-d');  // DATE
  $hora_sql_str  = $dt->format('H:i:s');         // TIME

  // Mapear SOLO tus claves
  $pm1_0   = fnum(pick($data, ['pm1p0','pm1_0']));
  $pm2_5   = fnum(pick($data, ['pm2p5','pm2_5']));
  $pm4_0   = fnum(pick($data, ['pm4p0','pm4_0']));
  $pm10    = fnum(pick($data, ['pm10p0','pm10']));
  $voc_idx = fnum(pick($data, ['voc','voc_index']));
  $nox_idx = fnum(pick($data, ['nox','nox_index']));
  $temp_c  = fnum(pick($data, ['cTe','temp_c','avg_temp']));
  $rh_pct  = fnum(pick($data, ['cHu','rh_pct','avg_hum']));
  $co2_ppm = inum(pick($data, ['co2','co2_ppm']));
  $sen55_temp_dbg = fnum(pick($data, ['sen55_temp_dbg']));
  $sen55_hum_dbg  = fnum(pick($data, ['sen55_hum_dbg']));

  // Extra informativos independientes
  $ciudad = pick($data, ['ciudad']);   // NULL si no viene
  $inicio = pick($data, ['inicio']);   // HH:MM:SS o NULL si no viene

  // Insert fijo (permitimos NULL en columnas opcionales)
$sql = "INSERT INTO readings
        (device_id, ts_utc, fecha, hora, ciudad, inicio,
         pm1_0, pm2_5, pm4_0, pm10, voc_index, nox_index, temp_c, rh_pct, co2_ppm,
         sen55_temp_dbg, sen55_hum_dbg)
        VALUES
        (:device_id, :ts_utc, :fecha, :hora, :ciudad, :inicio,
         :pm1_0, :pm2_5, :pm4_0, :pm10, :voc_index, :nox_index, :temp_c, :rh_pct, :co2_ppm,
         :sen55_temp_dbg, :sen55_hum_dbg)";
  $st = $pdo->prepare($sql);
  $st->execute([
    ':device_id' => $device_id,
    ':ts_utc'    => $ts_utc,
    ':fecha'     => $fecha_sql_str,
    ':hora'      => $hora_sql_str,
    ':ciudad'    => $ciudad,
    ':inicio'    => $inicio,
    ':pm1_0'     => $pm1_0,
    ':pm2_5'     => $pm2_5,
    ':pm4_0'     => $pm4_0,
    ':pm10'      => $pm10,
    ':voc_index' => $voc_idx,
    ':nox_index' => $nox_idx,
    ':temp_c'    => $temp_c,
    ':rh_pct'    => $rh_pct,
    ':co2_ppm'   => $co2_ppm,
    ':sen55_temp_dbg' => $sen55_temp_dbg,
    ':sen55_hum_dbg'  => $sen55_hum_dbg,
  ]);

  echo json_encode([
    'ok'        => true,
    'id'        => (int)$pdo->lastInsertId(),
    'device_id' => $device_id,
    'ts_utc'    => $ts_utc
  ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'db_error','message'=>$e->getMessage()]);
}
