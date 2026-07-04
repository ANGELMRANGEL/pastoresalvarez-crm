<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

// Only allow Admin role to assign mentors
if ($_SESSION['role'] !== 'Admin') {
    $response['message'] = 'Acceso denegado. Solo los administradores pueden asignar mentores.';
    echo json_encode($response);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (isset($input['id']) && isset($input['cedula']) && isset($input['nombre_completo']) && isset($input['telefono'])) {
    $formacion_id = filter_var($input['id'], FILTER_VALIDATE_INT);
    $cedula = $input['cedula'];
    $nombre_completo = $input['nombre_completo'];
    $telefono = $input['telefono'];

    if (!$formacion_id) {
        $response['message'] = 'ID de formación inválido.';
        echo json_encode($response);
        exit;
    }

    try {
        // 1. Verificar si ya existe por cédula en OBREROS para evitar duplicados
        $stmt_check = $conn->prepare("SELECT cedula, mentor FROM OBREROS WHERE cedula = ?");
        $stmt_check->bind_param("s", $cedula);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();

        // --- Actualizar datos en ALMAS primero ---
        $name_parts = explode(' ', $nombre_completo, 2);
        $nombre_alma = $name_parts[0];
        $apellido_alma = isset($name_parts[1]) ? $name_parts[1] : '';

        // Upsert en ALMAS (Insertar si no existe, actualizar si existe)
        $stmt_alma = $conn->prepare("SELECT alma_id FROM ALMAS WHERE cedula = ?");
        $stmt_alma->bind_param("s", $cedula);
        $stmt_alma->execute();
        if ($stmt_alma->get_result()->num_rows > 0) {
            $stmt_update_alma = $conn->prepare("UPDATE ALMAS SET nombre = ?, apellido = ?, telefono = ? WHERE cedula = ?");
            $stmt_update_alma->bind_param("ssss", $nombre_alma, $apellido_alma, $telefono, $cedula);
            $stmt_update_alma->execute();
            $stmt_update_alma->close();
        } else {
            $stmt_insert_alma = $conn->prepare("INSERT INTO ALMAS (cedula, nombre, apellido, telefono) VALUES (?, ?, ?, ?)");
            $stmt_insert_alma->bind_param("ssss", $cedula, $nombre_alma, $apellido_alma, $telefono);
            $stmt_insert_alma->execute();
            $stmt_insert_alma->close();
        }
        $stmt_alma->close();
        // -----------------------------------------

        if ($result_check->num_rows === 0) {
            // 2. Insertar en la tabla 'OBREROS' activando el flag de mentor
            $stmt_insert = $conn->prepare("INSERT INTO OBREROS (cedula, mentor, activo) VALUES (?, 1, 1)");
            $stmt_insert->bind_param("s", $cedula);
            if ($stmt_insert->execute()) {
                $response['success'] = true;
                $response['message'] = "¡'{$nombre_completo}' ha sido asignado como mentor exitosamente!";
            } else {
                $response['message'] = "Error al asignar el mentor: " . $stmt_insert->error;
            }
            $stmt_insert->close();
        } else {
            $existing_obrero = $result_check->fetch_assoc();
            if ($existing_obrero['mentor'] == 1) {
                $response['message'] = "Error: La persona con cédula '{$cedula}' ya es un mentor.";
            } else {
                // Ya existe como obrero pero no es mentor, actualizamos
                $stmt_update = $conn->prepare("UPDATE OBREROS SET mentor = 1, activo = 1 WHERE cedula = ?");
                $stmt_update->bind_param("s", $cedula);
                if ($stmt_update->execute()) {
                    $response['success'] = true;
                    $response['message'] = "¡'{$nombre_completo}' ahora también es mentor!";
                } else {
                    $response['message'] = "Error al actualizar el rol de mentor: " . $stmt_update->error;
                }
                $stmt_update->close();
            }
        }
        $stmt_check->close();
    } catch (Exception $e) {
        $response['message'] = "Error en la base de datos: " . $e->getMessage();
    }
} else {
    $response['message'] = 'Datos incompletos para la asignación del mentor.';
}

echo json_encode($response);

if (isset($conn)) $conn->close();
?>