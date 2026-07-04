<?php
require_once __DIR__ . '/../includes/db_connection.php';
header('Content-Type: text/plain; charset=utf-8');

try {
    // 1. Obtener la definición de la vista desde INFORMATION_SCHEMA (funciona incluso si la vista es inválida)
    $stmt = $conn->prepare("SELECT VIEW_DEFINITION, CHARACTER_SET_CLIENT, COLLATION_CONNECTION 
                            FROM INFORMATION_SCHEMA.VIEWS 
                            WHERE TABLE_NAME = 'V_ALMAS_CON_COORDENADAS' AND TABLE_SCHEMA = DATABASE()");
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $view_def = $row['VIEW_DEFINITION'];
        echo "Definición original de la vista encontrada:\n\n";
        echo $view_def . "\n\n";
        exit;
    } else {
        echo "No se encontró la definición de la vista V_ALMAS_CON_COORDENADAS en INFORMATION_SCHEMA.\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

$conn->close();
?>
