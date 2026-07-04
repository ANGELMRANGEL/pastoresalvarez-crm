<?php
// /includes/session_config.php

// Evita que se inicie una sesión si ya hay una activa.
if (session_status() == PHP_SESSION_NONE) {
    // Configuración del tiempo de vida de la sesión en el servidor (1 año = 31536000 segundos)
    ini_set('session.gc_maxlifetime', 31536000);
    ini_set('session.cookie_lifetime', 31536000);

    // Configuración segura y centralizada de la cookie de sesión.
    // Esto asegura que todos los scripts usen la misma configuración.

    // Para entornos de desarrollo local (como localhost:8888), el dominio puede causar problemas.
    // Es más seguro dejarlo en null para que el navegador lo determine automáticamente,
    // o usar una cadena vacía para el dominio actual sin subdominios.
    $cookie_domain = null; // O '' para el dominio actual sin subdominios.
    // Si estás en un entorno de producción con un dominio real (ej. sistemadevida.org),
    // entonces $_SERVER['HTTP_HOST'] es apropiado.

    session_set_cookie_params([
        'lifetime' => 31536000, // 1 año
        'path' => '/',
        'domain' => $cookie_domain, // Usar null o '' para localhost
        'secure' => isset($_SERVER['HTTPS']), // Solo HTTPS si está disponible.
        'httponly' => true, // Previene acceso desde JavaScript.
        'samesite' => 'Lax' // Protección contra CSRF.
    ]);
    session_start();
    error_log("session_config.php: Session started. ID: " . session_id() . ", Cookie Domain: " . ($cookie_domain ?? 'auto') . ", Path: /");
}