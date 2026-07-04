<?php
session_start();

// Verificar si el usuario está logueado
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado. Por favor, inicie sesión.']);
    exit();
}

require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

// Tablas de Etapa que tienen la llave foránea alma_id y necesitan reasignación
$etapa_tables = [
    'ETAPA_ALCANCE',
    'ETAPA_ACOMPANAMIENTO',
    'ETAPA_FORMACION'
    // Añade aquí cualquier otra tabla que dependa de ALMAS.alma_id
];

$response = ['status' => 'error', 'message' => 'Petición inválida.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);

    $alma_ids_str = $data['alma_ids'] ?? '';

    if (empty($alma_ids_str)) {
        $response['message'] = 'IDs de almas no proporcionados para la fusión.';
        echo json_encode($response);
        exit;
    }

    $alma_ids = array_map('trim', explode(',', $alma_ids_str));
    $alma_ids = array_filter($alma_ids, 'is_numeric');

    if (count($alma_ids) < 2) {
        $response['message'] = 'Se requieren al menos dos IDs válidos para la fusión.';
        echo json_encode($response);
        exit;
    }

    // Determinar el Master ID (el más bajo por convención)
    sort($alma_ids, SORT_NUMERIC);
    $target_alma_id = (int)$alma_ids[0];
    $source_alma_ids = array_map('intval', array_slice($alma_ids, 1));

    // --- Preparar placeholders y tipos para las consultas ---

    // Para seleccionar TODOS los registros (maestro + duplicados)
    $all_alma_ids_for_select = array_merge([$target_alma_id], $source_alma_ids);
    $placeholders_all = implode(',', array_fill(0, count($all_alma_ids_for_select), '?'));
    $types_all = str_repeat('i', count($all_alma_ids_for_select));

    // Para seleccionar/eliminar solo los DUPLICADOS
    $duplicate_ids_placeholder = implode(',', array_fill(0, count($source_alma_ids), '?'));
    $types_source = str_repeat('i', count($source_alma_ids));


    $total_reassigned = 0;
    $total_deleted = 0;
    $total_deleted_conflicts = 0;

    // --- Iniciar Transacción de Base de Datos ---
    $conn->begin_transaction();

    try {

        // --- INICIO DE LA LÓGICA DE CONSOLIDACIÓN Y UPDATE ---

        // 1. Obtener todos los registros de ALMAS involucrados
        $source_alma_records = [];
        $sql_select_all = "SELECT * FROM ALMAS WHERE alma_id IN ({$placeholders_all})";
        $stmt_select_all = $conn->prepare($sql_select_all);

        // bind_param para el SELECT
        $stmt_select_all->bind_param($types_all, ...$all_alma_ids_for_select);

        $stmt_select_all->execute();
        $result_select_all = $stmt_select_all->get_result();

        while ($row = $result_select_all->fetch_assoc()) {
            $source_alma_records[(string)$row['alma_id']] = $row;
        }
        $stmt_select_all->close();

        // 2. Calcular los datos consolidados
        $master_record = $source_alma_records[(string)$target_alma_id] ?? null;

        if (!$master_record) {
            throw new Exception("No se encontró el registro maestro (ID: {$target_alma_id}). La fusión no puede continuar.");
        }

        $consolidated_data = $master_record;

        foreach ($source_alma_ids as $source_id) {
            $source_record = $source_alma_records[(string)$source_id] ?? null;
            if ($source_record) {
                foreach ($source_record as $key => $value) {
                    // Lógica de "rellenar huecos":
                    if ($key !== 'alma_id' && (empty($consolidated_data[$key]) || $consolidated_data[$key] === '0') && !empty($value) && $value !== '0') {
                        $consolidated_data[$key] = $value;
                    }
                }
            }
        }

        // 3. Construir y ejecutar el UPDATE en el registro MAESTRO

        $set_clause = [];
        $update_values = []; // Usar un array numérico simple
        $types_update = '';

        // Asegurarse de no incluir alma_id en la cláusula SET
        if (isset($consolidated_data['alma_id'])) {
            unset($consolidated_data['alma_id']);
        }

        // --- Construir la cláusula SET, la cadena de tipos y el array de valores ---
        foreach ($consolidated_data as $key => $value) {
            $set_clause[] = "`" . $key . "` = ?";
            $update_values[] = $value; // Añadir valor al array numérico

            // Determinar tipo (simple: i para int/bool, d para float/double, s para el resto)
            // Trata NULL como string 's' para bind_param
            if (is_int($value) || is_bool($value)) {
                $types_update .= 'i';
            } elseif (is_float($value) || is_double($value)) {
                $types_update .= 'd';
            } else {
                $types_update .= 's';
            }
        }

        // Solo ejecutar el UPDATE si hay algo que cambiar
        if (!empty($set_clause)) {
            // Añadir el tipo y valor del alma_id para la cláusula WHERE al final
            $types_update .= 'i';
            $update_values[] = $target_alma_id;

            // Preparar el statement
            $sql_update_master = "UPDATE ALMAS SET " . implode(', ', $set_clause) . " WHERE alma_id = ?";
            $stmt_update_master = $conn->prepare($sql_update_master);
            if (!$stmt_update_master) {
                 throw new Exception("Fallo al preparar el UPDATE maestro: " . $conn->error);
            }

            // Usar el operador ... para pasar los valores del array numérico
            $bindSuccess = $stmt_update_master->bind_param($types_update, ...$update_values);
            if (!$bindSuccess) {
                 throw new Exception("Fallo al vincular parámetros para UPDATE maestro: " . $stmt_update_master->error);
            }

            // Ejecutar el UPDATE
            if (!$stmt_update_master->execute()) {
                 throw new Exception("Fallo al ejecutar el UPDATE maestro: " . $stmt_update_master->error);
            }
            $stmt_update_master->close();
        }
        // --- FIN DE LA LÓGICA DE CONSOLIDACIÓN Y UPDATE ---


        // --- INICIO DE GESTIÓN DE ETAPAS (Reasignación y Eliminación de Conflictos) ---

        // 4. GESTIÓN DE CONFLICTOS Y REASIGNACIÓN
        foreach ($etapa_tables as $table) {

            // --- PASO 4a: ELIMINACIÓN FORZADA DE REGISTROS DUPLICADOS EN ETAPA ---
            // Solo si hay source_alma_ids para eliminar
            if (!empty($source_alma_ids)) {
                // NOTA: Esta eliminación forzada es para evitar conflictos de claves primarias/únicas
                // en el paso 4b (reasignación), si el registro maestro ya tiene un registro de etapa.
                $sql_delete_source = "DELETE FROM {$table} WHERE alma_id IN ({$duplicate_ids_placeholder})";
                $stmt_delete_source = $conn->prepare($sql_delete_source);
                if (!$stmt_delete_source) {
                    throw new Exception("Fallo en la preparación del DELETE forzado para tabla {$table}: " . $conn->error);
                }

                $stmt_delete_source->bind_param($types_source, ...$source_alma_ids);

                $stmt_delete_source->execute();
                $total_deleted_conflicts += $stmt_delete_source->affected_rows;
                $stmt_delete_source->close();
            }

            // --- PASO 4b: REASIGNACIÓN ---
            // Solo si hay source_alma_ids para reasignar desde
             if (!empty($source_alma_ids)) {
                 $sql_reassign = "UPDATE {$table} SET alma_id = ? WHERE alma_id IN ({$duplicate_ids_placeholder})";
                 $stmt_reassign = $conn->prepare($sql_reassign);
                 if (!$stmt_reassign) {
                      throw new Exception("Fallo en la preparación del UPDATE para tabla {$table}: " . $conn->error);
                 }

                 $bind_params_reassign = array_merge([$target_alma_id], $source_alma_ids);
                 $types_reassign = 'i' . str_repeat('i', count($source_alma_ids));

                 $bind_success = $stmt_reassign->bind_param($types_reassign, ...$bind_params_reassign);

                 if (!$bind_success || !$stmt_reassign->execute()) {
                     $error = $stmt_reassign->error;
                     $errno = $stmt_reassign->errno;
                     $stmt_reassign->close();
                     // Ignorar el error 1062 (clave duplicada), pero lanzar cualquier otro error.
                     if ($errno !== 1062) {
                          throw new Exception("Fallo CRÍTICO de base de datos en tabla {$table}: " . $error);
                     }
                     // Si es 1062, la eliminación previa ya debió haber evitado el conflicto,
                     // o se asume que la estructura de la tabla lo permite y simplemente se omite.
                 } else {
                    $total_reassigned += $stmt_reassign->affected_rows;
                    $stmt_reassign->close();
                 }
             }
        }

        // 5. ELIMINAR los registros ALMAS duplicados
        // Solo si hay source_alma_ids para eliminar
        if (!empty($source_alma_ids)) {
            $sql_delete = "DELETE FROM ALMAS WHERE alma_id IN ({$duplicate_ids_placeholder})";
            $stmt_delete = $conn->prepare($sql_delete);
            if (!$stmt_delete) {
                 throw new Exception("Fallo en la preparación del DELETE para ALMAS: " . $conn->error);
            }

            $stmt_delete->bind_param($types_source, ...$source_alma_ids);

            $stmt_delete->execute();
            $total_deleted = $stmt_delete->affected_rows;
            $stmt_delete->close();
        }

        // 6. Commit
        $conn->commit();

        $message_conflicts = $total_deleted_conflicts > 0
            ? " (Se **ELIMINARON** {$total_deleted_conflicts} registros de etapa duplicados para evitar conflictos)."
            : "";

        $response = [
            'status' => 'success',
            'message' => "Fusión exitosa. ID Maestro: {$target_alma_id} (actualizado). Registros eliminados de ALMAS: {$total_deleted}.{$message_conflicts}",
            'master_id' => $target_alma_id,
            'ids_eliminados' => $source_alma_ids
        ];

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Error de Fusión de Almas: " . $e->getMessage());
        // Enviar un mensaje de error más específico si es posible
        $response['message'] = 'Error de base de datos durante la fusión: ' . $e->getMessage();
        // Considerar enviar un código de error HTTP diferente, como 500
        http_response_code(500);
    }
}
echo json_encode($response);

if (isset($conn)) $conn->close();
?>