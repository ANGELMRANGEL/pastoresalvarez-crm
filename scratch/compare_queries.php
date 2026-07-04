<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once '../includes/db_connection.php';

$evento_id = 5;

// Obtener meta del encuentro
$stmt_check = $conn->prepare("SELECT es_reforma, culminado FROM ENCUENTROS WHERE id = ?");
$stmt_check->bind_param("i", $evento_id);
$stmt_check->execute();
$meta = $stmt_check->get_result()->fetch_assoc();
$stmt_check->close();

$is_active = ($meta['culminado'] == 0);
$es_reforma = $meta['es_reforma'];

$reforma_filter = "";
if ($is_active) {
    if ($es_reforma == 1) {
        $reforma_filter = " AND a.rango_edad_id IN (2, 3, 4)";
    } else {
        $reforma_filter = " AND a.rango_edad_id NOT IN (1, 2, 3, 4)";
    }
}

// 1. QUERY DE LA API
$sql_api = "
    SELECT a.alma_id, a.nombre, a.apellido, 'API' as origen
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
";

$stmt = $conn->prepare($sql_api);
$stmt->bind_param("i", $evento_id);
$stmt->execute();
$res = $stmt->get_result();
$api_data = [];
while ($row = $res->fetch_assoc()) {
    $api_data[$row['alma_id']] = "{$row['nombre']} {$row['apellido']}";
}
$stmt->close();

// 2. QUERY DEL EXCEL (PRELIMINAR)
$sql_excel = "
    SELECT a.alma_id, a.nombre, a.apellido, 'EXCEL' as origen
    FROM ALMAS a
    LEFT JOIN ETAPA_ACOMPANAMIENTO ea ON a.alma_id = ea.alma_id
    LEFT JOIN ESTATUS_DE_ACOMPANAMIENTO esa ON ea.estatus_acompanamiento_id = esa.id
    LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_acomp ON ea.cedula_acompanante = o_acomp.cedula
    LEFT JOIN TERRITORIOS t_acomp ON COALESCE(o_acomp.territorio_id, ea.territorio_id) = t_acomp.id_territorio
    LEFT JOIN ETAPA_FORMACION ef ON a.alma_id = ef.alma_id
    LEFT JOIN ESTATUS_DE_FORMACION esf ON ef.estatus_formacion_id = esf.id
    LEFT JOIN (SELECT cedula, MAX(territorio_id) AS territorio_id FROM OBREROS GROUP BY cedula) o_form ON ef.cedula_mentor = o_form.cedula
    LEFT JOIN TERRITORIOS t_form ON COALESCE(o_form.territorio_id, ef.territorio_id) = t_form.id_territorio
    LEFT JOIN ENCUENTRISTAS enc ON a.alma_id = enc.alma_id AND enc.encuentro_id = ?
    WHERE enc.id IS NOT NULL " . ($is_active ? " OR ( (esa.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro') OR esf.estatus IN ('Pre-Encuentro', 'Pre-encuentro', 'Repite Encuentro')) $reforma_filter )" : "") . "
";

$stmt2 = $conn->prepare($sql_excel);
$stmt2->bind_param("i", $evento_id);
$stmt2->execute();
$res2 = $stmt2->get_result();
$excel_data = [];
while ($row = $res2->fetch_assoc()) {
    $excel_data[$row['alma_id']] = "{$row['nombre']} {$row['apellido']}";
}
$stmt2->close();

echo "Resultados de Comparación para encuentro_id = $evento_id:\n\n";
echo "Total en API Frontend: " . count($api_data) . "\n";
echo "Total en Excel Preliminar: " . count($excel_data) . "\n\n";

echo "--- En API pero NO en Excel ---\n";
$diff1 = array_diff_key($api_data, $excel_data);
if (empty($diff1)) {
    echo "Ninguno\n";
} else {
    foreach ($diff1 as $aid => $name) {
        echo "Alma ID: $aid | Nombre: $name\n";
    }
}

echo "\n--- En Excel pero NO en API ---\n";
$diff2 = array_diff_key($excel_data, $api_data);
if (empty($diff2)) {
    echo "Ninguno\n";
} else {
    foreach ($diff2 as $aid => $name) {
        echo "Alma ID: $aid | Nombre: $name\n";
    }
}

$conn->close();
?>
