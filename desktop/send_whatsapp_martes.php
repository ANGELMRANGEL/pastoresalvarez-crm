<?php
// Este script debe ser ejecutado por un cron job los Lunes a las 9 AM.
// Ejemplo de configuración de cron job:
// 0 9 * * 1 /usr/bin/php /ruta/completa/a/tu/proyecto/cron/send_whatsapp_martes.php > /dev/null 2>&1

// Set timezone
date_default_timezone_set('America/Caracas');

// Increase execution time limit
set_time_limit(600); // 10 minutes

// Use absolute paths for includes
require_once __DIR__ . '/../includes/db_connection.php';
require_once __DIR__ . '/../api/whatsapp/whatsapp_helper.php';

// Log file for cron execution
$log_file = __DIR__ . '/cron_log.txt';
function cron_log($message) {
    global $log_file;
    file_put_contents($log_file, date('[Y-m-d H:i:s] ') . $message . PHP_EOL, FILE_APPEND);
}

cron_log("--- Iniciando envío de recordatorios de Taller (Martes) ---");

try {
    // 1. Get the ID of the next template to send
    $stmt_last_id = $conn->query("SELECT config_value FROM CONFIG WHERE config_key = 'last_whatsapp_template_martes_id'");
    $last_id = (int) $stmt_last_id->fetch_assoc()['config_value'];
    
    $next_id = ($last_id % 6) + 1;
    cron_log("Último ID enviado: $last_id. Próximo ID: $next_id.");

    // 2. Get the message template
    $stmt_template = $conn->prepare("SELECT message FROM WHATSAPP_TEMPLATES_MARTES WHERE id = ?");
    $stmt_template->bind_param("i", $next_id);
    $stmt_template->execute();
    $result_template = $stmt_template->get_result();
    $template = $result_template->fetch_assoc();
    
    if (!$template || empty(trim($template['message']))) {
        throw new Exception("La plantilla #$next_id está vacía o no existe. Abortando.");
    }
    $message_to_send = $template['message'];
    cron_log("Plantilla a enviar: \"$message_to_send\"");

    // 3. Get the list of attendees
    $attendees_result = $conn->query("SELECT nombre, telefono FROM ALMAS WHERE martes = 1 AND telefono IS NOT NULL AND telefono != ''");
    $attendees = $attendees_result->fetch_all(MYSQLI_ASSOC);
    
    if (empty($attendees)) {
        cron_log("No se encontraron asistentes en la lista de Martes. Finalizando.");
        exit;
    }
    cron_log("Se encontraron " . count($attendees) . " asistentes para notificar.");

    // 4. Send messages
    $sent_count = 0;
    $error_count = 0;
    foreach ($attendees as $attendee) {
        $phone = $attendee['telefono'];
        $name = explode(' ', trim($attendee['nombre']))[0]; // Get first name
        $personalized_message = str_replace(['{nombre}', '{NOMBRE}'], $name, $message_to_send);
        $result = enviarMensajeWhatsApp($phone, $personalized_message);
        
        if ($result['success']) $sent_count++; else $error_count++;
        sleep(rand(2, 5)); // Pausa para evitar ser marcados como spam
    }

    // 5. Update the last sent ID in the config table
    $stmt_update_id = $conn->prepare("UPDATE CONFIG SET config_value = ? WHERE config_key = 'last_whatsapp_template_martes_id'");
    $stmt_update_id->bind_param("s", $next_id);
    $stmt_update_id->execute();

    cron_log("Proceso finalizado. Enviados: $sent_count. Errores: $error_count.");
} catch (Exception $e) {
    cron_log("ERROR CRÍTICO: " . $e->getMessage());
} finally {
    cron_log("----------------------------------------------------------");
    if (isset($conn)) $conn->close();
}
?>