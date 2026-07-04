<?php
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

$response = ['exists' => false, 'hacedor' => null];

if (isset($_GET['cedula']) && !empty($_GET['cedula'])) {
    $cedula = $_GET['cedula'];

    // Join with ALMAS to get nombre and apellido, then concatenate using Prepared Statements
    $sql = "SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) AS nombre_completo, A.telefono, A.sexo 
            FROM OBREROS O 
            JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ? AND O.activo = 1 AND O.hacedor = 1";
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $cedula);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $response['exists'] = true;
            $response['hacedor'] = $result->fetch_assoc();
        }
        $stmt->close();
    }
}

$conn->close();
echo json_encode($response);
?>