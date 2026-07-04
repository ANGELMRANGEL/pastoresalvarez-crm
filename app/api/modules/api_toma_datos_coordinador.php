<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

$authorized_roles = ['Coordinador Toma de Datos', 'Pastor', 'Admin'];
$has_auth_role = false;
if (isset($_SESSION['user_roles_raw'])) {
    foreach ($_SESSION['user_roles_raw'] as $r) {
        if (in_array($r, $authorized_roles)) {
            $has_auth_role = true;
            break;
        }
    }
}
if (isset($_SESSION['user_rol']) && in_array($_SESSION['user_rol'], $authorized_roles)) {
    $has_auth_role = true;
}

if (!$has_auth_role) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Acceso no autorizado."]);
    exit;
}

require_once '../../../includes/db_connection.php';

if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    die(json_encode(["status" => "error", "message" => "Error de conexión."]));
}

$action = $_REQUEST['action'] ?? '';

try {
    if ($action === 'get_initial_data') {
        // 1. Obtener últimas 20 guardias (fechas distintas)
        $res_dates = $conn->query("SELECT DISTINCT fecha_guardia FROM TOMADEDATOS ORDER BY fecha_guardia DESC LIMIT 20");
        $dates = [];
        while ($row = $res_dates->fetch_assoc()) {
            if ($row['fecha_guardia']) {
                $dates[] = $row['fecha_guardia'];
            }
        }

        // 2. Obtener hacedores activos
        $hacedores = $conn->query("SELECT DISTINCT O.cedula as value, CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) as text 
                                   FROM OBREROS O 
                                   JOIN ALMAS A ON O.cedula = A.cedula 
                                   JOIN ETAPA_FORMACION EF ON A.alma_id = EF.alma_id
                                   WHERE O.hacedor = 1 AND O.Activo = 1 ORDER BY text")->fetch_all(MYSQLI_ASSOC);

        // 3. Rangos de edades
        $rangos = $conn->query("SELECT id as value, rango as text FROM RANGO_EDAD ORDER BY id")->fetch_all(MYSQLI_ASSOC);

        // 4. Vías de llegada
        $vias = $conn->query("SELECT id as value, nombre as text FROM VIA_LLEGADA_ALCANCE ORDER BY nombre")->fetch_all(MYSQLI_ASSOC);

        echo json_encode([
            'status' => 'success',
            'dates' => $dates,
            'hacedores' => $hacedores,
            'rangos' => $rangos,
            'vias' => $vias
        ]);
        exit;
    }

    if ($action === 'get_guardia_records') {
        $fecha = $_REQUEST['fecha'] ?? '';
        if (empty($fecha)) {
            // Obtener la última fecha de guardia registrada
            $res_latest = $conn->query("SELECT MAX(fecha_guardia) as max_date FROM TOMADEDATOS");
            $row_latest = $res_latest->fetch_assoc();
            $fecha = $row_latest['max_date'] ?? '';
        }

        if (empty($fecha)) {
            echo json_encode(['status' => 'success', 'fecha' => null, 'records' => []]);
            exit;
        }

        $stmt = $conn->prepare("SELECT id, DATE_FORMAT(fecha_guardia, '%d/%m/%y') as fecha_guardia_formatted, fecha_guardia, red_guardia, captador, cedula, nombre, apellido, sexo, edad, telefono, via_de_llegada, sector, barrio_urb, av_calle, casa_apto, nombre_invito, telefono_invito, peticion_oracion, red_pastoral, pasa_alcance, rango_edad_id, hacedor_cedula FROM TOMADEDATOS WHERE fecha_guardia = ? ORDER BY nombre ASC");
        $stmt->bind_param("s", $fecha);
        $stmt->execute();
        $records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        echo json_encode([
            'status' => 'success',
            'fecha' => $fecha,
            'records' => $records
        ]);
        exit;
    }

    if ($action === 'guardar_cambios') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new Exception("ID inválido.");
        }

        $cedula = $_POST['cedula'] ?? '';
        $nombre = $_POST['nombre'] ?? '';
        $apellido = $_POST['apellido'] ?? '';
        $telefono = $_POST['telefono'] ?? '';
        $sector = $_POST['sector'] ?? '';
        $via_de_llegada = $_POST['via_de_llegada'] ?? '';
        $rango_edad_id = $_POST['rango_edad_id'] ?? null;
        $hacedor_cedula = $_POST['hacedor_cedula'] ?? null;
        $pasa_alcance = (int)($_POST['pasa_alcance'] ?? 0);

        if (empty($nombre) || empty($apellido)) {
            throw new Exception("Nombre y apellido son obligatorios.");
        }

        $conn->begin_transaction();

        // 1. Actualizar TOMADEDATOS con los campos editados
        $stmt_upd = $conn->prepare("UPDATE TOMADEDATOS SET 
            cedula = ?, 
            nombre = ?, 
            apellido = ?, 
            telefono = ?, 
            sector = ?, 
            via_de_llegada = ?, 
            rango_edad_id = ?, 
            hacedor_cedula = ?,
            pasa_alcance = ?
            WHERE id = ?");
        $stmt_upd->bind_param("ssssssisii", $cedula, $nombre, $apellido, $telefono, $sector, $via_de_llegada, $rango_edad_id, $hacedor_cedula, $pasa_alcance, $id);
        $stmt_upd->execute();
        $stmt_upd->close();

        // 2. Si se marca "Pasar a Alcance" (1), ejecutar la lógica de transferencia (si no se ha transferido ya)
        if ($pasa_alcance === 1) {
            // Verificar si ya existe en ALMAS para evitar duplicación
            // Primero, ver si ya se creó un alma para este registro. 
            // Buscamos si hay un registro en ETAPA_ALCANCE para esta persona (generalmente por cédula o teléfono)
            // Para ser fieles al flujo desktop, obtenemos el registro completo
            $stmt_td = $conn->prepare("SELECT * FROM TOMADEDATOS WHERE id = ?");
            $stmt_td->bind_param("i", $id);
            $stmt_td->execute();
            $registro_td = $stmt_td->get_result()->fetch_assoc();
            $stmt_td->close();

            if (!$registro_td) {
                throw new Exception("Registro no encontrado.");
            }

            // Obtener vía de llegada ID de alcance
            $via_de_llegada_value = $registro_td['via_de_llegada'];
            $via_de_llegada_alcance_id = null;
            if (is_numeric($via_de_llegada_value)) {
                $via_de_llegada_alcance_id = (int)$via_de_llegada_value;
            } else {
                $stmt_via = $conn->prepare("SELECT id FROM VIA_LLEGADA_ALCANCE WHERE nombre = ?");
                $stmt_via->bind_param("s", $via_de_llegada_value);
                $stmt_via->execute();
                $res_via = $stmt_via->get_result();
                if ($row_via = $res_via->fetch_assoc()) {
                    $via_de_llegada_alcance_id = $row_via['id'];
                }
                $stmt_via->close();
            }

            if ($via_de_llegada_alcance_id === null || $via_de_llegada_alcance_id <= 0) {
                // Default o primer ID si no existe
                $res_default_via = $conn->query("SELECT id FROM VIA_LLEGADA_ALCANCE LIMIT 1");
                $row_d_via = $res_default_via->fetch_assoc();
                $via_de_llegada_alcance_id = $row_d_via['id'] ?? 1;
            }

            $clean_cedula = preg_replace('/[^0-9]/', '', $registro_td['cedula']);
            if (empty($clean_cedula)) {
                $clean_cedula = null;
            }

            // Obtener hacedor nombre
            $hacedor_nombre = null;
            if ($hacedor_cedula) {
                $stmt_h = $conn->prepare("SELECT CONCAT(SUBSTRING_INDEX(A.nombre, ' ', 1), IF(LOCATE(' ', A.nombre) > 0, CONCAT(' ', SUBSTR(TRIM(SUBSTR(A.nombre, LOCATE(' ', A.nombre) + 1)), 1, 1)), ''), ' ', IF(LENGTH(SUBSTRING_INDEX(A.apellido, ' ', 1)) <= 3, SUBSTRING_INDEX(A.apellido, ' ', 2), SUBSTRING_INDEX(A.apellido, ' ', 1))) AS nombre_completo FROM OBREROS O JOIN ALMAS A ON O.cedula = A.cedula WHERE O.cedula = ?");
                $stmt_h->bind_param("s", $hacedor_cedula);
                $stmt_h->execute();
                $res_h = $stmt_h->get_result();
                if ($row_h = $res_h->fetch_assoc()) {
                    $hacedor_nombre = $row_h['nombre_completo'];
                }
                $stmt_h->close();
            }

            $sexo = $registro_td['sexo'];
            $telefono = $registro_td['telefono'];
            $sector = $registro_td['sector'];
            $peticion_oracion = $registro_td['peticion_oracion'];
            $barrio_urb = $registro_td['barrio_urb'];
            $av_calle = $registro_td['av_calle'];
            $casa_apto = $registro_td['casa_apto'];
            $edad_referencial = $registro_td['edad'];

            $fecha_nacimiento = null;
            $correo = null;
            $nivel_de_estudio = null;
            $profesion = null;
            $oficio_emprendimiento = null;
            $sede = null;
            $red_pastoral = "Pastores Alvarez";
            $pais = "Venezuela";
            $estado = "Aragua";
            $municipio = null;
            $domicilio = null;
            $nro_casa_apto = null;
            $congregacion = null;
            $whatsapp = (int)($registro_td['whatsapp'] ?? 0);
            $propio = (int)($registro_td['propio'] ?? 0);

            if ($rango_edad_id === '') {
                $rango_edad_id = null;
            }
            $hacedor_cedula_int = preg_replace('/[^0-9]/', '', $hacedor_cedula);
            if (empty($hacedor_cedula_int)) {
                $hacedor_cedula_int = null;
            }

            // Insertar en ALMAS
            $sql_almas = "INSERT INTO ALMAS (
                `cedula`, `nombre`, `apellido`, `sexo`, `fecha_nacimiento`, `correo`, 
                `nivel_de_estudio`, `profesion`, `oficio_emprendimiento`, `sede`, `red_pastoral`,
                `pais`, `estado`, `municipio`, `domicilio`, `sector`, `barrio_urb`,
                `av_calle`, `casa_apto`, `nro_casa_apto`, `necesidad_inmediata`, `edad`,
                `rango_edad_id`, `telefono`, `congregacion`, `whatsapp`, `propio`
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt_almas = $conn->prepare($sql_almas);
            if (!$stmt_almas) {
                throw new Exception("Error en preparación ALMAS: " . $conn->error);
            }
            $stmt_almas->bind_param("sssssssssssssssssssssssssii", 
                $clean_cedula, $nombre, $apellido, $sexo, $fecha_nacimiento, $correo, $nivel_de_estudio, 
                $profesion, $oficio_emprendimiento, $sede, $red_pastoral, $pais, $estado, 
                $municipio, $domicilio, $sector, $barrio_urb, $av_calle, $casa_apto, 
                $nro_casa_apto, $peticion_oracion, $edad_referencial, $rango_edad_id, 
                $telefono, $congregacion, $whatsapp, $propio
            );
            $stmt_almas->execute();
            $alma_id = $stmt_almas->insert_id;
            $stmt_almas->close();

            // Insertar en ETAPA_ALCANCE
            $estrategia_alcance = null;
            $estatus_alcance_id = 0; // Por Contactar
            $observaciones_alcance = null;

            $sql_alcance = "INSERT INTO ETAPA_ALCANCE (
                `alma_id`, `fecha_ingreso_alcance`, `via_llegada_alcance_id`, `cedula_hacedor`, `nombre_hacedor`,
                `estrategia_alcance`, `estatus_alcance_id`, `fecha_ultimo_estatus_alcance`, `necesidad_inmediata`,
                `observaciones_alcance`
            ) VALUES (?, NOW(), ?, ?, ?, ?, ?, NOW(), ?, ?)";
            
            $stmt_alcance = $conn->prepare($sql_alcance);
            if (!$stmt_alcance) {
                throw new Exception("Error en preparación ETAPA_ALCANCE: " . $conn->error);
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

            // Encolar WhatsApp
            try {
                if ($hacedor_cedula && $hacedor_nombre) {
                    $res_tlf_obr = $conn->query("SELECT telefono FROM ALMAS WHERE cedula = '$hacedor_cedula' LIMIT 1");
                    if ($res_tlf_obr && $row_tlf = $res_tlf_obr->fetch_assoc()) {
                        $tlf_obrero = $row_tlf['telefono'];
                        if ($tlf_obrero) {
                            $res_temp = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'notify_worker_blue' LIMIT 1");
                            if ($res_temp && $row_temp = $res_temp->fetch_assoc()) {
                                $msg = str_replace(['{obrero}', '{nombre}'], [$hacedor_nombre, "$nombre $apellido"], $row_temp['content']);
                                $stmt_q = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'notify_worker_blue')");
                                $stmt_q->bind_param("ss", $tlf_obrero, $msg);
                                $stmt_q->execute();
                                $stmt_q->close();
                            }
                        }
                    }
                }

                if ($telefono) {
                    $res_temp_w = $conn->query("SELECT content FROM WHATSAPP_TEMPLATES_CONFIG WHERE slug = 'welcome_alma' LIMIT 1");
                    if ($res_temp_w && $row_temp_w = $res_temp_w->fetch_assoc()) {
                        $msg_w = str_replace('{nombre}', $nombre, $row_temp_w['content']);
                        $stmt_qw = $conn->prepare("INSERT INTO WHATSAPP_QUEUE (phone, body, priority, template_slug) VALUES (?, ?, 1, 'welcome_alma')");
                        $stmt_qw->bind_param("ss", $telefono, $msg_w);
                        $stmt_qw->execute();
                        $stmt_qw->close();
                    }
                }
            } catch (Exception $e_notif) {
                // No abortar transacción por error en notificaciones
            }
        }

        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'Cambios guardados con éxito.']);
        exit;
    }

    throw new Exception("Acción no soportada.");

} catch (Exception $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollback();
    }
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
$conn->close();
