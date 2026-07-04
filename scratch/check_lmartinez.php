<?php
require_once __DIR__ . '/../conexion.php';
$res = $conn->query("SELECT * FROM USUARIOS WHERE nombre_usuario = 'lmartinez'");
if ($res && $res->num_rows > 0) {
    $row = $res->fetch_assoc();
    echo "USER: " . $row['nombre_usuario'] . "\n";
    echo "ROL PRINCIPAL: " . $row['rol'] . "\n";
    echo "ROL SECUNDARIO: " . $row['rol_secundario'] . "\n";
    echo "ROL TERCIARIO: " . $row['rol_terciario'] . "\n";
} else {
    echo "User not found\n";
}
