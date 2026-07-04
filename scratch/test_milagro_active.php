<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db_connection.php';
require_once __DIR__ . '/../app/api/tree/helpers.php';

echo "--- ANALIZANDO MIGRACIÓN DE ACTIVOS (TOTAL: 73 PARA MAYORDOMO, 40 PARA ENLACES) ---\n\n";

$res_t = $conn->query("SELECT id_territorio, mayordomo_id, enlace_alcance_id, enlace_acompanamiento_id, enlace_formacion_id FROM TERRITORIOS WHERE territorio LIKE '%Ríos de Agua Viva%'");
$territorio = $res_t->fetch_assoc();
$tid = $territorio['id_territorio'];

$etapas = [
    'alcance' => [
        'table' => 'ETAPA_ALCANCE',
        'leader_col' => 'cedula_hacedor',
        'enlace_field' => 'enlace_alcance_id',
        'hide_statuses' => [4, 5]
    ],
    'acompanamiento' => [
        'table' => 'ETAPA_ACOMPANAMIENTO',
        'leader_col' => 'cedula_acompanante',
        'enlace_field' => 'enlace_acompanamiento_id',
        'hide_statuses' => [5, 6, 7, 8]
    ],
    'formacion' => [
        'table' => 'ETAPA_FORMACION',
        'leader_col' => 'cedula_mentor',
        'enlace_field' => 'enlace_formacion_id',
        'hide_statuses' => [3, 4, 5]
    ]
];

$total_m_active = 0;
$total_e_active = 0;

foreach ($etapas as $etapa_name => $info) {
    echo "========================================================================\n";
    echo "Etapa: " . strtoupper($etapa_name) . "\n";
    echo "========================================================================\n";
    
    // Almas del Mayordomo en esta etapa (Filtro de estatus activos)
    $hide_sql = "";
    if (!empty($info['hide_statuses'])) {
        $hide_sql = " AND (et.estatus_" . $etapa_name . "_id NOT IN (" . implode(',', $info['hide_statuses']) . ") OR et.estatus_" . $etapa_name . "_id IS NULL)";
    }
    
    $res_all = $conn->query("
        SELECT et.id, et.alma_id, a.nombre, a.apellido, et.{$info['leader_col']} as cedula_lider
        FROM {$info['table']} et
        JOIN ALMAS a ON et.alma_id = a.alma_id
        WHERE et.territorio_id = $tid $hide_sql
    ");
    
    $almas_territorio = [];
    while ($row = $res_all->fetch_assoc()) {
        $almas_territorio[$row['alma_id']] = $row;
    }
    $qty_m = count($almas_territorio);
    $total_m_active += $qty_m;
    echo "Total almas activas (Mayordomo): $qty_m\n";
    
    // Almas del Enlace en esta etapa (Filtro de estatus activos)
    $enlace_id = $territorio[$info['enlace_field']];
    $res_enlace_ced = $conn->query("SELECT cedula FROM USUARIOS WHERE id = " . (int)$enlace_id);
    $enlace_ced = ($row_ec = $res_enlace_ced->fetch_assoc()) ? $row_ec['cedula'] : 0;
    
    $res_enlace = $conn->query("
        SELECT DISTINCT a.alma_id
        FROM ALMAS a
        JOIN {$info['table']} et ON a.alma_id = et.alma_id
        JOIN OBREROS o ON et.{$info['leader_col']} = o.cedula
        LEFT JOIN TERRITORIOS t ON o.territorio_id = t.id_territorio
        WHERE (t.{$info['enlace_field']} = " . (int)$enlace_id . " OR t.{$info['enlace_field']} = " . (int)$enlace_ced . ")
          AND o.activo = 1
          AND et.territorio_id = $tid $hide_sql
    ");
    
    $almas_enlace = [];
    while ($row = $res_enlace->fetch_assoc()) {
        $almas_enlace[] = $row['alma_id'];
    }
    $qty_e = count($almas_enlace);
    $total_e_active += $qty_e;
    echo "Total almas activas (Enlace): $qty_e\n";
    
    $missing_ids = array_diff(array_keys($almas_territorio), $almas_enlace);
    echo "Faltantes: " . count($missing_ids) . "\n";
    
    if (!empty($missing_ids)) {
        echo "Lista de almas activas faltantes:\n";
        echo "------------------------------------------------------------------------\n";
        echo sprintf("%-10s | %-25s | %-12s | %-30s\n", "Alma ID", "Nombre Completo", "Cédula Líder", "Razón");
        echo "------------------------------------------------------------------------\n";
        foreach ($missing_ids as $mid) {
            $alma = $almas_territorio[$mid];
            $lider_ced = $alma['cedula_lider'];
            
            if (!$lider_ced || $lider_ced == 0) {
                $razon = "El alma NO tiene líder asignado (cédula es 0 o NULL)";
            } else {
                $res_o = $conn->query("SELECT activo, territorio_id FROM OBREROS WHERE cedula = " . (int)$lider_ced);
                if ($res_o->num_rows == 0) {
                    $razon = "El líder (Cédula: $lider_ced) NO está registrado en OBREROS";
                } else {
                    $o = $res_o->fetch_assoc();
                    if ($o['activo'] == 0) {
                        $razon = "El líder está INACTIVO (activo = 0) en OBREROS";
                    } else {
                        $res_lt = $conn->query("SELECT {$info['enlace_field']} FROM TERRITORIOS WHERE id_territorio = " . (int)$o['territorio_id']);
                        $lt = $res_lt->fetch_assoc();
                        $l_enlace = $lt ? $lt[$info['enlace_field']] : null;
                        if ($l_enlace != $enlace_id) {
                            $razon = "El líder pertenece al territorio ID " . $o['territorio_id'] . " cuyo enlace es el ID " . ($l_enlace ?: 'vacío') . " (diferente al del territorio del alma: $enlace_id)";
                        } else {
                            $razon = "Desconocida";
                        }
                    }
                }
            }
            echo sprintf("%-10d | %-25s | %-12s | %-30s\n", $alma['alma_id'], $alma['nombre'] . ' ' . $alma['apellido'], $lider_ced ?: 'Ninguno', $razon);
        }
    }
    echo "\n";
}

echo "========================================================================\n";
echo "RESUMEN DE ACTIVOS:\n";
echo "Total Almas Activas Mayordomo: $total_m_active (Debería ser 73)\n";
echo "Total Almas Activas Enlaces: $total_e_active (Debería ser 40)\n";
echo "Diferencia: " . ($total_m_active - $total_e_active) . " (Debería ser 33)\n";
echo "========================================================================\n";

$conn->close();
