<?php
// desktop/api/whatsapp/cron_whatsapp_mayordomo_critical.php
// Script Profesional para alertas críticas.

date_default_timezone_set('America/Caracas');
ini_set('max_execution_time', 600); 

require_once __DIR__ . '/../../../includes/db_connection.php';

$logFile = __DIR__ . '/whatsapp_mayordomo_critical.log';
function log_critico($msg) {
    global $logFile;
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] " . $msg . PHP_EOL, FILE_APPEND);
}

log_critico("--- Iniciando Escaneo Crítico (Profesional) ---");

$lockFile = fopen(__DIR__ . '/critical_scan.lock', 'c');
if (!flock($lockFile, LOCK_EX | LOCK_NB)) {
    log_critico("Otro escaneo crítico ya está en ejecución. Abortando.");
    exit("Ya hay un escaneo en curso.");
}

try {
    $today = date('Y-m-d');
    
    // 1. Territorios críticos (Calculado según lógica de seguimiento.php)
    // Rojo: > 29 días o nunca contactado
    // Verde: <= 15 días
    // Excluyendo estatus finales
    $exclusions = [
        'alcance' => [4, 5],
        'acompanamiento' => [5, 6, 7],
        'formacion' => [6, 7]
    ];

    $sql_stats = "
        SELECT 
            t.id_territorio as territorio_id,
            t.territorio as territorio_nombre,
            t.mayordomo_id,
            SUM(CASE WHEN last_activity = '1970-01-01' OR DATEDIFF(CURRENT_DATE, last_activity) > 29 THEN 1 ELSE 0 END) as rojos,
            SUM(CASE WHEN last_activity != '1970-01-01' AND DATEDIFF(CURRENT_DATE, last_activity) <= 15 THEN 1 ELSE 0 END) as verdes
        FROM (
            SELECT o.territorio_id, GREATEST(COALESCE(ea.fecha_ultimo_estatus_alcance, '1970-01-01'), COALESCE(ea.fecha_ultimo_contacto, '1970-01-01')) as last_activity
            FROM ETAPA_ALCANCE ea
            JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
            WHERE o.activo = 1 AND (ea.estatus_alcance_id NOT IN (" . implode(',', $exclusions['alcance']) . ") OR ea.estatus_alcance_id IS NULL)
            
            UNION ALL
            
            SELECT o.territorio_id, GREATEST(COALESCE(eac.fecha_ultimo_estatus_acompanamiento, '1970-01-01'), COALESCE(eac.fecha_ultimo_contacto, '1970-01-01')) as last_activity
            FROM ETAPA_ACOMPANAMIENTO eac
            JOIN OBREROS o ON eac.cedula_acompanante = o.cedula
            WHERE o.activo = 1 AND (eac.estatus_acompanamiento_id NOT IN (" . implode(',', $exclusions['acompanamiento']) . ") OR eac.estatus_acompanamiento_id IS NULL)
            
            UNION ALL
            
            SELECT o.territorio_id, GREATEST(COALESCE(ef.fecha_ultimo_estatus_formacion, '1970-01-01'), COALESCE(ef.fecha_ultimo_contacto, '1970-01-01')) as last_activity
            FROM ETAPA_FORMACION ef
            JOIN OBREROS o ON ef.cedula_mentor = o.cedula
            WHERE o.activo = 1 AND (ef.estatus_formacion_id NOT IN (" . implode(',', $exclusions['formacion']) . ") OR ef.estatus_formacion_id IS NULL)
        ) as combined
        JOIN TERRITORIOS t ON combined.territorio_id = t.id_territorio
        GROUP BY combined.territorio_id
        HAVING rojos > verdes
    ";
    
    $res_stats = $conn->query($sql_stats);
    if (!$res_stats) throw new Exception("Error en SQL Stats: " . $conn->error);
    
    $territorios_criticos = [];
    while($row = $res_stats->fetch_assoc()) $territorios_criticos[] = $row;

    if (empty($territorios_criticos)) {
        log_critico("Sin territorios críticos.");
        exit("0 alertas.");
    }

    $res_temp = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'mayordomo_critical' LIMIT 1");
    $template = $res_temp->fetch_assoc()['content'];
    $slug = 'mayordomo_critical';

    $stmt_q = $conn->prepare("INSERT IGNORE INTO WHATSAPP_QUEUE (template_slug, phone, body, priority, fingerprint) VALUES (?, ?, ?, 1, ?)");
    $alertas_nuevas = 0;
    $alertas_duplicadas = 0;

    foreach ($territorios_criticos as $terr) {
        $terr_id = $terr['territorio_id'];
        $mayordomo_cedula = $terr['mayordomo_id'];
        
        // Buscar al Mayordomo y su teléfono
        $sql_mayordomo = "SELECT nombre, telefono FROM ALMAS WHERE cedula = ? LIMIT 1";
        $stmt_m = $conn->prepare($sql_mayordomo);
        $stmt_m->bind_param("s", $mayordomo_cedula);
        $stmt_m->execute();
        $res_m = $stmt_m->get_result();

        if ($coord = $res_m->fetch_assoc()) {
            if ($coord['telefono']) {
                $msg = str_replace(
                    ['{coordinador}', '{territorio}', '{rojos}', '{verdes}'],
                    [$coord['nombre'], $terr['territorio_nombre'], $terr['rojos'], $terr['verdes']],
                    $template
                );
                
                // Fingerprint incluye territorio_id para permitir alertas de diferentes territorios al mismo coordinador
                $fingerprint = hash('sha256', $coord['telefono'] . $slug . $terr_id . $today);
                
                $stmt_q->bind_param("ssss", $slug, $coord['telefono'], $msg, $fingerprint);
                $stmt_q->execute();
                
                if ($stmt_q->affected_rows > 0) {
                    log_critico("Alerta encolada para {$coord['nombre']} ({$terr['territorio_nombre']}): R:{$terr['rojos']} V:{$terr['verdes']}");
                    $alertas_nuevas++;
                } else {
                    $alertas_duplicadas++;
                }
            }
        }
    }

    log_critico("Finalizado. Nuevas: $alertas_nuevas. Saltadas: $alertas_duplicadas.");
    echo "Nuevas: $alertas_nuevas.";

} catch (Exception $e) {
    log_critico("ERROR: " . $e->getMessage());
    echo "Error: " . $e->getMessage();
} finally {
    if (isset($lockFile)) {
        flock($lockFile, LOCK_UN);
        fclose($lockFile);
    }
}
?>
