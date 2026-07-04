<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db_connection.php';
require_once __DIR__ . '/../app/api/tree/helpers.php';

header('Content-Type: text/plain; charset=utf-8');

echo "========================================================\n";
echo "DEBUG DETALLADO: ENLACE FORMACIÓN - RÍOS DE AGUA VIVA\n";
echo "========================================================\n\n";

try {
    // 1. Obtener datos del territorio
    $res_t = $conn->query("SELECT id_territorio, territorio, enlace_formacion_id FROM TERRITORIOS WHERE id_territorio = 6");
    $territorio = $res_t->fetch_assoc();
    echo "Territorio Encontrado:\n";
    print_r($territorio);
    echo "\n";

    $enlace_id = (int)$territorio['enlace_formacion_id'];

    // 2. Obtener datos del enlace en USUARIOS
    $res_u = $conn->query("SELECT id, cedula, nombre_usuario, rol FROM USUARIOS WHERE id = $enlace_id OR cedula = $enlace_id");
    echo "Usuario Enlace Encontrado:\n";
    $enlace_users = [];
    while ($row = $res_u->fetch_assoc()) {
        $enlace_users[] = $row;
    }
    print_r($enlace_users);
    echo "\n";

    if (empty($enlace_users)) {
        die("No se encontró el enlace en la tabla USUARIOS con ID o Cédula = $enlace_id\n");
    }

    $target_user = $enlace_users[0];
    $uid = (int)$target_user['id'];
    $ced = (int)$target_user['cedula'];

    // 3. Simular resolución de IDs como en getBatchCountsForEnlaces
    $resolved_ids = [$uid];
    if ($ced > 0) $resolved_ids[] = $ced;
    $resolved_ids = array_unique($resolved_ids);

    echo "Resolved IDs para la consulta: " . implode(', ', $resolved_ids) . "\n\n";

    // 4. Probar la consulta simplificada para ver si devuelve registros
    echo "--- PROBANDO LISTA DE ALMAS Y LÍDERES DIRECTAMENTE ---\n";
    $placeholders = implode(',', array_fill(0, count($resolved_ids), '?'));
    
    $sql_simple = "
        SELECT 
            a.alma_id,
            a.nombre,
            a.apellido,
            et.estatus_formacion_id,
            s.estatus as estatus_nombre,
            o.cedula as leader_cedula,
            CONCAT(al.nombre, ' ', al.apellido) as leader_nombre,
            t.id_territorio,
            t.enlace_formacion_id
        FROM ALMAS a
        JOIN ETAPA_FORMACION et ON a.alma_id = et.alma_id
        JOIN OBREROS o ON et.cedula_mentor = o.cedula
        JOIN ALMAS al ON o.cedula = al.cedula
        LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
        LEFT JOIN ESTATUS_DE_FORMACION s ON et.estatus_formacion_id = s.id
        WHERE o.activo = 1 AND t.enlace_formacion_id IN ($placeholders)
          AND et.territorio_id = 6
    ";

    $stmt = execute_query($conn, $sql_simple, $resolved_ids);
    $res = $stmt->get_result();
    echo "Registros encontrados en Ríos de Agua Viva (Formación): " . $res->num_rows . "\n";
    while ($row = $res->fetch_assoc()) {
        echo "Alma ID: {$row['alma_id']} | {$row['nombre']} {$row['apellido']} | Líder: {$row['leader_nombre']} (TID: {$row['id_territorio']}) | Estatus: [{$row['estatus_formacion_id']}] {$row['estatus_nombre']}\n";
    }
    echo "\n";

    // 5. Probar subquery de getBatchCountsForEnlaces directamente
    echo "--- PROBANDO SUBQUERY INTERNO DE getBatchCountsForEnlaces ---\n";
    $placeholders = implode(',', array_fill(0, count($resolved_ids), '?'));
    $sub_sql = "
        SELECT 
            t.enlace_formacion_id as target_id,
            a.alma_id,
            s.estatus,
            GREATEST(COALESCE(NULLIF(et.fecha_ultimo_estatus_formacion, '0000-00-00'), '1970-01-01'), COALESCE(NULLIF(et.fecha_ultimo_contacto, '0000-00-00'), '1970-01-01')) as activity_date,
            (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) as es_emergencia
        FROM ALMAS a
        JOIN ETAPA_FORMACION et ON a.alma_id = et.alma_id
        JOIN OBREROS o ON et.cedula_mentor = o.cedula
        LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
        LEFT JOIN ESTATUS_DE_FORMACION s ON et.estatus_formacion_id = s.id
        WHERE o.activo = 1 AND t.enlace_formacion_id IN ($placeholders)
          AND (et.estatus_formacion_id NOT IN (3, 4, 5) OR et.estatus_formacion_id IS NULL)
    ";

    $stmt_sub = execute_query($conn, $sub_sql, $resolved_ids);
    $res_sub = $stmt_sub->get_result();
    echo "Rows found in subquery: " . $res_sub->num_rows . "\n";
    while ($row = $res_sub->fetch_assoc()) {
        print_r($row);
    }
    echo "\n";

    // 6. Probar getBatchCountsForEnlaces directamente para este ID
    echo "--- PROBANDO getBatchCountsForEnlaces INDIVIDUALMENTE ---\n";
    $batch_res = getBatchCountsForEnlaces($conn, [$uid], 'formacion', false);
    print_r($batch_res);

} catch (Throwable $e) {
    echo "ERROR EXCEPCIÓN: " . $e->getMessage() . "\n";
    echo "Línea: " . $e->getLine() . "\n";
    echo "Archivo: " . $e->getFile() . "\n";
    echo $e->getTraceAsString() . "\n";
}

$conn->close();
