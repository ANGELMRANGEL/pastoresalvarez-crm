<?php
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if (isset($_GET['cedula'])) {
    $cedula = $_GET['cedula'];

    // Prepare SQL to get data from ALMAS table
    // Assuming 'alma_id' is the primary key and 'cedula' is unique or the one we want to search by
    $sql = "SELECT nombre, apellido, cedula, telefono, sexo, rango_edad_id, sector FROM ALMAS WHERE cedula = ?";
    
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $cedula);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $alma_data = $result->fetch_assoc();

            // Fetch rango_edad from RANGO_EDAD table
            $rango_edad_id = $alma_data['rango_edad_id'];
            $sql_rango = "SELECT rango FROM RANGO_EDAD WHERE id = ?";
            $stmt_rango = $conn->prepare($sql_rango);
            if ($stmt_rango) {
                $stmt_rango->bind_param("i", $rango_edad_id);
                $stmt_rango->execute();
                $result_rango = $stmt_rango->get_result();
                $rango_data = $result_rango->fetch_assoc();
                $alma_data['edad_referencial'] = $rango_data['rango'] ?? 'N/A';
                $stmt_rango->close();
            } else {
                $alma_data['edad_referencial'] = 'N/A';
            }
            
            unset($alma_data['rango_edad_id']); // Remove the ID, keep the name

            $response['success'] = true;
            $response['alma'] = $alma_data;
        } else {
            $response['message'] = 'Alma no encontrada.';
        }
        $stmt->close();
    } else {
        $response['message'] = 'Error en la preparación de la consulta: ' . $conn->error;
    }
} else {
    $response['message'] = 'Cédula no proporcionada.';
}

$conn->close();
echo json_encode($response);
?>