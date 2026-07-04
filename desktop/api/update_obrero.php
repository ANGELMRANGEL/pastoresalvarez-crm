<?php
require_once '../../includes/db_connection.php';

// Alter table to add acompanante column if it doesn't exist
$sql_check_column = "SHOW COLUMNS FROM OBREROS LIKE 'acompanante'";
$result = $conn->query($sql_check_column);
if ($result->num_rows == 0) {
    $sql_alter = "ALTER TABLE OBREROS ADD acompanante TINYINT(1) NOT NULL DEFAULT 0";
    $conn->query($sql_alter);
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Método de solicitud no permitido.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!isset($data['cedula'])) {
    echo json_encode(['success' => false, 'message' => 'Datos incompletos.']);
    exit;
}

$cedula = filter_var($data['cedula'], FILTER_VALIDATE_INT);
$hacedor = isset($data['hacedor']) ? filter_var($data['hacedor'], FILTER_VALIDATE_INT) : 0;
$mentor = isset($data['mentor']) ? filter_var($data['mentor'], FILTER_VALIDATE_INT) : 0;
$acompanante = isset($data['acompanante']) ? filter_var($data['acompanante'], FILTER_VALIDATE_INT) : 0;
$activo = isset($data['activo']) ? filter_var($data['activo'], FILTER_VALIDATE_INT) : 0;

if ($cedula === false) {
    echo json_encode(['success' => false, 'message' => 'Cédula inválida.']);
    exit;
}

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("UPDATE OBREROS SET hacedor = ?, mentor = ?, acompanante = ?, activo = ? WHERE cedula = ?");
    $stmt->bind_param("iiiii", $hacedor, $mentor, $acompanante, $activo, $cedula);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Obrero actualizado correctamente.']);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>