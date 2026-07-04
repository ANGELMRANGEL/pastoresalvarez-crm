<?php
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $apellido_familia = $_POST['apellido_familia'] ?? '';
    $representante_nombre = $_POST['representante_nombre'] ?? '';
    $representante_cedula = $_POST['representante_cedula'] ?? '';
    $representante_telefono = $_POST['representante_telefono'] ?? '';
    $latitud = $_POST['latitud'] ?? null;
    $longitud = $_POST['longitud'] ?? null;

    $territorio_id = $_POST['territorio_id'] ?? null;

    if (empty($apellido_familia) || empty($representante_nombre)) {
        echo json_encode(['success' => false, 'message' => 'Faltan campos obligatorios.']);
        exit;
    }

    try {
        // Validar si ya existe un registro familiar para esta cédula
        $sql_check = "SELECT id FROM LAMPARAS WHERE representante_cedula = ? AND es_familiar = 1 LIMIT 1";
        $stmt_check = $conn->prepare($sql_check);
        $stmt_check->bind_param("s", $representante_cedula);
        $stmt_check->execute();
        if ($stmt_check->get_result()->fetch_assoc()) {
            echo json_encode(['success' => false, 'message' => 'Esta cédula ya tiene un registro de Hogar Familiar.']);
            exit;
        }

        $sql = "INSERT INTO LAMPARAS (apellido_familia, representante_nombre, representante_cedula, representante_telefono, latitud, longitud, territorio_id, es_familiar) VALUES (?, ?, ?, ?, ?, ?, ?, 1)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssssi", $apellido_familia, $representante_nombre, $representante_cedula, $representante_telefono, $latitud, $longitud, $territorio_id);
        $stmt->execute();

        echo json_encode(['success' => true, 'message' => 'Familia registrada con éxito.']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error en la base de datos: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
}
?>
