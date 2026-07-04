<?php
require_once '../../includes/auth_check.php';
require_once '../../includes/db_connection.php';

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
        $es_reforma = isset($data['es_reforma']) ? (int) $data['es_reforma'] : 0;

        if (empty($nombre_evento) || empty($fecha_str)) {
            echo json_encode(['status' => 'error', 'message' => 'El nombre y la fecha son obligatorios.']);
            exit;
        }

        // Validar que no exista otro encuentro activo antes de crear uno nuevo
        $res_check_active = $conn->query("SELECT id FROM ENCUENTROS WHERE culminado = 0 LIMIT 1");
        if ($res_check_active && $res_check_active->num_rows > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Ya existe un encuentro activo. Debe finalizar el encuentro actual antes de programar uno nuevo.']);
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
            // 1. Insertar el nuevo evento maestro
            $sql_insert = "INSERT INTO ENCUENTROS (fecha, nombre_evento, culminado, es_reforma) VALUES (?, ?, 0, ?)";
            $stmt = $conn->prepare($sql_insert);
            if (!$stmt)
                throw new Exception("Error al preparar INSERT: " . $conn->error);

            $stmt->bind_param("ssi", $fecha_mysql, $nombre_evento, $es_reforma);
            if (!$stmt->execute())
                throw new Exception("Error al ejecutar INSERT: " . $stmt->error);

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
        $tx_active = false;
        try {
            $evento_id = (int) ($data['evento_id'] ?? 0);
            if (empty($evento_id)) {
                throw new Exception("ID de evento no proporcionado.");
            }

            // 1. Obtener la fecha del evento y los IDs de estatus
            $stmt_e = $conn->prepare("SELECT fecha FROM ENCUENTROS WHERE id = ?");
            $stmt_e->bind_param("i", $evento_id);
            $stmt_e->execute();
            $ev_data = $stmt_e->get_result()->fetch_assoc();
            $stmt_e->close();

            if (!$ev_data || empty($ev_data['fecha']) || $ev_data['fecha'] == '0000-00-00') {
                throw new Exception("El encuentro no tiene una fecha válida. Edítalo antes de culminar.");
            }
            $f_enc = $ev_data['fecha'];

            $res_est = $conn->query("SELECT id, estatus FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Encuentrista', 'Bautizado', 'Ganado')");
            $est_ids = [];
            while ($row = $res_est->fetch_assoc()) {
                $est_ids[$row['estatus']] = $row['id'];
            }
            if (!isset($est_ids['Encuentrista']) || !isset($est_ids['Bautizado']) || !isset($est_ids['Ganado'])) {
                throw new Exception("Estatus 'Encuentrista', 'Bautizado' o 'Ganado' faltantes en la DB.");
            }

            // Obtener IDs de estatus de Formación
            $res_est_f = $conn->query("SELECT id, estatus FROM ESTATUS_DE_FORMACION WHERE estatus IN ('En Formación', 'Repite Encuentro')");
            $est_ids_f = [];
            while ($row = $res_est_f->fetch_assoc()) {
                $est_ids_f[mb_strtolower($row['estatus'])] = $row['id'];
            }
            $id_en_formacion = $est_ids_f['en formación'] ?? null;
            $id_repite_encuentro_f = $est_ids_f['repite encuentro'] ?? null;

            $conn->begin_transaction();
            $tx_active = true;

            // 2. Procesar encuentristas
            $sql_sel = "SELECT alma_id, asistio, bautizado FROM ENCUENTRISTAS WHERE encuentro_id = ?";
            $st_sel = $conn->prepare($sql_sel);
            $st_sel->bind_param("i", $evento_id);
            $st_sel->execute();
            $encs = $st_sel->get_result()->fetch_all(MYSQLI_ASSOC);
            $st_sel->close();

            foreach ($encs as $enc) {
                if ($enc['asistio'] == 1) {
                    $aid = $enc['alma_id'];
                    // Actualizar fecha de ultimo estatus en ETAPA_ALCANCE y ETAPA_FORMACION
                    $conn->query("UPDATE ETAPA_ALCANCE SET fecha_ultimo_estatus_alcance = '$f_enc' WHERE alma_id = $aid");
                    $conn->query("UPDATE ETAPA_FORMACION SET fecha_ultimo_estatus_formacion = '$f_enc' WHERE alma_id = $aid");

                    // Formación: volver a En formación si estaba en Repite Encuentro
                    if ($id_en_formacion) {
                        $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = $id_en_formacion, fecha_ultimo_estatus_formacion = '$f_enc' WHERE alma_id = $aid AND estatus_formacion_id = $id_repite_encuentro_f");
                    }

                    // Acompañamiento
                    $is_b = ($enc['bautizado'] == 1);
                    $est_id = $is_b ? $est_ids['Bautizado'] : $est_ids['Encuentrista'];

                    // Si ya está en la etapa de Formación, su estatus de Acompañamiento debe mantenerse como 'Ganado'
                    $check_in_form = $conn->query("SELECT 1 FROM ETAPA_FORMACION WHERE alma_id = $aid LIMIT 1");
                    $is_in_form = ($check_in_form && $check_in_form->num_rows > 0);
                    if ($is_in_form) {
                        $est_id = $est_ids['Ganado'];
                    }

                    // Asegurar que exista el registro en ETAPA_ACOMPANAMIENTO
                    $check_acomp = $conn->query("SELECT id_acompanamiento FROM ETAPA_ACOMPANAMIENTO WHERE alma_id = $aid");
                    if ($check_acomp->num_rows === 0) {
                        $conn->query("INSERT INTO ETAPA_ACOMPANAMIENTO (alma_id, estatus_acompanamiento_id) VALUES ($aid, $est_id)");
                    }

                    // Consultar estatus actual en acompañamiento para evitar bajarlo de rango
                    $current_status_name = '';
                    $get_curr = $conn->query("SELECT esa.estatus 
                                              FROM ETAPA_ACOMPANAMIENTO ea
                                              LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
                                              WHERE ea.alma_id = $aid");
                    if ($get_curr && $row_curr = $get_curr->fetch_assoc()) {
                        $current_status_name = mb_strtolower(trim($row_curr['estatus'] ?? ''));
                    }

                    $hierarchy = [
                        'en acompañamiento' => 1,
                        'pre-encuentro' => 2,
                        'repite encuentro' => 3,
                        'encuentrista' => 4,
                        'bautizado' => 5,
                        'ganado' => 6,
                        'otra red' => 7,
                        'otra iglesia' => 8,
                        'desistió' => 9
                    ];

                    $new_status_name = $is_b ? 'bautizado' : 'encuentrista';
                    if ($is_in_form) {
                        $new_status_name = 'ganado';
                    }
                    $current_rank = $hierarchy[$current_status_name] ?? 0;
                    $new_rank = $hierarchy[$new_status_name] ?? 0;

                    if ($new_rank > $current_rank) {
                        // Actualizar fechas y subir de estatus
                        $sql_a = "UPDATE ETAPA_ACOMPANAMIENTO SET 
                            fecha_de_encuentro = ?, 
                            fecha_de_bautizo = CASE WHEN ? = 1 THEN ? ELSE fecha_de_bautizo END,
                            estatus_acompanamiento_id = ?,
                            fecha_ultimo_estatus_acompanamiento = ?
                            WHERE alma_id = ?";
                        $st_a = $conn->prepare($sql_a);
                        $is_b_val = $is_b ? 1 : 0;
                        $st_a->bind_param("sisssi", $f_enc, $is_b_val, $f_enc, $est_id, $f_enc, $aid);
                        $st_a->execute();
                        $st_a->close();
                    } else {
                        // Solo actualizar fechas del evento (mantener el estatus superior actual)
                        $sql_a = "UPDATE ETAPA_ACOMPANAMIENTO SET 
                            fecha_de_encuentro = ?, 
                            fecha_de_bautizo = CASE WHEN ? = 1 THEN ? ELSE fecha_de_bautizo END
                            WHERE alma_id = ?";
                        $st_a = $conn->prepare($sql_a);
                        $is_b_val = $is_b ? 1 : 0;
                        $st_a->bind_param("sisii", $f_enc, $is_b_val, $f_enc, $aid);
                        $st_a->execute();
                        $st_a->close();
                    }
                } else {
                    // Si NO asistió, aplicar la misma reversión de estatus que al desconfirmar
                    $aid = $enc['alma_id'];

                    // Obtener el estatus actual de acompañamiento y formación para decidir a cuál retornar
                    $stmt_current = $conn->prepare("
                        SELECT 
                            ea.fecha_de_encuentro,
                            ea.fecha_de_bautizo,
                            LOWER(TRIM(esa.estatus)) AS estatus_acomp,
                            LOWER(TRIM(esf.estatus)) AS estatus_form
                        FROM ALMAS a
                        LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
                        LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
                        LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
                        LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
                        WHERE a.alma_id = ?
                    ");
                    if ($stmt_current) {
                        $stmt_current->bind_param("i", $aid);
                        $stmt_current->execute();
                        $current_info = $stmt_current->get_result()->fetch_assoc();
                        $stmt_current->close();
                    }

                    if ($current_info) {
                        // Reglas de acompañamiento
                        if ($current_info['estatus_acomp'] === 'pre-encuentro') {
                            $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'en acompañamiento' LIMIT 1) WHERE alma_id = $aid");
                        } elseif ($current_info['estatus_acomp'] === 'repite encuentro') {
                            $has_fecha_encuentro = !empty($current_info['fecha_de_encuentro']) && $current_info['fecha_de_encuentro'] !== '0000-00-00';
                            $has_fecha_bautizo = !empty($current_info['fecha_de_bautizo']) && $current_info['fecha_de_bautizo'] !== '0000-00-00';
                            
                            if (!$has_fecha_encuentro) {
                                $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'en acompañamiento' LIMIT 1) WHERE alma_id = $aid");
                            } elseif (!$has_fecha_bautizo) {
                                $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'encuentrista' LIMIT 1) WHERE alma_id = $aid");
                            } else {
                                $conn->query("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE LOWER(estatus) = 'bautizado' LIMIT 1) WHERE alma_id = $aid");
                            }
                        }

                        // Reglas de formación
                        if ($current_info['estatus_form'] === 'repite encuentro') {
                            $conn->query("UPDATE ETAPA_FORMACION SET estatus_formacion_id = (SELECT id FROM ESTATUS_DE_FORMACION WHERE LOWER(estatus) = 'en formación' LIMIT 1) WHERE alma_id = $aid");
                        }
                    }
                }
            }

            // Eliminar del encuentro los que no asistieron
            $conn->query("DELETE FROM ENCUENTRISTAS WHERE encuentro_id = $evento_id AND (asistio IS NULL OR asistio != 1)");

            // 3. Stats y marcar culminado (Normalizando comparación de campo de sexo)
            $sql_st = "SELECT 
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('m','masculino') AND e.asistio=1 THEN 1 ELSE 0 END) as h_a,
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('f','femenino') AND e.asistio=1 THEN 1 ELSE 0 END) as m_a,
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('m','masculino') AND e.asistio=1 AND e.bautizado=1 THEN 1 ELSE 0 END) as h_b,
                        SUM(CASE WHEN LOWER(TRIM(a.sexo)) IN ('f','femenino') AND e.asistio=1 AND e.bautizado=1 THEN 1 ELSE 0 END) as m_b
                      FROM ENCUENTRISTAS e JOIN ALMAS a ON e.alma_id = a.alma_id WHERE e.encuentro_id = ?";
            $st_st = $conn->prepare($sql_st);
            $st_st->bind_param("i", $evento_id);
            $st_st->execute();
            $s_d = $st_st->get_result()->fetch_assoc();
            $st_st->close();

            $conn->query("UPDATE ENCUENTROS SET culminado = 1 WHERE id = $evento_id");

            $conn->commit();
            echo json_encode([
                'status' => 'success',
                'stats' => [
                    'h_asistio' => (int) $s_d['h_a'],
                    'm_asistio' => (int) $s_d['m_a'],
                    'h_bautizado' => (int) $s_d['h_b'],
                    'm_bautizado' => (int) $s_d['m_b'],
                    'fecha_evento' => $f_enc
                ]
            ]);

        } catch (Exception $e) {
            if ($tx_active)
                $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        break;

    //==================================================
    // ACCIÓN: OBTENER DETALLES DE UN ENCUENTRO (Candidatos/Participantes)
    //==================================================
    case 'get_details':
        $evento_id = (int) ($_GET['evento_id'] ?? 0);

        // Verificar estado del evento
        $stmt_check = $conn->prepare("SELECT id, nombre_evento, fecha, culminado, es_reforma FROM ENCUENTROS WHERE id = ?");
        $stmt_check->bind_param("i", $evento_id);
        $stmt_check->execute();
        $meta = $stmt_check->get_result()->fetch_assoc();
        $stmt_check->close();

        if (!$meta) {
            echo json_encode(['status' => 'error', 'message' => 'Encuentro no encontrado']);
            exit;
        }

        $is_active = ($meta['culminado'] == 0);

        // Filtro de Edades según tipo de encuentro
        $reforma_filter = "";
        if ($is_active) {
            if (isset($meta['es_reforma']) && $meta['es_reforma'] == 1) {
                $reforma_filter = " AND a.rango_edad_id IN (2, 3, 4)"; // Solo jóvenes (Reforma)
            } else {
                $reforma_filter = " AND a.rango_edad_id NOT IN (1, 2, 3, 4)"; // Encuentro normal: Excluye Kids(1) y Reforma(2,3,4)
            }
        }

        // Consulta: Si está activo muestra candidatos + participantes. Si está culminado, solo participantes.
        $sql = "
            SELECT
                a.alma_id,
                a.cedula AS `Cedula`,
                a.nombre AS `Nombre`,
                a.apellido AS `Apellido`,
                a.sexo AS `Sexo`,
                COALESCE(CONCAT(SUBSTRING_INDEX(TRIM(ao_form.nombre), ' ', 1), ' ', SUBSTRING_INDEX(TRIM(ao_form.apellido), ' ', 1)), CONCAT(SUBSTRING_INDEX(TRIM(ao_acomp.nombre), ' ', 1), ' ', SUBSTRING_INDEX(TRIM(ao_acomp.apellido), ' ', 1))) AS `Mentor`,
                COALESCE(o_form.cedula, o_acomp.cedula) AS `MentorCedula`,
                COALESCE(t_form.territorio, t_acomp.territorio) AS `Territorio`,
                CASE
                    WHEN enc.id IS NOT NULL THEN 'Participante'
                    WHEN (esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro')) THEN 'Repite Encuentro'
                    ELSE COALESCE(esa.estatus, esf.estatus)
                END AS Estatus,
                esa.estatus AS EstatusAcompanamientoActual,
                esf.estatus AS EstatusFormacionActual,
                ea.fecha_de_encuentro AS FechaDeEncuentroActual,
                ea.fecha_de_bautizo AS FechaDeBautizoActual,
                COALESCE(enc.confirma, 0) AS confirma,
                enc.pago,
                enc.referencia,
                COALESCE(enc.asistio, 0) AS asistio,
                COALESCE(enc.bautizado, 0) AS bautizado,
                (CASE WHEN enc.id IS NOT NULL THEN 1 ELSE 0 END) AS es_participante,
                (CASE WHEN esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro') THEN 1 ELSE 0 END) AS es_repite,
                COALESCE(enc.id, ef.id, ea.id) AS origen_id,
                CASE WHEN enc.id IS NOT NULL THEN 'Encuentrista' WHEN ef.id IS NOT NULL THEN 'Formacion' ELSE 'Acompañamiento' END AS origen_tabla
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_acomp ON ea.cedula_acompanante = o_acomp.cedula
            LEFT JOIN (SELECT cedula, MAX(nombre) AS nombre, MAX(apellido) AS apellido FROM ALMAS GROUP BY cedula) ao_acomp ON o_acomp.cedula = ao_acomp.cedula
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_form ON ef.cedula_mentor = o_form.cedula
            LEFT JOIN (SELECT cedula, MAX(nombre) AS nombre, MAX(apellido) AS apellido FROM ALMAS GROUP BY cedula) ao_form ON o_form.cedula = ao_form.cedula
            LEFT JOIN TERRITORIOS t_acomp ON COALESCE(o_acomp.territorio_id, ea.territorio_id) = t_acomp.id_territorio
            LEFT JOIN TERRITORIOS t_form ON COALESCE(o_form.territorio_id, ef.territorio_id) = t_form.id_territorio
            LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
            WHERE enc.id IS NOT NULL " . ($is_active ? " OR ( (esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') OR esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro')) $reforma_filter )" : "") . "
            ORDER BY es_participante DESC, a.nombre ASC";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $evento_id);
        $stmt->execute();
        $participants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        echo json_encode(['status' => 'success', 'data' => $participants, 'meta' => $meta]);
        break;

    //==================================================
    // ACCIÓN: ACTUALIZAR NOMBRE Y/O FECHA DE EVENTO
    //==================================================
    case 'actualizar_evento':
        $tx = false;
        try {
            $evento_id = (int) ($data['evento_id'] ?? 0);
            $nombre_evento = $data['nombre_evento'] ?? null;
            $fecha_str = $data['fecha'] ?? null;
            $es_reforma = isset($data['es_reforma']) ? (int) $data['es_reforma'] : 0;

            if ($evento_id <= 0 || empty($nombre_evento) || empty($fecha_str)) {
                throw new Exception("Faltan datos.");
            }

            $parts = explode('/', $fecha_str);
            if (count($parts) != 3 || !checkdate($parts[1], $parts[0], $parts[2])) {
                throw new Exception("Fecha inválida.");
            }
            $fecha_sql = $parts[2] . '-' . $parts[1] . '-' . $parts[0];

            $conn->begin_transaction();
            $tx = true;

            $stmt = $conn->prepare("UPDATE ENCUENTROS SET nombre_evento = ?, fecha = ?, es_reforma = ? WHERE id = ?");
            $stmt->bind_param("ssii", $nombre_evento, $fecha_sql, $es_reforma, $evento_id);
            $stmt->execute();
            $stmt->close();

            // REPARAR FECHAS DE HERMANOS:
            $res_c = $conn->query("SELECT culminado FROM ENCUENTROS WHERE id = $evento_id");
            $row_c = $res_c->fetch_assoc();
            if ($row_c && $row_c['culminado'] == 1) {
                // Actualizar fechas a todos los asistentes que tengan 0000 o 1900
                $sql_fix = "UPDATE ETAPA_ACOMPANAMIENTO ea, ENCUENTRISTAS e 
                           SET ea.fecha_de_encuentro = ?, 
                               ea.fecha_de_bautizo = (CASE WHEN e.bautizado = 1 THEN ? ELSE ea.fecha_de_bautizo END),
                               ea.fecha_ultimo_estatus_acompanamiento = ?
                           WHERE ea.alma_id = e.alma_id 
                           AND e.encuentro_id = ? 
                           AND e.asistio = 1";
                $st_f = $conn->prepare($sql_fix);
                if ($st_f) {
                    $st_f->bind_param("sssi", $fecha_sql, $fecha_sql, $fecha_sql, $evento_id);
                    $st_f->execute();
                    $st_f->close();
                }
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Evento y fechas de hermanos actualizados.']);

        } catch (Exception $e) {
            if ($tx)
                $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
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