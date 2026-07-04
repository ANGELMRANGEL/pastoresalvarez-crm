<?php
require_once '../../includes/db_connection.php';
header('Content-Type: application/json');

$cedula = $_GET['cedula'] ?? '';

if (empty($cedula)) {
    echo json_encode(['success' => false]);
    exit;
}

// Buscar en la tabla ALMAS
$stmt = $conn->prepare("SELECT nombre, apellido, telefono FROM ALMAS WHERE cedula = ? LIMIT 1");
if ($stmt) {
    $stmt->bind_param("s", $cedula);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        // Lógica para formateo inteligente del nombre
        $nombre = trim($row['nombre']);
        $apellido = trim($row['apellido']);

        // 1. Tomar el primer nombre
        $primer_nombre = explode(' ', $nombre)[0];

        // 2. Lógica inteligente para el apellido
        $apellido_parts = explode(' ', $apellido);
        $primer_apellido = $apellido_parts[0] ?? '';
        $apellido_formateado = $primer_apellido;

        if (count($apellido_parts) > 1 && strlen($primer_apellido) <= 3) {
            $apellido_formateado = $primer_apellido . ' ' . $apellido_parts[1];
        }

        echo json_encode([
            'success' => true,
            // Se combinan las partes, eliminando espacios extra si el apellido estuviera vacío.
            'nombre_completo' => trim($primer_nombre . ' ' . $apellido_formateado),
            'telefono' => $row['telefono'] ?? ''
        ]);
    } else {
        echo json_encode(['success' => false]);
    }
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'Error de base de datos']);
}
$conn->close();
?>