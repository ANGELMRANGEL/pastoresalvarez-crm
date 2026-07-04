<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'No se proporcionó una consulta.'];
$query = $_GET['q'] ?? '';

if (strlen($query) < 2) {
    // Si la consulta es muy corta, devolvemos un array vacío para no sobrecargar la BD.
    echo json_encode(['success' => true, 'data' => []]);
    exit;
}

try {
    // Busca almas que están en la etapa de formación pero que NO existen aún en la tabla OBREROS.
    $sql = "
        SELECT 
            a.cedula, 
            a.nombre, 
            a.apellido, 
            a.telefono, 
            a.sexo 
        FROM ALMAS a
        INNER JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
        LEFT JOIN OBREROS o ON a.cedula = o.cedula
        WHERE 
            o.cedula IS NULL 
        AND 
            (CONCAT(a.nombre, ' ', a.apellido) LIKE ? OR a.cedula LIKE ?)
        LIMIT 10
    ";
    
    $stmt = $conn->prepare($sql);
    $searchTerm = "%{$query}%";
    $stmt->bind_param("ss", $searchTerm, $searchTerm);
    $stmt->execute();
    $result = $stmt->get_result();
    $candidates = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    
    $response = ['success' => true, 'data' => $candidates];

} catch (Exception $e) {
    http_response_code(500);
    $response = ['success' => false, 'message' => 'Error del servidor: ' . $e->getMessage()];
}

$conn->close();
echo json_encode($response);
?>