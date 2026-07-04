<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';
require_once '../../includes/stage_transitions.php';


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
    error_log("Received POST data for alcance: " . print_r($_POST, true));

    if (!$id || !$column_display_name || !isset($value)) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
        exit;
    }

    // Define a comprehensive mapping for all columns relevant to ETAPA_ALCANCE
    // 'column_display_name' => ['target_table', 'target_column_name', 'id_column_in_target_table', 'source_id_column_in_source_table', 'value_lookup_table', 'value_lookup_col', 'value_return_col']
    $column_db_mapping = [
        // ALMAS table fields (updated via ETAPA_ALCANCE)
        'Cedula' => ['ALMAS', 'cedula', 'alma_id', 'alma_id'],
        'Nombre' => ['ALMAS', 'nombre', 'alma_id', 'alma_id'],
        'Apellido' => ['ALMAS', 'apellido', 'alma_id', 'alma_id'],
        'Telefono' => ['ALMAS', 'telefono', 'alma_id', 'alma_id'],
        'Sexo' => ['ALMAS', 'sexo', 'alma_id', 'alma_id'],
        'Edad referencial' => ['ALMAS', 'rango_edad_id', 'alma_id', 'alma_id', 'RANGO_EDAD', 'rango', 'id'],
        'Direccion (referencial)' => ['ALMAS', 'sector', 'alma_id', 'alma_id'],
        'Sector' => ['ALMAS', 'sector', 'alma_id', 'alma_id'],
        'Domicilio' => ['ALMAS', 'domicilio', 'alma_id', 'alma_id'],
        'Estado' => ['ALMAS', 'estado', 'alma_id', 'alma_id'],
        'Municipio' => ['ALMAS', 'municipio', 'alma_id', 'alma_id'],
        'Barrio/Urb' => ['ALMAS', 'barrio_urb', 'alma_id', 'alma_id'],
        'Av/Calle' => ['ALMAS', 'av_calle', 'alma_id', 'alma_id'],
        'Casa/Apto' => ['ALMAS', 'casa_apto', 'alma_id', 'alma_id'],
        'Whatsapp' => ['ALMAS', 'whatsapp', 'alma_id', 'alma_id'],
        'Propio' => ['ALMAS', 'propio', 'alma_id', 'alma_id'],

        // OBREROS table fields (updated via ETAPA_ALCANCE)
        'Nombre y Apellido del Hacedor' => ['ETAPA_ALCANCE', 'cedula_hacedor', 'id', null, 'OBREROS', 'nombre_completo', 'cedula'],

        // ETAPA_ALCANCE table fields
        'Fecha Ingreso' => ['ETAPA_ALCANCE', 'fecha_ingreso_alcance', 'id', null],
        'Necesidad Inmediata' => ['ETAPA_ALCANCE', 'necesidad_inmediata', 'id', null],
        'Via de llegada' => ['ETAPA_ALCANCE', 'via_llegada_alcance_id', 'id', null, 'VIA_LLEGADA_ALCANCE', 'nombre', 'id'],
        'Estatus' => ['ETAPA_ALCANCE', 'estatus_alcance_id', 'id', null, 'ESTATUS_DE_ALCANCE', 'estatus', 'id'],
        'Fecha del ultimo estatus' => ['ETAPA_ALCANCE', 'fecha_ultimo_estatus_alcance', 'id', null],
        'Estrategia' => ['ETAPA_ALCANCE', 'estrategia_alcance', 'id', null],
        'Observaciones' => ['ETAPA_ALCANCE', 'observaciones_alcance', 'id', null],
        'Columna1' => ['ETAPA_ALCANCE', 'Columna1', 'id', null],
    ];

    $column_display_name = trim($column_display_name);

    // Special handling for 'Nombre y Apellido del Hacedor' to update both cedula and nombre
    if ($column_display_name === 'Nombre y Apellido del Hacedor' || $column_display_name === 'cedula_hacedor') {
        $cedula_hacedor = null;
        $nombre_hacedor = null;

        if (!empty(trim($value))) {
            if (ctype_digit((string)$value)) {
                $stmt_obrero = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
            } else {
                $stmt_obrero = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) = ?");
            }
            
            if (!$stmt_obrero) {
                throw new Exception("Error al preparar la consulta de búsqueda de hacedor: " . $conn->error);
            }
            $stmt_obrero->bind_param("s", $value);
            $stmt_obrero->execute();
            $result_obrero = $stmt_obrero->get_result();
            if ($obrero = $result_obrero->fetch_assoc()) {
                $cedula_hacedor = $obrero['cedula'];
                $nombre_hacedor = $obrero['nombre_completo'];
            } else {
                throw new Exception("El hacedor '{$value}' no se encontró en la base de datos.");
            }
            $stmt_obrero->close();
        }

        $sql = "UPDATE `ETAPA_ALCANCE` SET `cedula_hacedor` = ?, `nombre_hacedor` = ? WHERE `id` = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $cedula_hacedor, $nombre_hacedor, $id);
        $stmt->execute();

        // Sincronizar el territorio del alcance
        sync_stage_territorio($conn, 'ETAPA_ALCANCE', $id);

        // Obtener el nombre del nuevo territorio para actualizar la celda sin recargar
        $nuevo_territorio = null;
        $stmt_terr = $conn->prepare("
            SELECT terr.territorio
            FROM ETAPA_ALCANCE ea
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
            $resp = ['status' => 'success', 'message' => 'Registro actualizado.'];
            if ($nuevo_territorio !== null) $resp['new_territorio'] = $nuevo_territorio;
            echo json_encode($resp);
        } else {
            $resp = ['status' => 'no-change', 'message' => 'No se realizaron cambios.'];
            if ($nuevo_territorio !== null) $resp['new_territorio'] = $nuevo_territorio;
            echo json_encode($resp);
        }
        $stmt->close();
        $conn->close();
        exit;
    }

    if (!isset($column_db_mapping[$column_display_name])) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
        exit;
    }

    $mapping = $column_db_mapping[$column_display_name];
    $target_table = $mapping[0];
    $target_column = $mapping[1];
    $target_id_col = $mapping[2];
    $source_id_column_in_source_table = $mapping[3]; // Column in ETAPA_ALCANCE that holds the ID for target_table

    $actual_id_for_update = $id; // Default to the ID from the frontend (for ETAPA_ALCANCE table)

    // --- Determine the actual ID for ALMAS or OBREROS tables ---
    if ($target_table === 'ALMAS') {
        // Get alma_id from ETAPA_ALCANCE using the provided 'id'
        $stmt_get_alma_id = $conn->prepare("SELECT alma_id FROM `ETAPA_ALCANCE` WHERE id = ?");
        if (!$stmt_get_alma_id) {
            throw new Exception("Error al preparar la consulta para obtener alma_id: " . $conn->error);
        }
        $stmt_get_alma_id->bind_param("i", $id);
        $stmt_get_alma_id->execute();
        $result_alma_id = $stmt_get_alma_id->get_result();
        if ($row_alma_id = $result_alma_id->fetch_assoc()) {
            $actual_id_for_update = $row_alma_id['alma_id'];
        } else {
            throw new Exception("No se encontró el alma_id en ETAPA_ALCANCE para el ID $id.");
        }
        $stmt_get_alma_id->close();
    } elseif ($target_table === 'OBREROS') {
        // Get the OBRERO's cedula from ETAPA_ALCANCE using the provided 'id'
        $stmt_get_obrero_cedula = $conn->prepare("SELECT `$source_id_column_in_source_table` FROM `ETAPA_ALCANCE` WHERE id = ?");
        if (!$stmt_get_obrero_cedula) {
            throw new Exception("Error al preparar la consulta para obtener cedula de obrero: " . $conn->error);
        }
        $stmt_get_obrero_cedula->bind_param("i", $id);
        $stmt_get_obrero_cedula->execute();
        $result_obrero_cedula = $stmt_get_obrero_cedula->get_result();
        if ($row_obrero_cedula = $result_obrero_cedula->fetch_assoc()) {
            $actual_id_for_update = $row_obrero_cedula[$source_id_column_in_source_table];
        } else {
            throw new Exception("No se encontró la cédula del hacedor en ETAPA_ALCANCE para el ID $id.");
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
        'fecha_ingreso_alcance', 'fecha_ultimo_estatus_alcance',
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
    } else if (trim((string)$value) === '') {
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
    // If the target column name ends with '_id', we can be reasonably sure it's an integer.
    if (substr($target_column, -3) === '_id') {
        $param_type_value = 'i';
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

        $sql_update_fecha = "UPDATE ETAPA_ALCANCE SET fecha_ultimo_estatus_alcance = CURDATE() WHERE id = ?";
        $stmt_fecha = $conn->prepare($sql_update_fecha);
        if ($stmt_fecha) {
            $stmt_fecha->bind_param("i", $id); // Usamos el ID de la fila de ETAPA_ALCANCE
            $stmt_fecha->execute();
            $stmt_fecha->close();
        }
    }
    // --- FIN: LÓGICA PARA ACTUALIZAR FECHA DE ÚLTIMO ESTATUS ---

    $stmt->execute();
    
    $transitioned = false;
    if ($column_display_name === 'Estatus' && (int)$value === 4) {
        $alma_id = null;
        $stmt_get_alma = $conn->prepare("SELECT alma_id FROM ETAPA_ALCANCE WHERE id = ?");
        if ($stmt_get_alma) {
            $stmt_get_alma->bind_param("i", $id);
            $stmt_get_alma->execute();
            $res_alma = $stmt_get_alma->get_result();
            if ($row_alma = $res_alma->fetch_assoc()) {
                $alma_id = (int)$row_alma['alma_id'];
            }
            $stmt_get_alma->close();
        }
        if ($alma_id) {
            $trans_res = transition_alcance_to_acompanamiento($conn, $alma_id);
            if ($trans_res['status'] === 'success') {
                $transitioned = true;
            } else {
                error_log("ERROR: Falló transición automática en desktop update_cell_alcance: " . $trans_res['message']);
            }
        }
    }

    if ($stmt->affected_rows > 0 || $transitioned) {
        $msg = 'Registro actualizado.';
        if ($transitioned) {
            $msg = 'Registro actualizado y transferido a Acompañamiento.';
        }
        $response = ['status' => 'success', 'message' => $msg];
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