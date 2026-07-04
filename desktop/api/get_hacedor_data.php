<?php
header('Content-Type: application/json');

require_once '../../includes/db_connection.php';

$response = ['success' => false, 'message' => '', 'data' => null];

if (isset($_GET['cedula'])) {
    $cedula = $_GET['cedula'];

    // La conexión $conn ya está disponible gracias a require_once '../../includes/db_connection.php'

    $stmt = $conn->prepare("SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo, A.telefono FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ? AND O.activo = 1");
    $stmt->bind_param("s", $cedula);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $response['success'] = true;
        $response['data'] = $row;
    } else {
        $response['message'] = "Hacedor no encontrado o inactivo.";
    }

    $stmt->close();
    $conn->close();
} else {
    $response['message'] = "Cédula no proporcionada.";
}

echo json_encode($response);
?>