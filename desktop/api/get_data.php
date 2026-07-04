<?php
session_start();
header('Content-Type: application/json');
require_once '../../includes/db_connection.php';

$response = ['status' => 'error', 'message' => ''];
$cedula_hacedor = $_SESSION['user_id'] ?? 0;

if ($cedula_hacedor === 0) {
    $response['message'] = 'Sesión no válida. Por favor, inicia sesión nuevamente.';
    echo json_encode($response);
    exit;
}

$data = [
    'alcance' => [],
    'acompanamiento' => []
];

// Fetch Alcance Data
try {
    $sql_alcance = "
        SELECT
            a.id AS alma_id,
            a.Nombre,
            a.Apellido,
            a.Telefono,
            ea.mensaje,
            ea.llamada,
            ea.personal,
            ea.observaciones_alcance AS Observaciones,
            ea.fecha_ultimo_estatus_alcance AS fecha_contacto,
            esa.estatus AS Estatus,
            ea.fecha_ultimo_estatus_alcance AS fecha_estatus
        FROM
            ALMAS a
        JOIN
            ETAPA_ALCANCE ea ON a.id = ea.alma_id
        LEFT JOIN
            ESTATUS_DE_ALCANCE esa ON ea.estatus_alcance_id = esa.id
        WHERE
            ea.cedula_hacedor = ?
    ";
    $stmt_alcance = $conn->prepare($sql_alcance);
    $stmt_alcance->bind_param("i", $cedula_hacedor);
    $stmt_alcance->execute();
    $result_alcance = $stmt_alcance->get_result();
    while ($row = $result_alcance->fetch_assoc()) {
        $data['alcance'][] = $row;
    }
    $stmt_alcance->close();
} catch (Exception $e) {
    $response['message'] = 'Error al obtener datos de Alcance: ' . $e->getMessage();
    echo json_encode($response);
    exit;
}

// Fetch Acompanamiento Data
try {
    $sql_acompanamiento = "
        SELECT
            a.id AS alma_id,
            a.Nombre,
            a.Apellido,
            a.Telefono,
            ea.mensaje,
            ea.llamada,
            ea.personal,
            ea.observaciones_acompanamiento AS Observaciones,
            ea.fecha_ultimo_estatus_acompanamiento AS fecha_contacto,
            esa.estatus AS Estatus,
            ea.fecha_ultimo_estatus_acompanamiento AS fecha_estatus
        FROM
            ALMAS a
        JOIN
            ETAPA_ACOMPANAMIENTO ea ON a.id = ea.alma_id
        LEFT JOIN
            ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
        WHERE
            ea.cedula_hacedor = ?
    ";
    $stmt_acompanamiento = $conn->prepare($sql_acompanamiento);
    $stmt_acompanamiento->bind_param("i", $cedula_hacedor);
    $stmt_acompanamiento->execute();
    $result_acompanamiento = $stmt_acompanamiento->get_result();
    while ($row = $result_acompanamiento->fetch_assoc()) {
        $data['acompanamiento'][] = $row;
    }
    $stmt_acompanamiento->close();
} catch (Exception $e) {
    $response['message'] = 'Error al obtener datos de Acompañamiento: ' . $e->getMessage();
    echo json_encode($response);
    exit;
}

$response['status'] = 'success';
$response['data'] = $data;
echo json_encode($response);

$conn->close();
?>