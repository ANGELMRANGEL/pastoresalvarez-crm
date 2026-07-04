<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

// --- MAPEO DE COLUMNAS ---
$column_map = [
    'TOMADEDATOS' => [
        'cedula' => ['table' => 'TOMADEDATOS', 'column' => 'cedula', 'type' => 'direct', 'id_col' => 'id'],
        'nombre' => ['table' => 'TOMADEDATOS', 'column' => 'nombre', 'type' => 'direct', 'id_col' => 'id'],
        'apellido' => ['table' => 'TOMADEDATOS', 'column' => 'apellido', 'type' => 'direct', 'id_col' => 'id'],
        'telefono' => ['table' => 'TOMADEDATOS', 'column' => 'telefono', 'type' => 'direct', 'id_col' => 'id'],
        'edad' => ['table' => 'TOMADEDATOS', 'column' => 'edad', 'type' => 'direct', 'id_col' => 'id'],
        'peticion_oracion' => ['table' => 'TOMADEDATOS', 'column' => 'peticion_oracion', 'type' => 'direct', 'id_col' => 'id'],
        'captador' => ['table' => 'TOMADEDATOS', 'column' => 'captador', 'type' => 'direct', 'id_col' => 'id'],
        'rango_edad_id' => ['table' => 'TOMADEDATOS', 'column' => 'rango_edad_id', 'type' => 'fk_lookup', 'fk_table' => 'RANGO_EDAD', 'fk_value_col' => 'rango', 'fk_id_col' => 'id', 'id_col' => 'id'],
        'hacedor_cedula' => ['table' => 'TOMADEDATOS', 'column' => 'hacedor_cedula', 'type' => 'fk_lookup', 'fk_table' => 'OBREROS', 'fk_value_col' => 'nombre_completo', 'fk_id_col' => 'cedula', 'id_col' => 'id'],
    ],
    'ETAPA_ALCANCE' => [
        'Fecha Ingreso' => ['table' => 'ETAPA_ALCANCE', 'column' => 'fecha_ingreso_alcance', 'type' => 'direct', 'id_col' => 'id_alcance'],
        'Necesidad Inmediata' => ['table' => 'ETAPA_ALCANCE', 'column' => 'necesidad_inmediata', 'type' => 'direct', 'id_col' => 'id_alcance'],
        'Via de llegada' => ['table' => 'ETAPA_ALCANCE', 'column' => 'via_de_llegada_alcance', 'type' => 'direct', 'id_col' => 'id_alcance'],
        'Fecha del ultimo estatus' => ['table' => 'ETAPA_ALCANCE', 'column' => 'fecha_ultimo_estatus_alcance', 'type' => 'direct', 'id_col' => 'id_alcance'],
        'Estrategia' => ['table' => 'ETAPA_ALCANCE', 'column' => 'estrategia_alcance', 'type' => 'direct', 'id_col' => 'id_alcance'],
        'Observaciones' => ['table' => 'ETAPA_ALCANCE', 'column' => 'observaciones_alcance', 'type' => 'direct', 'id_col' => 'id_alcance'],
        'Nombre' => ['table' => 'ALMAS', 'column' => 'nombre', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ALCANCE', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_alcance'],
        'Apellido' => ['table' => 'ALMAS', 'column' => 'apellido', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ALCANCE', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_alcance'],
        'Telefono' => ['table' => 'ALMAS', 'column' => 'telefono', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ALCANCE', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_alcance'],
        'Sexo' => ['table' => 'ALMAS', 'column' => 'sexo', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ALCANCE', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_alcance'],
        'Direccion (referencial)' => ['table' => 'ALMAS', 'column' => 'sector', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ALCANCE', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_alcance'],
        'Edad referencial' => ['table' => 'ALMAS', 'column' => 'rango_edad_id', 'type' => 'fk_lookup', 'fk_table' => 'RANGO_EDAD', 'fk_value_col' => 'rango', 'fk_id_col' => 'id', 'lookup_table' => 'ETAPA_ALCANCE', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_alcance'],
        'Estatus' => ['table' => 'ETAPA_ALCANCE', 'column' => 'estatus_alcance_id', 'type' => 'fk_lookup', 'fk_table' => 'ESTATUS_DE_ALCANCE', 'fk_value_col' => 'estatus', 'fk_id_col' => 'id', 'id_col' => 'id_alcance'],
        'Nombre y Apellido del Hacedor' => ['table' => 'ETAPA_ALCANCE', 'column' => 'cedula_hacedor', 'type' => 'fk_lookup', 'fk_table' => 'OBREROS', 'fk_value_col' => 'nombre_completo', 'fk_id_col' => 'cedula', 'id_col' => 'id_alcance'],
    ],
    'ETAPA_ACOMPANAMIENTO' => [
        'Fecha de encuentro' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'fecha_de_encuentro', 'type' => 'direct', 'id_col' => 'id_acompanamiento'],
        'Fecha de Bautizo' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'fecha_de_bautizo', 'type' => 'direct', 'id_col' => 'id_acompanamiento'],
        'Realiza o Asiste a tabernaculo' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'realiza_o_asiste_tabernaculo', 'type' => 'direct', 'id_col' => 'id_acompanamiento'],
        'Fecha de Inicio Acomp.' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'fecha_ingreso_acompanamiento', 'type' => 'direct', 'id_col' => 'id_acompanamiento'],
        'Via de llegada' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'via_de_llegada_acompanamiento', 'type' => 'direct', 'id_col' => 'id_acompanamiento'],
        'Observaciones' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'observaciones_acompanamiento', 'type' => 'direct', 'id_col' => 'id_acompanamiento'],
        'Cedula Mentor' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'cedula_mentor', 'type' => 'direct', 'id_col' => 'id_acompanamiento'],
        'Cedula' => ['table' => 'ALMAS', 'column' => 'cedula', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Nombre' => ['table' => 'ALMAS', 'column' => 'nombre', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Apellido' => ['table' => 'ALMAS', 'column' => 'apellido', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Telefono' => ['table' => 'ALMAS', 'column' => 'telefono', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Sexo' => ['table' => 'ALMAS', 'column' => 'sexo', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Red Pastoral' => ['table' => 'ALMAS', 'column' => 'red_pastoral', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Pais' => ['table' => 'ALMAS', 'column' => 'pais', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Estado' => ['table' => 'ALMAS', 'column' => 'estado', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Municipio' => ['table' => 'ALMAS', 'column' => 'municipio', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Domicilio' => ['table' => 'ALMAS', 'column' => 'domicilio', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Sector' => ['table' => 'ALMAS', 'column' => 'sector', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Barrio/Urb' => ['table' => 'ALMAS', 'column' => 'barrio_urb', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Av/Calle' => ['table' => 'ALMAS', 'column' => 'av_calle', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Casa/Apto' => ['table' => 'ALMAS', 'column' => 'casa_apto', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Nro Casa/Apto' => ['table' => 'ALMAS', 'column' => 'nro_casa_apto', 'type' => 'lookup', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Edad referencial' => ['table' => 'ALMAS', 'column' => 'rango_edad_id', 'type' => 'fk_lookup', 'fk_table' => 'RANGO_EDAD', 'fk_value_col' => 'rango', 'fk_id_col' => 'id', 'lookup_table' => 'ETAPA_ACOMPANAMIENTO', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_acompanamiento'],
        'Estatus' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'estatus_acompanamiento_id', 'type' => 'fk_lookup', 'fk_table' => 'ESTATUS_DE_ACOMPANAMIENTO', 'fk_value_col' => 'estatus', 'fk_id_col' => 'id', 'id_col' => 'id_acompanamiento'],
        'Nombre Mentor' => ['table' => 'ETAPA_ACOMPANAMIENTO', 'column' => 'cedula_mentor', 'type' => 'fk_lookup', 'fk_table' => 'OBREROS', 'fk_value_col' => 'nombre_completo', 'fk_id_col' => 'cedula', 'id_col' => 'id_acompanamiento'],
    ],
    'ETAPA_FORMACION' => [
        'Fecha de ingreso F.A' => ['table' => 'ETAPA_FORMACION', 'column' => 'fecha_ingreso_formacion', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Tipo de servicio' => ['table' => 'ETAPA_FORMACION', 'column' => 'tipo_servicio', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Area de servicio' => ['table' => 'ETAPA_FORMACION', 'column' => 'tipo_servicio', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Tabernaculo que realiza' => ['table' => 'ETAPA_FORMACION', 'column' => 'presta_servicio', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Mentorea' => ['table' => 'ETAPA_FORMACION', 'column' => 'presta_servicio', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Fecha de la ultima valoracion' => ['table' => 'ETAPA_FORMACION', 'column' => 'fecha_ultimo_estatus_formacion', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Observaciones' => ['table' => 'ETAPA_FORMACION', 'column' => 'observaciones_formacion', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Cedula del Mentor' => ['table' => 'ETAPA_FORMACION', 'column' => 'cedula_lider', 'type' => 'direct', 'id_col' => 'id_formacion'],
        'Cedula' => ['table' => 'ALMAS', 'column' => 'cedula', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Nombre' => ['table' => 'ALMAS', 'column' => 'nombre', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Apellido' => ['table' => 'ALMAS', 'column' => 'apellido', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Telefono' => ['table' => 'ALMAS', 'column' => 'telefono', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Sexo' => ['table' => 'ALMAS', 'column' => 'sexo', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Edad' => ['table' => 'ALMAS', 'column' => 'edad', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Fecha de Nacimiento' => ['table' => 'ALMAS', 'column' => 'fecha_nacimiento', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Correo' => ['table' => 'ALMAS', 'column' => 'correo', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Nivel de estudio' => ['table' => 'ALMAS', 'column' => 'nivel_de_estudio', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Profesion' => ['table' => 'ALMAS', 'column' => 'oficio_emprendimiento', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Donde se congrega' => ['table' => 'ALMAS', 'column' => 'sede', 'type' => 'lookup', 'lookup_table' => 'ETAPA_FORMACION', 'lookup_id_col' => 'alma_id', 'id_col' => 'id_formacion'],
        'Valoracion Apostolica' => ['table' => 'ETAPA_FORMACION', 'column' => 'estatus_formacion_id', 'type' => 'fk_lookup', 'fk_table' => 'ESTATUS_DE_FORMACION', 'fk_value_col' => 'estatus', 'fk_id_col' => 'id', 'id_col' => 'id_formacion'],
        'Nombre y Apellido del Mentor' => ['table' => 'ETAPA_FORMACION', 'column' => 'cedula_lider', 'type' => 'fk_lookup', 'fk_table' => 'OBREROS', 'fk_value_col' => 'nombre_completo', 'fk_id_col' => 'cedula', 'id_col' => 'id_formacion'],
    ]
];

$id = $_POST['id'] ?? 0;
$view = $_POST['table'] ?? '';
$column_name = $_POST['column'] ?? '';
$value = $_POST['value'] === '' ? null : ($_POST['value'] ?? null);

if (empty($id) || !isset($column_map[$view]) || !isset($column_map[$view][$column_name])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Operación no permitida o datos inválidos.']);
    exit;
}

$map = $column_map[$view][$column_name];
$final_value = $value;
$update_id = $id;
$id_column_type = 'i';

try {
    $conn->begin_transaction();

    if ($map['type'] === 'lookup' || ($map['type'] === 'fk_lookup' && isset($map['lookup_table']))) {
        $stmt_lookup = $conn->prepare("SELECT {$map['lookup_id_col']} FROM {$map['lookup_table']} WHERE {$map['id_col']} = ?");
        $stmt_lookup->bind_param("i", $id);
        $stmt_lookup->execute();
        $result_lookup = $stmt_lookup->get_result();
        if ($result_lookup->num_rows === 0) throw new Exception("No se encontró el registro de referencia.");
        $update_id = $result_lookup->fetch_assoc()[$map['lookup_id_col']];
        $stmt_lookup->close();
    }

    if ($map['type'] === 'fk_lookup') {
        if (is_null($final_value)) {
            // El valor es nulo, no se necesita buscar FK.
        } else {
            if ($map['fk_table'] === 'OBREROS' && $map['fk_value_col'] === 'nombre_completo') {
                // Special handling for OBREROS name lookup via ALMAS
                $stmt_fk = $conn->prepare("SELECT O.cedula AS {$map['fk_id_col']} FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) = ?");
            } else {
                $stmt_fk = $conn->prepare("SELECT {$map['fk_id_col']} FROM {$map['fk_table']} WHERE {$map['fk_value_col']} = ?");
            }
            $stmt_fk->bind_param("s", $value);
            $stmt_fk->execute();
            $result_fk = $stmt_fk->get_result();
            if ($result_fk->num_rows > 0) {
                $final_value = $result_fk->fetch_assoc()[$map['fk_id_col']];
            } else {
                throw new Exception("El valor '{$value}' no es válido para la columna '{$column_name}'.");
            }
            $stmt_fk->close();
        }
    }

    $target_table = $map['table'];
    $target_column = $map['column'];
    $target_id_column = $map['type'] === 'direct' ? $map['id_col'] : ($map['table'] === 'ALMAS' ? 'alma_id' : $map['id_col']);

    $sql = "UPDATE `{$target_table}` SET `{$target_column}` = ? WHERE `{$target_id_column}` = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt === false) throw new Exception('Error al preparar la consulta: ' . $conn->error);

    // Determinar el tipo de parámetro para bind_param (s: string, i: integer, d: double, b: blob)
    $param_type = is_int($final_value) ? "i" : "s";
    if (is_null($final_value)) {
        $stmt->bind_param("si", $final_value, $update_id); // Usar 's' para NULL funciona, pero es mejor ser explícito si es posible
    } else {
        $stmt->bind_param($param_type . "i", $final_value, $update_id);
    }
    
    if (!$stmt->execute()) {
        throw new Exception('Error al ejecutar la consulta: ' . $stmt->error);
    }

    $conn->commit();
    if ($stmt->affected_rows > 0) {
        echo json_encode(['status' => 'success', 'message' => 'Registro actualizado.']);
    } else {
        echo json_encode(['status' => 'no-change', 'message' => 'No se realizaron cambios.']);
    }
    
    $stmt->close();
} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>