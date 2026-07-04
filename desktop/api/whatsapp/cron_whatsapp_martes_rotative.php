<?php
// desktop/api/whatsapp/cron_whatsapp_martes_rotative.php
// Script Profesional para enviar invitaciones de los Martes.

date_default_timezone_set('America/Caracas');
ini_set('max_execution_time', 900); 

require_once __DIR__ . '/../../../includes/db_connection.php';

$logFile = __DIR__ . '/whatsapp_martes_rotative.log';
function log_martes($msg) {
    global $logFile;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

log_martes("--- Iniciando Envío Rotativo Martes (Profesional) ---");

try {
    $conn->begin_transaction();

    // 1. Obtener almas
    $sql = "SELECT alma_id, nombre, telefono, martes_week FROM ALMAS WHERE martes = 1 AND telefono IS NOT NULL AND telefono != ''";
    $result = $conn->query($sql);

    // 2. Cargar plantillas
    $templates = [];
    $res_temp = $conn->query("SELECT slug, content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug LIKE 'martes_%'");
    while($t = $res_temp->fetch_assoc()) $templates[$t['slug']] = $t['content'];

    $sent = 0;
    $skipped = 0;
    $today = date('Y-m-d');

    if ($result->num_rows > 0) {
        // Preparamos el INSERT con el nuevo campo template_slug y fingerprint
        $stmt_q = $conn->prepare("INSERT IGNORE INTO WHATSAPP_QUEUE (template_slug, phone, body, priority, fingerprint) VALUES (?, ?, ?, 2, ?)");
        
        while ($alma = $result->fetch_assoc()) {
            $week = $alma['martes_week'] ?: 1;
            $slug = "martes_" . $week;
            
            if (isset($templates[$slug])) {
                $firstName = explode(' ', trim($alma['nombre']))[0];
                $message = str_replace('{nombre}', $firstName, $templates[$slug]);
                
                // Fingerprint: Asegura que no se envíe la misma plantilla al mismo teléfono hoy
                $fingerprint = hash('sha256', $alma['telefono'] . $slug . $today);
                
                $stmt_q->bind_param("ssss", $slug, $alma['telefono'], $message, $fingerprint);
                $stmt_q->execute();
                
                if ($stmt_q->affected_rows > 0) {
                    $sent++;
                    // Solo si se encoló con éxito, rotamos la semana
                    $nextWeek = ($week % 6) + 1;
                    $conn->query("UPDATE ALMAS SET martes_week = $nextWeek WHERE alma_id = {$alma['alma_id']}");
                } else {
                    $skipped++; // Probablemente ya encolado hoy
                }
            }
        }
        $stmt_q->close();
    }

    $conn->commit();
    log_martes("Proceso terminado. Encolados nuevos: $sent. Saltados (duplicados): $skipped.");
    echo "Encolados: $sent. Saltados: $skipped.";

} catch (Exception $e) {
    $conn->rollback();
    log_martes("ERROR CRÍTICO: " . $e->getMessage());
    echo "Error: " . $e->getMessage();
}
?>
