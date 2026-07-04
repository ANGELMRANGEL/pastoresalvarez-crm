<?php
/**
 * /includes/dashboard_helpers.php
 * Motor de Inteligencia de Datos para el Dashboard. Consolidación de métricas de red.
 */

require_once __DIR__ . '/../app/api/tree/helpers.php';

/**
 * Obtiene todas las estadísticas del dashboard en una sola ejecución consolidada.
 * Respeta filtros de red, territorio y rol.
 */
function getDashboardIntelligentStats($conn, $context) {
    $filter_reforma_active = $context['filter_reforma_active'] ?? false;
    $reforma_ids = $context['reforma_ids'] ?? "2, 3, 4";
    $filter_territorio_id = $context['filter_territorio_id'] ?? 0;
    
    $stats = [
        'total' => 0,
        'total_registrados' => 0,
        'hacedores' => ['total' => 0, 'm' => 0, 'f' => 0, 'alarma' => 0],
        'acompanantes' => ['total' => 0, 'm' => 0, 'f' => 0, 'alarma' => 0],
        'mentores' => ['total' => 0, 'm' => 0, 'f' => 0, 'alarma' => 0],
        'hitos' => ['bautizos' => 0, 'encuentristas' => 0, 'tabernaculo' => 0, 'candidatos' => 0]
    ];

    // 1. Definir la lógica de "Almas Activas" (Excluyendo terminados o desertores)
    $exclude_alcance_ids = "4, 5";
    $exclude_acompanamiento_ids = "5, 6, 7";
    $exclude_formacion_ids = "6, 7";

    $where_reforma = $filter_reforma_active ? " AND a.rango_edad_id IN ($reforma_ids) " : "";

    $active_souls_condition = " AND (
        EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id AND ea.estatus_alcance_id NOT IN ($exclude_alcance_ids)) OR
        EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id AND eac.estatus_acompanamiento_id NOT IN ($exclude_acompanamiento_ids) AND eac.estatus_acompanamiento_id NOT IN (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro'))) OR
        EXISTS (SELECT 1 FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id AND ef.estatus_formacion_id NOT IN ($exclude_formacion_ids) AND ef.estatus_formacion_id NOT IN (SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')))
    )";

    // 2. Si hay filtro de territorio, inyectar el filtro en cada subconsulta de actividad
    if ($filter_territorio_id > 0) {
        $active_souls_condition = " AND (
            EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea JOIN OBREROS o1 ON ea.cedula_hacedor = o1.cedula WHERE ea.alma_id = a.alma_id AND o1.territorio_id = $filter_territorio_id AND ea.estatus_alcance_id NOT IN ($exclude_alcance_ids)) OR
            EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac JOIN OBREROS o2 ON eac.cedula_acompanante = o2.cedula WHERE eac.alma_id = a.alma_id AND o2.territorio_id = $filter_territorio_id AND eac.estatus_acompanamiento_id NOT IN ($exclude_acompanamiento_ids) AND eac.estatus_acompanamiento_id NOT IN (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro'))) OR
            EXISTS (SELECT 1 FROM ETAPA_FORMACION ef JOIN OBREROS o3 ON ef.cedula_mentor = o3.cedula WHERE ef.alma_id = a.alma_id AND o3.territorio_id = $filter_territorio_id AND ef.estatus_formacion_id NOT IN ($exclude_formacion_ids) AND ef.estatus_formacion_id NOT IN (SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')))
        )";
    }

    $sql_total = "SELECT COUNT(DISTINCT a.alma_id) as count FROM ALMAS a WHERE 1=1 $where_reforma $active_souls_condition";
    $res_total = $conn->query($sql_total);
    if ($row = $res_total->fetch_assoc()) $stats['total'] = (int)$row['count'];

    // Con Conteo de Registrados sin importar estatus (respetando filtros de red y territorio si aplica)
    $territorio_condition_total = "";
    if ($filter_territorio_id > 0) {
        $territorio_condition_total = " AND (
            EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea JOIN OBREROS o1 ON ea.cedula_hacedor = o1.cedula WHERE ea.alma_id = a.alma_id AND o1.territorio_id = $filter_territorio_id) OR
            EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac JOIN OBREROS o2 ON eac.cedula_acompanante = o2.cedula WHERE eac.alma_id = a.alma_id AND o2.territorio_id = $filter_territorio_id) OR
            EXISTS (SELECT 1 FROM ETAPA_FORMACION ef JOIN OBREROS o3 ON ef.cedula_mentor = o3.cedula WHERE ef.alma_id = a.alma_id AND o3.territorio_id = $filter_territorio_id)
        )";
    }
    $sql_total_registrados = "SELECT COUNT(DISTINCT a.alma_id) as count FROM ALMAS a WHERE 1=1 $where_reforma $territorio_condition_total";
    $res_total_registrados = $conn->query($sql_total_registrados);
    if ($row = $res_total_registrados->fetch_assoc()) $stats['total_registrados'] = (int)$row['count'];

    // 2. Consulta Maestra de Agregación para Etapas e Hitos
    $exclude_alcance = "NOT IN (4, 5) OR ea.estatus_alcance_id IS NULL"; // Alcanzado, No alcanzado
    $exclude_acompanamiento = "NOT IN (5, 6, 7, 8) AND (ea.estatus_acompanamiento_id NOT IN (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')) OR ea.estatus_acompanamiento_id IS NULL)";
    $exclude_formacion = "NOT IN (6, 7, 8) AND (ef.estatus_formacion_id NOT IN (SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')) OR ef.estatus_formacion_id IS NULL)";

    // Agregación para Alcance
    $sql_alcance = "
        SELECT 
            COUNT(DISTINCT ea.cedula_hacedor) as activos,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('M', 'Masculino') THEN ea.cedula_hacedor END) as m,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('F', 'Femenino') THEN ea.cedula_hacedor END) as f,
            COUNT(DISTINCT CASE WHEN ea.fecha_ultimo_contacto <= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN ea.alma_id END) as alarma
        FROM ETAPA_ALCANCE ea
        JOIN OBREROS o ON ea.cedula_hacedor = o.cedula
        JOIN ALMAS a_obr ON o.cedula = a_obr.cedula
        JOIN ALMAS a_disc ON ea.alma_id = a_disc.alma_id
        WHERE o.activo = 1 AND o.cedula != '0' AND (ea.estatus_alcance_id $exclude_alcance)
    ";
    if ($filter_reforma_active) $sql_alcance .= " AND a_disc.rango_edad_id IN ($reforma_ids)";
    if ($filter_territorio_id > 0) $sql_alcance .= " AND o.territorio_id = $filter_territorio_id";
    
    $res_alc = $conn->query($sql_alcance);
    if ($row = $res_alc->fetch_assoc()) {
        $stats['hacedores']['total'] = (int)$row['activos'];
        $stats['hacedores']['m'] = (int)$row['m'];
        $stats['hacedores']['f'] = (int)$row['f'];
        $stats['hacedores']['alarma'] = (int)$row['alarma'];
    }

    // Agregación para Acompañamiento e Hitos
    $sql_acomp = "
        SELECT 
            COUNT(DISTINCT ea.cedula_acompanante) as activos,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('M', 'Masculino') THEN ea.cedula_acompanante END) as m,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('F', 'Femenino') THEN ea.cedula_acompanante END) as f,
            COUNT(DISTINCT CASE WHEN ea.fecha_ultimo_contacto <= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN ea.alma_id END) as alarma,
            COUNT(DISTINCT CASE WHEN ea.fecha_de_bautizo IS NOT NULL AND ea.fecha_de_bautizo != '1900-01-01' AND ea.fecha_de_bautizo != '0000-00-00' THEN ea.alma_id END) as bautizos,
            COUNT(DISTINCT CASE WHEN ea.fecha_de_encuentro IS NOT NULL AND ea.fecha_de_encuentro != '1900-01-01' AND ea.fecha_de_encuentro != '0000-00-00' THEN ea.alma_id END) as encuentristas,
            COUNT(DISTINCT CASE WHEN ea.realiza_o_asiste_tabernaculo = 'Si' THEN ea.alma_id END) as tabernaculo,
            COUNT(DISTINCT CASE WHEN ea.estatus_acompanamiento_id = 2 AND (ea.fecha_de_encuentro IS NULL OR ea.fecha_de_encuentro = '1900-01-01' OR ea.fecha_de_encuentro = '0000-00-00') THEN ea.alma_id END) as candidatos
        FROM ETAPA_ACOMPANAMIENTO ea
        JOIN OBREROS o ON ea.cedula_acompanante = o.cedula
        JOIN ALMAS a_obr ON o.cedula = a_obr.cedula
        JOIN ALMAS a_disc ON ea.alma_id = a_disc.alma_id
        WHERE o.activo = 1 AND o.cedula != '0' AND (ea.estatus_acompanamiento_id $exclude_acompanamiento)
    ";
    if ($filter_reforma_active) $sql_acomp .= " AND a_disc.rango_edad_id IN ($reforma_ids)";
    if ($filter_territorio_id > 0) $sql_acomp .= " AND o.territorio_id = $filter_territorio_id";

    $res_acomp = $conn->query($sql_acomp);
    if ($row = $res_acomp->fetch_assoc()) {
        $stats['acompanantes']['total'] = (int)$row['activos'];
        $stats['acompanantes']['m'] = (int)$row['m'];
        $stats['acompanantes']['f'] = (int)$row['f'];
        $stats['acompanantes']['alarma'] = (int)$row['alarma'];
        $stats['hitos']['bautizos'] = (int)$row['bautizos'];
        $stats['hitos']['encuentristas'] = (int)$row['encuentristas'];
        $stats['hitos']['tabernaculo'] = (int)$row['tabernaculo'];
        $stats['hitos']['candidatos'] = (int)$row['candidatos'];
    }

    // Agregación para Formación
    $sql_form = "
        SELECT 
            COUNT(DISTINCT ef.cedula_mentor) as activos,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('M', 'Masculino') THEN ef.cedula_mentor END) as m,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('F', 'Femenino') THEN ef.cedula_mentor END) as f,
            COUNT(DISTINCT CASE WHEN ef.fecha_ultimo_contacto <= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN ef.alma_id END) as alarma
        FROM ETAPA_FORMACION ef
        JOIN OBREROS o ON ef.cedula_mentor = o.cedula
        JOIN ALMAS a_obr ON o.cedula = a_obr.cedula
        JOIN ALMAS a_disc ON ef.alma_id = a_disc.alma_id
        WHERE o.activo = 1 AND o.cedula != '0' AND (ef.estatus_formacion_id $exclude_formacion)
    ";
    if ($filter_reforma_active) $sql_form .= " AND a_disc.rango_edad_id IN ($reforma_ids)";
    if ($filter_territorio_id > 0) $sql_form .= " AND o.territorio_id = $filter_territorio_id";

    $res_form = $conn->query($sql_form);
    if ($row = $res_form->fetch_assoc()) {
        $stats['mentores']['total'] = (int)$row['activos'];
        $stats['mentores']['m'] = (int)$row['m'];
        $stats['mentores']['f'] = (int)$row['f'];
        $stats['mentores']['alarma'] = (int)$row['alarma'];
    }

    // 5. Conteo de Obreros Únicos (Filtrado por Red y Territorio)
    // Para ser precisos con la red, debemos buscar obreros que tengan almas en dicha red en sus etapas
    $sql_obreros = "
        SELECT 
            COUNT(DISTINCT o.cedula) as total,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('M', 'Masculino') THEN o.cedula END) as m,
            COUNT(DISTINCT CASE WHEN a_obr.sexo IN ('F', 'Femenino') THEN o.cedula END) as f
        FROM OBREROS o
        JOIN ALMAS a_obr ON o.cedula = a_obr.cedula
        WHERE o.activo = 1 AND o.cedula != '0'
    ";
    
    // Si hay filtro de red, solo contamos obreros que tengan al menos una persona de esa red asignada
    if ($filter_reforma_active) {
        $sql_obreros .= " AND EXISTS (
            SELECT 1 FROM ETAPA_ALCANCE ea JOIN ALMAS ad ON ea.alma_id = ad.alma_id WHERE ea.cedula_hacedor = o.cedula AND ad.rango_edad_id IN ($reforma_ids)
            UNION ALL
            SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac JOIN ALMAS ad ON eac.alma_id = ad.alma_id WHERE eac.cedula_acompanante = o.cedula AND ad.rango_edad_id IN ($reforma_ids)
            UNION ALL
            SELECT 1 FROM ETAPA_FORMACION ef JOIN ALMAS ad ON ef.alma_id = ad.alma_id WHERE ef.cedula_mentor = o.cedula AND ad.rango_edad_id IN ($reforma_ids)
        )";
    }
    if ($filter_territorio_id > 0) $sql_obreros .= " AND o.territorio_id = $filter_territorio_id";
    
    $res_obr = $conn->query($sql_obreros);
    if ($row = $res_obr->fetch_assoc()) {
        $stats['obreros'] = ['total' => (int)$row['total'], 'm' => (int)$row['m'], 'f' => (int)$row['f']];
    } else {
        $stats['obreros'] = ['total' => 0, 'm' => 0, 'f' => 0];
    }

    // 6. Conteo de Rangos de Edad (Consolidado)
    $stats['edades'] = ['reforma_kid' => 0, 'reforma' => 0, 'adultos' => 0, 'adulto_mayor' => 0];
    $sql_edades = "
        SELECT a.rango_edad_id, COUNT(DISTINCT a.alma_id) as count 
        FROM ALMAS a
        WHERE 1=1
    ";
    if ($filter_reforma_active) $sql_edades .= " AND a.rango_edad_id IN ($reforma_ids)";
    $sql_edades .= $active_souls_condition;
    $sql_edades .= " GROUP BY a.rango_edad_id";
    
    $res_edades = $conn->query($sql_edades);
    while ($row = $res_edades->fetch_assoc()) {
        $rid = (int)$row['rango_edad_id'];
        $c = (int)$row['count'];
        if ($rid === 1) $stats['edades']['reforma_kid'] += $c;
        elseif (in_array($rid, [2, 3, 4])) $stats['edades']['reforma'] += $c;
        elseif (in_array($rid, [5, 6, 7])) $stats['edades']['adultos'] += $c;
        elseif ($rid === 8) $stats['edades']['adulto_mayor'] += $c;
    }

    return $stats;
}
