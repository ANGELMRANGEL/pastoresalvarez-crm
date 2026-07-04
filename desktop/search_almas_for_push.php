<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

header('Content-Type: application/json');

$term = $_GET['term'] ?? '';
$response = ['status' => 'error', 'data' => []];

if (strlen($term) < 2) {
    echo json_encode($response);
    exit;
}

try {
    // Busca obreros activos para asegurar que puedan recibir la notificación
    $sql = "SELECT a.cedula, a.telefono, CONCAT(SUBSTRING_INDEX(a.nombre, ' ', 1), ' ', SUBSTRING_INDEX(a.apellido, ' ', 1)) as nombre_completo
            FROM ALMAS a
            INNER JOIN OBREROS o ON a.cedula = o.cedula
            WHERE (a.nombre LIKE ? OR a.apellido LIKE ? OR a.cedula LIKE ?) AND a.cedula IS NOT NULL AND a.cedula != '' AND o.activo = 1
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