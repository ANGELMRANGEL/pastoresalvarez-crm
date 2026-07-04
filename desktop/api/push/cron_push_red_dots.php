<?php
// desktop/api/push/cron_push_red_dots.php
// Script para enviar notificaciones Push automáticas sobre Puntos Rojos (>30 días sin contacto)
// Programado para las 9:00 AM

date_default_timezone_set('America/Caracas');
ini_set('max_execution_time', 600); 

require_once __DIR__ . '/../../../includes/db_connection.php';
require_once __DIR__ . '/../../../app/api/push/push_helper.php';

// Log personalizado
$logFile = __DIR__ . '/push_cron_red_dots.log';
function log_cron_red($msg) {
    global $logFile;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

log_cron_red("--- Iniciando Cron de Puntos Rojos (9 AM) ---");

function getRedDotsCount($conn, $cedula) {
    $sql_red = "
        SELECT COUNT(*) as total FROM (
            SELECT alma_id FROM ETAPA_ALCANCE WHERE cedula_hacedor = ? AND estatus_alcance_id NOT IN (4, 5) AND DATEDIFF(CURDATE(), GREATEST(IFNULL(fecha_ultimo_contacto, '1970-01-01'), IFNULL(fecha_ultimo_estatus_alcance, '1970-01-01'))) >= 30
            UNION ALL
            SELECT alma_id FROM ETAPA_ACOMPANAMIENTO WHERE cedula_acompanante = ? AND estatus_acompanamiento_id NOT IN (5, 6, 7) AND DATEDIFF(CURDATE(), GREATEST(IFNULL(fecha_ultimo_contacto, '1970-01-01'), IFNULL(fecha_ultimo_estatus_acompanamiento, '1970-01-01'))) >= 30
            UNION ALL
            SELECT alma_id FROM ETAPA_FORMACION WHERE cedula_mentor = ? AND estatus_formacion_id != 7 AND DATEDIFF(CURDATE(), IFNULL(fecha_ultimo_estatus_formacion, '1970-01-01')) >= 30
        ) AS combined";
    
    $stmt = $conn->prepare($sql_red);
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
$res_config = $conn->query("SELECT template_title, template_body FROM AUTOMATIC_ALERTS_CONFIG WHERE name = 'Push Red Dots'");
$config = $res_config ? $res_config->fetch_assoc() : null;

$sent = 0;

if ($res_obreros) {
    while ($obrero_data = $res_obreros->fetch_assoc()) {
        $cedula = $obrero_data['cedula'];
        $nombre = explode(' ', trim($obrero_data['nombre']))[0];
        
        $redCount = getRedDotsCount($conn, $cedula);
        
        if ($redCount > 0) {
            $titulo = $config['template_title'] ?? "🔴 Atención: Puntos Rojos";
            $cuerpo = $config['template_body'] ?? "Hola $nombre. Tienes $redCount almas sin gestión por más de 30 días.";
            
            // Reemplazar placeholders básicos si existen
            $cuerpo = str_replace('{nombre}', $nombre, $cuerpo);
            $cuerpo = str_replace('{cantidad}', $redCount, $cuerpo);
            
            $push_res = sendPushNotification($conn, $cedula, $titulo, $cuerpo);
            if ($push_res['success']) {
                $sent++;
                log_cron_red("Enviado a $nombre ($cedula): $redCount rojos.");
            }
        }
    }
}

log_cron_red("Proceso finalizado. Notificaciones enviadas: $sent.");
echo "Finalizado: $sent enviados.";
?>
