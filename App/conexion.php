<?php
// Conexión a la base de datos. Las credenciales NO van aquí:
// se leen de config.local.php (privado, fuera de Git). Plantilla: config.example.php

$rutaConfig = __DIR__ . '/config.local.php';
if (!is_file($rutaConfig)) {
    http_response_code(500);
    die('Falta App/config.local.php. Copia config.example.php como config.local.php y completa tus datos.');
}
$cfg = require $rutaConfig;

// Los errores de MySQL se manejan por código (la aplicación ya devuelve mensajes de error propios)
mysqli_report(MYSQLI_REPORT_OFF);

// Con 'vistas_nativas' => true se usan las vistas de la base de datos (XAMPP con ScriptBD.txt).
// Por defecto (false) se emulan con subconsultas: funciona en hostings sin permiso para CREATE VIEW.
if (!empty($cfg['vistas_nativas'])) {
    $conexion = new mysqli($cfg['host'], $cfg['usuario'], $cfg['clave'], $cfg['bd'], (int)$cfg['puerto']);
} else {
    require_once __DIR__ . '/vistas.php';
    $conexion = new ConexionHosting($cfg['host'], $cfg['usuario'], $cfg['clave'], $cfg['bd'], (int)$cfg['puerto']);
}

if ($conexion->connect_error) {
    // No mostramos el detalle al visitante (puede revelar host o usuario)
    error_log('Error de conexión a la BD: ' . $conexion->connect_error);
    http_response_code(500);
    die('Error de conexión con la base de datos.');
}

$conexion->set_charset('utf8mb4');
unset($cfg, $rutaConfig);
