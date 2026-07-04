<?php
header('Content-Type: application/json');

require_once '../../../includes/db_connection.php';

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cedula = $_POST['cedula'] ?? '';
    $nombre_completo = $_POST['nombre_completo'] ?? '';
    $telefono = $_POST['telefono'] ?? '';
    $sexo = $_POST['sexo'] ?? '';

    // Basic validation
    if (empty($cedula) || empty($nombre_completo) || empty($telefono) || empty($sexo)) {
        $response['message'] = 'Todos los campos son obligatorios.';
        echo json_encode($response);
        exit();
    }

    // Split nombre_completo into nombre and apellido
    $name_parts = explode(' ', $nombre_completo, 2);
    $nombre = $name_parts[0];
    $apellido = isset($name_parts[1]) ? $name_parts[1] : '';
    // Validate cedula format (7 or 8 digits)
    if (!preg_match('/^\d{7,8}$/', $cedula)) {
        $response['message'] = 'Formato de cédula inválido. Debe tener 7 u 8 dígitos numéricos.';
        echo json_encode($response);
        exit();
    }

    // Check if cedula already exists
    $stmt = $conn->prepare("SELECT cedula FROM OBREROS WHERE cedula = ?");
    $stmt->bind_param("s", $cedula);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $response['message'] = 'La cédula ya está registrada.';
        echo json_encode($response);
        $stmt->close();
        $conn->close();
        exit();
    }
    $stmt->close();

    // --- UPSERT ALMAS table first ---
    // Check if alma record exists for this cedula
    $stmt_check_alma = $conn->prepare("SELECT alma_id FROM ALMAS WHERE cedula = ?");
    $stmt_check_alma->bind_param("s", $cedula);
    $stmt_check_alma->execute();
    $result_check_alma = $stmt_check_alma->get_result();

    if ($result_check_alma->num_rows > 0) {
        // Alma exists, update it
        $stmt_update_alma = $conn->prepare("UPDATE ALMAS SET nombre = ?, apellido = ?, telefono = ?, sexo = ? WHERE cedula = ?");
        $stmt_update_alma->bind_param("sssss", $nombre, $apellido, $telefono, $sexo, $cedula);
        $stmt_update_alma->execute();
        $stmt_update_alma->close();
    } else {
        // Alma does not exist, insert it
        $stmt_insert_alma = $conn->prepare("INSERT INTO ALMAS (cedula, nombre, apellido, telefono, sexo) VALUES (?, ?, ?, ?, ?)");
        $stmt_insert_alma->bind_param("sssss", $cedula, $nombre, $apellido, $telefono, $sexo);
        $stmt_insert_alma->execute();
        $stmt_insert_alma->close();
    }
    $stmt_check_alma->close();

    // --- LOOK UP RESPONSIBLE PERSON'S DATA ---
    $copied_data = null;

    // 1. Get the alma_id of the new hacedor by their cedula (since stages map by alma_id)
    $alma_id = null;
    $stmt_alma = $conn->prepare("SELECT alma_id FROM ALMAS WHERE cedula = ?");
    $stmt_alma->bind_param("s", $cedula);
    $stmt_alma->execute();
    $res_alma = $stmt_alma->get_result();
    if ($row_alma = $res_alma->fetch_assoc()) {
        $alma_id = $row_alma['alma_id'];
    }
    $stmt_alma->close();

    if ($alma_id) {
        // 2. Query stages in priority order to find a responsible cedula
        $resp_cedula = null;

        // Priority 1: Mentor (Formación)
        $stmt_resp = $conn->prepare("SELECT cedula_mentor FROM ETAPA_FORMACION WHERE alma_id = ? AND cedula_mentor IS NOT NULL AND cedula_mentor != '' AND cedula_mentor != '0' LIMIT 1");
        $stmt_resp->bind_param("i", $alma_id);
        $stmt_resp->execute();
        $res_resp = $stmt_resp->get_result();
        if ($row_resp = $res_resp->fetch_assoc()) {
            $resp_cedula = $row_resp['cedula_mentor'];
        }
        $stmt_resp->close();

        // Priority 2: Acompañante (Acompañamiento)
        if (!$resp_cedula) {
            $stmt_resp = $conn->prepare("SELECT cedula_acompanante FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ? AND cedula_acompanante IS NOT NULL AND cedula_acompanante != '' AND cedula_acompanante != '0' LIMIT 1");
            $stmt_resp->bind_param("i", $alma_id);
            $stmt_resp->execute();
            $res_resp = $stmt_resp->get_result();
            if ($row_resp = $res_resp->fetch_assoc()) {
                $resp_cedula = $row_resp['cedula_acompanante'];
            }
            $stmt_resp->close();
        }

        // Priority 3: Hacedor (Alcance)
        if (!$resp_cedula) {
            $stmt_resp = $conn->prepare("SELECT cedula_hacedor FROM ETAPA_ALCANCE WHERE alma_id = ? AND cedula_hacedor IS NOT NULL AND cedula_hacedor != '' AND cedula_hacedor != '0' LIMIT 1");
            $stmt_resp->bind_param("i", $alma_id);
            $stmt_resp->execute();
            $res_resp = $stmt_resp->get_result();
            if ($row_resp = $res_resp->fetch_assoc()) {
                $resp_cedula = $row_resp['cedula_hacedor'];
            }
            $stmt_resp->close();
        }

        // 3. If a responsible cedula was found, fetch their details from OBREROS
        if ($resp_cedula) {
            $stmt_obr = $conn->prepare("
                SELECT o.territorio_id, t.enlace_alcance_id, t.enlace_acompanamiento_id, t.enlace_formacion_id, 
                       o.coordinador_alcance_id, o.coordinador_acompanamiento_id, o.coordinador_formacion_id 
                FROM OBREROS o 
                LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio 
                WHERE o.cedula = ? LIMIT 1
            ");
            $stmt_obr->bind_param("s", $resp_cedula);
            $stmt_obr->execute();
            $res_obr = $stmt_obr->get_result();
            if ($row_obr = $res_obr->fetch_assoc()) {
                $copied_data = $row_obr;
            }
            $stmt_obr->close();
        }
    }

    // Fallbacks if no data was copied
    $territorio_id = isset($copied_data['territorio_id']) && $copied_data['territorio_id'] !== null ? (int)$copied_data['territorio_id'] : 18;
    $enlace_alcance_id = isset($copied_data['enlace_alcance_id']) && $copied_data['enlace_alcance_id'] !== null ? (int)$copied_data['enlace_alcance_id'] : 12;
    $enlace_acompanamiento_id = isset($copied_data['enlace_acompanamiento_id']) && $copied_data['enlace_acompanamiento_id'] !== null ? (int)$copied_data['enlace_acompanamiento_id'] : 13;
    $enlace_formacion_id = isset($copied_data['enlace_formacion_id']) && $copied_data['enlace_formacion_id'] !== null ? (int)$copied_data['enlace_formacion_id'] : 14;
    $coordinador_alcance_id = isset($copied_data['coordinador_alcance_id']) && $copied_data['coordinador_alcance_id'] !== null ? (int)$copied_data['coordinador_alcance_id'] : 2;
    $coordinador_acompanamiento_id = isset($copied_data['coordinador_acompanamiento_id']) && $copied_data['coordinador_acompanamiento_id'] !== null ? (int)$copied_data['coordinador_acompanamiento_id'] : 1;
    $coordinador_formacion_id = isset($copied_data['coordinador_formacion_id']) && $copied_data['coordinador_formacion_id'] !== null ? (int)$copied_data['coordinador_formacion_id'] : 49;

    // --- Now insert into OBREROS table (without nombre_completo) ---
    $stmt = $conn->prepare("INSERT INTO OBREROS 
        (cedula, activo, hacedor, territorio_id, 
         coordinador_alcance_id, coordinador_acompanamiento_id, coordinador_formacion_id) 
        VALUES (?, 1, 1, ?, ?, ?, ?)");
    $stmt->bind_param("siiii", 
        $cedula, 
        $territorio_id, 
        $coordinador_alcance_id, 
        $coordinador_acompanamiento_id, 
        $coordinador_formacion_id
    );

    if ($stmt->execute()) {
        $response['success'] = true;
        $response['message'] = 'Hacedor registrado exitosamente.';
    } else {
        $response['message'] = 'Error al registrar el hacedor: ' . $stmt->error;
    }

    $stmt->close();
} else {
    $response['message'] = 'Método de solicitud no permitido.';
}

$conn->close();
echo json_encode($response);
?>
