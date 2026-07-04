<?php
// desktop/api/whatsapp/force_test_record.php
require_once __DIR__ . '/../../../includes/db_connection.php';

$testPhone = '584243565765';
$testMessage = "🤖 ALERTA AUTOMÁTICA (SIMULADA): Se ha detectado un nuevo registro en tu territorio. Esta es una prueba de visibilidad en el Hub.";

$sql = "INSERT INTO mensajes_whatsapp (phone, body, direction, status) VALUES (?, ?, 'OUT', 1)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $testPhone, $testMessage);
$stmt->execute();

echo "Registro insertado manualmente para el número $testPhone. Por favor, refresca el Hub.";
?>
