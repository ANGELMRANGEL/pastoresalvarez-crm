<?php
require_once 'includes/session_config.php';

// Desconfigurar todas las variables de sesi¨®n
$_SESSION = array();

// Destruir la sesi¨®n
session_destroy();

// Redirigir a la p¨¢gina de login
header("location: login.php");
exit;
?>
