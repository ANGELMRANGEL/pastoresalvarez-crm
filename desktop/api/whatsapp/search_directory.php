<?php
// api/whatsapp/search_directory.php
require_once '../../../includes/db_connection.php';
header('Content-Type: application/json');

$term = $_GET['q'] ?? $_GET['term'] ?? '';

if (strlen($term) < 2) {
    echo json_encode(['success' => true, 'results' => []]);
    exit;
}

try {
    // Buscar en ALMAS (Directorio)
    $sql = "SELECT a.cedula, a.telefono as phone, TRIM(a.nombre) as nombre, TRIM(a.apellido) as apellido, 
                   TRIM(CONCAT(TRIM(a.nombre), ' ', TRIM(a.apellido))) as full_name
            FROM ALMAS a
            WHERE (a.nombre LIKE ? OR a.apellido LIKE ? OR a.cedula LIKE ? OR a.telefono LIKE ?)
            AND a.telefono IS NOT NULL AND a.telefono != ''
            LIMIT 20";
            
    $stmt = $conn->prepare($sql);
    $like = "%$term%";
    $stmt->bind_param("ssss", $like, $like, $like, $like);
    $stmt->execute();
    $res = $stmt->get_result();
    
    $results = [];
    while ($row = $res->fetch_assoc()) {
        $results[] = $row;
    }
    
    echo json_encode(['success' => true, 'results' => $results]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
