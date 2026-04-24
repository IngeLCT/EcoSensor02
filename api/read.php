<?php
declare(strict_types=1);
require __DIR__ . '/config.php'; // usa pdo() y header_json(); NO exige API key para lecturas públicas

header_json();

const MIN_VALID_DATE = '2025-01-01';

$op = $_GET['op'] ?? '';
$limit = isset($_GET['limit']) ? max(1, min(5000, (int)$_GET['limit'])) : 100;

function row_to_front(array $r): array {
  // Convierte columnas SQL -> claves esperadas por el front existente
  $fecha = '';
  if (!empty($r['fecha'])) {
    $parts = explode('-', (string)$r['fecha']); // YYYY-MM-DD
    if (count($parts) === 3) {
      $fecha = sprintf('%02d-%02d-%04d', (int)$parts[2], (int)$parts[1], (int)$parts[0]);
    } else {
      $fecha = (string)$r['fecha'];
    }
  }

  return [
    '_row_id'   => isset($r['id']) ? (int)$r['id'] : null,
    'id'        => $r['device_id'] ?? null,
    'device_id' => $r['device_id'] ?? null,
    'fecha'     => $fecha,
    'hora'      => !empty($r['hora']) ? substr((string)$r['hora'], 0, 8) : null,
    'ts_utc'    => !empty($r['ts_utc']) ? gmdate('Y-m-d\TH:i:s\Z', strtotime((string)$r['ts_utc'] . ' UTC')) : null,
    'ciudad'    => $r['ciudad'] ?? null,
    'inicio'    => !empty($r['inicio']) ? substr((string)$r['inicio'], 0, 8) : null,

    // métricas
    'pm1p0'   => $r['pm1_0'] !== null ? (float)$r['pm1_0'] : null,
    'pm2p5'   => $r['pm2_5'] !== null ? (float)$r['pm2_5'] : null,
    'pm4p0'   => $r['pm4_0'] !== null ? (float)$r['pm4_0'] : null,
    'pm10p0'  => $r['pm10'] !== null ? (float)$r['pm10'] : null,
    'voc'     => $r['voc_index'] !== null ? (float)$r['voc_index'] : null,
    'nox'     => $r['nox_index'] !== null ? (float)$r['nox_index'] : null,
    'cTe'     => $r['temp_c'] !== null ? (float)$r['temp_c'] : null,
    'cHu'     => $r['rh_pct'] !== null ? (float)$r['rh_pct'] : null,
    'co2'     => $r['co2_ppm'] !== null ? (int)$r['co2_ppm'] : null,

    // debug (solo SEN55)
    'sen55_temp_dbg' => $r['sen55_temp_dbg'] !== null ? (float)$r['sen55_temp_dbg'] : null,
    'sen55_hum_dbg'  => $r['sen55_hum_dbg'] !== null ? (float)$r['sen55_hum_dbg'] : null,
  ];
}

try {
  $pdo = pdo();

  if ($op === 'latest') {
    $st = $pdo->prepare("
      SELECT *
      FROM readings
      WHERE fecha IS NOT NULL
        AND fecha >= :min_date
      ORDER BY ts_utc DESC, id DESC
      LIMIT 1
    ");
    $st->execute([':min_date' => MIN_VALID_DATE]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    echo json_encode(['ok' => true, 'row' => $row ? row_to_front($row) : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  if ($op === 'first') {
    $st = $pdo->prepare("
      SELECT *
      FROM readings
      WHERE fecha IS NOT NULL
        AND fecha >= :min_date
      ORDER BY fecha ASC,
               CASE WHEN hora IS NULL OR hora = '' THEN 1 ELSE 0 END ASC,
               hora ASC,
               ts_utc ASC,
               id ASC
      LIMIT 1
    ");
    $st->execute([':min_date' => MIN_VALID_DATE]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    echo json_encode(['ok' => true, 'row' => $row ? row_to_front($row) : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  if ($op === 'latest_location') {
    $st = $pdo->prepare("
      SELECT *
      FROM readings
      WHERE fecha IS NOT NULL
        AND fecha >= :min_date
        AND ciudad IS NOT NULL
        AND TRIM(ciudad) <> ''
      ORDER BY ts_utc DESC, id DESC
      LIMIT 1
    ");
    $st->execute([':min_date' => MIN_VALID_DATE]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    echo json_encode(['ok' => true, 'row' => $row ? row_to_front($row) : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  if ($op === 'summary') {
    $stFirst = $pdo->prepare("
      SELECT *
      FROM readings
      WHERE fecha IS NOT NULL
        AND fecha >= :min_date
      ORDER BY fecha ASC,
               CASE WHEN hora IS NULL OR hora = '' THEN 1 ELSE 0 END ASC,
               hora ASC,
               ts_utc ASC,
               id ASC
      LIMIT 1
    ");
    $stFirst->execute([':min_date' => MIN_VALID_DATE]);
    $firstRow = $stFirst->fetch(PDO::FETCH_ASSOC) ?: null;

    $stLatest = $pdo->prepare("
      SELECT *
      FROM readings
      WHERE fecha IS NOT NULL
        AND fecha >= :min_date
      ORDER BY ts_utc DESC, id DESC
      LIMIT 1
    ");
    $stLatest->execute([':min_date' => MIN_VALID_DATE]);
    $latestRow = $stLatest->fetch(PDO::FETCH_ASSOC) ?: null;

    $stLatestLocation = $pdo->prepare("
      SELECT *
      FROM readings
      WHERE fecha IS NOT NULL
        AND fecha >= :min_date
        AND ciudad IS NOT NULL
        AND TRIM(ciudad) <> ''
      ORDER BY ts_utc DESC, id DESC
      LIMIT 1
    ");
    $stLatestLocation->execute([':min_date' => MIN_VALID_DATE]);
    $latestLocationRow = $stLatestLocation->fetch(PDO::FETCH_ASSOC) ?: null;

    echo json_encode([
      'ok' => true,
      'first_row' => $firstRow ? row_to_front($firstRow) : null,
      'latest_row' => $latestRow ? row_to_front($latestRow) : null,
      'latest_location_row' => $latestLocationRow ? row_to_front($latestLocationRow) : null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  if ($op === 'history') {
    $st = $pdo->prepare("
      SELECT *
      FROM readings
      WHERE fecha IS NOT NULL
        AND fecha >= :min_date
      ORDER BY ts_utc ASC, id ASC
      LIMIT :n
    ");
    $st->bindValue(':min_date', MIN_VALID_DATE, PDO::PARAM_STR);
    $st->bindValue(':n', $limit, PDO::PARAM_INT);
    $st->execute();

    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $out[] = row_to_front($r);
    }

    echo json_encode(['ok' => true, 'rows' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }

  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'unknown_op', 'allowed' => 'latest|first|latest_location|summary|history']);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'db_error', 'message' => $e->getMessage()]);
}
