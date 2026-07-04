<?php
file_put_contents('../../cache/sv_debug_log.txt', "Execution of api_pasar_alcance.php started.\n", FILE_APPEND);

require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido.']);
    exit;
}

$tomadedatos_id = $_POST['id'] ?? null;
$hacedor_cedula = $_POST['hacedor_cedula'] ?? null;
$rango_edad_id = $_POST['rango_edad_id'] ?? null;
$pasa_alcance_value = $_POST['pasa_alcance_value'] ?? null; // Added this line

if (!$tomadedatos_id) {
    echo json_encode(['status' => 'error', 'message' => 'ID del registro de TOMADEDATOS es requerido.']);
    exit;
}

// Iniciar una transacción
$conn->begin_transaction();

try {
    if ($pasa_alcance_value == 1) {
        // 1. Obtener los datos del registro de TOMADEDATOS
        $stmt_td = $conn->prepare("SELECT * FROM TOMADEDATOS WHERE id = ?");
        $stmt_td->bind_param("i", $tomadedatos_id);
        $stmt_td->execute();
        $result_td = $stmt_td->get_result();
        $registro_td = $result_td->fetch_assoc();
        $stmt_td->close();

        if (!$registro_td) {
            throw new Exception("Registro de TOMADEDATOS no encontrado.");
        }

        // Get via_llegada_id from TOMADEDATOS, which could be an ID or a name
        $via_de_llegada_value = $registro_td['via_de_llegada'];
        $via_de_llegada_alcance_id = null;

        if (is_numeric($via_de_llegada_value)) {
            $via_de_llegada_alcance_id = (int)$via_de_llegada_value;
        } else {
            // It's a string name, so look up the ID
            $stmt_via = $conn->prepare("SELECT id FROM VIA_LLEGADA_ALCANCE WHERE nombre = ?");
            $stmt_via->bind_param("s", $via_de_llegada_value);
            $stmt_via->execute();
            $result_via = $stmt_via->get_result();
            if ($row_via = $result_via->fetch_assoc()) {
                $via_de_llegada_alcance_id = $row_via['id'];
            }
            $stmt_via->close();
        }

        // Validation to ensure we have a valid ID
        if ($via_de_llegada_alcance_id === null || $via_de_llegada_alcance_id <= 0) {
            throw new Exception("ID de Vía de Llegada no válido o no encontrado para: '" . htmlspecialchars($via_de_llegada_value) . "'");
        }

        // Mapeo de datos desde TOMADEDATOS
        $cedula = preg_replace('/[^0-9]/', '', $registro_td['cedula']);
        if (empty($cedula)) {
            $cedula = NULL;
        }
        
        // Obtener el nombre del hacedor a partir de la cédula
        $hacedor_nombre = null;
        if ($hacedor_cedula) {
            $stmt_hacedor = $conn->prepare("SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
            $stmt_hacedor->bind_param("s", $hacedor_cedula);
            $stmt_hacedor->execute();
            $result_hacedor = $stmt_hacedor->get_result();
            if ($row_hacedor = $result_hacedor->fetch_assoc()) {
                $hacedor_nombre = $row_hacedor['nombre_completo'];
            }
            $stmt_hacedor->close();
        }

        $nombre = $registro_td['nombre'];
        $apellido = $registro_td['apellido'];
        $sexo = $registro_td['sexo'];
        $telefono = $registro_td['telefono'];
        $sector = $registro_td['sector'];
        $peticion_oracion = $registro_td['peticion_oracion'];
        $barrio_urb = $registro_td['barrio_urb'];
        $av_calle = $registro_td['av_calle'];
        $casa_apto = $registro_td['casa_apto'];
        $edad_referencial = $registro_td['edad'];

        // Valores por defecto o nulos para ALMAS
        $fecha_nacimiento = NULL;
        $correo = NULL;
        $nivel_de_estudio = NULL;
        $profesion = NULL;
        $oficio_emprendimiento = NULL;
        $sede = NULL;
        $red_pastoral = "Pastores Alvarez";
        $pais = "Venezuela";
        $estado = "Aragua";
        $municipio = NULL;
        $domicilio = NULL;
        $nro_casa_apto = NULL;
        $congregacion = NULL;

        if ($rango_edad_id === '') {
            $rango_edad_id = NULL;
        }
        
        $hacedor_cedula_int = preg_replace('/[^0-9]/', '', $hacedor_cedula);
        if (empty($hacedor_cedula_int)) {
            $hacedor_cedula_int = NULL;
        }


        $whatsapp = (int)($registro_td['whatsapp'] ?? 0);
        $propio = (int)($registro_td['propio'] ?? 0);

        // 2. Insertar en la tabla ALMAS (CORREGIDO SEGÚN SCHEMA)
        $sql_almas = "INSERT INTO ALMAS (
        `cedula`, `nombre`, `apellido`, `sexo`, `fecha_nacimiento`, `correo`, 
        `nivel_de_estudio`, `profesion`, `oficio_emprendimiento`, `sede`, `red_pastoral`,
        `pais`, `estado`, `municipio`, `domicilio`, `sector`, `barrio_urb`,
        `av_calle`, `casa_apto`, `nro_casa_apto`, `necesidad_inmediata`, `edad`,
        `rango_edad_id`, `telefono`, `congregacion`, `whatsapp`, `propio`
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt_almas = $conn->prepare($sql_almas);
        if (!$stmt_almas) {
            throw new Exception("Error en la preparación de la consulta ALMAS: " . $conn->error);
        }
        
        // Tipos de datos corregidos para ser más seguros
        $stmt_almas->bind_param("sssssssssssssssssssssssssii", 
            $cedula, $nombre, $apellido, $sexo, $fecha_nacimiento, $correo, $nivel_de_estudio, 
            $profesion, $oficio_emprendimiento, $sede, $red_pastoral, $pais, $estado, 
            $municipio, $domicilio, $sector, $barrio_urb, $av_calle, $casa_apto, 
            $nro_casa_apto, $peticion_oracion, $edad_referencial, $rango_edad_id, 
            $telefono, $congregacion, $whatsapp, $propio
        );
        $stmt_almas->execute();
        $alma_id = $stmt_almas->insert_id;
        $stmt_almas->close();

        // 3. Insertar en la tabla ETAPA_ALCANCE (CORREGIDO SEGÚN SCHEMA)
        $estrategia_alcance = NULL;
        $estatus_alcance_id = 0; // ID de "Por Contactar"
        $observaciones_alcance = NULL;

        $sql_alcance = "INSERT INTO ETAPA_ALCANCE (
            `alma_id`, `fecha_ingreso_alcance`, `via_llegada_alcance_id`, `cedula_hacedor`, `nombre_hacedor`,
            `estrategia_alcance`, `estatus_alcance_id`, `fecha_ultimo_estatus_alcance`, `necesidad_inmediata`,
            `observaciones_alcance`
        ) VALUES (?, NOW(), ?, ?, ?, ?, ?, NOW(), ?, ?)";
        
        $stmt_alcance = $conn->prepare($sql_alcance);
        if (!$stmt_alcance) {
            throw new Exception("Error en la preparación de la consulta ETAPA_ALCANCE: " . $conn->error);
        }

        
        $stmt_alcance->bind_param("iiississ", 
            $alma_id, 
            $via_de_llegada_alcance_id,
            $hacedor_cedula_int,
            $hacedor_nombre,
            $estrategia_alcance,
            $estatus_alcance_id,
            $peticion_oracion,
            $observaciones_alcance
        );
        
        $stmt_alcance->execute();
        $stmt_alcance->close();
        
        // 4. Actualizar el registro en TOMADEDATOS
        $sql_update_td = "UPDATE TOMADEDATOS SET pasa_alcance = 1 WHERE id = ?";
        $stmt_update_td = $conn->prepare($sql_update_td);
        $stmt_update_td->bind_param("i", $tomadedatos_id);
        $stmt_update_td->execute();
        $stmt_update_td->close();

        // Confirmar la transacción
        $conn->commit();

        // --- NUEVO: ENCOLAR NOTIFICACIONES WHATSAPP (A & B) ---
        try {
            // A) Notificar al Obrero (Hacedor)
            if ($hacedor_cedula && $hacedor_nombre) {
                $res_tlf_obr = $conn->query("SELECT telefono FROM ALMAS WHERE cedula = '$hacedor_cedula' LIMIT 1");
                if ($res_tlf_obr && $row_tlf = $res_tlf_obr->fetch_assoc()) {
                    $tlf_obrero = $row_tlf['telefono'];
                    if ($tlf_obrero) {
                        $res_temp = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'notify_worker_blue' LIMIT 1");
                        if ($res_temp && $row_temp = $res_temp->fetch_assoc()) {
                            $msg = str_replace(['{obrero}', '{nombre}'], [$hacedor_nombre, "$nombre $apellido"], $row_temp['content']);
                            // INSERTAR EN COLA (Priority 1: Alta)
                            $stmt_q = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'notify_worker_blue')");
                            $stmt_q->bind_param("ss", $tlf_obrero, $msg);
                            $stmt_q->execute();
                            $stmt_q->close();
                        }
                    }
                }
            }

            // B) Dar bienvenida al Alma
            if ($telefono) {
                $res_temp_w = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'welcome_alma' LIMIT 1");
                if ($res_temp_w && $row_temp_w = $res_temp_w->fetch_assoc()) {
                    $msg_w = str_replace('{nombre}', $nombre, $row_temp_w['content']);
                    // INSERTAR EN COLA (Priority 1: Alta)
                    $stmt_qw = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'welcome_alma')");
                    $stmt_qw->bind_param("ss", $telefono, $msg_w);
                    $stmt_qw->execute();
                    $stmt_qw->close();
                }
            }
        } catch (Exception $e_notif) {
            file_put_contents('../../cache/sv_debug_log.txt', "WA Queue error: " . $e_notif->getMessage() . "\n", FILE_APPEND);
        }

        echo json_encode(['status' => 'success', 'message' => 'Registro transferido a Alcance exitosamente.']);
    } elseif ($pasa_alcance_value == 2) {
        // Solo actualizar TOMADEDATOS.pasa_alcance a 2
        $sql_update_td = "UPDATE TOMADEDATOS SET pasa_alcance = 2 WHERE id = ?";
        $stmt_update_td = $conn->prepare($sql_update_td);
        $stmt_update_td->bind_param("i", $tomadedatos_id);
        $stmt_update_td->execute();
        $stmt_update_td->close();

        // Confirmar la transacción
        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'Registro eliminado exitosamente.']);
    } else {
        throw new Exception("Valor de 'pasa_alcance_value' no válido.");
    }

} catch (Exception $e) {
    // Revertir la transacción en caso de error
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>