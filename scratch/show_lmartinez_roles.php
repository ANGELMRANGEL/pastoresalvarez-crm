<?php
require_once __DIR__ . '/../conexion.php';
header('Content-Type: text/plain');
$res = $conn->query("SELECT * FROM USUARIOS WHERE nombre_usuario = 'lmartinez'");
if ($res && $res->num_rows > 0) {
    $row = $res->fetch_assoc();
    echo "Usuario: " . $row['nombre_usuario'] . "\n";
    echo "Rol Principal: " . $row['rol'] . "\n";
    echo "Rol Secundario: " . $row['rol_secundario'] . "\n";
    echo "Rol Terciario: " . $row['rol_terciario'] . "\n";
    echo "Cedula: " . $row['cedula'] . "\n";
} else {
    echo "Usuario no encontrado.\n";
}
