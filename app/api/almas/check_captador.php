<?php
header('Content-Type: application/json');
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../../../includes/db_connection.php';

$response = ['exists' => false, 'captador' => null];

if (isset($_GET['cedula']) && !empty($_GET['cedula'])) {
    $cedula = $_GET['cedula'];

    // Query ALMAS using Prepared Statements
    $sql = "SELECT cedula, CONCAT(SUBSTRING_INDEX(nombre, ' ', 1), ' ', SUBSTRING_INDEX(apellido, ' ', 1)) AS nombre_completo, telefono 
            FROM ALMAS 
            WHERE cedula = ?";
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $cedula);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $response['exists'] = true;
            $response['captador'] = $result->fetch_assoc();
        }
        $stmt->close();
    }
}

$conn->close();
echo json_encode($response);
?>
