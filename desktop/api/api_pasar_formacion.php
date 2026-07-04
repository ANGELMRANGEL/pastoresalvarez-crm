<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

// Check for required POST variables from the frontend
if (!isset($_POST['id'], $_POST['alma_id'], $_POST['pasa_formacion_value'])) {
    echo json_encode(['status' => 'error', 'message' => 'Datos incompletos desde el formulario.']);
    exit;
}

// Sanitize input
$acompanamiento_id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
$alma_id = filter_var($_POST['alma_id'], FILTER_VALIDATE_INT);
$pasa_formacion_value = filter_var($_POST['pasa_formacion_value'], FILTER_VALIDATE_INT);
$cedula_mentor = isset($_POST['cedula_mentor']) ? filter_var($_POST['cedula_mentor'], FILTER_VALIDATE_INT) : null;

if ($acompanamiento_id === false || $alma_id === false || $pasa_formacion_value === false) {
    echo json_encode(['status' => 'error', 'message' => 'Los datos recibidos tienen un formato inválido.']);
    exit;
}

$conn->begin_transaction();

try {
    // --- ACTION 1: Transfer to Formación ---
    if ($pasa_formacion_value === 1) {
        if (empty($cedula_mentor)) {
            throw new Exception("Para transferir un registro, es obligatorio seleccionar un mentor.");
        }

        // 1. Get 'nombre_mentor' from OBREROS table
        $stmt_obrero = $conn->prepare("SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
        $stmt_obrero->bind_param("i", $cedula_mentor);
        $stmt_obrero->execute();
        $result_obrero = $stmt_obrero->get_result();
        if ($result_obrero->num_rows === 0) {
            throw new Exception("El mentor seleccionado con la cédula proporcionada no es válido.");
        }
        $obrero_row = $result_obrero->fetch_assoc();
        $nombre_mentor = $obrero_row['nombre_completo'];
        $stmt_obrero->close();

        // 2. Check if the person is already in ETAPA_FORMACION to avoid duplicates
        $stmt_check = $conn->prepare("SELECT alma_id FROM ETAPA_FORMACION WHERE alma_id = ?");
        $stmt_check->bind_param("i", $alma_id);
        $stmt_check->execute();
        $stmt_check->store_result();
        if ($stmt_check->num_rows > 0) {
            // If they exist, just update the flag and consider it a success.
            $stmt_update_flag = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET pasa_formacion = 1 WHERE id = ?");
            $stmt_update_flag->bind_param("i", $acompanamiento_id);
            $stmt_update_flag->execute();
            $stmt_update_flag->close();
            
            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Esta persona ya había sido transferida a Formación. Se actualizó el estado.']);
            exit;
        }
        $stmt_check->close();

        // 3. Insert the new record into ETAPA_FORMACION
        $via_llegada_formacion_id = 1; // Default for "viene de Acompañamiento"
        $estatus_formacion_id = 1;     // Default status: "En formación"
        $stmt_insert = $conn->prepare(
            "INSERT INTO ETAPA_FORMACION (alma_id, fecha_ingreso_formacion, via_llegada_formacion_id, cedula_mentor, nombre_mentor, estatus_formacion_id, fecha_ultimo_estatus_formacion) 
             VALUES (?, CURDATE(), ?, ?, ?, ?, CURDATE())"
        );
        $stmt_insert->bind_param("iiisi", $alma_id, $via_llegada_formacion_id, $cedula_mentor, $nombre_mentor, $estatus_formacion_id);
        $stmt_insert->execute();
        $stmt_insert->close();

        // 4. Update the original record in ETAPA_ACOMPANAMIENTO to mark it as transferred
        $stmt_update = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET pasa_formacion = 1 WHERE id = ?");
        $stmt_update->bind_param("i", $acompanamiento_id);
        $stmt_update->execute();
        $stmt_update->close();

        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'Transferencia a Formación completada.']);

    // --- ACTION 2: Mark record to be hidden ---
    } elseif ($pasa_formacion_value === 2) {
        // Just update the flag in ETAPA_ACOMPANAMIENTO to hide it from the view
        $stmt_update = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET pasa_formacion = 2 WHERE id = ?");
        $stmt_update->bind_param("i", $acompanamiento_id);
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
