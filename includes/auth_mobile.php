<?php
session_start();

// Si no hay una sesión de usuario móvil, devolver un error JSON y salir.
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])) {
    header('Content-Type: application/json');
    http_response_code(401); // Unauthorized
    echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado. Por favor, inicie sesión.']);
    exit;
}
?>