<?php
// app/api/cron_alerts_7_days.php

// Aumentar límites para procesos masivos
ini_set('memory_limit', '512M');
ini_set('max_execution_time', 300);

// Evitar iniciar sesión o enviar cabeceras si ya se hizo
if (!headers_sent()) {
    header('Content-Type: application/json');
}

// Incluir conexión y helper
require_once __DIR__ . '/../../../includes/db_connection.php';

if (file_exists(__DIR__ . '/push_helper.php')) {
    require_once __DIR__ . '/push_helper.php';
} else {
    echo json_encode(['success' => false, 'message' => 'Error: push_helper.php no encontrado.']);
    return;
}

// Configurar zona horaria
date_default_timezone_set('America/Caracas');

$stats = [
    'processed' => 0,
    'sent' => 0,
    'errors' => 0
];

$diasLimite = 7;

// Busca obreros activos cuya última conexión (last_login) fue hace más de 7 días o nunca
// Usamos query directa para mayor compatibilidad
$sqlObreros = "
    SELECT o.cedula, a.nombre 
    FROM OBREROS o
    JOIN ALMAS a ON o.cedula = a.cedula
    WHERE o.activo = 1 
    AND (o.last_login IS NULL OR o.last_login < DATE_SUB(NOW(), INTERVAL $diasLimite DAY))
";

$resObreros = $conn->query($sqlObreros);
if (!$resObreros) {
    echo json_encode(['success' => false, 'message' => 'Error SQL: ' . $conn->error]);
    return;
}

while ($row = $resObreros->fetch_assoc()) {
    $cedula = $row['cedula'];
    $nombre = explode(' ', $row['nombre'])[0];
    $stats['processed']++;
    
    $titulo = "¡Te extrañamos $nombre!";
    $cuerpo = "Hace más de 7 días que no ingresas a la App. ¡Entra para ver las novedades!";
    
    $resPush = sendPushNotification($conn, $cedula, $titulo, $cuerpo);
    
    if ($resPush['success']) {
        $stats['sent']++;
    } else {
        $stats['errors']++;
    }
}

echo json_encode([
    'success' => true, 
    'message' => "Alerta 7 Días finalizada. Procesados: {$stats['processed']}, Enviados: {$stats['sent']}"
]);
?>