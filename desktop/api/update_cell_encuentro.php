<?php
require_once '../../includes/db_connection.php';
header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Petición inválida.'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Método no permitido.';
    http_response_code(405);
    echo json_encode($response);
    exit;
}

$id = $_POST['id'] ?? null;
$origen = $_POST['origen'] ?? null;
$column = $_POST['column'] ?? null;
$value = $_POST['value'] ?? null;

if (!$id || !$origen || !$column) {
    $response['message'] = 'Datos incompletos.';
    http_response_code(400);
    echo json_encode($response);
    exit;
}

// --- Mapeo de Nombres de Columna a Nombres de BD ---
$column_map_acompanamiento = [
    'Fecha Ingreso' => 'fecha_ingreso_acompanamiento',
    'Cedula' => 'cedula', // En tabla ALMAS
    'Nombre' => 'nombre', // En tabla ALMAS
    'Apellido' => 'apellido', // En tabla ALMAS
    'Sexo' => 'sexo', // En tabla ALMAS
    'Edad' => 'rango_edad_id', // En tabla ALMAS
    'Telefono' => 'telefono', // En tabla ALMAS
    'Via de llegada' => 'via_llegada_acompanamiento_id',
    'Mentor' => 'cedula_acompanante',
    'Estatus' => 'estatus_acompanamiento_id',
    'Observaciones' => 'observaciones_acompanamiento'
];

$column_map_formacion = [
    'Mentor' => 'cedula_mentor',
    'Observaciones' => 'observaciones_formacion'
];

$table_name = '';
$db_column = '';
$is_alma_column = false;

if ($origen === 'Acompañamiento') {
    $table_name = 'ETAPA_ACOMPANAMIENTO';
    if (isset($column_map_acompanamiento[$column])) {
        $db_column = $column_map_acompanamiento[$column];
        if (in_array($db_column, ['cedula', 'nombre', 'apellido', 'sexo', 'rango_edad_id', 'telefono'])) {
            $is_alma_column = true;
        }
    }
} elseif ($origen === 'Formación (Repite)') {
    $table_name = 'ETAPA_FORMACION';
    if (isset($column_map_formacion[$column])) {
        $db_column = $column_map_formacion[$column];
    }
}

if (empty($db_column)) {
    $response['message'] = "Columna '{$column}' no es editable o no existe.";
    http_response_code(400);
    echo json_encode($response);
    exit;
}

// --- Lógica para convertir texto a ID (si es necesario) ---
$final_value = $value;
$id_column = 'id'; // Columna de ID de la tabla de etapa

try {
    if (in_array($db_column, ['via_llegada_acompanamiento_id', 'estatus_acompanamiento_id', 'rango_edad_id'])) {
        $lookup_table = '';
        $lookup_column = '';
        if ($db_column === 'via_llegada_acompanamiento_id') { $lookup_table = 'VIA_LLEGADA_ACOMPANAMIENTO'; $lookup_column = 'nombre'; }
        if ($db_column === 'estatus_acompanamiento_id') { $lookup_table = 'ESTATUS_DE_ACOMPANAMIENTO'; $lookup_column = 'estatus'; }
        if ($db_column === 'rango_edad_id') { $lookup_table = 'RANGO_EDAD'; $lookup_column = 'rango'; }
        
        $stmt_lookup = $conn->prepare("SELECT id FROM {$lookup_table} WHERE {$lookup_column} = ?");
        $stmt_lookup->bind_param("s", $value);
        $stmt_lookup->execute();
        $result_lookup = $stmt_lookup->get_result();
        if ($row_lookup = $result_lookup->fetch_assoc()) {
            $final_value = $row_lookup['id'];
        } else {
            $final_value = null; // O manejar error si el valor no existe
        }
        $stmt_lookup->close();
    } elseif (in_array($db_column, ['cedula_acompanante', 'cedula_mentor'])) {
        $stmt_lookup = $conn->prepare("SELECT O.cedula FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) = ?");
        $stmt_lookup->bind_param("s", $value);
        $stmt_lookup->execute();
        $result_lookup = $stmt_lookup->get_result();
        if ($row_lookup = $result_lookup->fetch_assoc()) {
            $final_value = $row_lookup['cedula'];
        } else {
            $final_value = null;
        }
        $stmt_lookup->close();
    }

    // --- Construir y ejecutar la consulta UPDATE ---
    $update_table = $table_name;
    $update_id_column = $id_column;

    if ($is_alma_column) {
        // Si la columna pertenece a ALMAS, necesitamos el alma_id
        $stmt_get_alma = $conn->prepare("SELECT alma_id FROM {$table_name} WHERE id = ?");
        $stmt_get_alma->bind_param("i", $id);
        $stmt_get_alma->execute();
        $result_alma = $stmt_get_alma->get_result();
        if ($row_alma = $result_alma->fetch_assoc()) {
            $update_table = 'ALMAS';
            $update_id_column = 'alma_id';
            $id = $row_alma['alma_id'];
        } else {
            throw new Exception("No se pudo encontrar el alma_id asociado.");
        }
        $stmt_get_alma->close();
    }

    $sql = "UPDATE {$update_table} SET {$db_column} = ? WHERE {$update_id_column} = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta: " . $conn->error);
    }
    
    $stmt->bind_param("si", $final_value, $id);
    
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            $response['status'] = 'success';
            $response['message'] = 'Registro actualizado correctamente.';
        } else {
            $response['status'] = 'no-change';
            $response['message'] = 'No se realizaron cambios.';
        }
    } else {
        throw new Exception("Error al ejecutar la actualización: " . $stmt->error);
    }
    $stmt->close();

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    http_response_code(500);
}

$conn->close();
echo json_encode($response);
?>
