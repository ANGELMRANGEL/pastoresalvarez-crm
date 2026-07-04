<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/../includes/db_connection.php';

$res = $conn->query("SELECT COUNT(*) as total FROM USUARIOS");
if ($res) {
    echo "Tabla USUARIOS tiene " . $res->fetch_assoc()['total'] . " registros. ";
} else {
    echo "Error en USUARIOS: " . $conn->error;
}

$res = $conn->query("SELECT DISTINCT rol FROM USUARIOS");
while($row = $res->fetch_assoc()) echo "[".$row['rol']."] ";
?>
