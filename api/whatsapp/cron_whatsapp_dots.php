<?php
// api/whatsapp/cron_whatsapp_dots.php
// Este script debe ejecutarse mediante un CRON job (ej: diario a las 8 AM)

// Configuración de entorno
date_default_timezone_set('America/Caracas');
ini_set('max_execution_time', 600); // 10 minutos para procesos masivos

require_once __DIR__ . '/../../includes/db_connection.php';
require_once __DIR__ . '/whatsapp_helper.php';

// Log personalizado
$logFile = __DIR__ . '/whatsapp_cron_dots.log';
function log_cron($msg) {
    global $logFile;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

log_cron("--- Iniciando Cron de Puntos Rojos/Azules por WhatsApp ---");

// 1. Verificar si la automatización está activa en la configuración
$config_res = $conn->query("SELECT is_active FROM AUTOMATIC_ALERTS_CONFIG WHERE name LIKE '%WhatsApp Dots%' LIMIT 1");
$config = $config_res ? $config_res->fetch_assoc() : null;

// Por ahora, si no existe o está inactivo en BD, podemos forzarlo o salir. 
// Vamos a asumir que si se ejecuta manualmente o por cron es porque se desea.

// 2. Funciones de conteo (reutilizando lógica probada)
function getDotsData($conn, $cedula) {
    $dots = ['red' => 0, 'blue' => 0];
    
    // Puntos Rojos (30+ días)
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
    $dots['red'] = $res['total'];
    $stmt->close();

    // Puntos Azules (Nuevos sin gestión)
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
    $dots['blue'] = $res['total'];
    $stmt->close();

    return $dots;
}

// 3. Procesar todos los obreros activos con teléfono
$sql_obreros = "SELECT O.cedula, A.nombre, A.telefono FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.activo = 1 AND A.telefono IS NOT NULL AND A.telefono != ''";
$res_obreros = $conn->query($sql_obreros);

$sent = 0;
$skipped = 0;

if ($res_obreros) {
    while ($obrero = $res_obreros->fetch_assoc()) {
        $cedula = $obrero['cedula'];
        $nombre = explode(' ', trim($obrero['nombre']))[0];
        $telefono = $obrero['telefono'];
        
        $dots = getDotsData($conn, $cedula);
        
        if ($dots['red'] > 0 || $dots['blue'] > 0) {
            $msg = "¡Hola $nombre! 👋 Te informamos tu estatus de gestión:\n\n";
            if ($dots['red'] > 0) $msg .= "🔴 *{$dots['red']} Puntos Rojos*: Personas con más de 30 días sin contacto.\n";
            if ($dots['blue'] > 0) $msg .= "🔵 *{$dots['blue']} Puntos Azules*: Personas nuevas esperando por ti.\n";
            
            $msg .= "\nPor favor, actualiza tu seguimiento en la App. ¡Dios te bendiga! 🙏";
            $msg .= "\n\nAvísame con un 'Amén' o 'Listo' por aquí para saber que estás al tanto. ¡Bendiciones!";
            
            $fingerprint = hash('sha256', $telefono . 'dots_' . date('Y-m-d'));
            $stmt_q = $conn->prepare("INSERT IGNORE INTO WHATSAPP_QUEUE (template_slug, phone, body, priority, fingerprint) VALUES ('dots_alert', ?, ?, 2, ?)");
            $stmt_q->bind_param("sss", $telefono, $msg, $fingerprint);
            $stmt_q->execute();
            
            if ($stmt_q->affected_rows > 0) {
                $sent++;
                log_cron("Encolado para $nombre ($telefono): Red:{$dots['red']}, Blue:{$dots['blue']}");
            } else {
                $skipped++;
            }
            $stmt_q->close();
        } else {
            $skipped++;
        }
    }
}

log_cron("Proceso finalizado. Mensajes encolados: $sent. Obreros al día: $skipped.");
echo "Finalizado: $sent encolados.";
?>
