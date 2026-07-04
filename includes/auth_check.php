<?php

// CORRECCIÓN CRÍTICA:
// Usamos una ruta absoluta desde la raíz del documento para evitar ambigüedades.
require_once __DIR__ . '/session_config.php';

error_log("auth_check.php: Checking " . $_SERVER['REQUEST_URI'] . ". Session status: " . session_status() . ", ID: " . session_id() . ". Session data: " . print_r($_SESSION, true));
// Si el usuario no ha iniciado sesión, redirigir a la página de login o retornar 401 para peticiones AJAX/API
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    $is_ajax = isset($_GET['ajax_action']) || 
               isset($_POST['ajax_action']) ||
               (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
               (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if ($is_ajax) {
        header('Content-Type: application/json', true, 401);
        echo json_encode(['status' => 'error', 'message' => 'Session expired']);
        exit;
    }
    header("location: /login.php");
    exit;
}
