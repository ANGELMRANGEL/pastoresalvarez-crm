<?php
header('Content-Type: application/json');
require_once '../../includes/db_connection.php';

$cedula = $_POST['cedula'] ?? '';
$nombre_completo = $_POST['nombre_completo'] ?? '';
$telefono = $_POST['telefono'] ?? '';
$sexo = $_POST['sexo'] ?? '';
error_log("Valor de sexo recibido en agregar_hacedor.php: " . $sexo); // Added for debugging
$pin = $_POST['pin'] ?? '';

if (empty($cedula) || empty($nombre_completo) || empty($telefono) || empty($sexo) || empty($pin)) {
    echo json_encode(['success' => false, 'message' => 'Todos los campos son requeridos.']);
    exit;
}

// El PIN es un entero, no necesita hash según el esquema de la BD.
// Asegurarse de que el PIN sea un entero.
$pin_int = (int)$pin;

// Split nombre_completo into nombre and apellido
$name_parts = explode(' ', $nombre_completo, 2);
$nombre = $name_parts[0];
$apellido = isset($name_parts[1]) ? $name_parts[1] : '';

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
$sql = "INSERT INTO OBREROS 
        (cedula, hacedor, mentor, activo, pin, territorio_id, 
         coordinador_alcance_id, coordinador_acompanamiento_id, coordinador_formacion_id) 
        VALUES (?, 1, 0, 1, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    echo json_encode(['success' => false, 'message' => 'Error en la preparación de la consulta: ' . $conn->error]);
    exit;
}

$stmt->bind_param('siiiii', 
    $cedula, 
    $pin_int, 
    $territorio_id,
    $coordinador_alcance_id,
    $coordinador_acompanamiento_id,
    $coordinador_formacion_id
);

try {
    if ($stmt->execute()) {
        $new_hacedor = [
            'cedula' => $cedula,
            'nombre_completo' => $nombre_completo,
            'telefono' => $telefono,
            'sexo' => $sexo
        ];
        echo json_encode(['success' => true, 'message' => 'Hacedor añadido con éxito.', 'new_hacedor' => $new_hacedor]);
    } else {
        // This 'else' block might not be reached if execute() throws an exception
        echo json_encode(['success' => false, 'message' => 'Error al añadir hacedor: ' . $stmt->error]);
    }
} catch (Exception $e) { // Catch a more general Exception
    error_log("General Error in agregar_hacedor.php: " . $e->getMessage());
    // Temporarily display the error message directly in the response for debugging
    echo json_encode(['success' => false, 'message' => 'DEBUG ERROR: ' . $e->getMessage()]);
}

$stmt->close();
$conn->close();
?>