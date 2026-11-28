<?php
const APP_DEBUG = true;   // true en desarrollo; cambiar a false en producción. 
date_default_timezone_set('America/Guatemala');
ini_set('display_errors', (APP_DEBUG || PHP_SAPI === 'cli') ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (!APP_DEBUG) {
    set_exception_handler(function ($e) {
        error_log($e);
        http_response_code(500);
        exit('Error interno del servidor.');
    });
}

// Conexión a la base de datos (PDO)
$host = 'localhost';
$db   = 'TU_BASE_DE_DATOS';
$user = 'TU_USUARIO';
$pass = 'TU_CLAVE';

$dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";

$opciones = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $opciones);
    $pdo->exec("SET time_zone = '-06:00'");
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Error interno del servidor.');
}
