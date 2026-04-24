<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

header_json();

$op = $_GET['op'] ?? '';
$limit = isset($_GET['limit']) ? max(1, min(20000, (int)$_GET['limit'])) : 1000;

function row_to_front(array $r): array {
  $fecha = $r['fecha'];
  if (!$fecha && isset($r['ts_utc'])) {
    $dt = new DateTime($r['ts_utc'] . ' UTC');
    $dt->setTimezone(new DateTimeZone('America/Mexico_City'));
    $fecha = $dt->format('Y-m-d');
  }
  $hora = $r['hora'] ? substr($r['hora'], 0, 8) : '';

  return [
    '_row_id'  => (int)$r['id'],
    'id'       => $r['device_id'],
    'device_id'=> $r['device_id'],
    'fecha'    => $fecha,
    'hora'     => $hora,
    'ciudad'   => $r['ciudad'],
    'inicio'   => $r['inicio'],
    'pm1p0'    => $r['pm1_0'] !== null ? (float)$r['pm1_0'] : null,
    'pm2p5'    => $r['pm2_5'] !== null ? (float)$r['pm2_5'] : null,
    'pm4p0'    => $r['pm4_0'] !== null ? (float)$r['pm4_0'] : null,
    'pm10p0'   => $r['pm10']  !== null ? (float)$r['pm10']  : null,
  ];
}

try {
  $pdo = pdo();

  if ($op === 'latest') {
    $st = $pdo->query("SELECT * FROM readings ORDER BY id DESC LIMIT 1");
    $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
    echo json_encode(['ok'=>true,'row'=>$row ? row_to_front($row) : null],
      JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
  }

  if ($op === 'first') {
    $st = $pdo->query("SELECT * FROM readings ORDER BY id ASC LIMIT 1");
    $row = $st ? $st->fetch(PDO::FETCH_ASSOC) : null;
    echo json_encode(['ok'=>true,'row'=>$row ? row_to_front($row) : null],
      JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
  }

  if ($op === 'since') {
    $since = isset($_GET['id']) ? max(0, (int)$_GET['id']) : 0;
    $st = $pdo->prepare("SELECT * FROM readings WHERE id > :id ORDER BY id ASC LIMIT :n");
    $st->bindValue(':id', $since, PDO::PARAM_INT);
    $st->bindValue(':n', $limit, PDO::PARAM_INT);
    $st->execute();
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) $out[] = row_to_front($r);
    echo json_encode(['ok'=>true,'rows'=>$out], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
  }

  if ($op === 'history') {
    $st = $pdo->prepare("
      SELECT * FROM (
        SELECT * FROM readings
        ORDER BY id DESC
        LIMIT :n
      ) t
      ORDER BY id ASC
    ");
    $st->bindValue(':n', $limit, PDO::PARAM_INT);
    $st->execute();
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) $out[] = row_to_front($r);
    echo json_encode(['ok'=>true,'rows'=>$out], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
  }

  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'unknown_op','allowed'=>'latest|first|history|since']);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'db_error','message'=>$e->getMessage()]);
}
