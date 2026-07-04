<?php
// app/api/cron_automatic_alerts.php

// Aumentar límites para procesos masivos
ini_set('memory_limit', '512M');
ini_set('max_execution_time', 300); // 5 minutos

// Configurar zona horaria
date_default_timezone_set('America/Caracas');

require_once __DIR__ . '/../../../includes/db_connection.php';

// Asegurarse de que la ruta a push_helper sea correcta.
if (file_exists(__DIR__ . '/push_helper.php')) {
    require_once __DIR__ . '/push_helper.php';
} else {
    echo json_encode(['success' => false, 'message' => 'Error: push_helper.php no encontrado.']);
    exit;
}

// Detectar si se ejecuta por CLI (Cron) o Web (Include)
$is_cli = (php_sapi_name() === 'cli');
// Verificar si hay un ID forzado (desde el panel de administración)
$forceId = isset($force_alert_id) ? intval($force_alert_id) : null;

// Obtener alertas activas
$sql = "SELECT * FROM AUTOMATIC_ALERTS_CONFIG WHERE is_active = 1";
if ($forceId) {
    $sql .= " AND id = $forceId";
}
$result = $conn->query($sql);

if ($is_cli) {
    echo "Iniciando chequeo de alertas automáticas (" . date('Y-m-d H:i:s') . ")...\n";
} else {
    echo "Ejecución manual iniciada...\n";
}

while ($alert = $result->fetch_assoc()) {
    $alertId = $alert['id'];
    $alertName = $alert['name'];
    $execTime = $alert['execution_time']; // Formato 09:00:00
    $lastRun = $alert['last_run'];

    // Si NO es forzado, aplicamos las reglas de tiempo
    if (!$forceId) {
        if ($lastRun && date('Y-m-d', strtotime($lastRun)) === date('Y-m-d')) {
            if ($is_cli) echo "[-] Alerta '$alertName' ya se ejecutó hoy. Saltando.\n";
            continue;
        }
        if (date('H:i:s') < $execTime) {
            if ($is_cli) echo "[-] Alerta '$alertName' programada para las $execTime. Aún es temprano.\n";
            continue;
        }
    }

    echo "[+] Ejecutando alerta: $alertName\n";

    // --- NUEVO: EJECUCIÓN BASADA EN SCRIPT_PATH (PRIORIDAD) ---
    // Si la alerta tiene un script asociado en la BD, lo ejecutamos.
    if (!empty($alert['script_path'])) {
        $scriptPath = __DIR__ . '/../../' . $alert['script_path'];
        
        if (file_exists($scriptPath)) {
            if ($is_cli) echo "    -> Ejecutando script externo: {$alert['script_path']}\n";
            
            // Capturar salida para logs limpios
            ob_start();
            include $scriptPath;
            $output = ob_get_clean();
            
            if ($is_cli) echo "    -> Resultado: " . strip_tags($output) . "\n";
            
            // Actualizar fecha y continuar al siguiente (saltar lógica hardcoded)
            $conn->query("UPDATE AUTOMATIC_ALERTS_CONFIG SET last_run = NOW() WHERE id = $alertId");
            continue; 
        } else {
            if ($is_cli) echo "    -> ERROR: Script no encontrado en $scriptPath\n";
        }
    }
    // ----------------------------------------------------------
    
    $countSent = 0;
    
    // --- CASO 1: ALERTA DE 30 DÍAS SIN CONTACTO ---
    // Se ejecuta si el nombre de la alerta contiene "30" o "contacto"
    if (stripos($alertName, '30') !== false || stripos($alertName, 'contacto') !== false) {
        $diasLimite = 30;
        $sqlObreros = "
            SELECT DISTINCT t.cedula, a.nombre 
            FROM (
                SELECT cedula_hacedor AS cedula FROM ETAPA_ALCANCE WHERE fecha_ultimo_contacto < DATE_SUB(NOW(), INTERVAL ? DAY)
                UNION
                SELECT cedula_acompanante AS cedula FROM ETAPA_ACOMPANAMIENTO WHERE fecha_ultimo_contacto < DATE_SUB(NOW(), INTERVAL ? DAY)
                UNION
                SELECT cedula_mentor AS cedula FROM ETAPA_FORMACION WHERE fecha_ultimo_contacto < DATE_SUB(NOW(), INTERVAL ? DAY)
            ) AS t
            JOIN OBREROS o ON t.cedula = o.cedula
            JOIN ALMAS a ON t.cedula = a.cedula
            WHERE o.activo = 1
        ";

        $stmt = $conn->prepare($sqlObreros);
        $stmt->bind_param("iii", $diasLimite, $diasLimite, $diasLimite);
        $stmt->execute();
        $resObreros = $stmt->get_result();

        while ($row = $resObreros->fetch_assoc()) {
            $cedula = $row['cedula'];
            $nombre = explode(' ', $row['nombre'])[0];
            
            $titulo = "¡Hola 👋🏻 $nombre!";
            $cuerpo = "Tienes personas sin contactar desde hace más de 30 días.";
            
            $resPush = sendPushNotification($conn, $cedula, $titulo, $cuerpo);
            
            if ($resPush['success']) {
                $countSent++;
                if ($is_cli) echo "    -> Enviado a $nombre (Contacto)\n";
            }
        }
        $stmt->close();
    }
    
    // --- CASO 2: ALERTA DE 7 DÍAS SIN CONEXIÓN (LOGIN) ---
    // Se ejecuta si el nombre contiene "7" o "conexión"
    elseif (stripos($alertName, '7') !== false || stripos($alertName, 'conexión') !== false || stripos($alertName, 'conexion') !== false) {
        $diasLimite = 7;
        // Busca obreros activos cuya última conexión (last_login) fue hace más de 7 días o nunca
        $sqlObreros = "
            SELECT o.cedula, a.nombre 
            FROM OBREROS o
            JOIN ALMAS a ON o.cedula = a.cedula
            WHERE o.activo = 1 
            AND (o.last_login IS NULL OR o.last_login < DATE_SUB(NOW(), INTERVAL ? DAY))
        ";

        $stmt = $conn->prepare($sqlObreros);
        $stmt->bind_param("i", $diasLimite);
        $stmt->execute();
        $resObreros = $stmt->get_result();

        while ($row = $resObreros->fetch_assoc()) {
            $cedula = $row['cedula'];
            $nombre = explode(' ', $row['nombre'])[0];
            
            // MENSAJE PARA 7 DÍAS SIN CONEXIÓN
            $titulo = "¡Te extrañamos $nombre!";
            $cuerpo = "Hace más de 7 días que no ingresas a la App. ¡Entra para ver las novedades!";
            
            $resPush = sendPushNotification($conn, $cedula, $titulo, $cuerpo);
            
            if ($resPush['success']) {
                $countSent++;
                if ($is_cli) echo "    -> Enviado a $nombre (Sin Conexión)\n";
            }
        }
        $stmt->close();
    }
    
    // --- CASO 3: ALERTA DE CUMPLEAÑOS ---
    // Se ejecuta si el nombre contiene "cumple" o "birthday"
    elseif (stripos($alertName, 'cumple') !== false || stripos($alertName, 'birthday') !== false) {
        $todayMMDD = date('m-d');
        $sqlCumples = "
            SELECT DISTINCT t.cedula_responsable, a.nombre, a.apellido
            FROM (
                SELECT alma_id, cedula_hacedor AS cedula_responsable FROM ETAPA_ALCANCE WHERE cedula_hacedor IS NOT NULL AND cedula_hacedor != 0
                UNION
                SELECT alma_id, cedula_acompanante AS cedula_responsable FROM ETAPA_ACOMPANAMIENTO WHERE cedula_acompanante IS NOT NULL AND cedula_acompanante != 0
                UNION
                SELECT alma_id, cedula_mentor AS cedula_responsable FROM ETAPA_FORMACION WHERE cedula_mentor IS NOT NULL AND cedula_mentor != 0
            ) AS t
            JOIN ALMAS a ON t.alma_id = a.alma_id
            JOIN OBREROS o ON t.cedula_responsable = o.cedula
            WHERE o.activo = 1
            AND DATE_FORMAT(a.fecha_nacimiento, '%m-%d') = '$todayMMDD'
        ";

        $resCumples = $conn->query($sqlCumples);

        if ($resCumples) {
            while ($row = $resCumples->fetch_assoc()) {
                $cedula = $row['cedula_responsable'];
                $nombreAlma = $row['nombre'] . ' ' . $row['apellido'];
                
                $titulo = "¡Hoy hay fiesta! 🎂";
                $cuerpo = "Hoy es el cumpleaños de $nombreAlma. ¡No olvides felicitarlo!";
                
                $resPush = sendPushNotification($conn, $cedula, $titulo, $cuerpo);
                
                if ($resPush['success']) {
                    $countSent++;
                    if ($is_cli) echo "    -> Enviado a $cedula por cumpleaños de $nombreAlma\n";
                }
            }
        }
    }
    
    // Actualizar fecha de última ejecución
    $conn->query("UPDATE AUTOMATIC_ALERTS_CONFIG SET last_run = NOW() WHERE id = $alertId");
    
    echo "    -> Total enviados: $countSent\n";
}

if ($is_cli) {
    echo "Proceso finalizado.\n";
    $conn->close();
}
?>