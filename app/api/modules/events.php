<?php
session_start(); // Inicia o reanuda la sesión.
header('Content-Type: application/json'); // La respuesta será en formato JSON.

// --- INICIO DE LA LÓGICA DE SESIÓN CORREGIDA ---
// Se verifica que exista la variable de sesión 'user_rol', creada al iniciar sesión.
// Esta es la misma lógica usada en procesar_seguimiento.php y es suficiente aquí.
if (!isset($_SESSION['user_rol'])) {
    http_response_code(401); // Código de error "No Autorizado".
    // Termina la ejecución y envía un mensaje de error claro.
    // Añadimos log para depuración
    error_log("ERROR: get_upcoming_events.php - Acceso no autorizado. user_rol no establecido."); 
    die(json_encode(["error" => "Acceso no autorizado. Por favor, inicie sesión."]));
}
// --- FIN DE LA LÓGICA DE SESIÓN CORREGIDA ---

require_once '../../../includes/db_connection.php'; // Incluye la conexión a la base de datos.

// --- Activación de logs para depuración (opcional pero útil) ---
ini_set('display_errors', 0); 
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_error_events.log'); 
// --- Fin activación de logs ---


try {
    // Obtiene la fecha actual para filtrar solo eventos futuros.
    // Usar zona horaria correcta si es necesario, ej: date_default_timezone_set('America/Caracas');
    date_default_timezone_set('America/Caracas');
    $current_date = date('Y-m-d');
    $current_time = date('H:i:s');
    $limit_date = date('Y-m-d', strtotime('+1 year')); // Límite de seguridad para la API
    error_log("INFO: get_upcoming_events.php - Buscando eventos desde: " . $current_date . " " . $current_time); // Log

    // Prepara la consulta para obtener los eventos del calendario.
    // Asegúrate que la conexión $conn es mysqli
    // Filtra eventos pasados (ayer) y eventos de hoy que ya pasaron (por hora), manteniendo los de '00:00:00' (todo el día)
    $stmt = $conn->prepare("SELECT id, nombre_actividad, dia, hora, lugar, convocados FROM CALENDARIO WHERE (dia > ? OR (dia = ? AND (hora = '00:00:00' OR hora >= ?))) AND dia <= ? ORDER BY dia ASC, hora ASC");
    if (!$stmt) {
         throw new Exception("Error al preparar la consulta: " . $conn->error);
    }
    
    $stmt->bind_param("ssss", $current_date, $current_date, $current_time, $limit_date);
    
    if (!$stmt->execute()) {
        throw new Exception("Error al ejecutar la consulta: " . $stmt->error);
    }
    
    $result = $stmt->get_result();

    $events = [];
    while ($row = $result->fetch_assoc()) {
        // Formatea los datos para que coincidan con lo que espera el frontend.
        // Asegura que la hora tenga el formato correcto para el frontend
        $formatted_time = ($row['hora'] === null || $row['hora'] === '00:00:00') ? '' : substr($row['hora'], 0, 5);
        $events[] = [
            'id' => $row['id'], // Añadir ID por si acaso se necesita
            'title' => $row['nombre_actividad'],
            // Construye la fecha/hora en un formato que JS pueda parsear mejor
            'date' => $row['dia'] . ($formatted_time ? 'T' . $formatted_time : ''), // Formato YYYY-MM-DDTHH:mm
            'description' => 'Lugar: ' . ($row['lugar'] ?? 'N/D') . ', Convocados: ' . ($row['convocados'] ?? 'N/D') 
        ];
    }

    $stmt->close();
    $conn->close();

    error_log("INFO: get_upcoming_events.php - Eventos encontrados: " . count($events)); // Log

    // Envía el array de eventos como respuesta.
    echo json_encode($events);

} catch (Exception $e) {
    http_response_code(500); // Error interno del servidor.
    error_log("FATAL: get_upcoming_events.php - Excepción: " . $e->getMessage()); // Log del error
    echo json_encode(['status' => 'error', 'message' => "Error al obtener eventos: " . $e->getMessage()]);
}
?>