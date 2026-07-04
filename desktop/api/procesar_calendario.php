<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

// -- DEBUGGING: START --
$log_file = '../../cache/sv_debug_log.txt';
$log_entry = "procesar_calendario.php started at " . date('Y-m-d H:i:s') . "\n";
$log_entry .= "POST Data: " . print_r($_POST, true) . "\n";
$log_entry .= "Session Data: " . print_r($_SESSION, true) . "\n";
file_put_contents($log_file, $log_entry, FILE_APPEND);
// -- DEBUGGING: END --

// Permite el acceso solo a 'Admin', 'Coordinador de Alcance' y 'Coordinador Acompañamiento'
if (!in_array($_SESSION['role'], ['Admin', 'Pastor', 'Coordinador de Alcance', 'Coordinador Acompañamiento'])) {
    // -- DEBUGGING: START --
    file_put_contents($log_file, "Redirecting due to role check failure.\n", FILE_APPEND);
    // -- DEBUGGING: END --
    header("location: ../index.php");
    exit;
}

$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // AÑADIR O ACTUALIZAR EVENTO
    if (isset($_POST['action_add']) || isset($_POST['action_update'])) {
        $action = isset($_POST['action_add']) ? 'add' : 'update';
        $nombre_actividad = trim($_POST['nombre_actividad'] ?? '');
        $dia = trim($_POST['dia'] ?? '');
        $hora = trim($_POST['hora'] ?? '');
        $lugar = trim($_POST['lugar'] ?? '');
        $convocados = $_POST['convocados'] ?? '';
        $event_id = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);

        // -- DEBUGGING: START --
        $log_entry = "Action: $action\n";
        $log_entry .= "Data: nombre_actividad=$nombre_actividad, dia=$dia, hora=$hora, lugar=$lugar, convocados=$convocados, event_id=$event_id\n";
        file_put_contents($log_file, $log_entry, FILE_APPEND);
        // -- DEBUGGING: END --

        // --- INICIO: VALIDACIÓN DE FECHA EN EL SERVIDOR ---
        $hoy = date('Y-m-d');
        if ($dia < $hoy) {
            $error = "No se puede crear o actualizar un evento en una fecha pasada.";
            // -- DEBUGGING: START --
            file_put_contents($log_file, "Validation failed: Date is in the past.\n", FILE_APPEND);
            // -- DEBUGGING: END --
        } else if (empty($nombre_actividad) || empty($dia) || empty($hora) || empty($lugar) || empty($convocados)) {
            $error = "Todos los campos son obligatorios.";
            // -- DEBUGGING: START --
            file_put_contents($log_file, "Validation failed: Empty fields.\n", FILE_APPEND);
            // -- DEBUGGING: END --
        } else {
            try {
                if ($action === 'add') {
                    // -- DEBUGGING: START --
                    file_put_contents($log_file, "Attempting to add event.\n", FILE_APPEND);
                    // -- DEBUGGING: END --
                    $creado_por = $_SESSION['username'];
                    $stmt = $conn->prepare("INSERT INTO CALENDARIO (nombre_actividad, dia, hora, lugar, convocados, creado_por) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssss", $nombre_actividad, $dia, $hora, $lugar, $convocados, $creado_por);
                    $stmt->execute();
                    $stmt->close();
                    $mensaje = "Evento añadido correctamente.";
                    // -- DEBUGGING: START --
                    file_put_contents($log_file, "Event added successfully.\n", FILE_APPEND);
                    // -- DEBUGGING: END --
                } elseif ($action === 'update' && $event_id !== null && $event_id !== false) {
                    // -- DEBUGGING: START --
                    file_put_contents($log_file, "Attempting to update event.\n", FILE_APPEND);
                    // -- DEBUGGING: END --
                    $stmt = $conn->prepare("UPDATE CALENDARIO SET nombre_actividad = ?, dia = ?, hora = ?, lugar = ?, convocados = ? WHERE id = ?");
                    $stmt->bind_param("sssssi", $nombre_actividad, $dia, $hora, $lugar, $convocados, $event_id);
                    $stmt->execute();
                    $stmt->close();
                    $mensaje = "Evento actualizado correctamente.";
                    // -- DEBUGGING: START --
                    file_put_contents($log_file, "Event updated successfully.\n", FILE_APPEND);
                    // -- DEBUGGING: END --
                }
            } catch (Exception $e) {
                $error = "Ocurrió un error en la operación: " . $e->getMessage();
                // -- DEBUGGING: START --
                file_put_contents($log_file, "Exception caught: " . $e->getMessage() . "\n", FILE_APPEND);
                // -- DEBUGGING: END --
            }
        }
    }

    // ELIMINAR EVENTO
    if (isset($_POST['action_delete'])) {
        $event_id = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT);
        if ($event_id) {
            try {
                // -- DEBUGGING: START --
                file_put_contents($log_file, "Attempting to delete event.\n", FILE_APPEND);
                // -- DEBUGGING: END --
                $stmt = $conn->prepare("DELETE FROM CALENDARIO WHERE id = ?");
                $stmt->bind_param("i", $event_id);
                $stmt->execute();
                $stmt->close();
                $mensaje = "Evento eliminado correctamente.";
                // -- DEBUGGING: START --
                file_put_contents($log_file, "Event deleted successfully.\n", FILE_APPEND);
                // -- DEBUGGING: END --
            } catch (Exception $e) {
                $error = "Error al eliminar el evento: " . $e->getMessage();
                // -- DEBUGGING: START --
                file_put_contents($log_file, "Exception caught during delete: " . $e->getMessage() . "\n", FILE_APPEND);
                // -- DEBUGGING: END --
            }
        }
    }
}

// -- DEBUGGING: START --
$log_entry = "Redirecting with message: $mensaje and error: $error\n";
file_put_contents($log_file, $log_entry, FILE_APPEND);
// -- DEBUGGING: END --

// Redirigir de vuelta al calendario con un mensaje
header("location: ../desktop/calendario.php?message=" . urlencode($mensaje) . "&error=" . urlencode($error));
exit;
?>