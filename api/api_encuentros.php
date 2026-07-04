<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connection.php';

header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);

// Si no hay JSON en el cuerpo, verificar si hay parámetros en la URL (GET) o Form Data (POST)
if (!$data && !empty($_REQUEST)) {
    $data = $_REQUEST;
}

if (!$data) {
    echo json_encode(['status' => 'error', 'message' => 'No se recibieron datos.']);
    exit;
}

$action = $data['action'] ?? null;

switch ($action) {
    //==================================================
    // ACCIÓN: CREAR UN NUEVO EVENTO
    //==================================================
    case 'crear':
        $nombre_evento = $data['nombre_evento'] ?? null;
        $fecha_str = $data['fecha'] ?? null; // Recibe DD/MM/AAAA
        $es_reforma = isset($data['es_reforma']) ? (int)$data['es_reforma'] : 0;

        if (empty($nombre_evento) || empty($fecha_str)) {
            echo json_encode(['status' => 'error', 'message' => 'El nombre y la fecha son obligatorios.']);
            exit;
        }

        // Convertir fecha de DD/MM/AAAA a AAAA-MM-DD para MySQL
        $fecha_parts = explode('/', $fecha_str);
        if (count($fecha_parts) != 3 || !checkdate($fecha_parts[1], $fecha_parts[0], $fecha_parts[2])) {
            echo json_encode(['status' => 'error', 'message' => 'Formato de fecha inválido. Use DD/MM/AAAA.']);
            exit;
        }
        $fecha_mysql = $fecha_parts[2] . '-' . $fecha_parts[1] . '-' . $fecha_parts[0];

        $conn->begin_transaction();
        try {
            // 2. Insertar el nuevo evento maestro
            $sql_insert = "INSERT INTO ENCUENTROS (fecha, nombre_evento, culminado, es_reforma) VALUES (?, ?, 0, ?)";
            $stmt = $conn->prepare($sql_insert);
            if (!$stmt) throw new Exception("Error al preparar INSERT: " . $conn->error);
            
            $stmt->bind_param("ssi", $fecha_mysql, $nombre_evento, $es_reforma);
            if (!$stmt->execute()) throw new Exception("Error al ejecutar INSERT: " . $stmt->error);
            
            $stmt->close();
            $conn->commit();

            echo json_encode(['status' => 'success', 'message' => 'Evento creado con éxito.']);

        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error en la transacción: ' . $e->getMessage()]);
        }
        break;

    //==================================================
    // ACCIÓN: CULMINAR UN EVENTO EXISTENTE
    //==================================================
    case 'culminar':
        $evento_id = (int)($data['evento_id'] ?? 0);

        if (empty($evento_id)) {
            echo json_encode(['status' => 'error', 'message' => 'ID de evento no proporcionado.']);
            exit;
        }

        $conn->begin_transaction();
        try {
            // 1. Obtener la fecha del evento y los IDs de estatus necesarios
            $stmt_evento = $conn->prepare("SELECT fecha FROM ENCUENTROS WHERE id = ?");
            $stmt_evento->bind_param("i", $evento_id);
            $stmt_evento->execute();
            $evento_data = $stmt_evento->get_result()->fetch_assoc();
            if (!$evento_data) throw new Exception("Evento no encontrado.");
            $fecha_encuentro = $evento_data['fecha'];
            $stmt_evento->close();

            $stmt_estatus = $conn->prepare("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Encuentrista', 'Bautizado')");
            $stmt_estatus->execute();
            $result_estatus = $stmt_estatus->get_result();
            $estatus_ids = [];
            while ($row = $result_estatus->fetch_assoc()) {
                $estatus_ids[$row['estatus']] = $row['id'];
            }
            if (!isset($estatus_ids['Encuentrista']) || !isset($estatus_ids['Bautizado'])) {
                throw new Exception("Los estatus 'Encuentrista' o 'Bautizado' no se encontraron en la base de datos.");
            }
            $stmt_estatus->close();

            // 2. Obtener la lista de todos los encuentristas del evento
            $sql_select = "SELECT alma_id, asistio, bautizado FROM ENCUENTRISTAS WHERE encuentro_id = ?";
            $stmt_select = $conn->prepare($sql_select);
            if (!$stmt_select) throw new Exception("Error al preparar SELECT de encuentristas: " . $conn->error);
            
            $stmt_select->bind_param("i", $evento_id);
            $stmt_select->execute();
            $result = $stmt_select->get_result();
            
            $encuentristas = $result->fetch_all(MYSQLI_ASSOC);
            $stmt_select->close();

            // 3. Procesar cada encuentrista
            foreach ($encuentristas as $encuentrista) {
                $alma_id = $encuentrista['alma_id'];

                // Si asistió
                if ($encuentrista['asistio'] == 1) {
                    // Actualizar ETAPA_FORMACION
                    $stmt_formacion = $conn->prepare("UPDATE ETAPA_FORMACION SET repite_encuentro = 0 WHERE alma_id = ?");
                    $stmt_formacion->bind_param("i", $alma_id);
                    $stmt_formacion->execute();
                    $stmt_formacion->close();

                    // Actualizar ETAPA_ACOMPANAMIENTO
                    $stmt_acomp = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET fecha_de_encuentro = ?, estatus_acompanamiento_id = ?, fecha_ultimo_estatus_acompanamiento = ? WHERE alma_id = ?");
                    if (!$stmt_acomp) throw new Exception("Error al preparar UPDATE etapa acompañamiento: " . $conn->error);
                    $stmt_acomp->bind_param("sisi", $fecha_encuentro, $estatus_ids['Encuentrista'], $fecha_encuentro, $alma_id);
                    $stmt_acomp->execute();
                    $stmt_acomp->close();

                    // Actualizar fecha de ultimo estatus en ETAPA_ALCANCE y ETAPA_FORMACION
                    $stmt_upd_alcance = $conn->prepare("UPDATE ETAPA_ALCANCE SET fecha_ultimo_estatus_alcance = ? WHERE alma_id = ?");
                    if (!$stmt_upd_alcance) throw new Exception("Error al preparar UPDATE etapa alcance: " . $conn->error);
                    $stmt_upd_alcance->bind_param("si", $fecha_encuentro, $alma_id);
                    $stmt_upd_alcance->execute();
                    $stmt_upd_alcance->close();

                    $stmt_upd_formacion = $conn->prepare("UPDATE ETAPA_FORMACION SET fecha_ultimo_estatus_formacion = ? WHERE alma_id = ?");
                    if (!$stmt_upd_formacion) throw new Exception("Error al preparar UPDATE etapa formacion: " . $conn->error);
                    $stmt_upd_formacion->bind_param("si", $fecha_encuentro, $alma_id);
                    $stmt_upd_formacion->execute();
                    $stmt_upd_formacion->close();
                }

                // Si fue bautizado (esto puede sobreescribir el estatus anterior, lo cual es correcto)
                if ($encuentrista['bautizado'] == 1) {
                    $stmt_bautizo = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET fecha_de_bautizo = ?, estatus_acompanamiento_id = ?, fecha_ultimo_estatus_acompanamiento = ? WHERE alma_id = ?");
                    if (!$stmt_bautizo) throw new Exception("Error al preparar UPDATE bautizo: " . $conn->error);
                    $stmt_bautizo->bind_param("sisi", $fecha_encuentro, $estatus_ids['Bautizado'], $fecha_encuentro, $alma_id);
                    $stmt_bautizo->execute();
                    $stmt_bautizo->close();
                }
            }

            // Eliminar del encuentro los que no asistieron
            $stmt_del_no = $conn->prepare("DELETE FROM ENCUENTRISTAS WHERE encuentro_id = ? AND (asistio IS NULL OR asistio != 1)");
            if (!$stmt_del_no) throw new Exception("Error al preparar DELETE no asistieron: " . $conn->error);
            $stmt_del_no->bind_param("i", $evento_id);
            $stmt_del_no->execute();
            $stmt_del_no->close();
            
            // 4. Marcar el evento como culminado
            $sql_update = "UPDATE ENCUENTROS SET culminado = 1 WHERE id = ?";
            $stmt_update = $conn->prepare($sql_update);
            if (!$stmt_update) throw new Exception("Error al preparar UPDATE: " . $conn->error);
            $stmt_update->bind_param("i", $evento_id);
            if (!$stmt_update->execute()) throw new Exception("Error al ejecutar UPDATE: " . $stmt_update->error);
            $stmt_update->close();

            // Calcular estadísticas para el resumen de culminación
            $sql_st = "SELECT 
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('m','masculino') AND e.asistio=1 THEN 1 ELSE 0 END) as h_a,
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('f','femenino') AND e.asistio=1 THEN 1 ELSE 0 END) as m_a,
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('m','masculino') AND e.asistio=1 AND e.bautizado=1 THEN 1 ELSE 0 END) as h_b,
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('f','femenino') AND e.asistio=1 AND e.bautizado=1 THEN 1 ELSE 0 END) as m_b
                      FROM ENCUENTRISTAS e JOIN ALMAS a ON e.alma_id = a.alma_id WHERE e.encuentro_id = ?";
            $st_st = $conn->prepare($sql_st);
            if (!$st_st) throw new Exception("Error al preparar SELECT de estadísticas: " . $conn->error);
            $st_st->bind_param("i", $evento_id);
            $st_st->execute();
            $s_d = $st_st->get_result()->fetch_assoc();
            $st_st->close();

            $conn->commit();
            echo json_encode([
                'status' => 'success',
                'stats' => [
                    'h_asistio' => (int) $s_d['h_a'],
                    'm_asistio' => (int) $s_d['m_a'],
                    'h_bautizado' => (int) $s_d['h_b'],
                    'm_bautizado' => (int) $s_d['m_b'],
                    'fecha_evento' => $fecha_encuentro
                ]
            ]);

        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Error al culminar: ' . $e->getMessage()]);
        }
        break;

    //==================================================
    // ACCIÓN: OBTENER DETALLES DE UN ENCUENTRO (Candidatos/Participantes)
    //==================================================
    case 'get_details':
        $evento_id = (int)($_GET['evento_id'] ?? 0);
        
        // Verificar estado del evento
        $stmt_check = $conn->prepare("SELECT id, nombre_evento, fecha, culminado, es_reforma FROM ENCUENTROS WHERE id = ?");
        $stmt_check->bind_param("i", $evento_id);
        $stmt_check->execute();
        $meta = $stmt_check->get_result()->fetch_assoc();
        $stmt_check->close();
        
        if (!$meta) { echo json_encode(['status'=>'error', 'message'=>'Encuentro no encontrado']); exit; }
        
        $is_active = ($meta['culminado'] == 0);
        
        $reforma_filter = "";
        if ($is_active) {
            if (isset($meta['es_reforma']) && $meta['es_reforma'] == 1) {
                $reforma_filter = " AND a.rango_edad_id IN (2, 3, 4)";
            } else {
                $reforma_filter = " AND a.rango_edad_id NOT IN (1, 2, 3, 4)";
            }
        }
        
        // Consulta: Si está activo muestra candidatos + participantes. Si está culminado, solo participantes.
        $sql = "
            SELECT
                a.alma_id,
                a.cedula AS `Cedula`,
                a.nombre AS `Nombre`,
                a.apellido AS `Apellido`,
                a.telefono AS `Telefono`,
                a.sexo AS `Sexo`,
                COALESCE(CONCAT(SUBSTRING_INDEX(TRIM(ao_form.nombre), ' ', 1), ' ', SUBSTRING_INDEX(TRIM(ao_form.apellido), ' ', 1)), CONCAT(SUBSTRING_INDEX(TRIM(ao_acomp.nombre), ' ', 1), ' ', SUBSTRING_INDEX(TRIM(ao_acomp.apellido), ' ', 1))) AS `Mentor`,
                COALESCE(o_form.cedula, o_acomp.cedula) AS `MentorCedula`,
                COALESCE(t_form.territorio, t_acomp.territorio) AS `Territorio`,
                CASE
                    WHEN enc.id IS NOT NULL THEN 'Participante'
                    WHEN (esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro')) THEN 'Repite Encuentro'
                    ELSE COALESCE(esa.estatus, esf.estatus)
                END AS Estatus,
                enc.confirma,
                enc.pago,
                enc.referencia,
                COALESCE(enc.asistio, 0) AS asistio,
                COALESCE(enc.bautizado, 0) AS bautizado,
                (CASE WHEN enc.id IS NOT NULL THEN 1 ELSE 0 END) AS es_participante,
                (CASE WHEN (esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro')) THEN 1 ELSE 0 END) AS es_repite,
                COALESCE(enc.id, ef.id, ea.id) AS origen_id,
                CASE WHEN enc.id IS NOT NULL THEN 'Encuentrista' WHEN ef.id IS NOT NULL THEN 'Formacion' ELSE 'Acompañamiento' END AS origen_tabla
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_acomp ON ea.cedula_acompanante = o_acomp.cedula
            LEFT JOIN (SELECT cedula, MAX(nombre) AS nombre, MAX(apellido) AS apellido FROM ALMAS GROUP BY cedula) ao_acomp ON o_acomp.cedula = ao_acomp.cedula
            LEFT JOIN TERRITORIOS t_acomp ON COALESCE(o_acomp.territorio_id, ea.territorio_id) = t_acomp.id_territorio
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_form ON ef.cedula_mentor = o_form.cedula
            LEFT JOIN (SELECT cedula, MAX(nombre) AS nombre, MAX(apellido) AS apellido FROM ALMAS GROUP BY cedula) ao_form ON o_form.cedula = ao_form.cedula
            LEFT JOIN TERRITORIOS t_form ON COALESCE(o_form.territorio_id, ef.territorio_id) = t_form.id_territorio
            LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
            WHERE enc.id IS NOT NULL " . ($is_active ? " OR ( (esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') OR esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro')) $reforma_filter )" : "") . "
            ORDER BY es_participante DESC, a.nombre ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $evento_id);
        $stmt->execute();
        $participants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        
        echo json_encode(['status'=>'success', 'data'=>$participants, 'meta'=>$meta]);
        break;

    //==================================================
    // ACCIÓN: OBTENER CANDIDATOS DE REFORMA (EXCEPCIONES)
    //==================================================
    case 'get_reforma_candidates':
        $evento_id = (int)($_GET['evento_id'] ?? 0);
        
        // Verificar estado del evento
        $stmt_check = $conn->prepare("SELECT id, nombre_evento, fecha, culminado, es_reforma FROM ENCUENTROS WHERE id = ?");
        $stmt_check->bind_param("i", $evento_id);
        $stmt_check->execute();
        $meta = $stmt_check->get_result()->fetch_assoc();
        $stmt_check->close();
        
        if (!$meta) { echo json_encode(['status'=>'error', 'message'=>'Encuentro no encontrado']); exit; }
        
        $is_active = ($meta['culminado'] == 0);
        if (!$is_active) {
            echo json_encode(['status'=>'success', 'data'=>[]]);
            exit;
        }
        
        if (isset($meta['es_reforma']) && $meta['es_reforma'] == 1) {
            $reforma_filter_opp = " AND a.rango_edad_id NOT IN (1, 2, 3, 4)";
        } else {
            $reforma_filter_opp = " AND a.rango_edad_id IN (2, 3, 4)";
        }
        
        $sql = "
            SELECT
                a.alma_id,
                a.cedula AS `Cedula`,
                a.nombre AS `Nombre`,
                a.apellido AS `Apellido`,
                a.telefono AS `Telefono`,
                a.sexo AS `Sexo`,
                COALESCE(CONCAT(SUBSTRING_INDEX(TRIM(ao_form.nombre), ' ', 1), ' ', SUBSTRING_INDEX(TRIM(ao_form.apellido), ' ', 1)), CONCAT(SUBSTRING_INDEX(TRIM(ao_acomp.nombre), ' ', 1), ' ', SUBSTRING_INDEX(TRIM(ao_acomp.apellido), ' ', 1))) AS `Mentor`,
                COALESCE(o_form.cedula, o_acomp.cedula) AS `MentorCedula`,
                COALESCE(t_form.territorio, t_acomp.territorio) AS `Territorio`,
                CASE
                    WHEN (esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro')) THEN 'Repite Encuentro'
                    ELSE COALESCE(esa.estatus, esf.estatus)
                END AS Estatus,
                0 AS es_participante,
                (CASE WHEN (esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro')) THEN 1 ELSE 0 END) AS es_repite,
                COALESCE(ef.id, ea.id) AS origen_id,
                CASE WHEN ef.id IS NOT NULL THEN 'Formacion' ELSE 'Acompañamiento' END AS origen_tabla
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_acomp ON ea.cedula_acompanante = o_acomp.cedula
            LEFT JOIN (SELECT cedula, MAX(nombre) AS nombre, MAX(apellido) AS apellido FROM ALMAS GROUP BY cedula) ao_acomp ON o_acomp.cedula = ao_acomp.cedula
            LEFT JOIN TERRITORIOS t_acomp ON COALESCE(o_acomp.territorio_id, ea.territorio_id) = t_acomp.id_territorio
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_form ON ef.cedula_mentor = o_form.cedula
            LEFT JOIN (SELECT cedula, MAX(nombre) AS nombre, MAX(apellido) AS apellido FROM ALMAS GROUP BY cedula) ao_form ON o_form.cedula = ao_form.cedula
            LEFT JOIN TERRITORIOS t_form ON COALESCE(o_form.territorio_id, ef.territorio_id) = t_form.id_territorio
            LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
            WHERE enc.id IS NULL 
              AND ( esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') OR esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') )
              $reforma_filter_opp
            ORDER BY a.nombre ASC";
            
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $evento_id);
        $stmt->execute();
        $candidates = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        
        echo json_encode(['status'=>'success', 'data'=>$candidates]);
        break;

    //==================================================
    // ACCIÓN: ACTUALIZAR NOMBRE Y/O FECHA DE EVENTO
    //==================================================
    case 'actualizar_evento':
        $evento_id = (int)($data['evento_id'] ?? 0);
        $nombre_evento = $data['nombre_evento'] ?? null;
        $fecha_str = $data['fecha'] ?? null;
        $es_reforma = isset($data['es_reforma']) ? (int)$data['es_reforma'] : 0;

        if (empty($evento_id) || empty($nombre_evento) || empty($fecha_str)) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan datos para actualizar el evento.']);
            exit;
        }

        // Convertir fecha de DD/MM/AAAA a AAAA-MM-DD para MySQL
        $fecha_parts = explode('/', $fecha_str);
        if (count($fecha_parts) != 3 || !checkdate($fecha_parts[1], $fecha_parts[0], $fecha_parts[2])) {
            echo json_encode(['status' => 'error', 'message' => 'Formato de fecha inválido. Use DD/MM/AAAA.']);
            exit;
        }
        $fecha_mysql = $fecha_parts[2] . '-' . $fecha_parts[1] . '-' . $fecha_parts[0];


        $sql_update_name = "UPDATE ENCUENTROS SET nombre_evento = ?, fecha = ?, es_reforma = ? WHERE id = ?";
        $stmt = $conn->prepare($sql_update_name);
        if (!$stmt) throw new Exception("Error al preparar la actualización del evento: " . $conn->error);
        
        $stmt->bind_param("ssii", $nombre_evento, $fecha_mysql, $es_reforma, $evento_id);
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Evento actualizado.']);
        } else {
            throw new Exception("Error al ejecutar la actualización del evento: " . $stmt->error);
        }
        break;
    //==================================================
    // ACCIÓN DESCONOCIDA
    //==================================================
    default:
        echo json_encode(['status' => 'error', 'message' => 'Acción no válida o no proporcionada.']);
        break;
}

$conn->close();
?>
