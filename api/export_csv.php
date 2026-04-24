<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

const MIN_VALID_DATE = '2025-01-01';

/* CSV de TODO el historial, en streaming (sin cargar todo en RAM) */
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="historial_mediciones.csv"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Accel-Buffering: no');

echo "\xEF\xBB\xBF"; // BOM para Excel en Windows

$out = fopen('php://output', 'w');
if ($out === false) {
    http_response_code(500);
    exit;
}

$headers = [
    'pm1.0', 'pm2.5', 'pm4.0', 'pm10.0',
    'voc', 'nox', 'co2', 'Temperatura', 'HumedadRelativa',
    'fechaDeMedicion', 'ubicacion', 'HoraMedicion'
];
fputcsv($out, $headers);

set_time_limit(0);

function fmt_sql_date_to_csv(?string $fechaSql): ?string {
    if (!$fechaSql) return null;
    $ts = strtotime($fechaSql);
    if ($ts === false) return null;
    return date('d-m-Y', $ts);
}

function sanitize_csv_text(?string $value): string {
    $value = trim((string)($value ?? ''));
    if ($value === '') {
        return '';
    }

    // Excel puede interpretar como fórmula cualquier celda que inicie con =, +, -, @ o tab.
    // Prefijamos comilla simple para forzar texto al abrir el CSV.
    if (preg_match('/^[=+\-@\t]/u', $value) === 1) {
        return "'" . $value;
    }

    return $value;
}

try {
    $pdo = pdo();

    if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    }

    $sql = "SELECT fecha, hora, ciudad,
                   pm1_0, pm2_5, pm4_0, pm10, voc_index, nox_index, temp_c, rh_pct, co2_ppm
            FROM readings
            ORDER BY ts_utc ASC, id ASC";
    $st = $pdo->prepare($sql);
    $st->execute();

    $fechaActual = null;
    $ubicacionActual = null;

    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $fechaSql = isset($r['fecha']) ? (string)$r['fecha'] : '';

        if ($fechaSql !== '') {
            if ($fechaSql >= MIN_VALID_DATE) {
                $fechaActual = fmt_sql_date_to_csv($fechaSql);
            } else {
                continue; // Ignorar filas con fecha explícita inválida (< 2025)
            }
        }

        if ($fechaActual === null) {
            continue; // No exportar nada hasta tener una fecha válida acumulada
        }

        if (!empty($r['ciudad'])) {
            $ubicacionActual = trim((string)$r['ciudad']);
        }

        $hora = !empty($r['hora']) ? substr((string)$r['hora'], 0, 8) : '';

        $fila = [
            $r['pm1_0']     !== null ? (float)$r['pm1_0'] : 0,
            $r['pm2_5']     !== null ? (float)$r['pm2_5'] : 0,
            $r['pm4_0']     !== null ? (float)$r['pm4_0'] : 0,
            $r['pm10']      !== null ? (float)$r['pm10'] : 0,
            $r['voc_index'] !== null ? (int) round((float)$r['voc_index']) : 0,
            $r['nox_index'] !== null ? (int) round((float)$r['nox_index']) : 0,
            $r['co2_ppm']   !== null ? (int) $r['co2_ppm'] : 0,
            $r['temp_c']    !== null ? (float)$r['temp_c'] : 0,
            $r['rh_pct']    !== null ? (int) round((float)$r['rh_pct']) : 0,
            $fechaActual,
            sanitize_csv_text($ubicacionActual),
            $hora,
        ];

        fputcsv($out, $fila);

        if (function_exists('ob_get_level')) {
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
        }
        flush();
    }
} catch (Throwable $e) {
    fputcsv($out, ['ERROR', $e->getMessage()]);
}

fclose($out);
