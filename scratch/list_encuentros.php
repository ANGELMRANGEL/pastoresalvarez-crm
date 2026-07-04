<?php
require_once '../includes/db_connection.php';
$res = $conn->query("SELECT id, nombre_evento, fecha, culminado FROM ENCUENTROS ORDER BY id DESC");
while ($row = $res->fetch_assoc()) {
    echo "ID: {$row['id']} | Nombre: {$row['nombre_evento']} | Fecha: {$row['fecha']} | Culminado: {$row['culminado']}\n";
}
$conn->close();
?>
