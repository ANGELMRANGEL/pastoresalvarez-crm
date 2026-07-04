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

    $action = $_POST['action'] ?? null;
    $id = $_POST['id'] ?? null;

    if ($action === 'delete') {
        if (!$id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta el ID de la lámpara.']);
            exit;
        }

        // Iniciar transacción para eliminar de forma segura
        $conn->begin_transaction();
        try {
            // Eliminar historial de encendido
            $stmt1 = $conn->prepare("DELETE FROM `LAMPARAS_ENCENDIDOS` WHERE `lampara_id` = ?");
            $stmt1->bind_param("i", $id);
            $stmt1->execute();
            $stmt1->close();

            // Eliminar la lámpara
            $stmt2 = $conn->prepare("DELETE FROM `LAMPARAS` WHERE `id` = ?");
            $stmt2->bind_param("i", $id);
            $stmt2->execute();
            $stmt2->close();

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Lámpara eliminada exitosamente.']);
        } catch (Exception $txEx) {
            $conn->rollback();
            throw new Exception("Error al eliminar la lámpara de la base de datos: " . $txEx->getMessage());
        }
        $conn->close();
        exit;
    }

    $column_display_name = $_POST['column'] ?? null;
    $value = $_POST['value'] ?? null;

    error_log("Received POST data for lampara: " . print_r($_POST, true));

    if (!$id || !$column_display_name || !isset($value)) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
        exit;
    }

    $column_display_name = trim($column_display_name);

    // Manejo especial de "Tipo de Lámpara"
    if ($column_display_name === 'Tipo de Lámpara') {
        $es_familiar = 0;
        $es_congregacional = 0;
        $es_mayordomo = 0;

        $normalized_value = strtolower(trim($value));
        if ($normalized_value === 'familiar') {
            $es_familiar = 1;
        } elseif ($normalized_value === 'congregacional') {
            $es_congregacional = 1;
        } elseif ($normalized_value === 'territorial' || $normalized_value === 'mayordomo') {
            $es_mayordomo = 1;
        } else {
            throw new Exception("Tipo de lámpara no válido: " . $value);
        }

        $sql = "UPDATE `LAMPARAS` SET `es_familiar` = ?, `es_congregacional` = ?, `es_mayordomo` = ? WHERE `id` = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error al preparar consulta de tipo de lámpara: " . $conn->error);
        }
        $stmt->bind_param("iiii", $es_familiar, $es_congregacional, $es_mayordomo, $id);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            echo json_encode(['status' => 'success', 'message' => 'Tipo de lámpara actualizado.']);
        } else {
            echo json_encode(['status' => 'no-change', 'message' => 'No se realizaron cambios.']);
        }
        $stmt->close();
        $conn->close();
        exit;
    }

    // Manejo especial de "FECHA ÚLTIMO ENCENDIDO"
    if ($column_display_name === 'FECHA ÚLTIMO ENCENDIDO') {
        $normalized_value = trim($value);
        if (empty($normalized_value) || strtolower($normalized_value) === 'nunca') {
            // Eliminar todos los registros de encendido de esta lámpara
            $sql = "DELETE FROM `LAMPARAS_ENCENDIDOS` WHERE `lampara_id` = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Error al preparar la consulta de eliminación: " . $conn->error);
            }
            $stmt->bind_param("i", $id);
            $stmt->execute();
            
            echo json_encode([
                'status' => 'success', 
                'message' => 'Historial de encendidos eliminado.', 
                'new_date' => 'Nunca', 
                'new_relative' => 'Nunca',
                'new_status_color' => 'Nunca'
            ]);
            $stmt->close();
            $conn->close();
            exit;
        } else {
            // Intentar parsear la fecha DD/MM/YYYY
            $date_obj = DateTime::createFromFormat('d/m/Y', $normalized_value);
            if (!$date_obj) {
                $date_obj = DateTime::createFromFormat('d/m/y', $normalized_value);
            }
            if (!$date_obj) {
                throw new Exception("Formato de fecha inválido. Use DD/MM/YYYY.");
            }
            
            $formatted_db_date = $date_obj->format('Y-m-d H:i:s');
            $semana_codigo = $date_obj->format('o-W');
            
            // Verificar si hay registros
            $check_sql = "SELECT id FROM `LAMPARAS_ENCENDIDOS` WHERE `lampara_id` = ? ORDER BY fecha DESC LIMIT 1";
            $check_stmt = $conn->prepare($check_sql);
            if (!$check_stmt) {
                throw new Exception("Error al preparar la consulta de verificación: " . $conn->error);
            }
            $check_stmt->bind_param("i", $id);
            $check_stmt->execute();
            $res = $check_stmt->get_result();
            
            if ($row = $res->fetch_assoc()) {
                // Actualizar el registro existente más reciente
                $update_sql = "UPDATE `LAMPARAS_ENCENDIDOS` SET `fecha` = ?, `semana_codigo` = ? WHERE `id` = ?";
                $update_stmt = $conn->prepare($update_sql);
                if (!$update_stmt) {
                    throw new Exception("Error al preparar consulta de actualización: " . $conn->error);
                }
                $update_stmt->bind_param("ssi", $formatted_db_date, $semana_codigo, $row['id']);
                $update_stmt->execute();
                $update_stmt->close();
            } else {
                // Insertar un nuevo registro de encendido
                $insert_sql = "INSERT INTO `LAMPARAS_ENCENDIDOS` (`lampara_id`, `fecha`, `semana_codigo`) VALUES (?, ?, ?)";
                $insert_stmt = $conn->prepare($insert_sql);
                if (!$insert_stmt) {
                    throw new Exception("Error al preparar consulta de inserción: " . $conn->error);
                }
                $insert_stmt->bind_param("iss", $id, $formatted_db_date, $semana_codigo);
                $insert_stmt->execute();
                $insert_stmt->close();
            }
            $check_stmt->close();

            // Calcular días transcurridos
            $hoy = new DateTime();
            $interval = $hoy->diff($date_obj);
            
            // Asegurar que si la fecha es futura o hoy, los días sean 0 o se maneje correctamente
            $dias = $interval->invert ? $interval->days : 0;
            
            if ($dias < 30) {
                $relativo = "Hace $dias día" . ($dias != 1 ? 's' : '');
            } else {
                $meses = floor($dias / 30);
                $relativo = "Hace $meses mes" . ($meses != 1 ? 'es' : '');
            }

            // Calcular color de estatus
            $status_color = 'red';
            if ($dias <= 15) {
                $status_color = 'green';
            } elseif ($dias <= 29) {
                $status_color = 'yellow';
            }

            echo json_encode([
                'status' => 'success', 
                'message' => 'Encendido actualizado con éxito.',
                'new_date' => $date_obj->format('d/m/Y'),
                'new_relative' => $relativo,
                'new_status_color' => $status_color
            ]);
            $conn->close();
            exit;
        }
    }

    // Manejo especial de "TERRITORIO" para auto-sincronizar el mayordomo
    if ($column_display_name === 'TERRITORIO') {
        // Encontrar id del territorio correspondiente al nombre recibido ($value)
        $new_territorio_id = null;
        $new_territorio_name = 'Sin Territorio';
        $new_mayordomo_cedula = null;
        $new_mayordomo_name = 'Sin Mayordomo';

        if (!empty(trim($value))) {
            $stmt_t = $conn->prepare("SELECT id_territorio, territorio, mayordomo_id FROM TERRITORIOS WHERE territorio = ? LIMIT 1");
            if (!$stmt_t) {
                throw new Exception("Error al preparar la consulta de territorio: " . $conn->error);
            }
            $stmt_t->bind_param("s", $value);
            $stmt_t->execute();
            $res_t = $stmt_t->get_result();
            if ($row_t = $res_t->fetch_assoc()) {
                $new_territorio_id = (int)$row_t['id_territorio'];
                $new_territorio_name = $row_t['territorio'];
                $new_mayordomo_cedula = $row_t['mayordomo_id'];
            }
            $stmt_t->close();

            if ($new_mayordomo_cedula) {
                $stmt_m = $conn->prepare("SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM ALMAS A WHERE A.cedula = ? LIMIT 1");
                if ($stmt_m) {
                    $stmt_m->bind_param("s", $new_mayordomo_cedula);
                    $stmt_m->execute();
                    $res_m = $stmt_m->get_result();
                    if ($row_m = $res_m->fetch_assoc()) {
                        $new_mayordomo_name = $row_m['nombre_completo'];
                    }
                    $stmt_m->close();
                }
            }
        }

        // Actualizar LAMPARAS
        $sql_u = "UPDATE LAMPARAS SET territorio_id = ?, cedula_mayordomo = ? WHERE id = ?";
        $stmt_u = $conn->prepare($sql_u);
        if (!$stmt_u) {
            throw new Exception("Error al preparar la consulta de actualización de lámpara: " . $conn->error);
        }
        $stmt_u->bind_param("isi", $new_territorio_id, $new_mayordomo_cedula, $id);
        $stmt_u->execute();
        $stmt_u->close();

        echo json_encode([
            'status' => 'success',
            'message' => 'Territorio y Mayordomo actualizados.',
            'new_territorio_id' => $new_territorio_id,
            'new_territorio_name' => $new_territorio_name,
            'new_mayordomo_cedula' => $new_mayordomo_cedula,
            'new_mayordomo_name' => $new_mayordomo_name
        ]);
        $conn->close();
        exit;
    }

    // Manejo especial de "MAYORDOMO" para auto-sincronizar el territorio
    if ($column_display_name === 'MAYORDOMO') {
        $new_mayordomo_cedula = null;
        $new_mayordomo_name = 'Sin Mayordomo';
        $new_territorio_id = null;
        $new_territorio_name = 'Sin Territorio';

        if (!empty(trim($value))) {
            // El value recibido es la cédula del Mayordomo
            $new_mayordomo_cedula = trim($value);

            // Buscar nombre del mayordomo en ALMAS
            $stmt_m = $conn->prepare("SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM ALMAS A WHERE A.cedula = ? LIMIT 1");
            if ($stmt_m) {
                $stmt_m->bind_param("s", $new_mayordomo_cedula);
                $stmt_m->execute();
                $res_m = $stmt_m->get_result();
                if ($row_m = $res_m->fetch_assoc()) {
                    $new_mayordomo_name = $row_m['nombre_completo'];
                }
                $stmt_m->close();
            }

            // Buscar territorio asociado a este Mayordomo en la tabla TERRITORIOS
            $stmt_t = $conn->prepare("SELECT id_territorio, territorio FROM TERRITORIOS WHERE mayordomo_id = ? LIMIT 1");
            if ($stmt_t) {
                $stmt_t->bind_param("s", $new_mayordomo_cedula);
                $stmt_t->execute();
                $res_t = $stmt_t->get_result();
                if ($row_t = $res_t->fetch_assoc()) {
                    $new_territorio_id = (int)$row_t['id_territorio'];
                    $new_territorio_name = $row_t['territorio'];
                }
                $stmt_t->close();
            }
        }

        // Actualizar LAMPARAS
        $sql_u = "UPDATE LAMPARAS SET cedula_mayordomo = ?, territorio_id = ? WHERE id = ?";
        $stmt_u = $conn->prepare($sql_u);
        if (!$stmt_u) {
            throw new Exception("Error al preparar la consulta de actualización de mayordomo: " . $conn->error);
        }
        $stmt_u->bind_param("sii", $new_mayordomo_cedula, $new_territorio_id, $id);
        $stmt_u->execute();
        $stmt_u->close();

        echo json_encode([
            'status' => 'success',
            'message' => 'Mayordomo y Territorio actualizados.',
            'new_mayordomo_cedula' => $new_mayordomo_cedula,
            'new_mayordomo_name' => $new_mayordomo_name,
            'new_territorio_id' => $new_territorio_id,
            'new_territorio_name' => $new_territorio_name
        ]);
        $conn->close();
        exit;
    }

    // Definir mapeo directo de columnas para la tabla LAMPARAS
    $column_db_mapping = [
        'FAMILIA / APELLIDO' => ['LAMPARAS', 'apellido_familia', 'id'],
        'REPRESENTANTE'      => ['LAMPARAS', 'representante_nombre', 'id'],
        'CÉDULA'             => ['LAMPARAS', 'representante_cedula', 'id'],
        'TELEFONO'           => ['LAMPARAS', 'representante_telefono', 'id'],
        'MAYORDOMO'          => ['LAMPARAS', 'cedula_mayordomo', 'id'],
        'LATITUD'            => ['LAMPARAS', 'latitud', 'id'],
        'LONGITUD'           => ['LAMPARAS', 'longitud', 'id'],
        'TERRITORIO'         => ['LAMPARAS', 'territorio_id', 'id', 'TERRITORIOS', 'territorio', 'id_territorio']
    ];

    if (!isset($column_db_mapping[$column_display_name])) {
        echo json_encode(['status' => 'error', 'message' => 'Columna no mapeada: ' . $column_display_name]);
        exit;
    }

    $mapping = $column_db_mapping[$column_display_name];
    $target_table = $mapping[0];
    $target_column = $mapping[1];
    $target_id_col = $mapping[2];

    // Búsqueda del valor de territorio en tabla secundaria
    if (isset($mapping[3])) {
        $lookup_table = $mapping[3];
        $lookup_col = $mapping[4];
        $return_col = $mapping[5];

        if (empty(trim($value))) {
            $value = null;
        } else {
            $stmt_lookup = $conn->prepare("SELECT `$return_col` FROM `$lookup_table` WHERE `$lookup_col` = ?");
            if (!$stmt_lookup) {
                throw new Exception("Error al preparar consulta de búsqueda de territorio: " . $conn->error);
            }
            $stmt_lookup->bind_param("s", $value);
            $stmt_lookup->execute();
            $res = $stmt_lookup->get_result();
            if ($row = $res->fetch_assoc()) {
                $value = $row[$return_col];
            } else {
                throw new Exception("El territorio '{$value}' no existe en la base de datos.");
            }
            $stmt_lookup->close();
        }
    }

    // Normalización de cadenas vacías a NULL
    if ($value !== null && empty(trim($value))) {
        $value = null;
    }

    // Preparar consulta UPDATE
    $sql = "UPDATE `$target_table` SET `$target_column` = ? WHERE `$target_id_col` = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Error al preparar la consulta de actualización: " . $conn->error);
    }

    // Definir tipo de dato
    $param_type = 's';
    if ($target_column === 'territorio_id') {
        $param_type = 'i';
    }

    if ($value === null) {
        $stmt->bind_param("si", $value, $id);
    } else {
        $stmt->bind_param($param_type . "i", $value, $id);
    }

    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Lámpara actualizada correctamente.']);
    } else {
        echo json_encode(['status' => 'no-change', 'message' => 'No se detectaron cambios en el valor.']);
    }
    $stmt->close();

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error en el servidor: ' . $e->getMessage()]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
