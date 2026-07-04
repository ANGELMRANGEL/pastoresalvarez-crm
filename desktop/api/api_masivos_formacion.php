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
        error_log("API Formacion - Invalid JSON received: " . json_last_error_msg() . " | Input: " . $input);
        echo json_encode($response);
        exit;
    }

     if ($data === null && $input !== 'null' && trim($input) !== '') {
        $response['message'] = 'Formato JSON inesperado. Se esperaba un array de objetos.';
         error_log("API Formacion - Unexpected JSON format. Expected array. | Input: " . $input);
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
         error_log("API Formacion - Data is not an array. | Input: " . $input);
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
            error_log("API Formacion - Invalid record format at index $index: Not an array/object.");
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
            $via_llegada_formacion_id = filter_var($record['via_llegada'] ?? null, FILTER_VALIDATE_INT);
            $via_llegada_formacion_id = $via_llegada_formacion_id ? $via_llegada_formacion_id : null;
            $cedula_mentor = trim($record['cedula_mentor'] ?? '');
            $cedula_mentor_db = !empty($cedula_mentor) ? $cedula_mentor : null;
            $nombre_mentor = trim($record['nombre_mentor'] ?? '');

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
             if (empty($nombre) || empty($apellido) || empty($sexo) || $via_llegada_formacion_id === null || empty($cedula_mentor)) {
                throw new Exception("Datos obligatorios incompletos (Nombre, Apellido, Sexo, Vía Llegada, Cédula Mentor).");
            }
             if (!empty($telefono) && !preg_match('/^[0-9\s\-\+\(\)]*$/', $telefono)) { // Allow empty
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
            if ($territorio_id === null && $cedula_mentor_db) {
                $stmt_t = $conn->prepare("SELECT territorio_id FROM OBREROS WHERE cedula = ? LIMIT 1");
                if ($stmt_t) {
                    $stmt_t->bind_param("s", $cedula_mentor_db);
                    $stmt_t->execute();
                    $res_t = $stmt_t->get_result();
                    if ($row_t = $res_t->fetch_assoc()) {
                        $territorio_id = $row_t['territorio_id'];
                    }
                    $stmt_t->close();
                }
            }

            // 2. Insertar en ETAPA_FORMACION
            $fecha_actual = date('Y-m-d');
            $estatus_formacion_id = 1; // 1 = OVEJA (o el ID que corresponda)

            $sql_formacion = "INSERT INTO ETAPA_FORMACION (
                alma_id, fecha_ingreso_formacion, via_llegada_formacion_id, cedula_mentor, nombre_mentor,
                presta_servicio, tipo_servicio, estatus_formacion_id, fecha_ultimo_estatus_formacion,
                observaciones_formacion, telefono_mentor, area_de_servicio, tabernaculo_que_realiza,
                nivel_de_efm, operacion_ministerial, territorio_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"; // 16 placeholders
            $stmt_formacion = $conn->prepare($sql_formacion);
            if (!$stmt_formacion) {
                 $conn->query("DELETE FROM ALMAS WHERE alma_id = $alma_id"); // Cleanup
                 throw new Exception("Error DB-P2: " . $conn->error);
            }

            $presta_servicio = 'No';
            $tipo_servicio = 'No Presta Servicio';
            $observaciones_formacion = ''; // Sin petición inicial
            $telefono_mentor_formacion = ''; // Default empty
            $area_de_servicio = 'No Presta Servicio';
            $tabernaculo_que_realiza = 'No Realiza'; // Default
            $nivel_de_efm = 'No Está Inscrito'; // Default
            $operacion_ministerial = 'No Identificado'; // Default

            // Obtener teléfono del líder (mentor) - Ensure OBREROS table exists and has 'telefono' column
            if ($cedula_mentor_db) {
                $stmt_get_mentor_tel = $conn->prepare("SELECT A.telefono FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
                 if ($stmt_get_mentor_tel) { // Check if prepare succeeded
                    $stmt_get_mentor_tel->bind_param("s", $cedula_mentor_db);
                    $stmt_get_mentor_tel->execute();
                    $result_mentor_tel = $stmt_get_mentor_tel->get_result();
                    if ($row_mentor_tel = $result_mentor_tel->fetch_assoc()) {
                        $telefono_mentor_formacion = $row_mentor_tel['telefono'] ?? ''; // Use null coalesce
                    }
                    $stmt_get_mentor_tel->close();
                 } else {
                      error_log("API Formacion - Failed to prepare statement to get mentor phone: " . $conn->error);
                      // Continue without the phone number, or throw an error if it's critical
                 }
            }

            // CORRECT BIND PARAM TYPES: 16 types for 16 variables
            // i s i s s s s i s s s s s s s i
            $stmt_formacion->bind_param("isississsssssssi",
                $alma_id, $fecha_actual, $via_llegada_formacion_id, $cedula_mentor_db, $nombre_mentor,
                $presta_servicio, $tipo_servicio, $estatus_formacion_id, $fecha_actual,
                $observaciones_formacion, $telefono_mentor_formacion, $area_de_servicio, $tabernaculo_que_realiza,
                $nivel_de_efm, $operacion_ministerial, $territorio_id
            );
             if (!$stmt_formacion->execute()) {
                 $conn->query("DELETE FROM ALMAS WHERE alma_id = $alma_id"); // Cleanup
                 throw new Exception("Error DB-E2: " . $stmt_formacion->error);
             }
            $stmt_formacion->close();

            $success_count++;
        } catch (Exception $e) {
            $error_count++;
            $errors[] = "Error en registro para '$record_identifier': " . $e->getMessage();
            error_log("Error API Formación Masivo (Registro: $record_identifier): " . $e->getMessage());
            // Continue processing other records, rollback at the end if errors occurred
        }
    } // End foreach loop

   if ($error_count === 0) {
       $conn->commit();
       $response['status'] = 'success';
       $response['message'] = "Se guardaron $success_count registro(s) correctamente en Formación.";
    } else {
        $conn->rollback();
        $response['message'] = "Ocurrieron errores al procesar $error_count registro(s). No se guardó ningún registro. Detalles: " . implode("; ", $errors);
         $response['errors'] = $errors; // Send back detailed errors
    }

    $conn->close();
} else {
    error_log("API Formacion Masivo: Received non-POST request.");
}


// Ensure output is always JSON
echo json_encode($response);
?>