<?php
/**
 * Logout handler for Red Álvarez
 * Located at /app/api/logout.php for deep compatibility
 */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_path', '/');
    session_start();
}

// Destruir todas las variables de sesión
$_SESSION = array();

// Si se desea destruir la sesión completamente, borre también la cookie de sesión.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Finalmente, destruir la sesión.
session_destroy();

// Forzar redirección a la raíz (Portal Home)
header("Location: /index.html");
exit;
?>
