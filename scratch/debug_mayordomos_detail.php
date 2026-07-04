<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/../includes/db_connection.php';

echo "=== DETALLE DE MAYORDOMOS ===\n";
$res = $conn->query("SELECT u.cedula, u.rol, u.territorio_id, a.nombre, a.telefono 
                      FROM USUARIOS u 
                      JOIN ALMAS a ON u.cedula = a.cedula 
                      WHERE u.rol = 'Mayordomo'");

if ($res->num_rows === 0) {
    echo "No hay usuarios con el rol 'Mayordomo' que estén en la tabla ALMAS.\n";
} else {
    while($row = $res->fetch_assoc()) {
        echo " - {$row['nombre']} | Tlf: {$row['telefono']} | Territorio ID: " . ($row['territorio_id'] ?: 'NULO') . "\n";
    }
}
?>
