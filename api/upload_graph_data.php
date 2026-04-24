<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

const MIN_VALID_DATE = '2025-01-01';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function json_error(string $message, int $status = 500): void {
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function to_ddmmyyyy(string $sqlDate): ?string {
    $ts = strtotime($sqlDate);
    if ($ts === false) {
        return null;
    }
    return date('d-m-Y', $ts);
}

function normalize_time(?string $rawTime): string {
    $time = trim((string)($rawTime ?? ''));

    if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $time) === 1) {
        return $time;
    }
    if (preg_match('/^\d{1,2}:\d{2}$/', $time) === 1) {
        return $time . ':00';
    }

    return '00:00:00';
}

try {
    $pdo = pdo();

    $sql = "SELECT fecha, hora,
                   pm1_0, pm2_5, pm4_0, pm10,
                   voc_index, nox_index, co2_ppm,
                   temp_c, rh_pct
            FROM readings
            ORDER BY ts_utc ASC, id ASC";
    $st = $pdo->prepare($sql);
    $st->execute();

    $records = [];
    $currentDateIso = null;
    $currentDateDisplay = null;

    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $fechaSql = isset($row['fecha']) ? trim((string)$row['fecha']) : '';

        if ($fechaSql !== '') {
            if ($fechaSql < MIN_VALID_DATE) {
                continue; // ignorar explícitamente fechas inválidas
            }

            $formatted = to_ddmmyyyy($fechaSql);
            if ($formatted === null) {
                continue;
            }

            $currentDateIso = $fechaSql;
            $currentDateDisplay = $formatted;
        }

        if ($currentDateIso === null || $currentDateDisplay === null) {
            continue; // no usar filas hasta contar con fecha válida acumulada
        }

        $hora = normalize_time(isset($row['hora']) ? (string)$row['hora'] : null);
        $tsLocalIso = $currentDateIso . 'T' . $hora;

        $records[] = [
            'ts_local_iso' => $tsLocalIso,
            'fechaDeMedicion' => $currentDateDisplay,
            'HoraMedicion' => $hora,
            'values' => [
                'pm1.0' => $row['pm1_0'] !== null ? (float)$row['pm1_0'] : 0.0,
                'pm2.5' => $row['pm2_5'] !== null ? (float)$row['pm2_5'] : 0.0,
                'pm4.0' => $row['pm4_0'] !== null ? (float)$row['pm4_0'] : 0.0,
                'pm10.0' => $row['pm10'] !== null ? (float)$row['pm10'] : 0.0,
                'voc' => $row['voc_index'] !== null ? (int)round((float)$row['voc_index']) : 0,
                'nox' => $row['nox_index'] !== null ? (int)round((float)$row['nox_index']) : 0,
                'co2' => $row['co2_ppm'] !== null ? (int)$row['co2_ppm'] : 0,
                'Temperatura' => $row['temp_c'] !== null ? (float)$row['temp_c'] : 0.0,
                'HumedadRelativa' => $row['rh_pct'] !== null ? (int)round((float)$row['rh_pct']) : 0,
            ],
        ];
    }

    $last = !empty($records) ? $records[count($records) - 1] : null;

    echo json_encode([
        'ok' => true,
        'meta' => [
            'total_records' => count($records),
            'ultima_fecha' => $last['fechaDeMedicion'] ?? null,
            'ultima_hora' => $last['HoraMedicion'] ?? null,
        ],
        'records' => $records,
    ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
} catch (Throwable $e) {
    json_error('No fue posible obtener el historial para gráficas: ' . $e->getMessage(), 500);
}
