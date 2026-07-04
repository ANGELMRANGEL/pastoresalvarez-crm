<?php
/**
 * /app/api/get_almas_for_obreros.php
 * Lógica centralizada para la obtención y conteo de Almas (discípulos) asignados a Obreros.
 * Extraído de get_tree_pastor.php y get_mayordomos_tree.php para mejorar el mantenimiento.
 */

// --- FUNCIONES AUXILIARES ---

/**
 * Obtiene la lista detallada de almas para un obrero en una etapa específica.
 * Incluye la lógica de semáforo (puntos de colores) y completitud de datos.
 * Esta función respeta el filtro por segmento de la estructura (Kids: 1, Reforma: 2,3,4).
 */
function getStageColumnMap() {
    return [
        'alcance' => [
            'obrero_col' => 'cedula_hacedor', 'etapa_table' => 'ETAPA_ALCANCE', 'estatus_id_col' => 'estatus_alcance_id', 'estatus_table' => 'ESTATUS_DE_ALCANCE', 'via_llegada_id_col' => 'via_llegada_alcance_id', 'via_llegada_table' => 'VIA_LLEGADA_ALCANCE', 'via_llegada_alias' => 'vla',
            'statuses_hide_ids' => [4, 5],
            'fecha_estatus' => 'fecha_ultimo_estatus_alcance', 'fecha_ultimo_contacto' => 'fecha_ultimo_contacto', 'observaciones' => 'observaciones_alcance', 'fecha_ingreso' => 'fecha_ingreso_alcance', 'necesidad' => 'necesidad_inmediata', 'emergencia' => 'emergencia_911'
        ],
        'acompanamiento' => [
            'obrero_col' => 'cedula_acompanante', 'etapa_table' => 'ETAPA_ACOMPANAMIENTO', 'estatus_id_col' => 'estatus_acompanamiento_id', 'estatus_table' => 'ESTATUS_DE_ACOMPANAMIENTO', 'via_llegada_id_col' => 'via_llegada_acompanamiento_id', 'via_llegada_table' => 'VIA_LLEGADA_ACOMPANAMIENTO', 'via_llegada_alias' => 'vlac',
            'statuses_hide_ids' => [5, 6, 7, 8],
            'fecha_estatus' => 'fecha_ultimo_estatus_acompanamiento', 'fecha_ultimo_contacto' => 'fecha_ultimo_contacto', 'observaciones' => 'observaciones_acompanamiento', 'fecha_ingreso' => 'fecha_ingreso_acompanamiento', 'necesidad' => null, 'emergencia' => null
        ],
        'formacion' => [
            'obrero_col' => 'cedula_mentor', 'etapa_table' => 'ETAPA_FORMACION', 'estatus_id_col' => 'estatus_formacion_id', 'estatus_table' => 'ESTATUS_DE_FORMACION', 'via_llegada_id_col' => 'via_llegada_formacion_id', 'via_llegada_table' => 'VIA_LLEGADA_FORMACION', 'via_llegada_alias' => 'vlf',
            'statuses_hide_ids' => [3, 4, 5],
            'fecha_estatus' => 'fecha_ultimo_estatus_formacion', 
            'fecha_ultimo_contacto' => 'fecha_ultimo_contacto',
            'observaciones' => 'observaciones_formacion', 'fecha_ingreso' => 'fecha_ingreso_formacion', 'necesidad' => null, 'emergencia' => null
        ]
    ];
}

/**
 * Obtiene la lista detallada de almas para un obrero en una etapa específica.
 * Incluye la lógica de semáforo (puntos de colores) y completitud de datos.
 * Esta función respeta el filtro por segmento de la estructura (Kids: 1, Reforma: 2,3,4).
 */
function getAlmasForObrero($conn, $obrero_cedula, $etapa, $filterReforma = false, $territorio_id = null) {
    $columnMap = getStageColumnMap();

    if (!isset($columnMap[$etapa])) return [];
    $map = $columnMap[$etapa];

    $select_list = [
        "a.alma_id", "a.nombre AS Nombre", "a.apellido AS Apellido", "a.telefono AS Telefono",
        "a.cedula AS cedula", "UPPER(LEFT(a.sexo, 1)) AS Sexo", "a.fecha_nacimiento AS fecha_nacimiento", "a.rango_edad_id",
        "COALESCE(re.rango, 'Sin Edad') AS rango_edad",
        "a.notas", "a.whatsapp", "a.propio",
        "et.{$map['fecha_estatus']} AS fecha_estatus",
        "COALESCE(s.estatus, 'Sin Estatus') AS Estatus",
        "COALESCE(s.estatus, 'Sin Estatus') AS subtext",
        "et.{$map['observaciones']} AS Observaciones",
        "et.{$map['fecha_ingreso']} AS fecha_ingreso_{$etapa}",
        "COALESCE({$map['via_llegada_alias']}.nombre, 'No definida') AS via_llegada_{$etapa}"
    ];
    $select_list[] = $map['fecha_ultimo_contacto'] ? "et.{$map['fecha_ultimo_contacto']} AS fecha_ultimo_contacto_real" : "NULL AS fecha_ultimo_contacto_real";
    $select_list[] = $map['necesidad'] ? "et.{$map['necesidad']} AS necesidad_inmediata" : "NULL AS necesidad_inmediata";
    $select_list[] = "(SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) AS emergencia_911";

    // Cálculo de completitud de datos (5 campos * 20% cada uno)
    $select_list[] = "((CASE WHEN a.telefono IS NOT NULL AND a.telefono != '' THEN 1 ELSE 0 END) + 
                       (CASE WHEN a.fecha_nacimiento IS NOT NULL AND a.fecha_nacimiento != '0000-00-00' THEN 1 ELSE 0 END) + 
                       (CASE WHEN a.estado IS NOT NULL AND a.estado != '' THEN 1 ELSE 0 END) + 
                       (CASE WHEN a.municipio IS NOT NULL AND a.municipio != '' THEN 1 ELSE 0 END) + 
                       (CASE WHEN a.sector IS NOT NULL AND a.sector != '' THEN 1 ELSE 0 END)) * 20 AS data_completeness";
                       
    $sql = "SELECT " . implode(', ', $select_list) .
           " FROM ALMAS a" .
           " JOIN {$map['etapa_table']} et ON a.alma_id = et.alma_id" .
           " LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id" .
           " LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id" .
           " LEFT JOIN {$map['via_llegada_table']} {$map['via_llegada_alias']} ON et.{$map['via_llegada_id_col']} = {$map['via_llegada_alias']}.id" .
           " WHERE et.{$map['obrero_col']} = ?";

    $params = [$obrero_cedula];

    if ($territorio_id) {
        $sql .= " AND et.territorio_id = ?";
        $params[] = (int)$territorio_id;
    }

    if ($filterReforma) {
        $ids = "2, 3, 4"; // Default Reforma
        if (is_array($filterReforma)) {
            $ids = implode(',', array_map('intval', $filterReforma));
        } elseif ($filterReforma === 'kids' || $filterReforma === 1) {
            $ids = "1";
        }
        $sql .= " AND a.rango_edad_id IN ($ids)";
    }

    if (!empty($map['statuses_hide_ids'])) {
        $placeholders = implode(',', array_fill(0, count($map['statuses_hide_ids']), '?'));
        $sql .= " AND (et.{$map['estatus_id_col']} NOT IN ($placeholders) OR et.{$map['estatus_id_col']} IS NULL)";
        $params = array_merge($params, $map['statuses_hide_ids']);
    }
     $sql .= " ORDER BY a.nombre ASC, a.apellido ASC";

    try {
        $stmt = execute_query($conn, $sql, $params);
        $results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        
        $final_results = [];
        $today = new DateTime();
        $today->setTime(0, 0, 0);
        $initialStatusNames = ['por contactar'];

        foreach ($results as $row) {
            // 2. Modificar subtext
            $modified_subtext = $row['subtext'] ?? '';
            if ($modified_subtext === 'Sin Estatus') {
                 $modified_subtext = '';
            }
            $row['subtext'] = $modified_subtext;

            // 3. Lógica de Puntos de Colores (Semáforo)
            $dot_color = 'red'; // Default a rojo si no hay datos
            $current_status_lower = isset($row['Estatus']) ? strtolower(trim($row['Estatus'])) : '';

            if ($etapa === 'alcance' && strpos($current_status_lower, 'por contactar') !== false) {
                $dot_color = 'blue';
            } else {
                $contactDateLastStr = $row['fecha_ultimo_contacto_real'] ?? null;
                $statusDateStr = $row['fecha_estatus'] ?? null;
                
                $mostRecentDate = null;
                $validDates = [];
                
                if (!empty($contactDateLastStr) && $contactDateLastStr !== '0000-00-00' && $contactDateLastStr !== '1969-12-31') {
                    try { $validDates[] = (new DateTime($contactDateLastStr))->setTime(0,0,0); } catch (Exception $e) {}
                }
                if (!empty($statusDateStr) && $statusDateStr !== '0000-00-00' && $statusDateStr !== '1969-12-31') {
                    try { $validDates[] = (new DateTime($statusDateStr))->setTime(0,0,0); } catch (Exception $e) {}
                }

                if (!empty($validDates)) {
                    $mostRecentDate = max($validDates);
                }

                if ($mostRecentDate) {
                     if ($today < $mostRecentDate) {
                         $dot_color = 'green';
                     } else {
                         $diffDays = $today->diff($mostRecentDate)->days;
                         if ($diffDays <= 15) { $dot_color = 'green'; } 
                         elseif ($diffDays <= 29) { $dot_color = 'yellow'; } 
                         else { $dot_color = 'red'; }
                     }
                }
            }
            $row['dot_color'] = $dot_color;
            $final_results[] = $row;
        }

        return $final_results;

    } catch (Exception $e) {
        error_log("SQL Error in getAlmasForObrero (etapa: {$etapa}): " . $e->getMessage());
        return [];
    }
}

/**
 * Función interna para contar almas (discípulos) filtrando estatus finales.
 * Permite segmentar por el id_rango_edad para separar Kids y Reforma.
 */
function _getObreroAlmaDataForCounting($conn, $obrero_cedula, $etapa, $filterReforma = false) {
    $columnMap = getStageColumnMap();
    if (!isset($columnMap[$etapa])) return [];
    $map = $columnMap[$etapa];

    $hide_specific_formacion_row = ($etapa === 'formacion' && isset($_SESSION['user_rol']) && $_SESSION['user_rol'] !== 'Pastor');
    $is_formacion_non_pastor = $hide_specific_formacion_row;


    $sql = "SELECT DISTINCT a.alma_id, a.cedula, a.Nombre, a.Apellido, a.Telefono, a.rango_edad_id, re.rango as rango_edad, s.estatus as Estatus, 
                et.{$map['fecha_estatus']} as fecha_estatus, 
                et.{$map['fecha_ultimo_contacto']} as fecha_ultimo_contacto,
                et.{$map['estatus_id_col']} as estatus_id,
                (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) AS emergencia_911,
                CASE 
                     WHEN (LOWER(TRIM(s.estatus)) LIKE '%por contactar%' AND '$etapa' = 'alcance') THEN 'blue'
                     WHEN (DATEDIFF(CURRENT_DATE, GREATEST(COALESCE(NULLIF(et.{$map['fecha_estatus']}, '0000-00-00'), '1970-01-01'), COALESCE(NULLIF(et.{$map['fecha_ultimo_contacto']}, '0000-00-00'), '1970-01-01'))) <= 15 AND GREATEST(COALESCE(NULLIF(et.{$map['fecha_estatus']}, '0000-00-00'), '1970-01-01'), COALESCE(NULLIF(et.{$map['fecha_ultimo_contacto']}, '0000-00-00'), '1970-01-01')) > '1970-01-01') THEN 'green'
                     WHEN (DATEDIFF(CURRENT_DATE, GREATEST(COALESCE(NULLIF(et.{$map['fecha_estatus']}, '0000-00-00'), '1970-01-01'), COALESCE(NULLIF(et.{$map['fecha_ultimo_contacto']}, '0000-00-00'), '1970-01-01'))) > 15 AND DATEDIFF(CURRENT_DATE, GREATEST(COALESCE(NULLIF(et.{$map['fecha_estatus']}, '0000-00-00'), '1970-01-01'), COALESCE(NULLIF(et.{$map['fecha_ultimo_contacto']}, '0000-00-00'), '1970-01-01'))) <= 29) THEN 'yellow'
                     ELSE 'red' END as dot_color
            FROM ALMAS a
            INNER JOIN {$map['etapa_table']} et ON a.alma_id = et.alma_id
            LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
            LEFT JOIN RANGO_EDAD re ON a.rango_edad_id = re.id
            WHERE et.{$map['obrero_col']} = ?";

    $params = [(int)$obrero_cedula];
    if ($filterReforma) {
        $ids = "2, 3, 4"; // Default Reforma
        if (is_array($filterReforma)) {
            $ids = implode(',', array_map('intval', $filterReforma));
        } elseif ($filterReforma === 'kids' || $filterReforma === 1) {
            $ids = "1";
        }
        $sql .= " AND a.rango_edad_id IN ($ids)";
    }

    if (!empty($map['statuses_hide_ids'])) {
        $placeholders = implode(',', array_fill(0, count($map['statuses_hide_ids']), '?'));
        $sql .= " AND (et.{$map['estatus_id_col']} NOT IN ($placeholders) OR et.{$map['estatus_id_col']} IS NULL)";
        $params = array_merge($params, $map['statuses_hide_ids']);
    }

    try {
        $stmt = execute_query($conn, $sql, $params);
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Exception $e) {
        error_log("SQL Error in _getObreroAlmaDataForCounting: " . $e->getMessage());
        return [];
    }
}

/**
 * Obtiene los conteos de múltiples obreros en una sola consulta optimizada.
 * Calcula la lógica de colores (verde, amarillo, rojo, azul) directamente en SQL.
 */
function getBatchCountsForObreros($conn, $obrero_cedulas, $etapa, $filterReforma = false) {
    if (empty($obrero_cedulas)) return [];
    
    $columnMap = getStageColumnMap();
    if (!isset($columnMap[$etapa])) return [];
    $map = $columnMap[$etapa];
    
    $params = [];
    


    $placeholders_obreros = implode(',', array_fill(0, count($obrero_cedulas), '?'));
    $params = array_merge($params, $obrero_cedulas);

    $fecha_contacto_col = $map['fecha_ultimo_contacto'];
    $fecha_contacto_sql = $fecha_contacto_col ? "COALESCE(NULLIF(et.{$fecha_contacto_col}, '0000-00-00'), '1970-01-01')" : "'1970-01-01'";
    
    $fecha_estatus_col = $map['fecha_estatus'];
    $fecha_estatus_sql = "COALESCE(NULLIF(et.{$fecha_estatus_col}, '0000-00-00'), '1970-01-01')";

    $sql = "SELECT 
                et.{$map['obrero_col']} as obrero_id,
                SUM(CASE 
                    WHEN ('{$etapa}' = 'alcance' AND LOWER(TRIM(s.estatus)) LIKE '%por contactar%') THEN 1 
                    ELSE 0 
                END) as blue,
                SUM(CASE 
                    WHEN NOT ('{$etapa}' = 'alcance' AND LOWER(TRIM(s.estatus)) = 'por contactar') AND (
                        DATEDIFF(CURRENT_DATE, GREATEST($fecha_estatus_sql, $fecha_contacto_sql)) <= 15 AND GREATEST($fecha_estatus_sql, $fecha_contacto_sql) > '1970-01-01'
                    ) THEN 1 ELSE 0 END) as green,
                SUM(CASE 
                    WHEN NOT ('{$etapa}' = 'alcance' AND LOWER(TRIM(s.estatus)) = 'por contactar') AND (
                        DATEDIFF(CURRENT_DATE, GREATEST($fecha_estatus_sql, $fecha_contacto_sql)) > 15 AND
                        DATEDIFF(CURRENT_DATE, GREATEST($fecha_estatus_sql, $fecha_contacto_sql)) <= 29
                    ) THEN 1 ELSE 0 END) as yellow,
                SUM(CASE 
                    WHEN NOT ('{$etapa}' = 'alcance' AND LOWER(TRIM(s.estatus)) = 'por contactar') AND (
                        (GREATEST($fecha_estatus_sql, $fecha_contacto_sql) = '1970-01-01') OR
                        DATEDIFF(CURRENT_DATE, GREATEST($fecha_estatus_sql, $fecha_contacto_sql)) > 29
                    ) THEN 1 ELSE 0 END) as red,
                SUM(CASE 
                    WHEN (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = et.alma_id LIMIT 1) = 1 THEN 1 
                    ELSE 0 
                END) as total_911,
                COUNT(*) as total
            FROM {$map['etapa_table']} et
            LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
            JOIN ALMAS a ON et.alma_id = a.alma_id";

    $sql .= " WHERE et.{$map['obrero_col']} IN ($placeholders_obreros)";
    
    if ($filterReforma) {
        $ids = "2, 3, 4";
        if (is_array($filterReforma)) {
            $ids = implode(',', array_map('intval', $filterReforma));
        } elseif ($filterReforma === 'kids' || $filterReforma === 1) {
            $ids = "1";
        }
        $sql .= " AND a.rango_edad_id IN ($ids)";
    }

    if (!empty($map['statuses_hide_ids'])) {
        $hide_placeholders = implode(',', array_fill(0, count($map['statuses_hide_ids']), '?'));
        $sql .= " AND (et.{$map['estatus_id_col']} NOT IN ($hide_placeholders) OR et.{$map['estatus_id_col']} IS NULL)";
        $params = array_merge($params, $map['statuses_hide_ids']);
    }

    $sql .= " GROUP BY et.{$map['obrero_col']}";

    try {
        $stmt = execute_query($conn, $sql, $params);
        $result = $stmt->get_result();
        $counts_map = [];
        while ($row = $result->fetch_assoc()) {
            $counts_map[$row['obrero_id']] = [
                'blue' => (int)$row['blue'],
                'green' => (int)$row['green'],
                'yellow' => (int)$row['yellow'],
                'red' => (int)$row['red'],
                'total' => (int)$row['total'],
                'total_911' => (int)$row['total_911']
            ];
        }
        return $counts_map;
    } catch (Exception $e) {
        error_log("SQL Error in getBatchCountsForObreros: " . $e->getMessage());
        return [];
    }
}

/**
 * Calcula los conteos de puntos de colores para un obrero.
 */
function getCountsForObrero($conn, $obrero_cedula, $etapa, $filterReforma = false) {
    $counts = ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
    $almas = _getObreroAlmaDataForCounting($conn, $obrero_cedula, $etapa, $filterReforma);

    if (empty($almas)) return $counts;

    $counts['total'] = count($almas);
    $today = new DateTime();
    $today->setTime(0, 0, 0);
    $initialStatusNames = ['por contactar'];

    foreach ($almas as $alma) {
        $counts[($alma['dot_color'] ?? 'red')]++;
        if (!empty($alma['emergencia_911'])) {
            $counts['total_911']++;
        }
    }
    return $counts;
}

/**
 * Calcula los conteos totales para un Enlace sumando sus discípulos únicos.
 * Refinado para evitar la inflación por duplicados en la estructura (Lexicon: segmento).
 */
function getCountsForEnlace($conn, $enlace_id, $etapa, $coordinador_id = null, $filterReforma = false, $territorio_id = null) {
    $totals = ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
    
    $columnMap = getStageColumnMap();
    if (!isset($columnMap[$etapa])) return $totals;
    $map = $columnMap[$etapa];

    $enlace_col = "t.enlace_{$etapa}_id";
    $coord_col = "coordinador_{$etapa}_id";

    // --- RESOLUCIÓN DE ID VS CÉDULA para el Enlace ---
    $enlace_resolved_id = $enlace_id;
    $enlace_resolved_cedula = 0;
    if ($enlace_id > 1000000) {
        $enlace_resolved_cedula = $enlace_id;
        $stmt_uid = execute_query($conn, "SELECT id FROM USUARIOS WHERE cedula = ?", [$enlace_id]);
        if ($row_uid = $stmt_uid->get_result()->fetch_assoc()) $enlace_resolved_id = $row_uid['id'];
    } else if ($enlace_id > 0) {
        $stmt_ced = execute_query($conn, "SELECT cedula FROM USUARIOS WHERE id = ?", [$enlace_id]);
        if ($row_ced = $stmt_ced->get_result()->fetch_assoc()) $enlace_resolved_cedula = $row_ced['cedula'];
    }

    $sql = "SELECT DISTINCT a.alma_id, a.cedula, s.estatus AS Estatus, et.{$map['fecha_estatus']} AS fecha_estatus, et.fecha_ultimo_contacto, (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) as emergencia_911
            FROM ALMAS a
            JOIN {$map['etapa_table']} et ON a.alma_id = et.alma_id
            JOIN OBREROS o ON et.{$map['obrero_col']} = o.cedula
            LEFT JOIN TERRITORIOS t ON et.territorio_id = t.id_territorio
            LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
            WHERE ({$enlace_col} = ? OR {$enlace_col} = ?) AND o.activo = 1";
    
    $params = [$enlace_resolved_id, (int)$enlace_resolved_cedula];

    if ($coordinador_id) {
        $sql .= " AND o.{$coord_col} = ?";
        $params[] = $coordinador_id;
    }

    if ($territorio_id) {
        $sql .= " AND et.territorio_id = ?";
        $params[] = (int)$territorio_id;
    }

    if ($filterReforma) {
        $ids = "2, 3, 4"; // Default Reforma
        if (is_array($filterReforma)) {
            $ids = implode(',', array_map('intval', $filterReforma));
        } elseif ($filterReforma === 'kids' || $filterReforma === 1) {
            $ids = "1";
        }
        $sql .= " AND a.rango_edad_id IN ($ids)";
    }

    if (!empty($map['statuses_hide_ids'])) {
        $placeholders = implode(',', array_fill(0, count($map['statuses_hide_ids']), '?'));
        $sql .= " AND (et.{$map['estatus_id_col']} NOT IN ($placeholders) OR et.{$map['estatus_id_col']} IS NULL)";
        $params = array_merge($params, $map['statuses_hide_ids']);
    }

    try {
        $stmt = execute_query($conn, $sql, $params);
        $almas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        
        if (empty($almas)) return $totals;
        $totals['total'] = count($almas);

        $today = new DateTime(); $today->setTime(0, 0, 0);
        $initialStatusNames = ['por contactar'];

        foreach ($almas as $alma) {
            if (!empty($alma['emergencia_911'])) {
                $totals['total_911']++;
            }
            $current_status_lower = isset($alma['Estatus']) ? strtolower(trim($alma['Estatus'])) : ''; 
            if ($etapa === 'alcance' && strpos($current_status_lower, 'por contactar') !== false) {
                $totals['blue']++; continue; 
            }
            $mostRecentDate = null; $validDates = [];
            if (!empty($alma['fecha_ultimo_contacto']) && $alma['fecha_ultimo_contacto'] !== '0000-00-00') {
                try { $validDates[] = new DateTime($alma['fecha_ultimo_contacto']); } catch (Exception $e) {}
            }
            if (!empty($alma['fecha_estatus']) && $alma['fecha_estatus'] !== '0000-00-00') {
                try { $validDates[] = new DateTime($alma['fecha_estatus']); } catch (Exception $e) {}
            }
            if (!empty($validDates)) {
                $mostRecentDate = max($validDates);
                $mostRecentDate->setTime(0,0,0);
                if ($today < $mostRecentDate || $today->diff($mostRecentDate)->days <= 15) $totals['green']++;
                elseif ($today->diff($mostRecentDate)->days <= 29) $totals['yellow']++;
                else $totals['red']++;
            } else {
                $totals['red']++;
            }
        }
    } catch (Exception $e) {
        error_log("SQL Error in getCountsForEnlace (Refined): " . $e->getMessage());
    }
    return $totals;
}

/**
 * Calcula los conteos totales para un Mayordomo sumando sus discípulos únicos según sus territorios asignados.
 */
function getCountsForMayordomo($conn, $mayordomo_user_id, $mayordomo_cedula, $reforma_filter = null) {
    $totals = ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
    $columnMap = getStageColumnMap();
    
    $filterReforma = false;
    if ($reforma_filter === 'kids') $filterReforma = [1];
    elseif ($reforma_filter === 'reforma') $filterReforma = [2, 3, 4];

    $stmt_territorios = execute_query($conn, "SELECT id_territorio FROM TERRITORIOS WHERE mayordomo_id = ? OR mayordomo_id = ?", [$mayordomo_cedula, $mayordomo_user_id]);
    $territorio_ids = [];
    $res_t = $stmt_territorios->get_result();
    while($row = $res_t->fetch_row()) { $territorio_ids[] = (int)$row[0]; }

    if (empty($territorio_ids)) return $totals;
    $placeholders = implode(',', array_fill(0, count($territorio_ids), '?'));

    $processedCount = 0;
    $today = new DateTime(); $today->setTime(0, 0, 0);

    foreach (['alcance', 'acompanamiento', 'formacion'] as $stg) {
        $map = $columnMap[$stg];
        $sql = "SELECT DISTINCT a.alma_id, s.estatus AS Estatus, et.{$map['fecha_estatus']} AS fecha_estatus, et.fecha_ultimo_contacto, (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) as emergencia_911
                FROM ALMAS a
                JOIN {$map['etapa_table']} et ON a.alma_id = et.alma_id
                LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
                WHERE et.territorio_id IN ($placeholders)";
        
        $params = $territorio_ids;
        if ($filterReforma) {
            $ids = implode(',', array_map('intval', $filterReforma));
            $sql .= " AND a.rango_edad_id IN ($ids)";
        }
        $final_statuses = (isset($map['statuses_hide_ids']) && is_array($map['statuses_hide_ids'])) ? $map['statuses_hide_ids'] : [];
        if (!empty($final_statuses)) {
            $sql .= " AND (et.{$map['estatus_id_col']} NOT IN (" . implode(',', array_fill(0, count($final_statuses), '?')) . ") OR et.{$map['estatus_id_col']} IS NULL)";
            $params = array_merge($params, $final_statuses);
        }

        try {
            $stmt = execute_query($conn, $sql, $params);
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $totals['total']++;
                if (!empty($row['emergencia_911'])) {
                    $totals['total_911']++;
                }
                
                $current_status_lower = isset($row['Estatus']) ? strtolower(trim($row['Estatus'])) : ''; 
                if ($stg === 'alcance' && strpos($current_status_lower, 'por contactar') !== false) {
                    $totals['blue']++; continue; 
                }

                $dates = [];
                if (!empty($row['fecha_ultimo_contacto']) && $row['fecha_ultimo_contacto'] !== '0000-00-00') {
                    try { $dates[] = new DateTime($row['fecha_ultimo_contacto']); } catch (Exception $e) {}
                }
                if (!empty($row['fecha_estatus']) && $row['fecha_estatus'] !== '0000-00-00') {
                    try { $dates[] = new DateTime($row['fecha_estatus']); } catch (Exception $e) {}
                }

                if (!empty($dates)) {
                    $mostRecentDate = max($dates);
                    $mostRecentDate->setTime(0,0,0);
                    if ($today < $mostRecentDate || $today->diff($mostRecentDate)->days <= 15) $totals['green']++;
                    elseif ($today->diff($mostRecentDate)->days <= 29) $totals['yellow']++;
                    else $totals['red']++;
                } else { $totals['red']++; }
            }
        } catch (Exception $e) { error_log("SQL Error in getCountsForMayordomo: " . $e->getMessage()); }
    }
    return $totals;
}

/**
 * Calcula los conteos totales para un Coordinador sumando sus discípulos únicos.
 */
function getCountsForCoordinador($conn, $coordinador_id, $etapa, $filterReforma = false, $isReformaCoord = false, $specificReformaStage = false, $territorio_id = null) {
    $totals = ['green' => 0, 'yellow' => 0, 'red' => 0, 'blue' => 0, 'total' => 0, 'total_911' => 0];
    $columnMap = getStageColumnMap();
    $stagesToCount = ($isReformaCoord && !$specificReformaStage) ? ['alcance', 'acompanamiento', 'formacion'] : [$etapa];
    $today = new DateTime(); $today->setTime(0, 0, 0);

    foreach ($stagesToCount as $stg) {
        if (!isset($columnMap[$stg])) continue;
        $map = $columnMap[$stg];
        $coord_col = "coordinador_{$stg}_id";

        $sql = "SELECT DISTINCT a.alma_id, s.estatus AS Estatus, et.{$map['fecha_estatus']} AS fecha_estatus, et.fecha_ultimo_contacto, (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) as emergencia_911
                FROM ALMAS a
                JOIN {$map['etapa_table']} et ON a.alma_id = et.alma_id
                JOIN OBREROS o ON et.{$map['obrero_col']} = o.cedula
                LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
                WHERE o.activo = 1";
        
        $params = [];
        if (!$isReformaCoord) {
            $sql .= " AND o.{$coord_col} = ?";
            $params[] = $coordinador_id;
        }
        if ($territorio_id) { $sql .= " AND et.territorio_id = ?"; $params[] = (int)$territorio_id; }
        if ($filterReforma) {
            $ids = "2, 3, 4";
            if (is_array($filterReforma)) $ids = implode(',', array_map('intval', $filterReforma));
            elseif ($filterReforma === 'kids' || $filterReforma === 1) $ids = "1";
            $sql .= " AND a.rango_edad_id IN ($ids)";
        }
        if (!empty($map['statuses_hide_ids'])) {
            $hide_placeholders = implode(',', array_fill(0, count($map['statuses_hide_ids']), '?'));
            $sql .= " AND (et.{$map['estatus_id_col']} NOT IN ($hide_placeholders) OR et.{$map['estatus_id_col']} IS NULL)";
            $params = array_merge($params, $map['statuses_hide_ids']);
        }

        try {
            $stmt = execute_query($conn, $sql, $params);
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $totals['total']++;
                if (!empty($row['emergencia_911'])) {
                    $totals['total_911']++;
                }
                
                $current_status_lower = isset($row['Estatus']) ? strtolower(trim($row['Estatus'])) : ''; 
                if ($stg === 'alcance' && strpos($current_status_lower, 'por contactar') !== false) {
                    $totals['blue']++; continue; 
                }
                
                $dates = [];
                if (!empty($row['fecha_ultimo_contacto']) && $row['fecha_ultimo_contacto'] !== '0000-00-00') {
                    try { $dates[] = new DateTime($row['fecha_ultimo_contacto']); } catch (Exception $e) {}
                }
                if (!empty($row['fecha_estatus']) && $row['fecha_estatus'] !== '0000-00-00') {
                    try { $dates[] = new DateTime($row['fecha_estatus']); } catch (Exception $e) {}
                }
                
                if (!empty($dates)) {
                    $mostRecentDate = max($dates);
                    $mostRecentDate->setTime(0,0,0);
                    if ($today < $mostRecentDate || $today->diff($mostRecentDate)->days <= 15) $totals['green']++;
                    elseif ($today->diff($mostRecentDate)->days <= 29) $totals['yellow']++;
                    else $totals['red']++;
                } else { $totals['red']++; }
            }
        } catch (Exception $e) { error_log("SQL Error in getCountsForCoordinador (Helpers): " . $e->getMessage()); }
    }
    return $totals;
}

/**
 * Obtiene los conteos masivos para una lista de Enlaces en una sola consulta.
 */
function getBatchCountsForEnlaces($conn, $enlace_ids, $etapa, $filterReforma = false) {
    if (empty($enlace_ids)) return [];
    $columnMap = getStageColumnMap();
    if (!isset($columnMap[$etapa])) return [];
    $map = $columnMap[$etapa];

    // --- RESOLUCIÓN DE ID VS CÉDULA MULTI-OPCIÓN ---
    $resolved_ids = [];
    $mapping = [];
    
    $id_placeholders = implode(',', array_fill(0, count($enlace_ids), '?'));
    // Buscar todas las cédulas e IDs asociados a los IDs provistos
    $stmt_m = execute_query($conn, "SELECT id, cedula FROM USUARIOS WHERE id IN ($id_placeholders) OR cedula IN ($id_placeholders)", array_merge($enlace_ids, $enlace_ids));
    $res_m = $stmt_m->get_result();
    while ($row_m = $res_m->fetch_assoc()) {
        $uid = (int)$row_m['id'];
        $ced = (int)$row_m['cedula'];
        
        $resolved_ids[] = $uid;
        if ($ced > 1000000) {
            $resolved_ids[] = $ced;
            $mapping[$ced] = $uid;
        }
        
        $mapping[$uid] = $uid;
    }
    
    // Si no se resolvió nada, usar el ID directo
    if (empty($resolved_ids)) {
        foreach ($enlace_ids as $eid) {
            $resolved_ids[] = (int)$eid;
            $mapping[(int)$eid] = (int)$eid;
        }
    }
    
    $resolved_ids = array_unique($resolved_ids);

    $enlace_col = "t.enlace_{$etapa}_id";
    $placeholders = implode(',', array_fill(0, count($resolved_ids), '?'));
    
    // Parámetros para el subquery
    $sub_params = $resolved_ids;

    $f_cont_sql = $map['fecha_ultimo_contacto'] ? "COALESCE(NULLIF(et.{$map['fecha_ultimo_contacto']}, '0000-00-00'), '1970-01-01')" : "'1970-01-01'";
    $f_stat_sql = "COALESCE(NULLIF(et.{$map['fecha_estatus']}, '0000-00-00'), '1970-01-01')";

    $filter_reforma_sql = "";
    if ($filterReforma) {
        $ids = implode(',', array_map('intval', (array)$filterReforma));
        $filter_reforma_sql = " AND a.rango_edad_id IN ($ids)";
    }

    $hide_statuses_sql = "";
    $hide_placeholders = "";
    if (!empty($map['statuses_hide_ids'])) {
        $hide_placeholders = implode(',', array_fill(0, count($map['statuses_hide_ids']), '?'));
        $hide_statuses_sql = " AND (et.{$map['estatus_id_col']} NOT IN ($hide_placeholders) OR et.{$map['estatus_id_col']} IS NULL)";
        $sub_params = array_merge($sub_params, $map['statuses_hide_ids']);
    }

    $full_sql = "SELECT target_id,
                    SUM(CASE WHEN ('{$etapa}' = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') THEN 1 ELSE 0 END) as blue,
                    SUM(CASE WHEN NOT ('{$etapa}' = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') AND (DATEDIFF(CURRENT_DATE, activity_date) <= 15 AND activity_date > '1970-01-01') THEN 1 ELSE 0 END) as green,
                    SUM(CASE WHEN NOT ('{$etapa}' = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') AND (DATEDIFF(CURRENT_DATE, activity_date) > 15 AND DATEDIFF(CURRENT_DATE, activity_date) <= 29) THEN 1 ELSE 0 END) as yellow,
                    SUM(CASE WHEN NOT ('{$etapa}' = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') AND (activity_date = '1970-01-01' OR DATEDIFF(CURRENT_DATE, activity_date) > 29) THEN 1 ELSE 0 END) as red,
                    SUM(es_emergencia) as total_911,
                    COUNT(*) as total
                 FROM (
                    SELECT 
                        {$enlace_col} as target_id,
                        a.alma_id,
                        s.estatus,
                        GREATEST($f_stat_sql, $f_cont_sql) as activity_date,
                        (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) as es_emergencia
                    FROM ALMAS a
                    JOIN {$map['etapa_table']} et ON a.alma_id = et.alma_id
                    JOIN OBREROS o ON et.{$map['obrero_col']} = o.cedula
                    LEFT JOIN TERRITORIOS t ON et.territorio_id = t.id_territorio
                    LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
                    WHERE o.activo = 1 AND {$enlace_col} IN ($placeholders)
                    $filter_reforma_sql
                    $hide_statuses_sql
                 ) as sub
                 GROUP BY target_id";

    try {
        $stmt = execute_query($conn, $full_sql, $sub_params);
        $res = $stmt->get_result();
        $map_res = [];
        
        // Inicializar el array de resultados con todos los IDs de enlace provistos originalmente
        foreach ($enlace_ids as $eid) {
            $map_res[(int)$eid] = [
                'blue' => 0, 
                'green' => 0, 
                'yellow' => 0, 
                'red' => 0, 
                'total' => 0,
                'total_911' => 0
            ];
        }

        while ($row = $res->fetch_assoc()) {
            $tid = (int)$row['target_id'];
            $real_id = $mapping[$tid] ?? $tid;
            
            if (isset($map_res[$real_id])) {
                $map_res[$real_id]['blue'] += (int)$row['blue'];
                $map_res[$real_id]['green'] += (int)$row['green'];
                $map_res[$real_id]['yellow'] += (int)$row['yellow'];
                $map_res[$real_id]['red'] += (int)$row['red'];
                $map_res[$real_id]['total'] += (int)$row['total'];
                $map_res[$real_id]['total_911'] += (int)$row['total_911'];
            }
        }
        return $map_res;
    } catch (Throwable $e) { 
        error_log("Error in getBatchCountsForEnlaces (stage: " . $etapa . "): " . $e->getMessage());
        return []; 
    }
}

/**
 * Obtiene los conteos masivos para una lista de Mayordomos (Territorios).
 * Suma discípulos únicos a través de las 3 etapas.
 */
function getBatchCountsForMayordomos($conn, $mayordomo_ids, $filterReforma = false) {
    if (empty($mayordomo_ids)) return [];
    $columnMap = getStageColumnMap();
    $placeholders = implode(',', array_fill(0, count($mayordomo_ids), '?'));
    
    $union_queries = [];
    $all_params = [];

    foreach (['alcance', 'acompanamiento', 'formacion'] as $stg) {
        $map = $columnMap[$stg];
        $f_cont_sql = $map['fecha_ultimo_contacto'] ? "COALESCE(NULLIF(et.{$map['fecha_ultimo_contacto']}, '0000-00-00'), '1970-01-01')" : "'1970-01-01'";
        
        $sql = "SELECT 
                    t.mayordomo_id as mid,
                    a.alma_id,
                    s.estatus,
                    '{$stg}' as stage,
                    GREATEST(COALESCE(NULLIF(et.{$map['fecha_estatus']}, '0000-00-00'), '1970-01-01'), $f_cont_sql) as last_activity,
                    (SELECT COALESCE(emergencia_911, 0) FROM ETAPA_ALCANCE WHERE alma_id = a.alma_id LIMIT 1) as es_emergencia
                FROM TERRITORIOS t
                JOIN {$map['etapa_table']} et ON t.id_territorio = et.territorio_id
                JOIN ALMAS a ON et.alma_id = a.alma_id
                LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
                WHERE t.mayordomo_id IN ($placeholders)";
        
        $all_params = array_merge($all_params, $mayordomo_ids);
        if ($filterReforma) {
            $ids = implode(',', array_map('intval', (array)$filterReforma));
            $sql .= " AND a.rango_edad_id IN ($ids)";
        }
        
        // REGLA: Si la etapa es FORMACIÓN, forzar como Verdes si son líderes (Obreros) en el CASE exterior
        // Ya no los excluimos, para poder contarlos como verdes.
        
        if (!empty($map['statuses_hide_ids'])) {
            $hide_placeholders = implode(',', array_fill(0, count($map['statuses_hide_ids']), '?'));
            $sql .= " AND (et.{$map['estatus_id_col']} NOT IN ($hide_placeholders) OR et.{$map['estatus_id_col']} IS NULL)";
            $all_params = array_merge($all_params, $map['statuses_hide_ids']);
        }
        
        $union_queries[] = "($sql)";
    }

    $full_sql = "SELECT mid,
                    SUM(CASE WHEN (stage = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') THEN 1 ELSE 0 END) as blue,
                    SUM(CASE WHEN NOT (stage = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') AND (DATEDIFF(CURRENT_DATE, last_activity) <= 15 AND last_activity > '1970-01-01') THEN 1 ELSE 0 END) as green,
                    SUM(CASE WHEN NOT (stage = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') AND (DATEDIFF(CURRENT_DATE, last_activity) > 15 AND DATEDIFF(CURRENT_DATE, last_activity) <= 29) THEN 1 ELSE 0 END) as yellow,
                    SUM(CASE WHEN NOT (stage = 'alcance' AND LOWER(TRIM(estatus)) LIKE '%por contactar%') AND (last_activity = '1970-01-01' OR DATEDIFF(CURRENT_DATE, last_activity) > 29) THEN 1 ELSE 0 END) as red,
                    SUM(es_emergencia) as total_911,
                    COUNT(*) as total
                 FROM (" . implode(" UNION ALL ", $union_queries) . ") as combined
                 GROUP BY mid";

    try {
        $stmt = execute_query($conn, $full_sql, $all_params);
        $res = $stmt->get_result();
        $map_res = [];
        while ($row = $res->fetch_assoc()) {
            $map_res[$row['mid']] = [
                'blue' => (int)$row['blue'], 
                'green' => (int)$row['green'], 
                'yellow' => (int)$row['yellow'], 
                'red' => (int)$row['red'], 
                'total' => (int)$row['total'],
                'total_911' => (int)$row['total_911']
            ];
        }
        return $map_res;
    } catch (Exception $e) { return []; }
}
