<?php
// desktop/api/whatsapp/queue_worker.php
// El "Motor Profesional" de WhatsApp. Procesa la cola con reserva atómica.

date_default_timezone_set('America/Caracas');
ini_set('max_execution_time', 1800); // Aumentado a 30 minutos para soportar lotes de 20

require_once __DIR__ . '/../../../includes/db_connection.php';
require_once __DIR__ . '/whatsapp_helper.php';

$logFile = __DIR__ . '/queue_worker.log';
function log_worker($msg)
{
    global $logFile;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

// --- CONFIGURACIÓN DE SEGURIDAD ---
$batchSize = 10;
$minDelay = 60; // 60 segundos
$maxDelay = 180; // 180 segundos
$maxAttempts = 3;
$startHour = 8;
$endHour = 20;

// 1. BLOQUEO DE PROCESO
$lockFile = fopen(__DIR__ . '/queue.lock', 'c');
if (!flock($lockFile, LOCK_EX | LOCK_NB)) {
    log_worker("Otro proceso worker ya está en ejecución. Finalizando.");
    exit("Ya hay un worker corriendo.");
}

// 2. Validar ventana de horario humano
$hour = (int) date('H');
if ($hour < $startHour || $hour >= $endHour) {
    log_worker("Fuera de horario humano ($startHour - $endHour).");
    exit("Fuera de horario.");
}

log_worker("--- Iniciando ráfaga de envío atómica (v3) ---");

try {
    $workerId = uniqid('worker_');
    $conn->begin_transaction();

    // 3. RESERVA ATÓMICA (Paso 1: Identificar IDs disponibles)
    // NOTA PROFESIONAL: El LIMIT debe ir ANTES del FOR UPDATE en esta versión de MySQL.
    $sql_find = "SELECT id FROM WHATSAPP_QUEUE 
                 WHERE status IN ('pending', 'failed') 
                 AND attempts < ?
                 AND (scheduled_at IS NULL OR scheduled_at <= NOW())
                 ORDER BY priority ASC, created_at ASC
                 LIMIT ?
                 FOR UPDATE SKIP LOCKED";

    $stmt_find = $conn->prepare($sql_find);
    $stmt_find->bind_param("ii", $maxAttempts, $batchSize);
    $stmt_find->execute();
    $res_find = $stmt_find->get_result();

    $ids = [];
    while ($row = $res_find->fetch_assoc())
        $ids[] = $row['id'];
    $stmt_find->close();

    if (empty($ids)) {
        $conn->commit();
        log_worker("Nada pendiente para reservar.");
        exit("0 procesados.");
    }

    // 4. RESERVA ATÓMICA (Paso 2: Marcar como ocupados)
    $ids_str = implode(',', $ids);
    $conn->query("UPDATE WHATSAPP_QUEUE SET status = 'sending', worker_id = '$workerId', claimed_at = NOW() WHERE id IN ($ids_str)");
    $reservedCount = $conn->affected_rows;

    $conn->commit();

    log_worker("Reservados $reservedCount mensajes para el trabajador $workerId.");

    // 5. Procesamiento
    $sql_get = "SELECT q.*, a.cedula as user_cedula, a.whatsapp_opt_out 
                FROM WHATSAPP_QUEUE q
                LEFT JOIN ALMAS a ON 
                    LENGTH(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', '')) >= 10
                    AND (
                        REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', '')
                        OR REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = CONCAT('58', REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''))
                        OR (LEFT(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 1) = '0' 
                            AND REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = CONCAT('58', SUBSTRING(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 2)))
                        OR (LEFT(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 2) = '58' 
                            AND REPLACE(REPLACE(REPLACE(q.phone, '-', ''), ' ', ''), '+', '') = SUBSTRING(REPLACE(REPLACE(REPLACE(a.telefono, '-', ''), ' ', ''), '+', ''), 1, 12))
                    )
                WHERE q.worker_id = ? AND q.status = 'sending'";

    $stmt_get = $conn->prepare($sql_get);
    $stmt_get->bind_param("s", $workerId);
    $stmt_get->execute();
    $result = $stmt_get->get_result();

    $startTime = time();
    $processed = 0;

    $processed_ids = [];

    while ($msg = $result->fetch_assoc()) {
        // DETECTOR DE LÍMITE DE TIEMPO (9 minutos / 540 segundos)
        // Permite liberar la cola antes de que se dispare el siguiente Cron (cada 10 min)
        if (time() - $startTime > 540) {
            log_worker("Límite de tiempo de 9 minutos alcanzado. Deteniendo envíos de este lote para evitar solapamientos.");
            break;
        }

        $id = $msg['id'];

        if (isset($processed_ids[$id])) {
            continue; // Prevenir múltiples envíos si el JOIN de ALMAS devuelve duplicados
        }
        $processed_ids[$id] = true;

        $phone = $msg['phone'];
        $body = $msg['body'];
        $media = $msg['media_url'] ?? null;
        $cedula = $msg['user_cedula'] ?? null;
        $optOut = (int) ($msg['whatsapp_opt_out'] ?? 0);

        if ($optOut === 1) {
            log_worker("Opt-Out detectado para $phone. Saltando.");
            $conn->query("UPDATE WHATSAPP_QUEUE SET status = 'failed', error_message = 'Opt-Out' WHERE id = $id");
            continue;
        }

        log_worker("Enviando a $phone (ID:$id)...");

        $res = enviarMensajeWhatsApp($phone, $body, $media);

        if ($res['success']) {
            $conn->query("UPDATE WHATSAPP_QUEUE SET status = 'sent', last_attempt_at = NOW() WHERE id = $id");
            $processed++;
            log_worker("Éxito ID:$id");

            if ($cedula) {
                $stmt_log = $conn->prepare("INSERT INTO CORE_NOTIFICATION_LOGS (user_cedula, channel, alert_name, status) VALUES (?, 'whatsapp', 'Queue Auto', 'sent')");
                $stmt_log->bind_param("s", $cedula);
                $stmt_log->execute();
                $stmt_log->close();
            }

            if ($processed < $result->num_rows) {
                $delay = rand($minDelay, $maxDelay);
                log_worker("Esperando $delay segundos...");
                sleep($delay);
            }
        } else {
            $error = $conn->real_escape_string($res['message'] ?? 'Error desconocido');
            $newAttempts = $msg['attempts'] + 1;

            if ($newAttempts >= $maxAttempts && $cedula) {
                log_worker("FALLA PERMANENTE ID:$id. Fallback PUSH.");
                try {
                    $pushHelperPath = __DIR__ . '/../../../app/api/push/push_helper.php';
                    if (file_exists($pushHelperPath)) {
                        require_once $pushHelperPath;
                        if (function_exists('enviarPush')) {
                            enviarPush($cedula, "Aviso importante", $body);
                        }
                    } else {
                        log_worker("Alerta: push_helper.php no encontrado en $pushHelperPath");
                    }
                } catch (Exception $e) {
                    log_worker("Error ejecutando fallback PUSH: " . $e->getMessage());
                }
            }

            $conn->query("UPDATE WHATSAPP_QUEUE SET status = 'failed', attempts = $newAttempts, last_attempt_at = NOW(), error_message = '$error' WHERE id = $id");
            log_worker("FALLÓ ID:$id - Reintento: $newAttempts");
        }
    }

    log_worker("Ráfaga finalizada. Procesados: $processed");
    echo "Procesados: $processed.";

} catch (Exception $e) {
    if (isset($conn))
        $conn->rollback();
    log_worker("ERROR CRÍTICO: " . $e->getMessage());
    echo "Error: " . $e->getMessage();
} finally {
    // BLINDAJE: Liberar mensajes que quedaron reservados en estado 'sending' por este worker
    try {
        if (isset($conn) && isset($workerId)) {
            $conn->query("UPDATE WHATSAPP_QUEUE SET status = 'pending', worker_id = NULL WHERE worker_id = '$workerId' AND status = 'sending'");
        }
    } catch (Exception $ex) {
    }

    flock($lockFile, LOCK_UN);
    fclose($lockFile);
}
?>