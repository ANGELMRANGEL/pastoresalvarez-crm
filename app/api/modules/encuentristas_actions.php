<?php
header('Content-Type: application/json');

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once '../../../includes/db_connection.php';

// --- GUARDIÁN DE SESIÓN ---
$authorized_roles = ['Coordinador de Encuentro', 'Pastor'];
if (!isset($_SESSION['user_rol']) || !in_array($_SESSION['user_rol'], $authorized_roles)) {
    http_response_code(401); // Unauthorized
    echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado.']);
    exit;
}

$response = ['status' => 'error', 'message' => 'Acción no válida.'];
$action = $_POST['action'] ?? '';

try {
    if ($action === 'confirmar') {
        // --- LÓGICA PARA CONFIRMAR UN CANDIDATO ---
        $evento_id = $_POST['evento_id'] ?? null;
        $alma_id = $_POST['alma_id'] ?? null;
        $mentor_cedula = $_POST['mentor_cedula'] ?? null;

        if (!$evento_id || !$alma_id) {
            throw new Exception('Faltan datos requeridos (evento_id o alma_id).');
        }

        // Verificar si ya existe para no duplicar
        $check_stmt = $conn->prepare("SELECT id FROM ENCUENTRISTAS WHERE alma_id = ? AND encuentro_id = ?");
        $check_stmt->bind_param("ii", $alma_id, $evento_id);
        $check_stmt->execute();
        $result = $check_stmt->get_result();

        if ($result->num_rows > 0) {
            // Ya existe, simplemente lo marcamos como confirmado
            $row = $result->fetch_assoc();
            $encuentrista_id = $row['id'];
            $update_stmt = $conn->prepare("UPDATE ENCUENTRISTAS SET confirma = 1, cedula = ? WHERE id = ?");
            $update_stmt->bind_param("si", $mentor_cedula, $encuentrista_id);
            $update_stmt->bind_param("i", $encuentrista_id);
            $update_stmt->execute();
            $update_stmt->close();
        } else {
           $insert_stmt = $conn->prepare("INSERT INTO ENCUENTRISTAS (alma_id, encuentro_id, cedula, confirma) VALUES (?, ?, ?, 1)");
            $insert_stmt->bind_param("iis", $alma_id, $evento_id, $mentor_cedula);
            $insert_stmt->execute();
            $insert_stmt->close();
        }
        $check_stmt->close();

        $response = ['status' => 'success', 'message' => 'Candidato confirmado con éxito.'];

    } elseif ($action === 'actualizar') {
        // --- LÓGICA PARA ACTUALIZAR UN PARTICIPANTE CONFIRMADO ---
        $encuentrista_id = $_POST['encuentrista_id'] ?? null;
        $pago = $_POST['pago'] ?? null;
        $referencia = $_POST['referencia'] ?? null;
        $asistio = $_POST['asistio'] ?? '0';

        if (!$encuentrista_id) {
            throw new Exception('Falta el ID del encuentrista.');
        }

        // Si el pago es 'Efectivo', la referencia debe ser nula
        if ($pago === 'Efectivo') {
            $referencia = null;
        }

        $stmt = $conn->prepare("UPDATE ENCUENTRISTAS SET pago = ?, referencia = ?, asistio = ? WHERE id = ?");
        $stmt->bind_param("ssii", $pago, $referencia, $asistio, $encuentrista_id);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            $response = ['status' => 'success', 'message' => 'Datos actualizados con éxito.'];
        } else {
            $response = ['status' => 'success', 'message' => 'No se realizaron cambios.'];
        }
        $stmt->close();

    } else {
        http_response_code(400); // Bad Request
        $response['message'] = 'Acción no especificada o desconocida.';
    }

} catch (Exception $e) {
    http_response_code(500); // Internal Server Error
    $response['message'] = 'Error interno del servidor: ' . $e->getMessage();
    error_log("Error en api_encuentristas_actions.php: " . $e->getMessage());
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}

echo json_encode($response);
?>