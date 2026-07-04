<?php
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Invalid request.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $column = filter_input(INPUT_POST, 'column', FILTER_SANITIZE_STRING);
    $value = filter_input(INPUT_POST, 'value', FILTER_SANITIZE_STRING);

    if ($id === false || $column === null || $value === null) {
        $response['message'] = 'Missing or invalid parameters.';
        echo json_encode($response);
        exit;
    }

    // Define allowed columns to prevent SQL injection
    $allowed_columns = ['cedula', 'nombre', 'apellido', 'telefono', 'peticion_oracion', 'captador', 'red_pastoral', 'nombre_invito', 'telefono_invito', 'sexo', 'rango_edad_id', 'via_de_llegada', 'hacedor_cedula'];

    if (!in_array($column, $allowed_columns)) {
        $response['message'] = 'Invalid column name: ' . $column;
        error_log("Invalid column for update_cell_pasar_alcance: " . $column);
        echo json_encode($response);
        exit;
    }

    try {
        $stmt = $conn->prepare("UPDATE TOMADEDATOS SET " . $column . " = ? WHERE id = ?");
        $stmt->bind_param("si", $value, $id);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $response['status'] = 'success';
                $response['message'] = 'Cell updated successfully.';
            } else {
                $response['message'] = 'No rows affected. Record might not exist or value is the same.';
            }
        } else {
            $response['message'] = 'Database error: ' . $stmt->error;
        }
        $stmt->close();
    } catch (Exception $e) {
        $response['message'] = 'Exception: ' . $e->getMessage();
    }
}

$conn->close();
echo json_encode($response);
?>