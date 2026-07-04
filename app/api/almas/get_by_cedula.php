<?php
header('Content-Type: application/json');
require_once '../../../includes/db_connection.php';

$cedula = $_GET['cedula'] ?? '';
$tipo = isset($_GET['tipo']) ? (int)$_GET['tipo'] : 0; // 0 = Familiar, 1 = Mayordomo, 2 = Congregacional

if (empty($cedula)) {
    echo json_encode(['success' => false, 'message' => 'Cédula no proporcionada.']);
    exit;
}

try {
    // 0. Check if already registered in LAMPARAS (of the same type)
    $is_registered = false;
    $apellido_familia_existente = null;
    
    $where_type = "es_familiar = 1";
    if ($tipo === 1) $where_type = "es_mayordomo = 1";
    if ($tipo === 2) $where_type = "es_congregacional = 1";

    $sql_check = "SELECT apellido_familia FROM LAMPARAS WHERE representante_cedula = ? AND $where_type LIMIT 1";
    $stmt_check = $conn->prepare($sql_check);
    $stmt_check->bind_param("s", $cedula);
    $stmt_check->execute();
    $res_check = $stmt_check->get_result()->fetch_assoc();
    if ($res_check) {
        $is_registered = true;
        $apellido_familia_existente = $res_check['apellido_familia'];
    }

    // 0.5 Check if user is a Mayordomo in USUARIOS
    $is_mayordomo = false;
    $usuario_territorio_id = null;
    $sql_user = "SELECT territorio_id FROM USUARIOS 
                 WHERE cedula = ? 
                 AND (rol = 'Mayordomo' OR rol_secundario = 'Mayordomo' OR rol_terciario = 'Mayordomo') 
                 LIMIT 1";
    $stmt_user = $conn->prepare($sql_user);
    $stmt_user->bind_param("s", $cedula);
    $stmt_user->execute();
    $res_user = $stmt_user->get_result()->fetch_assoc();
    if ($res_user) {
        $is_mayordomo = true;
        $usuario_territorio_id = $res_user['territorio_id'];
    }

    // 1. Get Alma info
    $sql_alma = "SELECT alma_id, nombre, apellido, telefono FROM ALMAS WHERE cedula = ?";
    $stmt_alma = $conn->prepare($sql_alma);
    $stmt_alma->bind_param("s", $cedula);
    $stmt_alma->execute();
    $result_alma = $stmt_alma->get_result();
    $alma = $result_alma->fetch_assoc();

    if (!$alma) {
        echo json_encode(['success' => false, 'message' => 'Persona no encontrada en la base de datos de Almas.']);
        exit;
    }

    $alma_id = $alma['alma_id'];
    $nombre = $alma['nombre'];
    $apellido = $alma['apellido'];
    $telefono = $alma['telefono'];

    // 2. Identify Worker (Obrero)
    // We check Formacion, then Acompanamiento, then Alcance
    $obrero_cedula = null;

    // Check Formacion
    $sql_form = "SELECT cedula_mentor FROM ETAPA_FORMACION WHERE alma_id = ? LIMIT 1";
    $stmt_form = $conn->prepare($sql_form);
    $stmt_form->bind_param("i", $alma_id);
    $stmt_form->execute();
    $res_form = $stmt_form->get_result()->fetch_assoc();
    if ($res_form && !empty($res_form['cedula_mentor'])) {
        $obrero_cedula = $res_form['cedula_mentor'];
    }

    if (!$obrero_cedula) {
        // Check Acompanamiento
        $sql_acomp = "SELECT cedula_acompanante FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = ? LIMIT 1";
        $stmt_acomp = $conn->prepare($sql_acomp);
        $stmt_acomp->bind_param("i", $alma_id);
        $stmt_acomp->execute();
        $res_acomp = $stmt_acomp->get_result()->fetch_assoc();
        if ($res_acomp && !empty($res_acomp['cedula_acompanante'])) {
            $obrero_cedula = $res_acomp['cedula_acompanante'];
        }
    }

    if (!$obrero_cedula) {
        // Check Alcance
        $sql_alcance = "SELECT cedula_hacedor FROM ETAPA_ALCANCE WHERE alma_id = ? LIMIT 1";
        $stmt_alcance = $conn->prepare($sql_alcance);
        $stmt_alcance->bind_param("i", $alma_id);
        $stmt_alcance->execute();
        $res_alcance = $stmt_alcance->get_result()->fetch_assoc();
        if ($res_alcance && !empty($res_alcance['cedula_hacedor'])) {
            $obrero_cedula = $res_alcance['cedula_hacedor'];
        }
    }

    $territorio_id = null;

    if ($usuario_territorio_id) {
        $territorio_id = $usuario_territorio_id;
    } else if ($obrero_cedula) {
        // 3. Get Territory from Obrero
        $sql_obrero = "SELECT territorio_id FROM OBREROS WHERE cedula = ?";
        $stmt_obrero = $conn->prepare($sql_obrero);
        $stmt_obrero->bind_param("s", $obrero_cedula);
        $stmt_obrero->execute();
        $res_obrero = $stmt_obrero->get_result()->fetch_assoc();
        if ($res_obrero) {
            $territorio_id = $res_obrero['territorio_id'];
        }
    }

    echo json_encode([
        'success' => true,
        'data' => [
            'nombre' => $nombre,
            'apellido' => $apellido,
            'telefono' => $telefono,
            'territorio_id' => $territorio_id,
            'is_registered' => $is_registered,
            'is_mayordomo' => $is_mayordomo,
            'apellido_familia' => $apellido_familia_existente
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>
