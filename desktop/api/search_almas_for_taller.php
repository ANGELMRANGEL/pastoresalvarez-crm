<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$term = $_GET['term'] ?? '';
$response = ['status' => 'error', 'data' => []];

if (strlen($term) < 2) {
    echo json_encode($response);
    exit;
}

try {
    // Busca en ALMAS que NO estén ya en la lista de martes.
    $sql = "SELECT a.alma_id, a.cedula, CONCAT(a.nombre, ' ', a.apellido) as nombre_completo
            FROM ALMAS a
            WHERE (a.nombre LIKE ? OR a.apellido LIKE ? OR a.cedula LIKE ?) 
            AND (a.martes IS NULL OR a.martes = 0)
            AND a.cedula IS NOT NULL AND a.cedula != ''
            LIMIT 10";
    $stmt = $conn->prepare($sql);
    $like = "%$term%";
    $stmt->bind_param("sss", $like, $like, $like);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
    $response = ['status' => 'success', 'data' => $data];

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
$conn->close();
?>