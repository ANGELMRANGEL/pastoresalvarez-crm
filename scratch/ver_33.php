<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Cargar la conexión oficial de base de datos
require_once __DIR__ . '/../includes/db_connection.php';

echo "<h1>Depuración: ¿Dónde están las 33 personas faltantes en Ríos de Agua Viva?</h1>";
echo "<pre>";

// 1. Obtener datos del territorio Ríos de Agua Viva
$res_t = $conn->query("SELECT id_territorio, mayordomo_id, enlace_alcance_id, enlace_acompanamiento_id, enlace_formacion_id FROM TERRITORIOS WHERE territorio LIKE '%Ríos de Agua Viva%'");
$territorio = $res_t->fetch_assoc();
if (!$territorio) {
    die("Territorio 'Ríos de Agua Viva' no encontrado en la base de datos.");
}
$tid = $territorio['id_territorio'];
echo "<b>Territorio:</b> Ríos de Agua Viva (ID: $tid)\n";
echo "<b>Mayordomo Cédula:</b> " . $territorio['mayordomo_id'] . "\n";
echo "<b>Enlace Alcance:</b> u.id " . $territorio['enlace_alcance_id'] . "\n";
echo "<b>Enlace Acompañamiento:</b> u.id " . $territorio['enlace_acompanamiento_id'] . "\n";
echo "<b>Enlace Formación:</b> u.id " . $territorio['enlace_formacion_id'] . "\n\n";

// Analizar etapa por etapa
$etapas = [
    'alcance' => [
        'table' => 'ETAPA_ALCANCE',
        'leader_col' => 'cedula_hacedor',
        'enlace_field' => 'enlace_alcance_id'
    ],
    'acompanamiento' => [
        'table' => 'ETAPA_ACOMPANAMIENTO',
        'leader_col' => 'cedula_acompanante',
        'enlace_field' => 'enlace_acompanamiento_id'
    ],
    'formacion' => [
        'table' => 'ETAPA_FORMACION',
        'leader_col' => 'cedula_mentor',
        'enlace_field' => 'enlace_formacion_id'
    ]
];

$total_mayordomo_detectado = 0;
$total_enlaces_detectado = 0;

foreach ($etapas as $etapa_name => $info) {
    echo "========================================================================\n";
    echo "Analizando etapa: " . strtoupper($etapa_name) . " ({$info['table']})\n";
    echo "========================================================================\n";
    
    // Almas asociadas al territorio en esta etapa (Vistas por el Mayordomo)
    $res_all = $conn->query("
        SELECT et.id, et.alma_id, a.nombre, a.apellido, et.{$info['leader_col']} as cedula_lider
        FROM {$info['table']} et
        JOIN ALMAS a ON et.alma_id = a.alma_id
        WHERE et.territorio_id = $tid
    ");
    
    $almas_territorio = [];
    while ($row = $res_all->fetch_assoc()) {
        $almas_territorio[$row['alma_id']] = $row;
    }
    
    $qty_mayordomo = count($almas_territorio);
    $total_mayordomo_detectado += $qty_mayordomo;
    echo "Total almas del territorio en {$info['table']}: <b>$qty_mayordomo</b>\n\n";
    
    // Almas que el enlace puede ver
    // (Bajo obreros activos cuya columna de enlace en TERRITORIOS coincida con el enlace del territorio)
    $enlace_id = $territorio[$info['enlace_field']];
    if (!$enlace_id) {
        echo "⚠️ No hay enlace asignado a esta etapa en el territorio.\n";
        $enlace_id = 0;
    }
    
    // Obtener la cédula del enlace si existe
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
          AND et.territorio_id = $tid
    ");
    
    $almas_enlace = [];
    while ($row = $res_enlace->fetch_assoc()) {
        $almas_enlace[] = $row['alma_id'];
    }
    
    $qty_enlace = count($almas_enlace);
    $total_enlaces_detectado += $qty_enlace;
    echo "Total almas vistas por el Enlace en esta etapa: <b>$qty_enlace</b>\n";
    
    // Encontrar discrepancias
    $missing_ids = array_diff(array_keys($almas_territorio), $almas_enlace);
    echo "Cantidad de almas faltantes en el Enlace: <b>" . count($missing_ids) . "</b>\n";
    
    if (!empty($missing_ids)) {
        echo "Lista de almas faltantes:\n";
        echo "------------------------------------------------------------------------\n";
        echo sprintf("%-10s | %-25s | %-12s | %-30s\n", "Alma ID", "Nombre Completo", "Cédula Líder", "Razón de Desaparición");
        echo "------------------------------------------------------------------------\n";
        foreach ($missing_ids as $mid) {
            $alma = $almas_territorio[$mid];
            $lider_ced = $alma['cedula_lider'];
            
            // Verificar por qué no pasa el filtro
            if (!$lider_ced || $lider_ced == 0) {
                $razon = "El alma NO tiene líder asignado (cédula es 0 o NULL)";
            } else {
                // Buscar líder en OBREROS
                $res_o = $conn->query("SELECT activo, territorio_id FROM OBREROS WHERE cedula = " . (int)$lider_ced);
                if ($res_o->num_rows == 0) {
                    $razon = "El líder (Cédula: $lider_ced) NO está registrado en la tabla OBREROS";
                } else {
                    $o = $res_o->fetch_assoc();
                    if ($o['activo'] == 0) {
                        $razon = "El líder está INACTIVO (activo = 0) en OBREROS";
                    } else {
                        // El líder está activo, verificar si su territorio coincide o si el territorio del líder tiene un enlace distinto
                        $res_lt = $conn->query("SELECT {$info['enlace_field']} FROM TERRITORIOS WHERE id_territorio = " . (int)$o['territorio_id']);
                        $lt = $res_lt->fetch_assoc();
                        $l_enlace = $lt ? $lt[$info['enlace_field']] : null;
                        if ($l_enlace != $enlace_id) {
                            $razon = "El líder pertenece al territorio ID " . $o['territorio_id'] . " cuyo enlace es el ID " . ($l_enlace ?: 'vacío') . " (diferente al enlace del territorio del alma: $enlace_id)";
                        } else {
                            $razon = "Desconocida (revisar integridad)";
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
echo "RESUMEN FINAL:\n";
echo "Total Almas Vistas por Mayordomo: $total_mayordomo_detectado (Debe ser 73)\n";
echo "Total Almas Vistas por Enlaces: $total_enlaces_detectado (Debe ser 20 + 20 + 0 = 40)\n";
echo "Diferencia: " . ($total_mayordomo_detectado - $total_enlaces_detectado) . " (Debe ser 33)\n";
echo "========================================================================\n";

$conn->close();
echo "</pre>";
