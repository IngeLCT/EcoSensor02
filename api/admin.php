<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

header_json();
require_api_key();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok'=>false,'error'=>'method_not_allowed','allowed'=>'POST']);
  exit;
}

$raw = file_get_contents('php://input') ?: '';
$req = json_decode($raw, true);
if (!is_array($req)) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'invalid_json']);
  exit;
}

$op = $req['op'] ?? '';

try {
  $pdo = pdo();

  /* === PETICION DE BORRADO COMPLETO (DESHABILITADA) ===
    El ESP puede seguir enviando {"op":"delete_all"} al arrancar.
    El servidor la ACEPTA y responde 201, pero NO borra nada. */
  if ($op === 'delete_all') {
    http_response_code(201); // Importante: el ESP espera 201
    echo json_encode([
      'ok' => true,
      'action' => 'delete_all',
      'mode' => 'noop',
      'deleted' => 0,
      'note' => 'delete_all disabled on server'
    ]);
    exit;
  }


  /* === Recortar N más antiguos (global o por device si se pasa) === */
  if ($op === 'trim_oldest') {
    $n = isset($req['batch_size']) ? (int)$req['batch_size'] : 50;
    $n = max(1, min(1000, $n));
    $device = isset($req['device_id']) && is_string($req['device_id']) ? $req['device_id'] : null;

    if ($device) {
      $sel = $pdo->prepare("SELECT id FROM readings WHERE device_id = :d ORDER BY ts_utc ASC LIMIT :n");
      $sel->bindValue(':d', $device, PDO::PARAM_STR);
      $sel->bindValue(':n', $n, PDO::PARAM_INT);
      $sel->execute();
    } else {
      $sel = $pdo->prepare("SELECT id FROM readings ORDER BY ts_utc ASC LIMIT :n");
      $sel->bindValue(':n', $n, PDO::PARAM_INT);
      $sel->execute();
    }

    $ids = $sel->fetchAll(PDO::FETCH_COLUMN, 0);
    $deleted = 0;
    if ($ids) {
      $in  = implode(',', array_fill(0, count($ids), '?'));
      $del = $pdo->prepare("DELETE FROM readings WHERE id IN ($in)");
      $del->execute($ids);
      $deleted = $del->rowCount();
    }

    echo json_encode([
      'ok' => true,
      'action' => 'trim_oldest',
      'scope' => $device ? 'per_device' : 'global',
      'deleted' => $deleted
    ]);
    exit;
  }

  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'unknown_op','op'=>$op]);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'db_error','message'=>$e->getMessage()]);
}
