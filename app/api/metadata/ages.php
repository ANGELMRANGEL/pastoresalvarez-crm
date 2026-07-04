<?php
// Configuración de cabeceras
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); 

// Incluye tu archivo de conexión a la base de datos.
// Se asume que este archivo define la variable global $conn (objeto mysqli)
require_once '../../../includes/db_connection.php';

// === 1. Verificación de la conexión ===
// Usamos la variable $conn que viene del archivo incluido.
if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    // Nota: El error de conexión real vendría de db_connection.php, pero lo mostramos aquí si falla.
    echo json_encode(['success' => false, 'message' => 'Error de conexión a la BD: ' . ($conn->connect_error ?? 'Conexión no inicializada')]);
    exit;
}

// === 2. Consulta para obtener los rangos de edad ===
// Si esta consulta falla, es un error de SQL (tabla/columna mal escritos)
$sql = "SELECT rango FROM RANGO_EDAD ORDER BY id ASC"; 

$result = $conn->query($sql);
$rangos = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        // Asegúrate de usar 'rango' (el nombre de la columna)
        $rangos[] = $row['rango']; 
    }
    // Éxito: Devuelve el array de rangos
    echo json_encode(['success' => true, 'data' => $rangos]);
} else {
    // Si falla la consulta SQL (debería ser la última posibilidad de error 500)
    error_log("SQL Error en get_rangos_edad.php: " . $conn->error . " Query: " . $sql);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error de consulta SQL. Verifique la tabla RANGO_EDAD.']);
}

$conn->close();
// Ya no necesitamos la función getDBConnection() definida localmente.
?>