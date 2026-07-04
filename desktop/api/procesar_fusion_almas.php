<?php
session_start(); // Start the session

// Check if the user is logged in
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado. Por favor, inicie sesi贸n.']);
    exit();
}

require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Petici贸n inv谩lida.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $alma_ids = $data['alma_ids'] ?? [];

    if (count($alma_ids) < 2) {
        $response['message'] = 'Se necesitan al menos dos almas para fusionar.';
        echo json_encode($response);
        exit;
    }

    // Sort IDs to find the lowest one (target) and highest one
    sort($alma_ids, SORT_NUMERIC);
    $target_alma_id = array_shift($alma_ids); // The first element is the lowest
    $source_alma_ids = $alma_ids; // The rest are the sources

    // Get all alma records involved in the merge
    $all_alma_ids_for_select = array_merge([$target_alma_id], $source_alma_ids);
    $placeholders_all = implode(',', array_fill(0, count($all_alma_ids_for_select), '?'));
    $types_all = str_repeat('i', count($all_alma_ids_for_select));

    $sql_select_almas = "SELECT * FROM ALMAS WHERE alma_id IN ({$placeholders_all}) ORDER BY alma_id ASC";
    $stmt_select_almas = $conn->prepare($sql_select_almas);
    $stmt_select_almas->bind_param($types_all, ...$all_alma_ids_for_select);
    $stmt_select_almas->execute();
    $result_almas = $stmt_select_almas->get_result();
    $alma_records = [];
    while ($row = $result_almas->fetch_assoc()) {
        $alma_records[$row['alma_id']] = $row;
    }
    $stmt_select_almas->close();

    // Identify master record and highest ID record
    $master_record = $alma_records[$target_alma_id];
    $highest_id_record = null;
    if (!empty($source_alma_ids)) {
        $highest_source_id = max($source_alma_ids);
        // Ensure highest_source_id actually exists in alma_records (it should)
        if (isset($alma_records[$highest_source_id])) {
            $highest_id_record = $alma_records[$highest_source_id];
        }
    }

    // Ensure the target_alma_id record exists
    if (!isset($alma_records[$target_alma_id])) {
        $response['message'] = 'El ID de alma objetivo no se encontr贸.';
        echo json_encode($response);
        exit;
    }

    $consolidated_data = $alma_records[$target_alma_id]; // Start with the target record's data

    // Dynamically get column names from the first record to consolidate (excluding alma_id)
    $fields_to_consolidate = array_keys($consolidated_data);
    $fields_to_consolidate = array_diff($fields_to_consolidate, ['alma_id']);

    // Iterate through all source alma records to consolidate data
    // Prioritize non-empty values from any source to fill in blanks in the consolidated data.
    // If a field in consolidated_data is already non-empty, it will not be overwritten
    // by a different non-empty value from a source, thus preserving the value from the
    // lowest ID record in case of conflicts.
    foreach ($source_alma_ids as $source_id) {
        if (isset($alma_records[$source_id])) { // Ensure source record exists
            $current_source_record = $alma_records[$source_id];
            foreach ($fields_to_consolidate as $field) {
                $source_val = $current_source_record[$field] ?? null;

                // If the consolidated data for this field is currently empty (or null),
                // and the current source record has a non-empty value, use it.
                // This ensures that all available data is "copilado" (compiled/gathered).
                if (
                    (empty($consolidated_data[$field]) || $consolidated_data[$field] === null) &&
                    (!empty($source_val) || $source_val === '0')
                ) { // '0' can be a valid non-empty value
                    $consolidated_data[$field] = $source_val;
                }
                // If consolidated_data[$field] is already non-empty, we keep its current value.
                // This means the value from the lowest ID record (target) or the first source
                // that had a non-empty value will be retained in case of conflicts where
                // multiple records have different non-empty values for the same field.
            }
        }
    }

    $conn->begin_transaction();

    try {
        // Update the master ALMAS record with consolidated data
        $update_fields = [];
        $update_params = [];
        $update_types = '';

        foreach ($consolidated_data as $field => $value) {
            if ($field !== 'alma_id') { // Don't update alma_id
                $update_fields[] = "`{$field}` = ?";
                $update_params[] = $value;
                // Determine type for bind_param. 's' for string, 'i' for int, 'd' for double, 'b' for blob
                // This is a simplified approach. For robust solution, you'd query column types.
                // For now, assuming most are strings or can be treated as such.
                if (is_int($value)) {
                    $update_types .= 'i';
                } elseif (is_float($value)) {
                    $update_types .= 'd';
                } else {
                    $update_types .= 's';
                }
            }
        }
        $update_params[] = $target_alma_id;
        $update_types .= 'i'; // Type for alma_id

        $sql_update_master = "UPDATE ALMAS SET " . implode(', ', $update_fields) . " WHERE alma_id = ?";
        $stmt_update_master = $conn->prepare($sql_update_master);
        // Use call_user_func_array for bind_param with dynamic arguments
        call_user_func_array([$stmt_update_master, 'bind_param'], array_merge([$update_types], $update_params));
        $stmt_update_master->execute();
        $stmt_update_master->close();

        // --- START CONFIRMATION ---
        // Re-fetch the updated target record to confirm data integrity
        $sql_verify = "SELECT * FROM ALMAS WHERE alma_id = ?";
        $stmt_verify = $conn->prepare($sql_verify);
        $stmt_verify->bind_param('i', $target_alma_id);
        $stmt_verify->execute();
        $result_verify = $stmt_verify->get_result();
        $verified_record = $result_verify->fetch_assoc();
        $stmt_verify->close();

        if (!$verified_record) {
            throw new mysqli_sql_exception("Verification failed: Target alma record not found after update.");
        }

        // Compare consolidated_data with the verified_record
        $data_mismatch = false;
        foreach ($fields_to_consolidate as $field) {
            $consolidated_val = $consolidated_data[$field] ?? null;
            $verified_val = $verified_record[$field] ?? null;

            // Cast to string for comparison to handle potential type differences from DB fetch
            if ((string) $consolidated_val !== (string) $verified_val) {
                $data_mismatch = true;
                break;
            }
        }

        if ($data_mismatch) {
            throw new mysqli_sql_exception("Verification failed: Consolidated data does not match saved data.");
        }
        // --- END CONFIRMATION ---

        $placeholders = implode(',', array_fill(0, count($source_alma_ids), '?'));
        $types = str_repeat('i', count($source_alma_ids));

        // Update related tables
        $tables_to_update = ['ETAPA_ALCANCE', 'ETAPA_ACOMPANAMIENTO', 'ETAPA_FORMACION'];
        // For each ETAPA table, identify the columns that define a unique "stage" entry
        // beyond just alma_id. Based on the schema, 'estatus_alcance_id' seems to be the key.
        // IMPORTANT: Confirm these column names are correct for your actual database schema.
        $unique_stage_cols = [
            'ETAPA_ALCANCE' => ['estatus_alcance_id'],
            'ETAPA_ACOMPANAMIENTO' => ['estatus_acompanamiento_id'],
            'ETAPA_FORMACION' => ['estatus_formacion_id']
        ];

        foreach ($tables_to_update as $table) {
            // Ensure unique stage columns are defined for this table
            if (!isset($unique_stage_cols[$table])) {
                throw new mysqli_sql_exception("Unique stage columns not defined for table: {$table}");
            }
            $stage_defining_cols = $unique_stage_cols[$table];

            // 1. Collect all relevant ETAPA_ entries for all alma_ids involved
            $all_alma_ids_for_select_placeholders = implode(',', array_fill(0, count($all_alma_ids_for_select), '?'));
            $all_alma_ids_for_select_types = str_repeat('i', count($all_alma_ids_for_select));

            $sql_select_all_related_entries = "SELECT * FROM {$table} WHERE alma_id IN ({$all_alma_ids_for_select_placeholders})";
            $stmt_select_all_related_entries = $conn->prepare($sql_select_all_related_entries);
            $stmt_select_all_related_entries->bind_param($all_alma_ids_for_select_types, ...$all_alma_ids_for_select);
            $stmt_select_all_related_entries->execute();
            $result_all_related_entries = $stmt_select_all_related_entries->get_result();
            $all_related_entries = [];
            while ($row = $result_all_related_entries->fetch_assoc()) {
                $all_related_entries[] = $row;
            }
            $stmt_select_all_related_entries->close();
            error_log("DEBUG: Table {$table} - All related entries: " . print_r($all_related_entries, true));

            // 2. Consolidate ETAPA_ entries by keeping only the most recent one based on date
            $date_column = '';
            switch ($table) {
                case 'ETAPA_ALCANCE':
                    $date_column = 'fecha_ingreso_alcance';
                    break;
                case 'ETAPA_ACOMPANAMIENTO':
                    $date_column = 'fecha_ingreso_acompanamiento';
                    break;
                case 'ETAPA_FORMACION':
                    $date_column = 'fecha_ingreso_formacion';
                    break;
                default:
                    // Should not happen if tables_to_update is correctly defined
                    error_log("ERROR: Unknown ETAPA table encountered: {$table}");
                    continue 2; // Skip to the next table in the outer loop
            }

            $latest_entry = null;
            $latest_timestamp = 0; // Use timestamp for comparison

            foreach ($all_related_entries as $entry) {
                $current_date_str = $entry[$date_column] ?? null;
                if ($current_date_str) {
                    $current_timestamp = strtotime($current_date_str);
                    if ($current_timestamp > $latest_timestamp) {
                        $latest_timestamp = $current_timestamp;
                        $latest_entry = $entry;
                    }
                }
            }

            $consolidated_unique_stages = [];
            if ($latest_entry) {
                $consolidated_unique_stages[] = $latest_entry;
            }
            error_log("DEBUG: Table {$table} - Consolidated unique stages: " . print_r($consolidated_unique_stages, true));

            // 3. Delete all old ETAPA_ entries for the alma_ids involved
            $sql_delete_old_related = "DELETE FROM {$table} WHERE alma_id IN ({$all_alma_ids_for_select_placeholders})";
            $stmt_delete_old_related = $conn->prepare($sql_delete_old_related);
            $stmt_delete_old_related->bind_param($all_alma_ids_for_select_types, ...$all_alma_ids_for_select);
            $stmt_delete_old_related->execute();
            $stmt_delete_old_related->close();
            error_log("DEBUG: Table {$table} - Deleted old entries for alma_ids: " . implode(',', $all_alma_ids_for_select));

            // 4. Insert consolidated ETAPA_ entries, all pointing to the target_alma_id
            if (!empty($consolidated_unique_stages)) {
                $insert_cols = [];
                $insert_placeholders = [];
                $insert_values = [];
                $insert_types = '';

                // Get column names from the first consolidated entry (excluding 'id' as it's auto-increment)
                $first_entry = reset($consolidated_unique_stages);
                foreach ($first_entry as $col_name => $col_value) {
                    if ($col_name !== 'id') {
                        $insert_cols[] = "`{$col_name}`";
                    }
                }

                foreach ($consolidated_unique_stages as $entry) {
                    $current_placeholders = [];
                    $current_values = [];
                    $current_types = '';
                    foreach ($insert_cols as $col_name_with_backticks) {
                        $col_name = trim($col_name_with_backticks, '`'); // Remove backticks
                        $current_placeholders[] = '?';
                        $value = $entry[$col_name] ?? null;

                        // Special handling for alma_id: always set to target_alma_id
                        if ($col_name === 'alma_id') {
                            $value = $target_alma_id;
                        }

                        $current_values[] = $value;
                        if (is_int($value)) {
                            $current_types .= 'i';
                        } elseif (is_float($value)) {
                            $current_types .= 'd';
                        } else {
                            $current_types .= 's';
                        }
                    }
                    $insert_placeholders[] = '(' . implode(',', $current_placeholders) . ')';
                    $insert_values = array_merge($insert_values, $current_values);
                    $insert_types .= $current_types;
                }

                $sql_insert_new_related = "INSERT INTO {$table} (" . implode(', ', $insert_cols) . ") VALUES " . implode(', ', $insert_placeholders);
                error_log("DEBUG: Table {$table} - SQL Insert: " . $sql_insert_new_related);
                error_log("DEBUG: Table {$table} - Insert Types: " . $insert_types);
                error_log("DEBUG: Table {$table} - Insert Values: " . print_r($insert_values, true));

                $stmt_insert_new_related = $conn->prepare($sql_insert_new_related);
                call_user_func_array([$stmt_insert_new_related, 'bind_param'], array_merge([$insert_types], $insert_values));
                $stmt_insert_new_related->execute();
                $stmt_insert_new_related->close();
                error_log("DEBUG: Table {$table} - Insert successful.");
            } else {
                error_log("DEBUG: Table {$table} - No unique stages to insert.");
            }
        }

        // Delete from ALMAS table
        $sql_delete = "DELETE FROM ALMAS WHERE alma_id IN ({$placeholders})";
        $stmt_delete = $conn->prepare($sql_delete);
        $stmt_delete->bind_param($types, ...$source_alma_ids);
        $stmt_delete->execute();
        $stmt_delete->close();

        $conn->commit();
        $response['status'] = 'success';
        $response['message'] = 'Almas fusionadas con 茅xito en el ID ' . $target_alma_id . '. OK';

    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $response['message'] = 'Error en la base de datos al fusionar: ' . $e->getMessage();
    }
}

echo json_encode($response);
?>