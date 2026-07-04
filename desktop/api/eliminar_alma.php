<?php
header('Content-Type: application/json');
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

$response = ['status' => 'error', 'message' => 'Petición inválida.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['alma_id']) || !filter_var($_POST['alma_id'], FILTER_VALIDATE_INT)) {
        $response['message'] = 'ID de alma inválido o no proporcionado.';
        echo json_encode($response);
        exit;
    }

    $alma_id = (int)$_POST['alma_id'];

    // Iniciar transacción
    $conn->begin_transaction();

    try {
        // 1. Eliminar de ETAPA_FORMACION
        $stmt_formacion = $conn->prepare("DELETE FROM ETAPA_FORMACION WHERE alma_id = ?");
        $stmt_formacion->bind_param("i", $alma_id);
        $stmt_formacion->execute();
        $stmt_formacion->close();

        // 2. Eliminar de ETAPA_ACOMPANAMIENTO
        $stmt_acompanamiento = $conn->prepare("DELETE FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ?");
        $stmt_acompanamiento->bind_param("i", $alma_id);
        $stmt_acompanamiento->execute();
        $stmt_acompanamiento->close();

        // 3. Eliminar de ETAPA_ALCANCE
        $stmt_alcance = $conn->prepare("DELETE FROM ETAPA_ALCANCE WHERE alma_id = ?");
        $stmt_alcance->bind_param("i", $alma_id);
        $stmt_alcance->execute();
        $stmt_alcance->close();

        // 4. Eliminar de ALMAS
        $stmt_almas = $conn->prepare("DELETE FROM ALMAS WHERE alma_id = ?");
        $stmt_almas->bind_param("i", $alma_id);
        $stmt_almas->execute();
        
        if ($stmt_almas->affected_rows > 0) {
            $conn->commit();
            $response['status'] = 'success';
            $response['message'] = 'Registro eliminado exitosamente.';
        } else {
            $conn->rollback();
            $response['message'] = 'No se encontró el registro de alma para eliminar o ya fue eliminado.';
        }
        $stmt_almas->close();

    } catch (Exception $e) {
        $conn->rollback();
        $response['message'] = "Error en la transacción: " . $e->getMessage();
    }

} else {
    $response['message'] = 'Método no permitido.';
}

if (isset($conn)) {
    $conn->close();
}

echo json_encode($response);
?>