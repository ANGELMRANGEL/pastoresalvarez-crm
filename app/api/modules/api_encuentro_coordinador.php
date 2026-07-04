<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

$authorized_roles = ['Coordinador de Encuentro', 'Pastor'];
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
    // 1. Obtener ID del encuentro activo
    $res_active = $conn->query("SELECT id, nombre_evento, es_reforma FROM ENCUENTROS WHERE culminado = 0 LIMIT 1");
    $active_encuentro = $res_active ? $res_active->fetch_assoc() : null;
    $encuentro_id = $active_encuentro ? (int)$active_encuentro['id'] : 0;
    $es_reforma = $active_encuentro ? (int)$active_encuentro['es_reforma'] : 0;

    $reforma_filter = "";
    if ($es_reforma == 1) {
        $reforma_filter = " AND a.rango_edad_id IN (2, 3, 4)";
    } else {
        $reforma_filter = " AND a.rango_edad_id NOT IN (1, 2, 3, 4)";
    }

    if ($action === 'get_territorios') {
        if ($encuentro_id === 0) {
            echo json_encode(['status' => 'success', 'encuentro' => null, 'territorios' => []]);
            exit;
        }

        // Obtener territorios con conteo de almas candidatas, participantes, pagados y bautizados
        $sql = "
            SELECT 
                t.id_territorio,
                t.territorio AS nombre_territorio,
                -- Pre-encuentro: Almas con estatus Pre-encuentro o Repite Encuentro en Acompañamiento o Formación
                SUM(CASE WHEN (
                    (esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') " . $reforma_filter . ") 
                    OR (esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') " . $reforma_filter . ")
                ) AND enc.id IS NULL THEN 1 ELSE 0 END) AS count_candidatos,
                
                -- Participantes: Almas confirmadas (confirma = 1) en ENCUENTRISTAS
                SUM(CASE WHEN enc.confirma = 1 THEN 1 ELSE 0 END) AS count_participantes,
                
                -- Pagados: Participantes con pago registrado (pago != '' y pago no es nulo)
                SUM(CASE WHEN enc.confirma = 1 AND enc.pago IS NOT NULL AND enc.pago != '' THEN 1 ELSE 0 END) AS count_pagados,
                
                -- Bautizados: Participantes marcados con bautizado = 1
                SUM(CASE WHEN enc.confirma = 1 AND enc.bautizado = 1 THEN 1 ELSE 0 END) AS count_bautizados
            FROM TERRITORIOS t
            -- Buscar almas a través de mentores/acompañantes y su territorio asignado
            LEFT JOIN OBREROS o ON o.territorio_id = t.id_territorio
            LEFT JOIN ALMAS a ON 1=1
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id AND ea.cedula_acompanante = o.cedula
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id AND ef.cedula_mentor = o.cedula
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
            WHERE (ea.alma_id IS NOT NULL OR ef.alma_id IS NOT NULL)
            GROUP BY t.id_territorio, t.territorio
            HAVING (count_candidatos > 0 OR count_participantes > 0)
            ORDER BY t.territorio ASC
        ";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $encuentro_id);
        $stmt->execute();
        $territorios = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        echo json_encode([
            'status' => 'success',
            'encuentro' => $active_encuentro,
            'territorios' => $territorios
        ]);

    } elseif ($action === 'get_almas_territorio') {
        $territorio_id = (int)($_GET['territorio_id'] ?? 0);
        if ($territorio_id <= 0 || $encuentro_id === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetros inválidos.']);
            exit;
        }

        $sql = "
            SELECT 
                a.alma_id,
                a.cedula,
                a.nombre,
                a.apellido,
                a.telefono,
                a.sexo,
                TIMESTAMPDIFF(YEAR, a.fecha_nacimiento, CURDATE()) AS edad,
                a.sector,
                CASE 
                    WHEN enc.id IS NOT NULL THEN 'Participante'
                    WHEN (esf.estatus IN ('Repite', 'Repite Encuentro') OR esa.estatus IN ('Repite', 'Repite Encuentro')) THEN 'Repite Encuentro'
                    ELSE COALESCE(esa.estatus, esf.estatus)
                END AS estatus_real,
                COALESCE(enc.confirma, 0) AS confirma,
                COALESCE(enc.pago, '') AS pago,
                COALESCE(enc.referencia, '') AS referencia,
                COALESCE(enc.asistio, 0) AS asistio,
                COALESCE(enc.bautizado, 0) AS bautizado,
                COALESCE(enc.id, 0) AS encuentrista_id,
                COALESCE(o.cedula, '') AS mentor_cedula
            FROM ALMAS a
            LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
            LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
            LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
            LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
            LEFT JOIN OBREROS o ON COALESCE(ef.cedula_mentor, ea.cedula_acompanante) = o.cedula
            LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
            WHERE o.territorio_id = ? 
            AND (
                (esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') " . $reforma_filter . ")
                OR (esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') " . $reforma_filter . ")
                OR (enc.id IS NOT NULL)
            )
            ORDER BY a.nombre ASC, a.apellido ASC
        ";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $encuentro_id, $territorio_id);
        $stmt->execute();
        $almas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        echo json_encode([
            'status' => 'success',
            'almas' => $almas
        ]);

    } elseif ($action === 'guardar_alma') {
        $alma_id = (int)($_POST['alma_id'] ?? 0);
        $confirma = (int)($_POST['confirma'] ?? 0);
        $pago = $_POST['pago'] ?? '';
        $referencia = $_POST['referencia'] ?? '';
        $asistio = (int)($_POST['asistio'] ?? 0);
        $bautizado = (int)($_POST['bautizado'] ?? 0);
        $mentor_cedula = $_POST['mentor_cedula'] ?? '';

        if ($alma_id <= 0 || $encuentro_id === 0) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetros inválidos.']);
            exit;
        }

        $conn->begin_transaction();

        // Verificar si existe el registro en ENCUENTRISTAS
        $check = $conn->prepare("SELECT id FROM ENCUENTRISTAS WHERE alma_id = ? AND encuentro_id = ?");
        $check->bind_param("ii", $alma_id, $encuentro_id);
        $check->execute();
        $res = $check->get_result();
        $existing = $res->fetch_assoc();
        $check->close();

        if ($existing) {
            if ($confirma === 0) {
                // Eliminar participante
                $del = $conn->prepare("DELETE FROM ENCUENTRISTAS WHERE id = ?");
                $del->bind_param("i", $existing['id']);
                $del->execute();
                $del->close();

                // Restaurar estatus según la jerarquía
                $stmt_f = $conn->prepare("SELECT esf.estatus FROM ETAPA_FORMACION ef JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id WHERE ef.alma_id = ?");
                $stmt_f->bind_param("i", $alma_id);
                $stmt_f->execute();
                $res_f = $stmt_f->get_result()->fetch_assoc();
                $stmt_f->close();

                $is_repite_formacion = ($res_f && ($res_f['estatus'] === 'Repite Encuentro' || $res_f['estatus'] === 'Repite'));

                if (!$is_repite_formacion) {
                    $stmt_a = $conn->prepare("SELECT esa.estatus, ea.fecha_de_bautizo, ea.fecha_de_encuentro FROM ETAPA_ACOMPANAMIENTO ea JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id WHERE ea.alma_id = ?");
                    $stmt_a->bind_param("i", $alma_id);
                    $stmt_a->execute();
                    $res_a = $stmt_a->get_result()->fetch_assoc();
                    $stmt_a->close();

                    if ($res_a) {
                        $estatus_actual = $res_a['estatus'];
                        $has_bautizo = (!empty($res_a['fecha_de_bautizo']) && $res_a['fecha_de_bautizo'] !== '0000-00-00');

                        if ($estatus_actual === 'Repite Encuentro' || $estatus_actual === 'Repite') {
                            $target_status = $has_bautizo ? 'Bautizado' : 'Encuentrista';
                            $up = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = ? LIMIT 1) WHERE alma_id = ?");
                            $up->bind_param("si", $target_status, $alma_id);
                            $up->execute();
                            $up->close();
                        } elseif ($estatus_actual === 'Encuentrista' || $estatus_actual === 'Pre-encuentro' || $estatus_actual === 'Pre-Encuentro') {
                            $up = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'En Acompañamiento' LIMIT 1) WHERE alma_id = ?");
                            $up->bind_param("i", $alma_id);
                            $up->execute();
                            $up->close();
                        }
                    }
                }
            } else {
                // Actualizar
                $up = $conn->prepare("UPDATE ENCUENTRISTAS SET pago = ?, referencia = ?, asistio = ?, bautizado = ?, confirma = 1 WHERE id = ?");
                $up->bind_param("ssiii", $pago, $referencia, $asistio, $bautizado, $existing['id']);
                $up->execute();
                $up->close();
            }
        } else {
            if ($confirma === 1) {
                // Insertar
                $ins = $conn->prepare("INSERT INTO ENCUENTRISTAS (encuentro_id, alma_id, cedula, confirma, pago, referencia, asistio, bautizado) VALUES (?, ?, ?, 1, ?, ?, ?, ?)");
                $ins->bind_param("iisssii", $encuentro_id, $alma_id, $mentor_cedula, $pago, $referencia, $asistio, $bautizado);
                $ins->execute();
                $ins->close();

                // Promover en Acompañamiento a Encuentrista
                $up = $conn->prepare("UPDATE ETAPA_ACOMPANAMIENTO SET estatus_acompanamiento_id = (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus = 'Encuentrista' LIMIT 1) WHERE alma_id = ?");
                $up->bind_param("i", $alma_id);
                $up->execute();
                $up->close();
            }
        }

        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'Guardado exitoso.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Acción no válida.']);
    }
} catch (Exception $e) {
    if (isset($conn)) $conn->rollback();
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
} finally {
    if (isset($conn)) $conn->close();
}
