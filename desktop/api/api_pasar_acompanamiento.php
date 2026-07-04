<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

// Check for required POST variables from the frontend
if (!isset($_POST['id'], $_POST['alma_id'], $_POST['pasa_acompanamiento_value'])) {
    echo json_encode(['status' => 'error', 'message' => 'Datos incompletos desde el formulario.']);
    exit;
}

// Sanitize input
$alcance_id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
$alma_id = filter_var($_POST['alma_id'], FILTER_VALIDATE_INT);
$pasa_acompanamiento_value = filter_var($_POST['pasa_acompanamiento_value'], FILTER_VALIDATE_INT);
$cedula_acompanante = isset($_POST['cedula_acompanante']) ? filter_var($_POST['cedula_acompanante'], FILTER_VALIDATE_INT) : null;

if ($alcance_id === false || $alma_id === false || $pasa_acompanamiento_value === false) {
    echo json_encode(['status' => 'error', 'message' => 'Los datos recibidos tienen un formato inválido.']);
    exit;
}

$conn->begin_transaction();

try {
    // --- ACTION 1: Transfer to Acompañamiento ---
    if ($pasa_acompanamiento_value === 1) {
        if (empty($cedula_acompanante)) {
            throw new Exception("Para transferir un registro, es obligatorio seleccionar un acompañante.");
        }

        // 1. Get 'nombre_acompanante' from OBREROS table
        $stmt_obrero = $conn->prepare("SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
        $stmt_obrero->bind_param("i", $cedula_acompanante);
        $stmt_obrero->execute();
        $result_obrero = $stmt_obrero->get_result();
        if ($result_obrero->num_rows === 0) {
            throw new Exception("El acompañante seleccionado con la cédula proporcionada no es válido.");
        }
        $obrero_row = $result_obrero->fetch_assoc();
        $nombre_acompanante = $obrero_row['nombre_completo'];
        $stmt_obrero->close();

        // 2. Set 'via_llegada_acompanamiento_id' to a fixed value of 1
        $via_llegada_acompanamiento_id = 1;

        // 3. Check if the person is already in ETAPA_ACOMPANAMIENTO to avoid duplicates
        $stmt_check = $conn->prepare("SELECT alma_id FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ?");
        $stmt_check->bind_param("i", $alma_id);
        $stmt_check->execute();
        $stmt_check->store_result();
        if ($stmt_check->num_rows > 0) {
            // If they exist, just update the flag and consider it a success.
            $stmt_update_flag = $conn->prepare("UPDATE ETAPA_ALCANCE SET pasa_acompanamiento = 1 WHERE id = ?");
            $stmt_update_flag->bind_param("i", $alcance_id);
            $stmt_update_flag->execute();
            $stmt_update_flag->close();
            
            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Esta persona ya había sido transferida. Se actualizó el estado.']);
            exit;
        }
        $stmt_check->close();

        // 4. Insert the new record into ETAPA_ACOMPANAMIENTO
        $estatus_acompanamiento_id = 1; // Default status: "En acompañamiento"
        $stmt_insert = $conn->prepare(
            "INSERT INTO ETAPA_ACOMPANAMIENTO (alma_id, fecha_ingreso_acompanamiento, via_llegada_acompanamiento_id, cedula_acompanante, nombre_acompanante, estatus_acompanamiento_id, fecha_ultimo_estatus_acompanamiento, pasa_formacion) 
             VALUES (?, CURDATE(), ?, ?, ?, ?, CURDATE(), 0)"
        );
        $stmt_insert->bind_param("iiisi", $alma_id, $via_llegada_acompanamiento_id, $cedula_acompanante, $nombre_acompanante, $estatus_acompanamiento_id);
        $stmt_insert->execute();
        $stmt_insert->close();

        // 5. Update the original record in ETAPA_ALCANCE to mark it as transferred
        $stmt_update = $conn->prepare("UPDATE ETAPA_ALCANCE SET pasa_acompanamiento = 1 WHERE id = ?");
        $stmt_update->bind_param("i", $alcance_id);
        $stmt_update->execute();
        $stmt_update->close();

        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'Transferencia a Acompañamiento completada.']);

    // --- ACTION 2: Mark record to be hidden ---
    } elseif ($pasa_acompanamiento_value === 2) {
        // Just update the flag in ETAPA_ALCANCE to hide it from the view
        $stmt_update = $conn->prepare("UPDATE ETAPA_ALCANCE SET pasa_acompanamiento = 2 WHERE id = ?");
        $stmt_update->bind_param("i", $alcance_id);
        $stmt_update->execute();
        $stmt_update->close();

        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'Registro marcado para no ser mostrado.']);

    } else {
        // This case should not be reached if the frontend is working correctly
        throw new Exception("La acción especificada no es válida (debe ser 1 o 2).");
    }

} catch (Exception $e) {
    $conn->rollback();
    // Return a specific error message to the frontend
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>