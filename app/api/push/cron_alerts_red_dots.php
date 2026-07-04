<?php
// app/api/cron_alerts_red_dots.php

// Evitar iniciar sesión o enviar cabeceras si ya se hizo (cuando se incluye desde otro script)
if (!headers_sent()) {
    header('Content-Type: application/json');
}

// Incluir conexión y helper de notificaciones
require_once __DIR__ . '/../../../includes/db_connection.php';

// Asegurarse de que la ruta a push_helper sea correcta.
if (file_exists(__DIR__ . '/push_helper.php')) {
    require_once __DIR__ . '/push_helper.php';
} else {
    echo json_encode(['success' => false, 'message' => 'Error: push_helper.php no encontrado.']);
    return; // Usamos return para no detener el cron general
}

// Configurar zona horaria
date_default_timezone_set('America/Caracas');

// --- Función Auxiliar para contar puntos rojos (DEFINIDA AL INICIO) ---
if (!function_exists('countRedDotsForEtapa')) {
    function countRedDotsForEtapa($conn, $cedula, $etapa) {
        $count = 0;
        $today = new DateTime();
        $today->setTime(0, 0, 0);

        // Configuración por etapa
        $config = [];
        switch ($etapa) {
            case 'alcance':
                $config = ['table' => 'ETAPA_ALCANCE', 'col_obrero' => 'cedula_hacedor', 'col_status_id' => 'estatus_alcance_id', 'table_status' => 'ESTATUS_DE_ALCANCE', 'col_fecha_estatus' => 'fecha_ultimo_estatus_alcance', 'col_fecha_contacto' => 'fecha_ultimo_contacto', 'exclude_status' => ["'alcanzado'", "'no alcanzado'"], 'blue_dot_status' => ['contactandolo', 'por contactar']];
                break;
            case 'acompanamiento':
                $config = ['table' => 'ETAPA_ACOMPANAMIENTO', 'col_obrero' => 'cedula_acompanante', 'col_status_id' => 'estatus_acompanamiento_id', 'table_status' => 'ESTATUS_DE_ACOMPANAMIENTO', 'col_fecha_estatus' => 'fecha_ultimo_estatus_acompanamiento', 'col_fecha_contacto' => 'fecha_ultimo_contacto', 'exclude_status' => ["'ganado'", "'desistió'"], 'extra_where' => "AND et.estatus_acompanamiento_id != 7"];
                break;
            case 'formacion':
                $config = ['table' => 'ETAPA_FORMACION', 'col_obrero' => 'cedula_mentor', 'col_status_id' => 'estatus_formacion_id', 'table_status' => 'ESTATUS_DE_FORMACION', 'col_fecha_estatus' => 'fecha_ultimo_estatus_formacion', 'col_fecha_contacto' => 'fecha_ultimo_contacto', 'exclude_status' => ["'rescate'", "'desistió'"], 'extra_where' => "AND et.estatus_formacion_id != 7"];
                break;
            default: return 0;
        }

        $sql = "SELECT s.estatus, et.{$config['col_fecha_estatus']} as fecha_estatus, et.{$config['col_fecha_contacto']} as fecha_contacto FROM {$config['table']} et LEFT JOIN {$config['table_status']} s ON et.{$config['col_status_id']} = s.id WHERE et.{$config['col_obrero']} = '$cedula'";
        if (!empty($config['exclude_status'])) $sql .= " AND LOWER(COALESCE(s.estatus, '')) NOT IN (" . implode(',', $config['exclude_status']) . ")";
        if (isset($config['extra_where'])) $sql .= " " . $config['extra_where'];

        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $estatus = strtolower($row['estatus'] ?? '');
                $f_estatus = $row['fecha_estatus'];
                $f_contacto = $row['fecha_contacto'];

                if ($etapa === 'alcance' && (empty($f_contacto) || $f_contacto == '0000-00-00') && in_array($estatus, $config['blue_dot_status'])) continue;

                $dates = [];
                if (!empty($f_estatus) && $f_estatus != '0000-00-00') $dates[] = $f_estatus;
                if (!empty($f_contacto) && $f_contacto != '0000-00-00') $dates[] = $f_contacto;

                if (empty($dates)) { $count++; } 
                else { $dDate = new DateTime(max($dates)); $dDate->setTime(0,0,0); if ($dDate <= $today && $today->diff($dDate)->days >= 30) $count++; }
            }
        }
        return $count;
    }
}

$stats = [
    'processed' => 0,
    'sent' => 0,
    'errors' => 0
];

// 1. Obtener todos los obreros activos
// La tabla OBREROS no tiene 'nombre_completo'. Se debe obtener de la tabla ALMAS.
$sql_obreros = "SELECT o.cedula, CONCAT(a.nombre, ' ', a.apellido) as nombre_completo 
                FROM OBREROS o 
                JOIN ALMAS a ON o.cedula = a.cedula 
                WHERE o.activo = 1";
$res_obreros = $conn->query($sql_obreros);

if (!$res_obreros) {
    echo json_encode(['success' => false, 'message' => 'Error al consultar obreros: ' . $conn->error]);
    return; // Usamos return para no detener el cron general
}

while ($obrero = $res_obreros->fetch_assoc()) {
    $cedula = $obrero['cedula'];
    $nombre = $obrero['nombre_completo'];
    $stats['processed']++;
    
    $red_dots = 0;
    
    // 2. Calcular puntos rojos por etapa
    $red_dots += countRedDotsForEtapa($conn, $cedula, 'alcance');
    $red_dots += countRedDotsForEtapa($conn, $cedula, 'acompanamiento');
    $red_dots += countRedDotsForEtapa($conn, $cedula, 'formacion');

    // 3. Enviar notificación si hay puntos rojos
    if ($red_dots > 0) {
        $title = "⚠️ Alerta de Seguimiento";
        $message = "Hola {$nombre}, tienes {$red_dots} personas en alerta roja (30+ días sin contacto). Por favor actualiza su seguimiento.";
        
        // Usar la función del helper
        $push_result = sendPushNotification($conn, $cedula, $title, $message);
        
        if ($push_result['success']) {
            $stats['sent']++;
        } else {
            $stats['errors']++;
        }
    }
}

echo json_encode([
    'success' => true, 
    'message' => "Ejecución finalizada. Procesados: {$stats['processed']}, Enviados: {$stats['sent']}, Errores: {$stats['errors']}"
]);