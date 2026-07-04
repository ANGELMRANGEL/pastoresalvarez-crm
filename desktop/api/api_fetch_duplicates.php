<?php
session_start();

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Acceso no autorizado.']);
    exit();
}
require_once '../../includes/db_connection.php';
header('Content-Type: application/json');

// Desactivar ONLY_FULL_GROUP_BY para esta sesión
$conn->query("SET SESSION sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))");

// --- MODIFICADO: Recibir array de filtros ---
$filters = $_POST['filters'] ?? [];
$almas_list = [];
$error_message = '';

// Validar y limpiar filtros recibidos
if (empty($filters) || !is_array($filters)) {
    echo json_encode(['status' => 'success', 'data' => [], 'count' => 0]);
    if (isset($conn)) $conn->close();
    exit();
}

$valid_filter_keys = ['cedula', 'telefono', 'nombre', 'apellido'];
$selected_filters = array_intersect($filters, $valid_filter_keys);

// Si después de limpiar no quedan filtros válidos, retornar vacío
if (empty($selected_filters)) {
    echo json_encode(['status' => 'success', 'data' => [], 'count' => 0]);
    if (isset($conn)) $conn->close();
    exit();
}
// --- FIN MODIFICACIÓN ---

$base_sql = "
    SELECT
        a.alma_id,
        a.cedula AS `Cédula`,
        a.nombre AS `Nombre`,
        a.apellido AS `Apellido`,
        a.telefono AS `Teléfono`,
        ea.nombre_hacedor AS `Hacedor`, -- Se mantiene el Hacedor de ETAPA_ALCANCE (ea)
        
        -- CORRECCIÓN CLAVE: Uso de EXISTS para chequeo de existencia
        (CASE WHEN EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea_check WHERE ea_check.alma_id = a.alma_id) THEN 'Sí' ELSE 'No' END) AS `Alcance`,
        (CASE WHEN EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac_check WHERE eac_check.alma_id = a.alma_id) THEN 'Sí' ELSE 'No' END) AS `Acompañamiento`,
        (CASE WHEN EXISTS (SELECT 1 FROM ETAPA_FORMACION ef_check WHERE ef_check.alma_id = a.alma_id) THEN 'Sí' ELSE 'No' END) AS `Formación`
        
    FROM
        ALMAS a
    -- ÚNICO LEFT JOIN necesario: para obtener el nombre del Hacedor
    LEFT JOIN (SELECT alma_id, nombre_hacedor FROM ETAPA_ALCANCE GROUP BY alma_id) ea ON a.alma_id = ea.alma_id
    
    -- Los LEFT JOINs de etapas originales se han eliminado de aquí
";

// --- CONSTRUCCIÓN DINÁMICA DE SQL ---
$column_map = [
    'cedula'   => ['main' => 'a.cedula',   'sub' => 'cedula',   'where_check' => "cedula IS NOT NULL AND cedula != ''"],
    'telefono' => ['main' => 'a.telefono', 'sub' => 'telefono', 'where_check' => "telefono IS NOT NULL AND telefono != ''"],
    'nombre'   => ['main' => "SUBSTRING_INDEX(a.nombre, ' ', 1)", 'sub' => "SUBSTRING_INDEX(nombre, ' ', 1)", 'where_check' => "nombre IS NOT NULL AND nombre != ''"],
    'apellido' => ['main' => "SUBSTRING_INDEX(a.apellido, ' ', 1)", 'sub' => "SUBSTRING_INDEX(apellido, ' ', 1)", 'where_check' => "apellido IS NOT NULL AND apellido != ''"]
];

$main_select_cols = [];
$sub_select_cols = [];
$sub_where_checks = [];
$order_by_cols = [];
$group_by_indices = [];
$i = 1;

foreach ($selected_filters as $filter) {
    if (isset($column_map[$filter])) {
        $main_select_cols[] = $column_map[$filter]['main'];
        $sub_select_cols[] = $column_map[$filter]['sub'];
        $sub_where_checks[] = $column_map[$filter]['where_check'];
        // Usar la expresión principal para ordenar también
        $order_by_cols[] = $column_map[$filter]['main'];
        $group_by_indices[] = $i++; // Índice posicional para GROUP BY en subconsulta
    }
}

// Convertir arrays a strings para SQL
$main_group_cols_str = implode(', ', $main_select_cols);
$sub_group_cols_str = implode(', ', $sub_select_cols);
$sub_where_str = implode(' AND ', $sub_where_checks);
$order_by_str = implode(', ', $order_by_cols);


// Construir las condiciones de coincidencia para la subconsulta EXISTS
$match_conditions = [];
foreach ($selected_filters as $filter) {
    if (isset($column_map[$filter])) {
        $main_expr = $column_map[$filter]['main'];
        // Para la subconsulta, necesitamos la columna sin el alias 'a.'
        $sub_expr = str_replace('a.', 'a2.', $main_expr);
        // Si no tenía alias 'a.', le ponemos alias 'a2.'
        if (strpos($sub_expr, 'a2.') === false) {
             // Caso especial para expresiones complejas sin alias previo
             $sub_expr = str_replace(['nombre', 'apellido', 'cedula', 'telefono'], ['a2.nombre', 'a2.apellido', 'a2.cedula', 'a2.telefono'], $sub_expr);
        }
        $match_conditions[] = "($main_expr = $sub_expr)";
        $match_conditions[] = "($main_expr IS NOT NULL AND $main_expr != '')"; // Asegurar que el campo no esté vacío para ser considerado duplicado
    }
}
$exists_where_str = implode(' AND ', $match_conditions);

// Construir la consulta final usando EXISTS
// Esto garantiza que solo se muestren registros que tengan al menos una coincidencia exacta en TODOS los campos seleccionados
$sql = "
    $base_sql
    WHERE EXISTS (
        SELECT 1 FROM ALMAS a2
        WHERE a2.alma_id != a.alma_id
        AND $exists_where_str
    )
    ORDER BY " . (empty($order_by_str) ? 'a.alma_id' : $order_by_str . ', a.alma_id') . ";
";
// --- FIN CONSTRUCCIÓN DINÁMICA ---


try {
    $result = $conn->query($sql);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            // Convertir explícitamente alma_id a entero si es necesario por JS
            $row['alma_id'] = (int)$row['alma_id'];
            $almas_list[] = $row;
        }
        echo json_encode(['status' => 'success', 'data' => $almas_list, 'count' => count($almas_list)]);
    } else {
        $error_message = "Error en la consulta SQL: " . $conn->error;
        // Enviar error como JSON para que JS lo maneje
        http_response_code(500); // Internal Server Error
        echo json_encode(['status' => 'error', 'message' => $error_message]);
    }
} catch (Exception $e) {
    $error_message = "Error al cargar los datos: " . $e->getMessage();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $error_message]);
}

if (isset($conn)) $conn->close();
?>