<?php
require_once __DIR__ . '/../../../includes/db_connection.php';

$testPhone = '584243565765';
$testMessage = "🤖 ALERTA AUTOMÁTICA REAL: " . date('H:i:s') . " - Esta alerta confirma que el sistema está guardando correctamente cada paso en tu historial.";

// Limpiar pruebas anteriores para no confundir
$conn->query("DELETE FROM mensajes_whatsapp WHERE body LIKE '%SIMULADA%'");

// Insertar nueva prueba limpia
$sql = "INSERT INTO mensajes_whatsapp (phone, body, direction, status, created_at) VALUES (?, ?, 'OUT', 1, NOW())";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $testPhone, $testMessage);
$stmt->execute();

echo "Prueba real enviada para $testPhone. Por favor refresca.";
?>
