<?php
declare(strict_types=1);

// Copia este archivo como api/config.php en Hostinger y completa los datos reales.
// No subas credenciales reales al repositorio.

const DB_HOST = 'localhost';
const DB_NAME = 'nombre_base_de_datos';
const DB_USER = 'usuario_base_de_datos';
const DB_PASS = 'password_base_de_datos';
const API_KEY = 'cambia_este_token';

function pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function header_json(): void {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
}

function require_api_key(): void {
    $provided = $_SERVER['HTTP_X_API_KEY'] ?? ($_GET['api_key'] ?? '');
    if (!is_string($provided) || !hash_equals(API_KEY, $provided)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'unauthorized']);
        exit;
    }
}
