<?php
// app/api/cron/cron_dispatcher.php
// Despachador central de alertas automáticas (Orquestador)
// Este script debe ejecutarse cada 10-15 minutos vía Cron en el servidor.

date_default_timezone_set('America/Caracas');
ini_set('max_execution_time', 1200); 

require_once __DIR__ . '/../../../includes/db_connection.php';

$logFile = __DIR__ . '/cron_dispatcher.log';
function log_dispatcher($msg) {
    global $logFile;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

log_dispatcher("--- Iniciando Ejecución del Dispatcher ---");

// --- NUEVO: EJECUTAR TRABAJADOR DE COLA WHATSAPP ---
log_dispatcher("Verificando cola de WhatsApp...");
include __DIR__ . '/../../../desktop/api/whatsapp/queue_worker.php';
log_dispatcher("Cola procesada.");

// 1. Obtener alertas activas que no se hayan ejecutado hoy
$sql = "SELECT * FROM AUTOMATIC_ALERTS_CONFIG 
        WHERE is_active = 1 
        AND (last_run IS NULL OR DATE(last_run) < CURDATE())
        AND execution_time <= CURTIME()";

$result = $conn->query($sql);

if ($result->num_rows === 0) {
    log_dispatcher("No hay alertas pendientes para ejecución en este horario.");
    exit("Nada pendiente.");
}

while ($alert = $result->fetch_assoc()) {
    $id = $alert['id'];
    $name = $alert['name'];
    $scriptRelativePath = $alert['script_path'];
    $scriptFullPath = __DIR__ . '/../../../' . $scriptRelativePath;

    log_dispatcher("Intentando ejecutar: $name ($scriptRelativePath)");

    if (file_exists($scriptFullPath)) {
        // Ejecutar el script capturando la salida
        ob_start();
        try {
            include $scriptFullPath;
            $output = ob_get_clean();
            $status = "Success: " . substr(strip_tags($output), 0, 40);
            
            // Actualizar estado de éxito
            $stmt_up = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET last_run = NOW(), last_execution_status = ? WHERE id = ?");
            $stmt_up->bind_param("si", $status, $id);
            $stmt_up->execute();
            $stmt_up->close();
            
            log_dispatcher("Ejecución exitosa de $name.");
        } catch (Throwable $e) {
            ob_end_clean();
            $errorMsg = "Error: " . $e->getMessage();
            $stmt_up = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET last_execution_status = ? WHERE id = ?");
            $stmt_up->bind_param("si", $errorMsg, $id);
            $stmt_up->execute();
            $stmt_up->close();
            
            log_dispatcher("FALLÓ la ejecución de $name: " . $e->getMessage());
        }
    } else {
        log_dispatcher("ERROR: Archivo no encontrado en $scriptFullPath");
        $errorMsg = "Archivo no encontrado";
        $stmt_up = $conn->prepare("UPDATE AUTOMATIC_ALERTS_CONFIG SET last_execution_status = ? WHERE id = ?");
        $stmt_up->bind_param("si", $errorMsg, $id);
        $stmt_up->execute();
        $stmt_up->close();
    }
}

log_dispatcher("--- Dispatcher finalizado ---");
$conn->close();
?>
