<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => 'error', 'message' => 'Método no permitido.']);
        exit;
    }

    $id = $_POST['id'] ?? null;
    $column_display_name = $_POST['column'] ?? null; // e.g., "Nombre", "Estatus", "Fecha Ingreso"
    $value = $_POST['value'] ?? null;

    // Log received POST data for debugging
    error_log("Received POST data for acompanamiento: " . print_r($_POST, true));

    if (!$id || !$column_display_name || !isset($value)) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
        exit;
    }

    // Define a comprehensive mapping for all columns relevant to ETAPA_ACOMPANAMIENTO
    // 'column_display_name' => ['target_table', 'target_column_name', 'id_column_in_target_table', 'source_id_column_in_source_table', 'value_lookup_table', 'value_lookup_col', 'value_return_col']
    $column_db_mapping = [
        // ALMAS table fields (updated via ETAPA_ACOMPANAMIENTO)
        'Cedula' => ['ALMAS', 'cedula', 'alma_id', 'alma_id'],
        'Nombre' => ['ALMAS', 'nombre', 'alma_id', 'alma_id'],
        'Apellido' => ['ALMAS', 'apellido', 'alma_id', 'alma_id'],
        'Telefono' => ['ALMAS', 'telefono', 'alma_id', 'alma_id'],
        'Sexo' => ['ALMAS', 'sexo', 'alma_id', 'alma_id'],
        'Edad' => ['ALMAS', 'rango_edad_id', 'alma_id', 'alma_id', 'RANGO_EDAD', 'rango', 'id'],
        'Sector' => ['ALMAS', 'sector', 'alma_id', 'alma_id'],
        'Red Pastoral' => ['ALMAS', 'red_pastoral', 'alma_id', 'alma_id'],
        'Pais' => ['ALMAS', 'pais', 'alma_id', 'alma_id'],
        'Estado' => ['ALMAS', 'estado', 'alma_id', 'alma_id'],
        'Municipio' => ['ALMAS', 'municipio', 'alma_id', 'alma_id'],
        'Domicilio' => ['ALMAS', 'domicilio', 'alma_id', 'alma_id'],
        'Barrio/Urb' => ['ALMAS', 'barrio_urb', 'alma_id', 'alma_id'],
        'Av/Calle' => ['ALMAS', 'av_calle', 'alma_id', 'alma_id'],
        'Casa/Apto' => ['ALMAS', 'casa_apto', 'alma_id', 'alma_id'],
        'Nro Casa/Apto' => ['ALMAS', 'nro_casa_apto', 'alma_id', 'alma_id'],

        // OBREROS table fields (updated via ETAPA_ACOMPANAMIENTO)
        'Nombre Acompañante' => ['ETAPA_ACOMPANAMIENTO', 'cedula_acompanante', 'id', 'cedula_acompanante', 'OBREROS', 'nombre_completo', 'cedula'],

        // ETAPA_ACOMPANAMIENTO table fields
        'Fecha Ingreso' => ['ETAPA_ACOMPANAMIENTO', 'fecha_ingreso_acompanamiento', 'id', null],
        'Via de llegada' => ['ETAPA_ACOMPANAMIENTO', 'via_llegada_acompanamiento_id', 'id', null, 'VIA_LLEGADA_ACOMPANAMIENTO', 'nombre', 'id'],
        'Fecha de encuentro' => ['ETAPA_ACOMPANAMIENTO', 'fecha_de_encuentro', 'id', null],
        'Fecha de Bautizo' => ['ETAPA_ACOMPANAMIENTO', 'fecha_de_bautizo', 'id', null],
        'Realiza o Asiste a tabernaculo' => ['ETAPA_ACOMPANAMIENTO', 'realiza_o_asiste_tabernaculo', 'id', null],
        'Estatus' => ['ETAPA_ACOMPANAMIENTO', 'estatus_acompanamiento_id', 'id', null, 'ESTATUS_DE_ACOMPANAMIENTO', 'estatus', 'id'],
        'Fecha de Ultimo estatus' => ['ETAPA_ACOMPANAMIENTO', 'fecha_ultimo_estatus_acompanamiento', 'id', null],
        'Observaciones' => ['ETAPA_ACOMPANAMIENTO', 'observaciones_acompanamiento', 'id', null],
    ];

    $column_display_name = trim($column_display_name);

    // Special handling for 'Nombre Acompañante' to update both cedula and nombre
    if ($column_display_name === 'Nombre Acompañante' || $column_display_name === 'cedula_acompanante') {
        error_log("DEBUG: Handling 'Nombre Acompañante'. ID: {$id}, Value: {$value}"); // Added log
        $cedula_acompanante = null;
        $nombre_acompanante = null;

        // If the value is not empty, it's the name of the 'acompañante'
        if (!empty(trim($value))) {
            if (ctype_digit((string)$value)) {
                $stmt_obrero = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
            } else {
                $stmt_obrero = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), ' ', SUBSTRING_INDEX(A.apellido, ' ', 1)) = ?");
            }
            if (!$stmt_obrero) {
                error_log("ERROR: Failed to prepare obrero lookup query: " . $conn->error); // Added log
                throw new Exception("Error al preparar la consulta de búsqueda de obrero: " . $conn->error);
            }
            $stmt_obrero->bind_param("s", $value);
            $stmt_obrero->execute();
            $result_obrero = $stmt_obrero->get_result();
            if ($obrero = $result_obrero->fetch_assoc()) {
                $cedula_acompanante = $obrero['cedula'];
                $nombre_acompanante = $obrero['nombre_completo'];
                error_log("DEBUG: OBRERO found. Cedula: {$cedula_acompanante}, Nombre: {$nombre_acompanante}"); // Added log
            } else {
                error_log("WARNING: Acompañante '{$value}' not found in OBREROS table."); // Added log
                throw new Exception("El acompañante '{$value}' no se encontró en la tabla OBREROS.");
            }
            $stmt_obrero->close();
        } else {
            error_log("DEBUG: Value is empty, setting cedula_acompanante and nombre_acompanante to NULL."); // Added log
        }

        // Prepare and execute the UPDATE query for both columns in ETAPA_ACOMPANAMIENTO
        $sql = "UPDATE `ETAPA_ACOMPANAMIENTO` SET `cedula_acompanante` = ?, `nombre_acompanante` = ? WHERE `id` = ?";
        error_log("DEBUG: UPDATE SQL: {$sql} with cedula: {$cedula_acompanante}, nombre: {$nombre_acompanante}, id: {$id}"); // Added log
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            error_log("ERROR: Failed to prepare update query for ETAPA_ACOMPANAMIENTO: " . $conn->error); // Added log
            throw new Exception("Error en la preparación de la consulta de actualización para acompañante: " . $conn->error);
        }
        // Use "ssi" for string, string, integer. This works even for NULL values.
        $stmt->bind_param("ssi", $cedula_acompanante, $nombre_acompanante, $id);
        $stmt->execute();

        // Sincronizar el territorio del acompañamiento
        sync_stage_territorio($conn, 'ETAPA_ACOMPANAMIENTO', $id);

        // Obtener el nombre del nuevo territorio para actualizar la celda sin recargar
        $nuevo_territorio = null;
        $stmt_terr = $conn->prepare("
            SELECT terr.territorio
            FROM ETAPA_ACOMPANAMIENTO ea
            LEFT JOIN TERRITORIOS terr ON ea.territorio_id = terr.id_territorio
            WHERE ea.id = ?
        ");
        if ($stmt_terr) {
            $stmt_terr->bind_param("i", $id);
            $stmt_terr->execute();
            $res_terr = $stmt_terr->get_result();
            if ($row_terr = $res_terr->fetch_assoc()) {
                $nuevo_territorio = $row_terr['territorio'];
            }
            $stmt_terr->close();
        }

        if ($stmt->affected_rows > 0) {
            error_log("DEBUG: Record updated successfully. Affected rows: " . $stmt->affected_rows); // Added log
            $resp = ['status' => 'success', 'message' => 'Registro actualizado.'];
            if ($nuevo_territorio !== null) $resp['new_territorio'] = $nuevo_territorio;
            echo json_encode($resp);
        } else {
            error_log("DEBUG: No changes made or value is the same. Affected rows: " . $stmt->affected_rows); // Added log
            $resp = ['status' => 'no-change', 'message' => 'No se realizaron cambios o el valor es el mismo.'];
            if ($nuevo_territorio !== null) $resp['new_territorio'] = $nuevo_territorio;
            echo json_encode($resp);
        }
        $stmt->close();
        $conn->close();
        exit; // Important to exit to prevent the rest of the script from running
    }

    if (!isset($column_db_mapping[$column_display_name])) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
        exit;
    }

    $mapping = $column_db_mapping[$column_display_name];
    $target_table = $mapping[0];
    $target_column = $mapping[1];
    $target_id_col = $mapping[2];
    $source_id_column_in_source_table = $mapping[3]; // Column in ETAPA_ACOMPANAMIENTO that holds the ID for target_table

    $actual_id_for_update = $id; // Default to the ID from the frontend (for ETAPA_ACOMPANAMIENTO table)

    // --- Determine the actual ID for ALMAS or OBREROS tables ---
    if ($target_table === 'ALMAS') {
        // Get alma_id from ETAPA_ACOMPANAMIENTO using the provided 'id'
        $stmt_get_alma_id = $conn->prepare("SELECT alma_id FROM `ETAPA_ACOMPANAMIENTO` WHERE id = ?");
        if (!$stmt_get_alma_id) {
            throw new Exception("Error al preparar la consulta para obtener alma_id: " . $conn->error);
        }
        $stmt_get_alma_id->bind_param("i", $id);
        $stmt_get_alma_id->execute();
        $result_alma_id = $stmt_get_alma_id->get_result();
        if ($row_alma_id = $result_alma_id->fetch_assoc()) {
            $actual_id_for_update = $row_alma_id['alma_id'];
        } else {
            throw new Exception("No se encontró el alma_id en ETAPA_ACOMPANAMIENTO para el ID $id.");
        }
        $stmt_get_alma_id->close();
    } elseif ($target_table === 'OBREROS') {
        // Get the OBRERO's cedula from ETAPA_ACOMPANAMIENTO using the provided 'id'
        $stmt_get_obrero_cedula = $conn->prepare("SELECT `$source_id_column_in_source_table` FROM `ETAPA_ACOMPANAMIENTO` WHERE id = ?");
        if (!$stmt_get_obrero_cedula) {
            throw new Exception("Error al preparar la consulta para obtener cedula de obrero: " . $conn->error);
        }
        $stmt_get_obrero_cedula->bind_param("i", $id);
        $stmt_get_obrero_cedula->execute();
        $result_obrero_cedula = $stmt_get_obrero_cedula->get_result();
        if ($row_obrero_cedula = $result_obrero_cedula->fetch_assoc()) {
            $actual_id_for_update = $row_obrero_cedula[$source_id_column_in_source_table];
        } else {
            throw new Exception("No se encontró la cédula del mentor en ETAPA_ACOMPANAMIENTO para el ID $id.");
        }
        $stmt_get_obrero_cedula->close();
    }

    // --- Handle value lookups (for select dropdowns) ---
    if (isset($mapping[4])) { // Check if value_lookup_table is defined
        $lookup_table = $mapping[4];
        $lookup_col = $mapping[5];
        $return_col = $mapping[6];

        $stmt_lookup = $conn->prepare("SELECT `$return_col` FROM `$lookup_table` WHERE `$lookup_col` = ?");
        if (!$stmt_lookup) {
            throw new Exception("Error al preparar la consulta de búsqueda de valor: " . $conn->error);
        }
        $stmt_lookup->bind_param("s", $value);
        $stmt_lookup->execute();
        $result_lookup = $stmt_lookup->get_result();
        if ($row_lookup = $result_lookup->fetch_assoc()) {
            $value = $row_lookup[$return_col];
        } else {
            // If the value is empty, it means "Seleccionar..." was chosen, so set to NULL
            if (empty(trim($value))) {
                $value = NULL;
            }
             else {
                throw new Exception("El valor '{$value}' no se encontró en la tabla de referencia '{$lookup_table}'.");
            }
        }
        $stmt_lookup->close();
    }

    // --- Handle date format conversion ---
    // Check if the column is a date column and convert from DD/MM/YYYY to YYYY-MM-DD
    $date_columns = [
        'fecha_ingreso_acompanamiento', 'fecha_de_encuentro', 'fecha_de_bautizo', 'fecha_ultimo_estatus_acompanamiento',
    ];
    if (in_array($target_column, $date_columns) && !empty($value)) {
        // Attempt to parse DD/MM/YYYY or DD/MM/YY
        $date_obj = DateTime::createFromFormat('d/m/Y', $value);
        if (!$date_obj) {
            $date_obj = DateTime::createFromFormat('d/m/y', $value);
        }
        if ($date_obj) {
            $value = $date_obj->format('Y-m-d');
        } else {
            // If parsing fails, it might be an invalid date or already in YYYY-MM-DD format
            // Or it could be an empty string which should be handled as NULL
            if (empty(trim($value))) {
                $value = NULL;
            } else {
                // Log or handle error if date format is unexpected and not empty
                error_log("Advertencia: Formato de fecha inesperado para columna {$target_column}: {$value}");
            }
        }
    } else if (empty(trim($value))) {
        // Convert empty strings to NULL for database storage, unless it's a specific column that allows empty string
        $value = NULL;
    }

    // --- Prepare and execute the UPDATE query ---
    $sql = "UPDATE `$target_table` SET `$target_column` = ? WHERE `$target_id_col` = ?";
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        throw new Exception("Error en la preparación de la consulta de actualización: " . $conn->error);
    }

    // Determine parameter type for value (s for string, i for integer, etc.)
    $param_type_value = 's'; // Default to string
    if (is_int($value)) {
        $param_type_value = 'i';
    } elseif (is_float($value)) {
        $param_type_value = 'd';
    }

    // For NULL values, bind_param expects 's' type.
    if ($value === NULL) {
        $stmt->bind_param("si", $value, $actual_id_for_update); // NULL is bound as string type
    } else {
        $stmt->bind_param($param_type_value . "i", $value, $actual_id_for_update);
    }
    
    $new_date_formatted = null;
    // --- INICIO: LÓGICA PARA ACTUALIZAR FECHA DE ÚLTIMO ESTATUS ---
    // Si la columna que se está actualizando es 'Estatus', también actualizamos la fecha.
    if ($column_display_name === 'Estatus') {
        $current_date = new DateTime();
        $new_date_db = $current_date->format('Y-m-d');
        $new_date_formatted = $current_date->format('d/m/Y');

        $sql_update_fecha = "UPDATE ETAPA_ACOMPANAMIENTO SET fecha_ultimo_estatus_acompanamiento = CURDATE() WHERE id = ?";
        $stmt_fecha = $conn->prepare($sql_update_fecha);
        if ($stmt_fecha) {
            $stmt_fecha->bind_param("i", $id); // Usamos el ID de la fila de ETAPA_ACOMPANAMIENTO
            $stmt_fecha->execute();
            $stmt_fecha->close();
        }
    }
    // --- FIN: LÓGICA PARA ACTUALIZAR FECHA DE ÚLTIMO ESTATUS ---

    $stmt->execute();
    
    if ($stmt->affected_rows > 0) {
        $response = ['status' => 'success', 'message' => 'Registro actualizado.'];
        if ($new_date_formatted) $response['new_date'] = $new_date_formatted;
        echo json_encode($response);
    } else {
        echo json_encode(['status' => 'no-change', 'message' => 'No se realizaron cambios o el valor es el mismo.']);
    }
    $stmt->close();

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error inesperado en el servidor: ' . $e->getMessage() . ' - Trace: ' . $e->getTraceAsString()]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>