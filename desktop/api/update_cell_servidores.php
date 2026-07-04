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
    $column_display_name = $_POST['column_display'] ?? null;
    $value_text = $_POST['value_text'] ?? null;
    $source_table = $_POST['source_table'] ?? null;

    if (!$id || !$column_display_name || !isset($value_text) || !$source_table) {
        echo json_encode(['status' => 'error', 'message' => 'Datos incompletos o falta la tabla de origen (source_table).']);
        exit;
    }
    
    // =======================================================
    // 1. MAPEO DE CONFIGURACIÓN GLOBAL
    // =======================================================
    $column_mapping = [
        
        'Servicio Fijo' => ['SERVIDORES', 'fijo', 'id', 'alma_id', 'AREAS_SERVICIO', 'area_servicio', 'id'],
        'Servicio Flotante 1' => ['SERVIDORES', 'flotante1', 'id', 'alma_id', 'AREAS_SERVICIO', 'area_servicio', 'id'],
        'Servicio Flotante 2' => ['SERVIDORES', 'flotante2', 'id', 'alma_id', 'AREAS_SERVICIO', 'area_servicio', 'id'],
        'Servicio Flotante 3' => ['SERVIDORES', 'flotante3', 'id', 'alma_id', 'AREAS_SERVICIO', 'area_servicio', 'id'],
        
        'Rol Fijo' => ['SERVIDORES', 'rol_fijo_id', 'id', 'alma_id', 'ROLES_SERVIDOR', 'rol_servidor', 'id'],
        'Rol Flotante 1' => ['SERVIDORES', 'rol_flotante1_id', 'id', 'alma_id', 'ROLES_SERVIDOR', 'rol_servidor', 'id'],
        'Rol Flotante 2' => ['SERVIDORES', 'rol_flotante2_id', 'id', 'alma_id', 'ROLES_SERVIDOR', 'rol_servidor', 'id'],
        'Rol Flotante 3' => ['SERVIDORES', 'rol_flotante3_id', 'id', 'alma_id', 'ROLES_SERVIDOR', 'rol_servidor', 'id'],

        'Cedula' => ['ALMAS', 'cedula', 'alma_id', 'alma_id'],
        'Nombre' => ['ALMAS', 'nombre', 'alma_id', 'alma_id'],
        'Apellido' => ['ALMAS', 'apellido', 'alma_id', 'alma_id'],
        'Telefono' => ['ALMAS', 'telefono', 'alma_id', 'alma_id'],
        'Sexo' => ['ALMAS', 'sexo', 'alma_id', 'alma_id'],
        'Edad referencial' => ['ALMAS', 'rango_edad_id', 'alma_id', 'alma_id', 'RANGO_EDAD', 'rango', 'id'],
        'Direccion (referencial)' => ['ALMAS', 'sector', 'alma_id', 'alma_id'],
        'Nombre y Apellido del Hacedor' => ['ETAPA_ALCANCE', 'cedula_hacedor', 'id', null, 'OBREROS', 'nombre_completo', 'cedula'],
        'Fecha Ingreso' => ['ETAPA_ALCANCE', 'fecha_ingreso_alcance', 'id', null],
        'Necesidad Inmediata' => ['ETAPA_ALCANCE', 'necesidad_inmediata', 'id', null],
        'Via de llegada' => ['ETAPA_ALCANCE', 'via_llegada_alcance_id', 'id', null, 'VIA_LLEGADA_ALCANCE', 'nombre', 'id'],
        'Estatus' => ['ETAPA_ALCANCE', 'estatus_alcance_id', 'id', null, 'ESTATUS_DE_ALCANCE', 'estatus', 'id'],
        'Fecha del ultimo estatus' => ['ETAPA_ALCANCE', 'fecha_ultimo_estatus_alcance', 'id', null],
        'Estrategia' => ['ETAPA_ALCANCE', 'estrategia_alcance', 'id', null],
        'Observaciones' => ['ETAPA_ALCANCE', 'observaciones_alcance', 'id', null],
    ];

    $column_display_name = trim($column_display_name);

    if (!isset($column_mapping[$column_display_name])) {
        throw new Exception("Columna de visualización '{$column_display_name}' no mapeada.");
    }

    $mapping = $column_mapping[$column_display_name];
    $target_table = $mapping[0];
    $target_column = $mapping[1];
    $target_id_col = $mapping[2];
    $source_id_getter_col = $mapping[3] ?? null;

    $actual_id_for_update = $id; 
    $value_to_update = $value_text; 

    // 2. OBTENER ID DEL REGISTRO OBJETIVO
    if ($target_table !== $source_table) {
        if ($source_id_getter_col) {
            $stmt_get_target_id = $conn->prepare("SELECT `$source_id_getter_col` FROM `{$source_table}` WHERE id = ?");
            if (!$stmt_get_target_id) { throw new Exception("Error al preparar la consulta para obtener el ID objetivo: " . $conn->error); }
            $stmt_get_target_id->bind_param("i", $id);
            $stmt_get_target_id->execute();
            $result_target_id = $stmt_get_target_id->get_result();
            if ($row_target_id = $result_target_id->fetch_assoc()) {
                $actual_id_for_update = $row_target_id[$source_id_getter_col]; 
            } else {
                throw new Exception("No se encontró el ID objetivo en la tabla de origen '{$source_table}' para el ID {$id}.");
            }
            $stmt_get_target_id->close();
        }
    }

    // 3. MANEJAR BÚSQUEDA DE VALORES (Lookups)
    $is_lookup_required = isset($mapping[4]);
    
    if ($is_lookup_required) { 
        $lookup_table = $mapping[4];
        $lookup_col = $mapping[5];
        $return_col = $mapping[6];
        
        if (empty(trim($value_text))) {
            $value_to_update = NULL;
        } else {
            if ($lookup_table === 'OBREROS' && $lookup_col === 'nombre_completo') {
                // Special handling for OBREROS name lookup via ALMAS
                $stmt_lookup = $conn->prepare("SELECT O.cedula AS `$return_col` FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) = ?");
            } else {
                $stmt_lookup = $conn->prepare("SELECT `$return_col` FROM `$lookup_table` WHERE `$lookup_col` = ?");
            }
            
            if (!$stmt_lookup) { throw new Exception("Error al preparar la consulta de búsqueda de valor: " . $conn->error); }
            $stmt_lookup->bind_param("s", $value_text);
            $stmt_lookup->execute();
            $result_lookup = $stmt_lookup->get_result();
            if ($row_lookup = $result_lookup->fetch_assoc()) {
                $value_to_update = $row_lookup[$return_col];
            } else {
                throw new Exception("El valor '{$value_text}' no se encontró en la tabla de referencia '{$lookup_table}'.");
            }
            $stmt_lookup->close();
        }
    }

    // 4. MANEJAR CONVERSIÓN DE FECHA Y VALOR FINAL
    $date_columns = ['fecha_ingreso_alcance', 'fecha_ultimo_estatus_alcance'];

    if (in_array($target_column, $date_columns) && !empty($value_to_update)) {
        $date_obj = DateTime::createFromFormat('d/m/Y', $value_to_update);
        if ($date_obj) {
            $value_to_update = $date_obj->format('Y-m-d');
        } else if (!empty(trim($value_to_update))) {
            throw new Exception("Formato de fecha inválido. Use DD/MM/YYYY.");
        }
    } else if (trim((string)$value_to_update) === '') {
        $value_to_update = NULL;
    }

    // 5. PREPARAR Y EJECUTAR UPDATE (Lógica corregida para NULL)
    $sql = "UPDATE `$target_table` SET `$target_column` = ? WHERE `$target_id_col` = ?";
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
        throw new Exception("Error en la preparación de la consulta de actualización: " . $conn->error);
    }
    
    $is_int_column = (
        $target_column === 'fijo' || 
        strpos($target_column, 'flotante') !== false || 
        strpos($target_column, 'rol_') !== false || 
        substr($target_column, -3) === '_id'
    );
    
    $type_for_value = 's'; // Default 's' para manejar NULL

    if ($value_to_update !== NULL) {
        $type_for_value = $is_int_column ? 'i' : 's';
    } 
    
    $type_for_id = 'i';
    $types = $type_for_value . $type_for_id; // e.g., "si", "ii"
    
    $stmt->bind_param($types, $value_to_update, $actual_id_for_update);
    
    if (!$stmt->execute()) {
         // Corregido: Sin 'Z' ni 'T'
         throw new Exception("Error al ejecutar la actualización: " . $stmt->error);
    }
    
    if ($stmt->affected_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Registro actualizado.']);
    } else {
        echo json_encode(['status' => 'no-change', 'message' => 'No se realizaron cambios o el valor es el mismo.']);
    }
    $stmt->close();

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error inesperado en el servidor: ' . $e->getMessage()]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>