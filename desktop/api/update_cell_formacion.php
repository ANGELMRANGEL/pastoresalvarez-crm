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
    error_log("Received POST data for formacion: " . print_r($_POST, true));
    error_log("Debugging 'Datos incompletos': id = " . var_export($id, true) . ", column = " . var_export($column_display_name, true) . ", value = " . var_export($value, true));

    if (!$id || !$column_display_name || !isset($value)) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
        exit;
    }

    // Define a comprehensive mapping for all columns relevant to ETAPA_FORMACION
    // 'column_display_name' => ['target_table', 'target_column_name', 'id_column_in_target_table', 'source_id_column_in_source_table', 'value_lookup_table', 'value_lookup_col', 'value_return_col']
    $column_db_mapping = [
        // ALMAS table fields (updated via ETAPA_FORMACION)
        'Cedula' => ['ALMAS', 'cedula', 'alma_id', 'alma_id'],
        'Nombre' => ['ALMAS', 'nombre', 'alma_id', 'alma_id'],
        'Apellido' => ['ALMAS', 'apellido', 'alma_id', 'alma_id'],
        'Telefono' => ['ALMAS', 'telefono', 'alma_id', 'alma_id'],
        'Sexo' => ['ALMAS', 'sexo', 'alma_id', 'alma_id'],
                'Edad' => ['ALMAS', 'rango_edad_id', 'alma_id', 'alma_id', 'RANGO_EDAD', 'rango', 'id'], // For formacion.php (uses RANGO_EDAD lookup)
        'Red Pastoral' => ['ALMAS', 'red_pastoral', 'alma_id', 'alma_id'],
        'Pais' => ['ALMAS', 'pais', 'alma_id', 'alma_id'],
        'Estado' => ['ALMAS', 'estado', 'alma_id', 'alma_id'],
        'Municipio' => ['ALMAS', 'municipio', 'alma_id', 'alma_id'],
        'Domicilio' => ['ALMAS', 'domicilio', 'alma_id', 'alma_id'],
        'Barrio/Urb' => ['ALMAS', 'barrio_urb', 'alma_id', 'alma_id'],
        'Av/Calle' => ['ALMAS', 'av_calle', 'alma_id', 'alma_id'],
        'Casa/Apto' => ['ALMAS', 'casa_apto', 'alma_id', 'alma_id'],
        'Nro Casa/Apto' => ['ALMAS', 'nro_casa_apto', 'alma_id', 'alma_id'],
        'Fecha de Nacimiento' => ['ALMAS', 'fecha_nacimiento', 'alma_id', 'alma_id'],
        'Correo' => ['ALMAS', 'correo', 'alma_id', 'alma_id'],
        'Nivel de estudio' => ['ALMAS', 'nivel_de_estudio', 'alma_id', 'alma_id'],
        'Profesion' => ['ALMAS', 'oficio_emprendimiento', 'alma_id', 'alma_id'], // Maps to oficio_emprendimiento
        'Donde se congrega' => ['ALMAS', 'sede', 'alma_id', 'alma_id'], // Maps to sede

        // Mentor fields in ETAPA_FORMACION
        'nombre_mentor' => ['ETAPA_FORMACION', 'cedula_mentor', 'id', 'cedula_mentor', 'OBREROS', 'nombre_completo', 'cedula'], // Special handling below
        'Cedula del Mentor' => ['ETAPA_FORMACION', 'cedula_mentor', 'id', null], // Update cedula_mentor directly in ETAPA_FORMACION
        'Telefono del Mentor' => ['ETAPA_FORMACION', 'telefono_mentor', 'id', null], // Update telefono_mentor directly in ETAPA_FORMACION

        // ETAPA_FORMACION table fields
        'Fecha Ingreso' => ['ETAPA_FORMACION', 'fecha_ingreso_formacion', 'id', null],
        'Via de llegada' => ['ETAPA_FORMACION', 'via_llegada_formacion_id', 'id', null, 'VIA_LLEGADA_FORMACION', 'nombre', 'id'],
        'Repite Encuentro' => ['ETAPA_FORMACION', 'repite_encuentro', 'id', null], // <-- AÑADIDO
        'Mentorea' => ['ETAPA_FORMACION', 'presta_servicio', 'id', null],
        'Area de servicio' => ['ETAPA_FORMACION', 'area_de_servicio', 'id', null],
        'Tipo de servicio' => ['ETAPA_FORMACION', 'tipo_servicio', 'id', null],
        'Tabernaculo que realiza' => ['ETAPA_FORMACION', 'tabernaculo_que_realiza', 'id', null],
        'Valoracion Apostolica' => ['ETAPA_FORMACION', 'estatus_formacion_id', 'id', null, 'ESTATUS_DE_FORMACION', 'estatus', 'id'],
        'Valoracion Rostro' => ['ETAPA_FORMACION', 'valoracion_id', 'id', null, 'VALORACION', 'valoracion', 'id'],
        'Fecha de la ultima valoracion' => ['ETAPA_FORMACION', 'fecha_ultimo_estatus_formacion', 'id', null],
        'Observaciones' => ['ETAPA_FORMACION', 'observaciones_formacion', 'id', null],
    ];

    $column_display_name = trim($column_display_name);

    // Special handling for 'nombre_mentor' to update both cedula and nombre
    if ($column_display_name === 'nombre_mentor' || $column_display_name === 'cedula_mentor') {
        $cedula_mentor = null;
        $nombre_mentor = null;
        $telefono_mentor = null;

        // If the value is not empty, it's the name of the 'mentor'
        if (!empty(trim($value))) {
            if (ctype_digit((string)$value)) {
                $stmt_obrero = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo, A.telefono FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
            } else {
                $stmt_obrero = $conn->prepare("SELECT O.cedula, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo, A.telefono FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) = ?");
            }
            if (!$stmt_obrero) {
                throw new Exception("Error al preparar la consulta de búsqueda de obrero: " . $conn->error);
            }
            $stmt_obrero->bind_param("s", $value);
            $stmt_obrero->execute();
            $result_obrero = $stmt_obrero->get_result();
            if ($obrero = $result_obrero->fetch_assoc()) {
                $cedula_mentor = $obrero['cedula'];
                $nombre_mentor = $obrero['nombre_completo'];
                $telefono_mentor = $obrero['telefono'];
            } else {
                // This case should ideally not happen if the dropdown is populated correctly
                throw new Exception("El mentor '{$value}' no se encontró en la tabla OBREROS.");
            }
            $stmt_obrero->close();
        }
        // If $value is empty, both cedula and nombre will be set to NULL, which is correct.

        // Prepare and execute the UPDATE query for both columns in ETAPA_FORMACION
        $sql = "UPDATE `ETAPA_FORMACION` SET `cedula_mentor` = ?, `nombre_mentor` = ?, `telefono_mentor` = ? WHERE `id` = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error en la preparación de la consulta de actualización para mentor: " . $conn->error);
        }
        // Use "sssi" for string, string, string, integer. This works even for NULL values.
        $stmt->bind_param("sssi", $cedula_mentor, $nombre_mentor, $telefono_mentor, $id);
        $stmt->execute();

        // Sincronizar el territorio de formación
        sync_stage_territorio($conn, 'ETAPA_FORMACION', $id);

        // Obtener el nombre del nuevo territorio para actualizar la celda sin recargar
        $nuevo_territorio = null;
        $stmt_terr = $conn->prepare("
            SELECT terr.territorio
            FROM ETAPA_FORMACION ea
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
    $source_id_column_in_source_table = $mapping[3]; // Column in ETAPA_FORMACION that holds the ID for target_table

    $actual_id_for_update = $id; // Default to the ID from the frontend (for ETAPA_FORMACION table)

    // --- Determine the actual ID for ALMAS or OBREROS tables ---
    if ($target_table === 'ALMAS') {
        // Get alma_id from ETAPA_FORMACION using the provided 'id'
        $stmt_get_alma_id = $conn->prepare("SELECT alma_id FROM `ETAPA_FORMACION` WHERE id = ?");
        if (!$stmt_get_alma_id) {
            throw new Exception("Error al preparar la consulta para obtener alma_id: " . $conn->error);
        }
        $stmt_get_alma_id->bind_param("i", $id);
        $stmt_get_alma_id->execute();
        $result_alma_id = $stmt_get_alma_id->get_result();
        if ($row_alma_id = $result_alma_id->fetch_assoc()) {
            $actual_id_for_update = $row_alma_id['alma_id'];
        } else {
            throw new Exception("No se encontró el alma_id en ETAPA_FORMACION para el ID $id.");
        }
        $stmt_get_alma_id->close();
    } elseif ($target_table === 'OBREROS') {
        // Get the OBRERO's cedula from ETAPA_FORMACION using the provided 'id'
        $stmt_get_obrero_cedula = $conn->prepare("SELECT `$source_id_column_in_source_table` FROM `ETAPA_FORMACION` WHERE id = ?");
        if (!$stmt_get_obrero_cedula) {
            throw new Exception("Error al preparar la consulta para obtener cedula de obrero: " . $conn->error);
        }
        $stmt_get_obrero_cedula->bind_param("i", $id);
        $stmt_get_obrero_cedula->execute();
        $result_obrero_cedula = $stmt_get_obrero_cedula->get_result();
        if ($row_obrero_cedula = $result_obrero_cedula->fetch_assoc()) {
            $actual_id_for_update = $row_obrero_cedula[$source_id_column_in_source_table];
        } else {
            throw new Exception("No se encontró la cédula del mentor en ETAPA_FORMACION para el ID $id.");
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
        'fecha_ingreso_formacion', 'fecha_nacimiento', 'fecha_ultimo_estatus_formacion'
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
            }
             else {
                // Log or handle error if date format is unexpected and not empty
                error_log("Advertencia: Formato de fecha inesperado para columna {$target_column}: {$value}");
            }
        }
    
    // --- INICIO MODIFICACIÓN: Handle boolean conversion for 'repite_encuentro' ---
    } else if ($target_column === 'repite_encuentro') {
        if (strtoupper($value) === 'SI') {
            $value = 1;
        } else {
            // Default to 0 (NO) for "NO", empty string, or anything else
            $value = 0;
        }
    // --- FIN MODIFICACIÓN ---

    } else if (empty(trim($value))) {
        // Convert empty strings to NULL for database storage, unless it's a specific column that allows empty string
        // (repite_encuentro is handled above and will be 0, not NULL)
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
    
    // MODIFICADO: Asegurarse de que el booleano se trate como entero
    if (is_int($value) || $target_column === 'repite_encuentro') {
        $param_type_value = 'i';
    } elseif (is_float($value)) {
        $param_type_value = 'd';
    }

    // For NULL values, bind_param expects 's' type.
    if ($value === NULL) {
         // MODIFICADO: Usar 'si' para (string NULL, integer ID)
        $stmt->bind_param("si", $value, $actual_id_for_update);
    } else {
        // MODIFICADO: Usar $param_type_value (que será 'i' para repite_encuentro)
        $stmt->bind_param($param_type_value . "i", $value, $actual_id_for_update);
    }
    
    $new_date_formatted = null;
    // --- INICIO: LÓGICA PARA ACTUALIZAR FECHA DE ÚLTIMA VALORACIÓN ---
    // Si la columna que se está actualizando es 'Valoracion Apostolica', también actualizamos la fecha.
    if ($column_display_name === 'Valoracion Apostolica') {
        $current_date = new DateTime();
        $new_date_db = $current_date->format('Y-m-d');
        $new_date_formatted = $current_date->format('d/m/Y');

        $sql_update_fecha = "UPDATE ETAPA_FORMACION SET fecha_ultimo_estatus_formacion = CURDATE() WHERE id = ?";
        $stmt_fecha = $conn->prepare($sql_update_fecha);
        if ($stmt_fecha) {
            $stmt_fecha->bind_param("i", $id); // Usamos el ID de la fila de ETAPA_FORMACION
            $stmt_fecha->execute();
            $stmt_fecha->close();
        }
    }
    // --- FIN: LÓGICA PARA ACTUALIZAR FECHA DE ÚLTIMA VALORACIÓN ---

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