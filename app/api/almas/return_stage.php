<?php
session_start();
require_once '../../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Petición inválida.'];
$data = json_decode(file_get_contents('php://input'), true);

$alma_id = filter_var($data['alma_id'] ?? null, FILTER_VALIDATE_INT);
$etapa = $data['etapa'] ?? null;

if (!$alma_id || !$etapa) {
    $response['message'] = 'Faltan parámetros requeridos (alma_id, etapa).';
    echo json_encode($response);
    exit;
}

$conn->begin_transaction();

try {
    switch ($etapa) {
        case 'formacion':
        // 1. Eliminar de ETAPA_FORMACION
        $stmt = $conn->prepare("DELETE FROM ETAPA_FORMACION WHERE alma_id = ?");
        $stmt->bind_param("i", $alma_id);
        $stmt->execute();
        $stmt->close();
        
        // 2. Verificar/Crear en ETAPA_ACOMPANAMIENTO
        $stmt_check = $conn->prepare("SELECT id FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ?");
        $stmt_check->bind_param("i", $alma_id);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();

        if ($result_check->num_rows > 0) {
            // Si ya existe, solo se actualiza para que no pase a formación
            $stmt_upd = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET pasa_formacion = 0 WHERE alma_id = ?");
            $stmt_upd->bind_param("i", $alma_id);
            $stmt_upd->execute();
            $stmt_upd->close();
        } else {
            // Si no existe, se crea un registro por defecto
            $stmt_status = $conn->prepare("SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'En Acompañamiento' LIMIT 1");
            $stmt_status->execute();
            $status_id = $stmt_status->get_result()->fetch_assoc()['id'];
            $stmt_status->close();
            if (!$status_id) throw new Exception("Estatus 'En Acompañamiento' no encontrado.");

            $stmt_ins = $conn->prepare("INSERT INTO ETAPA_ACOMPANAMIENTO (alma_id, fecha_ingreso_acompanamiento, estatus_acompanamiento_id, fecha_ultimo_estatus_acompanamiento, pasa_formacion, via_llegada_acompanamiento_id) VALUES (?, CURDATE(), ?, CURDATE(), 0, 1)");
            $stmt_ins->bind_param("ii", $alma_id, $status_id);
            $stmt_ins->execute();
            $stmt_ins->close();
        }
        $stmt_check->close();
        $response = ['status' => 'success', 'message' => 'Alma regresada a Acompañamiento.'];
        break;

        case 'acompanamiento':
        // 1. Eliminar de ETAPA_ACOMPANAMIENTO
        $stmt = $conn->prepare("DELETE FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ?");
        $stmt->bind_param("i", $alma_id);
        $stmt->execute();
        $stmt->close();

        // 2. Verificar/Crear en ETAPA_ALCANCE
        $stmt_check = $conn->prepare("SELECT id FROM ETAPA_ALCANCE WHERE alma_id = ?");
        $stmt_check->bind_param("i", $alma_id);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();

        if ($result_check->num_rows > 0) {
            // Si ya existe, solo se actualiza para que no pase a acompañamiento
            $stmt_upd = $conn->prepare("UPDATE ETAPA_ALCANCE SET pasa_acompanamiento = 0 WHERE alma_id = ?");
            $stmt_upd->bind_param("i", $alma_id);
            $stmt_upd->execute();
            $stmt_upd->close();
        } else {
            // Si no existe, se crea un registro por defecto
            $stmt_status = $conn->prepare("SELECT id FROM ESTATUS_DE_ALCANCE WHERE estatus = 'Por Contactar' LIMIT 1");
            $stmt_status->execute();
            $status_id = $stmt_status->get_result()->fetch_assoc()['id'];
            $stmt_status->close();
            if (!$status_id) throw new Exception("Estatus 'Por Contactar' no encontrado.");

            $stmt_ins = $conn->prepare("INSERT INTO ETAPA_ALCANCE (alma_id, fecha_ingreso_alcance, estatus_alcance_id, fecha_ultimo_estatus_alcance, pasa_acompanamiento, via_llegada_alcance_id) VALUES (?, CURDATE(), ?, CURDATE(), 0, 1)");
            $stmt_ins->bind_param("ii", $alma_id, $status_id);
            $stmt_ins->execute();
            $stmt_ins->close();
        }
        $stmt_check->close();
        $response = ['status' => 'success', 'message' => 'Alma regresada a Alcance.'];
        break;

        case 'alcance':
        // Obtener la cédula del alma para buscar en TOMADEDATOS
        $stmt_get_cedula = $conn->prepare("SELECT cedula FROM ALMAS WHERE alma_id = ?");
        $stmt_get_cedula->bind_param("i", $alma_id);
        $stmt_get_cedula->execute();
        $cedula_row = $stmt_get_cedula->get_result()->fetch_assoc();
        $cedula = $cedula_row ? $cedula_row['cedula'] : null;
        $stmt_get_cedula->close();

        // 1. Eliminar de ETAPA_ALCANCE
        $stmt = $conn->prepare("DELETE FROM ETAPA_ALCANCE WHERE alma_id = ?");
        $stmt->bind_param("i", $alma_id);
        $stmt->execute();
        $stmt->close();

        if ($cedula) {
            // Verificar/Crear en TOMADEDATOS
            $stmt_check = $conn->prepare("SELECT id FROM TOMADEDATOS WHERE cedula = ?");
            $stmt_check->bind_param("s", $cedula);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();

            if ($result_check->num_rows > 0) {
                // Si ya existe, se actualiza para que no pase a alcance
                $stmt_upd = $conn->prepare("UPDATE TOMADEDATOS SET pasa_alcance = 0 WHERE cedula = ?");
                $stmt_upd->bind_param("s", $cedula);
                $stmt_upd->execute();
                $stmt_upd->close();
            } else {
                // Si no existe, se crea un registro por defecto
                $stmt_alma_data = $conn->prepare("SELECT * FROM ALMAS WHERE alma_id = ?");
                $stmt_alma_data->bind_param("i", $alma_id);
                $stmt_alma_data->execute();
                $alma_data = $stmt_alma_data->get_result()->fetch_assoc();
                $stmt_alma_data->close();

                if ($alma_data) {
                    $stmt_ins = $conn->prepare("INSERT INTO TOMADEDATOS (fecha_guardia, red_guardia, captador, nombre, apellido, cedula, sexo, rango_edad_id, telefono, sector, pasa_alcance) VALUES (CURDATE(), 'Revertido', 'Sistema', ?, ?, ?, ?, ?, ?, ?, 0)");
                    $stmt_ins->bind_param("sssssis", 
                        $alma_data['nombre'], $alma_data['apellido'], $alma_data['cedula'], 
                        $alma_data['sexo'], $alma_data['rango_edad_id'], $alma_data['telefono'], $alma_data['sector']
                    );
                    $stmt_ins->execute();
                    $stmt_ins->close();
                }
            }
            $stmt_check->close();
        }
        $response = ['status' => 'success', 'message' => 'Alma regresada a Toma de Datos.'];
        break;

        default:
            throw new Exception("Etapa '{$etapa}' no reconocida para la reversión.");
    }

    $conn->commit();

} catch (Exception $e) {
    $conn->rollback();
    $response['message'] = 'Error en la transacción: ' . $e->getMessage();
    http_response_code(500);
}

echo json_encode($response);
$conn->close();
?>