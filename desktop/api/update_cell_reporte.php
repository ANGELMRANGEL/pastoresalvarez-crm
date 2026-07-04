<?php
header('Content-Type: application/json');
error_reporting(0); // Desactivar reportes de error en producción

require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Método no permitido.']);
        exit;
    }

    $id = $_POST['id'] ?? null;
    $column_display_name = $_POST['column'] ?? null;
    $value = $_POST['value'] ?? null;

    if (!$id || !$column_display_name || !isset($value)) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
        exit;
    }

    // Mapeo de nombres de columna de la pantalla a la base de datos (Actualizado con Cédula)
    $column_map = [
        'Red de Guardia' => 'red_guardia',
        'Nombre y Apellido' => 'nombre', // Se manejará como caso especial
        'Edad' => 'rango_edad_id',
        'Sexo' => 'sexo',
        'Cédula' => 'cedula', // <<-- NUEVO MAPEO
        'Teléfono' => 'telefono',
        'Quien lo Invitó y Teléfono' => 'nombre_invito', // Se manejará como caso especial
        'Dirección' => 'sector',
        'Petición' => 'peticion_oracion',
        'Captador de Datos' => 'captador',
        'Observaciones' => 'red_pastoral',
        'Vía de Llegada' => 'via_de_llegada'
    ];

    if (!isset($column_map[$column_display_name])) {
        echo json_encode(['status' => 'error', 'message' => 'Columna no válida para actualización.']);
        exit;
    }

    $target_column = $column_map[$column_display_name];
    $final_value = $value;

    // --- Manejo de Casos Especiales ---

    // 1. Conversión de valores de texto a IDs para FKs
    if ($target_column === 'rango_edad_id') {
        $stmt_lookup = $conn->prepare("SELECT id FROM RANGO_EDAD WHERE rango = ?");
        $stmt_lookup->bind_param("s", $value);
        $stmt_lookup->execute();
        $result = $stmt_lookup->get_result();
        $final_value = $result->fetch_assoc()['id'] ?? null;
        $stmt_lookup->close();
    } elseif ($target_column === 'via_de_llegada') {
        $stmt_lookup = $conn->prepare("SELECT id FROM VIA_LLEGADA_ALCANCE WHERE nombre = ?");
        $stmt_lookup->bind_param("s", $value);
        $stmt_lookup->execute();
        $result = $stmt_lookup->get_result();
        $final_value = $result->fetch_assoc()['id'] ?? null;
        $stmt_lookup->close();
    } elseif ($target_column === 'red_guardia' || $target_column === 'red_pastoral') {
        if (!empty($value)) {
            // Pero nos aseguramos de que el valor exista en la tabla REDES.
            $stmt_lookup = $conn->prepare("SELECT red FROM REDES WHERE red = ?");
            $stmt_lookup->bind_param("s", $value);
            $stmt_lookup->execute();
            $final_value = $stmt_lookup->get_result()->num_rows > 0 ? $value : null;
            $stmt_lookup->close();
        } else {
            $final_value = null; // Permitir vaciar el campo
        }
    }

    // 2. División de campos combinados (ej. Nombre y Apellido)
    if ($column_display_name === 'Nombre y Apellido') {
        $parts = explode(' ', $value, 2);
        $nombre = $parts[0] ?? '';
        $apellido = $parts[1] ?? '';
        $stmt = $conn->prepare("UPDATE TOMADEDATOS SET nombre = ?, apellido = ? WHERE id = ?");
        $stmt->bind_param("ssi", $nombre, $apellido, $id);
    } elseif ($column_display_name === 'Quien lo Invitó y Teléfono') {
        $parts = explode(' ', $value, 2);
        $nombre_invito = $parts[0] ?? '';
        $telefono_invito = $parts[1] ?? '';
        $stmt = $conn->prepare("UPDATE TOMADEDATOS SET nombre_invito = ?, telefono_invito = ? WHERE id = ?");
        $stmt->bind_param("ssi", $nombre_invito, $telefono_invito, $id);
    } else {
        // --- Consulta de Actualización General ---
        $stmt = $conn->prepare("UPDATE TOMADEDATOS SET `$target_column` = ? WHERE id = ?");
        $stmt->bind_param("si", $final_value, $id);
    }

    $stmt->execute();
    echo json_encode(['status' => 'success', 'message' => 'Registro actualizado.']);
    $stmt->close();

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error en el servidor: ' . $e->getMessage()]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>