<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db_connection.php';
require_once __DIR__ . '/../includes/dashboard_helpers.php';
require_once __DIR__ . '/../app/api/tree/helpers.php';

echo "<h2>Analizando Discrepancia: 181 en App vs 178 en Dashboard</h2>";

// 1. Obtener Almas del Dashboard (Reforma)
$exclude_alcance_ids = "4, 5";
$exclude_acompanamiento_ids = "5, 6, 7";
$exclude_formacion_ids = "6, 7";
$reforma_ids = "2, 3, 4";

$active_souls_condition = " AND (
    EXISTS (SELECT 1 FROM ETAPA_ALCANCE ea WHERE ea.alma_id = a.alma_id AND ea.estatus_alcance_id NOT IN ($exclude_alcance_ids)) OR
    EXISTS (SELECT 1 FROM ETAPA_ACOMPANAMIENTO eac WHERE eac.alma_id = a.alma_id AND eac.estatus_acompanamiento_id NOT IN ($exclude_acompanamiento_ids) AND eac.estatus_acompanamiento_id NOT IN (SELECT id FROM ESTATUS_DE_ACOMPANAMIENTO WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro'))) OR
    EXISTS (SELECT 1 FROM ETAPA_FORMACION ef WHERE ef.alma_id = a.alma_id AND ef.estatus_formacion_id NOT IN ($exclude_formacion_ids) AND ef.estatus_formacion_id NOT IN (SELECT id FROM ESTATUS_DE_FORMACION WHERE estatus IN ('Otra red', 'Otra Iglesia', 'Repite Encuentro')))
)";

$sql_dash = "SELECT DISTINCT a.alma_id, a.nombre, a.apellido, a.rango_edad_id FROM ALMAS a WHERE a.rango_edad_id IN ($reforma_ids) $active_souls_condition";
$res_dash = $conn->query($sql_dash);
$almas_dash = [];
while ($row = $res_dash->fetch_assoc()) {
    $almas_dash[$row['alma_id']] = $row['nombre'] . " " . $row['apellido'];
}
echo "<p>Total Almas en Dashboard: <strong>" . count($almas_dash) . "</strong></p>";

// 2. Obtener Almas en la App (getCountsForCoordinador para las 3 etapas)
$almas_app = [];
$columnMap = getStageColumnMap();
$stages = ['alcance', 'acompanamiento', 'formacion'];
$reformaFilter = [2, 3, 4];

foreach ($stages as $stg) {
    $map = $columnMap[$stg];
    $sql_app = "SELECT DISTINCT a.alma_id, a.nombre, a.apellido, et.{$map['estatus_id_col']} as estatus_id
                FROM ALMAS a
                JOIN {$map['etapa_table']} et ON a.alma_id = et.alma_id
                JOIN OBREROS o ON et.{$map['obrero_col']} = o.cedula
                WHERE o.activo = 1 AND a.rango_edad_id IN (2,3,4)";
                
    if (!empty($map['statuses_hide_ids'])) {
        $hide_ids = implode(',', $map['statuses_hide_ids']);
        $sql_app .= " AND (et.{$map['estatus_id_col']} NOT IN ($hide_ids) OR et.{$map['estatus_id_col']} IS NULL)";
    }
    
    $res_app = $conn->query($sql_app);
    while ($row = $res_app->fetch_assoc()) {
        $almas_app[$row['alma_id']] = [
            'name' => $row['nombre'] . " " . $row['apellido'],
            'stage' => $stg,
            'estatus_id' => $row['estatus_id']
        ];
    }
}
echo "<p>Total Almas en App: <strong>" . count($almas_app) . "</strong></p>";

// 3. Comparar las diferencias
$only_in_app = array_diff_key($almas_app, $almas_dash);
$only_in_dash = array_diff_key($almas_dash, $almas_app);

echo "<h3>Almas presentes en la App pero NO en el Dashboard (" . count($only_in_app) . "):</h3>";
if (!empty($only_in_app)) {
    echo "<ul>";
    foreach ($only_in_app as $aid => $info) {
        // Consultar estatus real en la etapa
        echo "<li>ID: $aid | Nombre: {$info['name']} | Etapa: {$info['stage']} | Estatus ID: {$info['estatus_id']}</li>";
    }
    echo "</ul>";
} else {
    echo "<p>Ninguna.</p>";
}

echo "<h3>Almas presentes en el Dashboard pero NO en la App (" . count($only_in_dash) . "):</h3>";
if (!empty($only_in_dash)) {
    echo "<ul>";
    foreach ($only_in_dash as $aid => $name) {
        // Consultar etapas en las que existe esta alma
        echo "<li>ID: $aid | Nombre: $name (Probablemente su líder está inactivo o la etapa está excluida en la App)</li>";
    }
    echo "</ul>";
} else {
    echo "<p>Ninguna.</p>";
}

$conn->close();
