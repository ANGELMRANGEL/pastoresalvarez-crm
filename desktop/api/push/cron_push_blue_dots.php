<?php
// desktop/api/push/cron_push_blue_dots.php
// Script para enviar notificaciones Push automáticas sobre Puntos Azules (Nuevas asignaciones)
// Programado para las 8:00 PM

date_default_timezone_set('America/Caracas');
ini_set('max_execution_time', 600); 

require_once __DIR__ . '/../../../includes/db_connection.php';
require_once __DIR__ . '/../../../app/api/push/push_helper.php';

// Log personalizado
$logFile = __DIR__ . '/push_cron_blue_dots.log';
function log_cron_blue($msg) {
    global $logFile;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

log_cron_blue("--- Iniciando Cron de Puntos Azules (8 PM) ---");

function getBlueDotsCount($conn, $cedula) {
    $sql_blue = "
        SELECT COUNT(*) as total FROM (
            SELECT alma_id FROM ETAPA_ALCANCE WHERE cedula_hacedor = ? AND estatus_alcance_id = 0
            UNION ALL
            SELECT alma_id FROM ETAPA_ACOMPANAMIENTO WHERE cedula_acompanante = ? AND (estatus_acompanamiento_id IS NULL OR estatus_acompanamiento_id = 0)
            UNION ALL
            SELECT alma_id FROM ETAPA_FORMACION WHERE cedula_mentor = ? AND fecha_ultimo_estatus_formacion IS NULL
        ) AS combined";
        
    $stmt = $conn->prepare($sql_blue);
    $stmt->bind_param("sss", $cedula, $cedula, $cedula);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $total = $res['total'];
    $stmt->close();
    return $total;
}

// Filtrar obreros activos que tengan suscripción push activa
$sql_obreros = "SELECT DISTINCT O.cedula, A.nombre 
                FROM OBREROS O 
                JOIN ALMAS A ON O.cedula = A.cedula 
                JOIN push_subscriptions PS ON O.cedula = PS.cedula
                WHERE O.activo = 1";
$res_obreros = $conn->query($sql_obreros);

// Obtener configuración de la alerta (Plantillas personalizadas)
$res_config = $conn->query("SELECT template_title, template_body FROM AUTOMATIC_ALERTS_CONFIG WHERE name = 'Push Blue Dots'");
$config = $res_config ? $res_config->fetch_assoc() : null;

$sent = 0;

if ($res_obreros) {
    while ($obrero_data = $res_obreros->fetch_assoc()) {
        $cedula = $obrero_data['cedula'];
        $nombre = explode(' ', trim($obrero_data['nombre']))[0];
        
        $blueCount = getBlueDotsCount($conn, $cedula);
        
        if ($blueCount > 0) {
            $titulo = $config['template_title'] ?? "🔵 Nuevas Almas Asignadas";
            $cuerpo = $config['template_body'] ?? "Hola $nombre. Tienes $blueCount nuevas almas asignadas.";
            
            // Reemplazar placeholders básicos si existen
            $cuerpo = str_replace('{nombre}', $nombre, $cuerpo);
            $cuerpo = str_replace('{cantidad}', $blueCount, $cuerpo);
            
            $push_res = sendPushNotification($conn, $cedula, $titulo, $cuerpo);
            if ($push_res['success']) {
                $sent++;
                log_cron_blue("Enviado a $nombre ($cedula): $blueCount azules.");
            }
        }
    }
}

log_cron_blue("Proceso finalizado. Notificaciones enviadas: $sent.");
echo "Finalizado: $sent enviados.";
?>
