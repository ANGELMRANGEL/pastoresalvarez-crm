<?php
require_once '../../includes/db_connection.php'; // Ensure auth_check is handled

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Método de solicitud no válido.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    // Check for JSON decoding errors
    if (json_last_error() !== JSON_ERROR_NONE) {
        $response['message'] = 'Datos JSON no válidos: ' . json_last_error_msg();
        error_log("API Acompañamiento - Invalid JSON received: " . json_last_error_msg() . " | Input: " . $input);
        echo json_encode($response);
        exit;
    }


    if ($data === null && $input !== 'null' && trim($input) !== '') { // Handle cases where json_decode returns null for valid but empty/scalar JSON
        $response['message'] = 'Formato JSON inesperado. Se esperaba un array de objetos.';
        error_log("API Acompañamiento - Unexpected JSON format. Expected array. | Input: " . $input);
        echo json_encode($response);
        exit;
    }


    if (empty($data)) {
        $response['message'] = 'No se proporcionaron datos para guardar.';
        echo json_encode($response);
        exit;
    }
     // Ensure data is an array
     if (!is_array($data)) {
        $response['message'] = 'Los datos enviados deben ser un array de registros.';
        error_log("API Acompañamiento - Data is not an array. | Input: " . $input);
        echo json_encode($response);
        exit;
     }


    $conn->begin_transaction();
    $success_count = 0;
    $error_count = 0;
    $errors = []; // To store specific errors

    foreach ($data as $index => $record) {
         // Check if $record is an array
         if (!is_array($record)) {
            $error_count++;
            $errors[] = "Error en registro #".($index+1).": El formato del registro no es válido (no es un objeto/array).";
            error_log("API Acompañamiento - Invalid record format at index $index: Not an array/object.");
            continue; // Skip this record
         }

         $record_identifier = ($record['nombre'] ?? 'N/A') . ' ' . ($record['apellido'] ?? 'N/A') . " (#".($index+1).")"; // For error reporting
        try {
            // Recopilar y validar datos
            $nombre = trim($record['nombre'] ?? '');
            $apellido = trim($record['apellido'] ?? '');
            $cedula = trim($record['cedula'] ?? '');
            $cedula_db = !empty($cedula) ? $cedula : null;
            $telefono = trim($record['telefono'] ?? '');
            $sexo = $record['sexo'] ?? '';
            $rango_edad_id = filter_var($record['edad'] ?? null, FILTER_VALIDATE_INT);
            $rango_edad_id = $rango_edad_id ? $rango_edad_id : null;
            $sector = trim($record['sector'] ?? '');
            $municipio = trim($record['municipio'] ?? '');
            $barrio_urb = trim($record['barrio_urb'] ?? '');
            $av_calle = trim($record['av_calle'] ?? '');
            $casa_apto = $record['casa_apto'] ?? '';
            $nro_casa_apto = trim($record['nro_casa_apto'] ?? '');
            $via_llegada_acompanamiento_id = filter_var($record['via_llegada'] ?? null, FILTER_VALIDATE_INT);
            $via_llegada_acompanamiento_id = $via_llegada_acompanamiento_id ? $via_llegada_acompanamiento_id : null;
            $cedula_acompanante = trim($record['cedula_acompanante'] ?? '');
            $cedula_acompanante_db = !empty($cedula_acompanante) ? $cedula_acompanante : null;
            $nombre_acompanante = trim($record['nombre_acompanante'] ?? '');

            // Nuevos campos de ALMAS
            $fecha_nacimiento = !empty($record['fecha_nacimiento']) ? $record['fecha_nacimiento'] : null;
            $correo = !empty($record['correo']) ? trim($record['correo']) : null;
            $nivel_de_estudio = !empty($record['nivel_de_estudio']) ? trim($record['nivel_de_estudio']) : null;
            $profesion = !empty($record['profesion']) ? trim($record['profesion']) : null;
            $oficio_emprendimiento = !empty($record['oficio_emprendimiento']) ? trim($record['oficio_emprendimiento']) : null;
            $sede = !empty($record['sede']) ? trim($record['sede']) : null;
            $estado = !empty($record['estado']) ? trim($record['estado']) : 'Aragua';
            $domicilio = !empty($record['domicilio']) ? trim($record['domicilio']) : (!empty($record['parroquia']) ? trim($record['parroquia']) : null);
            $whatsapp_opt_out = isset($record['whatsapp_opt_out']) ? (int)$record['whatsapp_opt_out'] : 0;
            $congregacion = !empty($record['congregacion']) ? trim($record['congregacion']) : null;
            $notas = !empty($record['notas']) ? trim($record['notas']) : null;

            // Validaciones básicas
            if (empty($nombre) || empty($apellido) || empty($sexo) || $via_llegada_acompanamiento_id === null || empty($cedula_acompanante)) {
                throw new Exception("Datos obligatorios incompletos (Nombre, Apellido, Sexo, Vía Llegada, Cédula Acompañante).");
            }
             if (!empty($telefono) && !preg_match('/^[0-9\s\-\+\(\)]*$/', $telefono)) { // Allow empty phone
                  throw new Exception("Formato de teléfono no válido.");
            }

            // Obtener el texto del rango de edad para guardarlo en la columna 'edad'
            $edad_text = null;
            if ($rango_edad_id) {
                $stmt_rango = $conn->prepare("SELECT rango FROM RANGO_EDAD WHERE id = ?");
                $stmt_rango->bind_param("i", $rango_edad_id);
                $stmt_rango->execute();
                $res_rango = $stmt_rango->get_result();
                if ($row_rango = $res_rango->fetch_assoc()) {
                    $edad_text = $row_rango['rango'];
                }
                $stmt_rango->close();
            }

            // 1. Insertar en ALMAS
            $sql_almas = "INSERT INTO ALMAS (
                cedula, nombre, apellido, sexo, fecha_nacimiento, correo,
                nivel_de_estudio, profesion, oficio_emprendimiento, sede, red_pastoral,
                pais, estado, municipio, domicilio, sector, barrio_urb,
                av_calle, casa_apto, nro_casa_apto, necesidad_inmediata, edad,
                rango_edad_id, telefono, whatsapp_opt_out, congregacion, notas
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_almas = $conn->prepare($sql_almas);
            if (!$stmt_almas) {
                throw new Exception("Error DB-P1: " . $conn->error);
            }
            $red_pastoral_almas = 'Pastores Alvarez';
            $pais_almas = 'Venezuela';
            $necesidad_inmediata_alma = ''; // Ya no viene del formulario

            $stmt_almas->bind_param("ssssssssssssssssssssssisiss",
                $cedula_db, $nombre, $apellido, $sexo, $fecha_nacimiento, $correo,
                $nivel_de_estudio, $profesion, $oficio_emprendimiento, $sede, $red_pastoral_almas,
                $pais_almas, $estado, $municipio, $domicilio, $sector, $barrio_urb,
                $av_calle, $casa_apto, $nro_casa_apto, $necesidad_inmediata_alma, $edad_text,
                $rango_edad_id, $telefono, $whatsapp_opt_out, $congregacion, $notas
            );
             if (!$stmt_almas->execute()) {
                 throw new Exception("Error DB-E1: " . $stmt_almas->error . " | Cedula: " . $cedula_db);
             }
            $alma_id = $conn->insert_id;
            $stmt_almas->close();
             if ($alma_id == 0) {
                 throw new Exception("Error DB-I1: No se pudo obtener el ID del alma insertada.");
             }

            // Obtener territorio_id
            $territorio_id = null;
            if ($cedula_db) {
                $stmt_t = $conn->prepare("SELECT territorio_id FROM OBREROS WHERE cedula = ? LIMIT 1");
                if ($stmt_t) {
                    $stmt_t->bind_param("s", $cedula_db);
                    $stmt_t->execute();
                    $res_t = $stmt_t->get_result();
                    if ($row_t = $res_t->fetch_assoc()) {
                        $territorio_id = $row_t['territorio_id'];
                    }
                    $stmt_t->close();
                }
            }
            if ($territorio_id === null && $cedula_acompanante_db) {
                $stmt_t = $conn->prepare("SELECT territorio_id FROM OBREROS WHERE cedula = ? LIMIT 1");
                if ($stmt_t) {
                    $stmt_t->bind_param("s", $cedula_acompanante_db);
                    $stmt_t->execute();
                    $res_t = $stmt_t->get_result();
                    if ($row_t = $res_t->fetch_assoc()) {
                        $territorio_id = $row_t['territorio_id'];
                    }
                    $stmt_t->close();
                }
            }

            // 2. Insertar en ETAPA_ACOMPANAMIENTO
            $fecha_actual = date('Y-m-d');
            $estatus_acompanamiento_id = 1; // 1 = En Acompañamiento (o el ID que corresponda)

            $sql_acompanamiento = "INSERT INTO ETAPA_ACOMPANAMIENTO (
                alma_id, fecha_ingreso_acompanamiento, via_llegada_acompanamiento_id, cedula_acompanante, nombre_acompanante,
                fecha_de_encuentro, fecha_de_bautizo, realiza_o_asiste_tabernaculo, estatus_acompanamiento_id,
                fecha_ultimo_estatus_acompanamiento, observaciones_acompanamiento, pasa_formacion, territorio_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"; // 13 placeholders
            $stmt_acompanamiento = $conn->prepare($sql_acompanamiento);
            if (!$stmt_acompanamiento) {
                 $conn->query("DELETE FROM ALMAS WHERE alma_id = $alma_id"); // Cleanup
                 throw new Exception("Error DB-P2: " . $conn->error);
            }

            $fecha_de_encuentro = null;
            $fecha_de_bautizo = null;
            $realiza_o_asiste_tabernaculo = null; // Use NULL if column allows, otherwise ''
            $observaciones_acompanamiento = ''; // Sin petición inicial
            $pasa_formacion = 0; // Integer

            // CORRECTED BIND PARAM TYPES: 13 types for 13 variables
            // i s i s s s s s i s s i i
            $stmt_acompanamiento->bind_param("isissississii",
                $alma_id, $fecha_actual, $via_llegada_acompanamiento_id, $cedula_acompanante_db, $nombre_acompanante,
                $fecha_de_encuentro, $fecha_de_bautizo, $realiza_o_asiste_tabernaculo, $estatus_acompanamiento_id,
                $fecha_actual, $observaciones_acompanamiento, $pasa_formacion, $territorio_id
            );

             if (!$stmt_acompanamiento->execute()) {
                  $conn->query("DELETE FROM ALMAS WHERE alma_id = $alma_id"); // Cleanup
                  throw new Exception("Error DB-E2: " . $stmt_acompanamiento->error);
             }
            $stmt_acompanamiento->close();

            $success_count++;
        } catch (Exception $e) {
            $error_count++;
            $errors[] = "Error en registro para '$record_identifier': " . $e->getMessage();
             error_log("Error API Acompañamiento Masivo (Registro: $record_identifier): " . $e->getMessage());
            // Continue processing other records, rollback at the end if errors occurred
        }
    } // End foreach loop

     if ($error_count === 0) {
        $conn->commit();
        $response['status'] = 'success';
        $response['message'] = "Se guardaron $success_count registro(s) correctamente en Acompañamiento.";
    } else {
        $conn->rollback();
        $response['message'] = "Ocurrieron errores al procesar $error_count registro(s). No se guardó ningún registro. Detalles: " . implode("; ", $errors);
         $response['errors'] = $errors; // Send back detailed errors
    }

    $conn->close();
} else {
     error_log("API Acompañamiento Masivo: Received non-POST request.");
}


// Ensure output is always JSON, even for non-POST requests
echo json_encode($response);
?>