<?php
session_start();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Acceso no autorizado.']);
    exit();
}

require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => 'Petición inválida.'];

$etapa_tables = [
    'ETAPA_ALCANCE', 
    'ETAPA_ACOMPANAMIENTO', 
    'ETAPA_FORMACION'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $alma_ids = $data['alma_ids'] ?? [];

    if (count($alma_ids) < 2) {
        $response['message'] = 'Se necesitan al menos dos almas para fusionar.';
        echo json_encode($response);
        exit;
    }

    sort($alma_ids, SORT_NUMERIC);
    $target_alma_id = array_shift($alma_ids);
    $source_alma_ids = $alma_ids;
    $all_alma_ids_for_select = array_map('intval', array_merge([$target_alma_id], $source_alma_ids));
    $placeholders_all = implode(',', array_fill(0, count($all_alma_ids_for_select), '?'));

    $preview_data = [
        'target_alma_id' => $target_alma_id,
        'consolidated_alma_data' => [],
        'source_alma_records' => [],
        'etapa_previews' => []
    ];

    try {
        $types = str_repeat('i', count($all_alma_ids_for_select));
        
        // --- 1. Obtener TODOS los registros originales de ALMAS ---
        // El SELECT * incluye Hacedor
        $sql_select_all = "SELECT * FROM ALMAS WHERE alma_id IN ({$placeholders_all})";
        $stmt_select_all = $conn->prepare($sql_select_all);
        
        $bind_params = [];
        foreach ($all_alma_ids_for_select as &$val) {
            $bind_params[] = &$val;
        }
        call_user_func_array([$stmt_select_all, 'bind_param'], array_merge([$types], $bind_params));
        
        $stmt_select_all->execute();
        $result_select_all = $stmt_select_all->get_result();
        
        while ($row = $result_select_all->fetch_assoc()) {
            $preview_data['source_alma_records'][(string)$row['alma_id']] = $row;
        }
        $stmt_select_all->close();


        // --- 2. Simular consolidación ---
        
        $master_record = $preview_data['source_alma_records'][(string)$target_alma_id] ?? null;

        if ($master_record) {
             $consolidated_data = $master_record;
             
             foreach ($source_alma_ids as $source_id) {
                 $source_record = $preview_data['source_alma_records'][(string)$source_id] ?? null;
                 if ($source_record) {
                     // Esta lógica simula el "rellenar huecos" para TODOS los campos, incluyendo hacedor.
                     foreach ($source_record as $key => $value) {
                         if ($key !== 'alma_id' && (empty($consolidated_data[$key]) || $consolidated_data[$key] === '0') && !empty($value) && $value !== '0') {
                             $consolidated_data[$key] = $value;
                         }
                     }
                 }
             }
             $preview_data['consolidated_alma_data'] = $consolidated_data;
        } else {
             $preview_data['consolidated_alma_data'] = [];
        }


        // --- 3. Obtener registros de ETAPA ---
        
        $sql_select_base = "SELECT * FROM %s WHERE alma_id IN ({$placeholders_all})";

        foreach ($etapa_tables as $table_name) {
             $sql_etapa = sprintf($sql_select_base, $table_name);
             $stmt_etapa = $conn->prepare($sql_etapa);
             
             if (!$stmt_etapa) {
                 $preview_data['etapa_previews'][$table_name] = ["ERROR" => "Fallo al preparar la consulta: " . $conn->error];
                 continue;
             }
             
             $bind_params_etapa = [];
             foreach ($all_alma_ids_for_select as &$val) {
                 $bind_params_etapa[] = &$val;
             }
             call_user_func_array([$stmt_etapa, 'bind_param'], array_merge([$types], $bind_params_etapa));

             $stmt_etapa->execute();
             $etapa_entries = $stmt_etapa->get_result()->fetch_all(MYSQLI_ASSOC);
             $stmt_etapa->close();
             
             $preview_data['etapa_previews'][$table_name] = [];
             foreach ($etapa_entries as $entry) {
                 $entry['source_id'] = $entry['alma_id'];
                 $preview_data['etapa_previews'][$table_name][] = $entry;
             }
        }

        $response = ['status' => 'success', 'message' => 'Preview de fusión generada con éxito.', 'preview_data' => $preview_data];
        echo json_encode($response);

    } catch (Exception $e) {
        $response['message'] = 'Error de base de datos al generar la previsualización: ' . $e->getMessage();
        http_response_code(500);
        echo json_encode($response);
    }

} else {
    echo json_encode($response);
}

if (isset($conn)) $conn->close();
?>